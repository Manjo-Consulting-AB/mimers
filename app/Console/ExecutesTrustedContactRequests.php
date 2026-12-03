<?php

namespace App\Console;

use App\Actions\Notification\NotifyTrustedContactRequested;
use App\Actions\TrustedContact\ExecuteTrustedContactRequest;
use App\Models\TrustedContactRequest;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Verkställer och påminner om betrodda kontakters begäranden, se [[ADR-0112
 * Konto efter dödsfall]] § 3–4 och issue 589.
 *
 * **Ett jobb, två uppgifter.** Dels verkställigheten: en `pending` begäran
 * vars `due_at` passerats körs genom
 * App\Actions\TrustedContact\ExecuteTrustedContactRequest, som prövar
 * aktiviteten, invändningen och kvoten. Dels påminnelserna: en påminnelse var
 * sjunde dag och en sista ett dygn före `due_at`, genom
 * App\Actions\Notification\NotifyTrustedContactRequested. De hör ihop — båda
 * svarar på "vad väntar den här begäran på?" — och en andra schemapost hade
 * varit en andra fråga mot samma rad.
 *
 * **Godkända begäranden prövas igen.** Ett godkännande verkställs direkt, men
 * en öppen invändning kan ha stoppat det. Raden står då kvar som `approved`,
 * och nästa körning försöker igen utan aktivitetsprövning — svaret är redan
 * givet.
 *
 * **Ett fel på en rad stoppar inte de andra.** Varje begäran körs för sig och
 * ett oväntat fel loggas; raden ligger kvar och prövas nästa gång, precis som
 * App\Console\DeliversNotifications gör med en leverans. Samma regel gäller
 * påminnelserna: en rad som kastar får inte tysta de efterföljande.
 *
 * Schemaläggs i routes/console.php med `Schedule::call`, aldrig
 * `Schedule::command` och aldrig `->runInBackground()` — se AGENTS.md
 * § Subprocesser i driftmiljön.
 */
class ExecutesTrustedContactRequests
{
    /** Påminnelseintervallet i dagar. */
    public const REMINDER_DAYS = 7;

    /** Hur länge före `due_at` den sista påminnelsen går. */
    public const FINAL_REMINDER_HOURS = 24;

    public function __construct(
        private readonly ExecuteTrustedContactRequest $execute,
        private readonly NotifyTrustedContactRequested $notify,
    ) {}

    public function handle(): void
    {
        $this->executeDue();
        $this->executeApproved();
        $this->sendReminders();
    }

    /**
     * `pending` vars väntetid löpt ut. Aktivitetsprövningen ligger i actionen.
     */
    private function executeDue(): void
    {
        TrustedContactRequest::query()
            ->where('status', TrustedContactRequest::STATUS_PENDING)
            ->where('due_at', '<=', now())
            ->orderBy('id')
            ->get()
            ->each(fn (TrustedContactRequest $request) => $this->run($request, explicit: false));
    }

    /**
     * Godkända begäranden som ännu inte verkställts — en öppen invändning kan
     * ha stoppat dem. De prövas utan aktivitetskontroll.
     */
    private function executeApproved(): void
    {
        TrustedContactRequest::query()
            ->where('status', TrustedContactRequest::STATUS_APPROVED)
            ->orderBy('id')
            ->get()
            ->each(fn (TrustedContactRequest $request) => $this->run($request, explicit: true));
    }

    private function run(TrustedContactRequest $request, bool $explicit): void
    {
        try {
            $this->execute->handle($request, $explicit);
        } catch (Throwable $exception) {
            // Raden ligger kvar och prövas igen. Ett fel här får inte stoppa
            // de andra begärandena i samma körning.
            Log::error('trusted_contact.execution_failed', [
                'request' => $request->ulid,
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Påminnelserna. Bara `pending` får dem: en begäran som gått till
     * `awaiting_approval` väntar på ett uttryckligt svar, inte på att tiden
     * ska löpa ut, och en `blocked_by_quota` väntar på kontaktens konto.
     */
    private function sendReminders(): void
    {
        TrustedContactRequest::query()
            ->where('status', TrustedContactRequest::STATUS_PENDING)
            ->where('due_at', '>', now())
            ->orderBy('id')
            ->get()
            ->each(function (TrustedContactRequest $request): void {
                try {
                    $this->sendReminder($request);
                } catch (Throwable $exception) {
                    // Raden ligger kvar och prövas nästa timme. Ett fel här
                    // får inte stoppa påminnelserna — inte minst den sista —
                    // för begärandena efter den i samma körning.
                    Log::error('trusted_contact.reminder_failed', [
                        'request' => $request->ulid,
                        'exception' => $exception->getMessage(),
                    ]);
                }
            });
    }

    private function sendReminder(TrustedContactRequest $request): void
    {
        // Timvis körning, och fönstret vidgat en timme: den körning som först
        // ser `due_at` inom ett dygn kan ligga upp till en timme efter
        // dygnsgränsen, och påminnelsen ska ändå gå minst ett dygn före. Utan
        // marginalen kunde `due_at` 01:30 ge en påminnelse 23,5 timmar före.
        $finalWindow = $request->due_at->lte(
            now()->addHours(self::FINAL_REMINDER_HOURS + 1),
        );

        if ($finalWindow) {
            $this->notify->handle($request, NotifyTrustedContactRequested::STAGE_FINAL);
            $request->last_reminded_at = now();
            $request->save();

            return;
        }

        $last = $request->last_reminded_at ?? $request->requested_at;

        if ($last->copy()->addDays(self::REMINDER_DAYS)->isFuture()) {
            return;
        }

        $this->notify->handle($request, NotifyTrustedContactRequested::STAGE_REMINDER);
        $request->last_reminded_at = now();
        $request->save();
    }
}
