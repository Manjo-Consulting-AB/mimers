<?php

namespace App\Http\Controllers;

use App\Mail\NotificationMail;
use App\Mail\WeeklyDigestMail;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Support\Notification\OtherLanguageLink;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Mail\Mailable;

/**
 * Samma mejl på det andra språket, i webbläsaren — [[ADR-0133 Svenska som
 * andra språk]] § 7. Rutten är signerad och kräver ingen inloggning.
 *
 * **Mejlet byggs på nytt ur den sparade notisen.** Ingen text sparas, och
 * ingenting slås upp utöver det notisen bär: namn och datum är de som gick
 * ut, också om de har ändrats eller mottagaren har förlorat åtkomsten sedan
 * dess. App\Support\Notification\OtherLanguageLink::fingerprint() avgör att
 * underlaget är detsamma — annars visas ingenting.
 *
 * **Sidan läser bara.** Notisen räknas inte som läst och ingenting skrivs.
 *
 * **Ett svar för allt som inte går att visa.** Ett okänt id och ett borttaget
 * underlag ser likadana ut.
 */
class MailLanguageController extends Controller
{
    public function __construct(
        private readonly OtherLanguageLink $links,
    ) {}

    public function __invoke(Request $request, string $notification): Response
    {
        $locale = $request->query('lang');
        $mail = in_array($locale, ['en', 'sv'], true)
            ? $this->rebuild($notification, (string) $request->query('v'))
            : null;

        if ($mail === null) {
            return $this->noTrace(response()->view('mail.unavailable', [], 404));
        }

        $html = preg_replace('/<head>/', '<head><meta name="robots" content="noindex, nofollow">', $mail->locale($locale)->render(), 1);

        return $this->noTrace(response((string) $html));
    }

    private function noTrace(Response $response): Response
    {
        return $response->withHeaders([
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
            // Adressen bär signaturen och ska inte följa med en länk härifrån.
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /** Mejlet som det gick ut, eller `null` när det inte går att visa. */
    private function rebuild(string $ulid, string $fingerprint): ?Mailable
    {
        $anchor = Notification::query()->where('ulid', $ulid)->first();
        $user = $anchor?->user;
        $delivery = $anchor?->deliveries()->where('channel', NotificationDelivery::CHANNEL_EMAIL)->first();

        if ($anchor === null || $user === null || $delivery === null) {
            return null;
        }

        return $delivery->digest
            ? $this->digest($user, $delivery, $fingerprint)
            : $this->single($user, $anchor, $fingerprint);
    }

    private function single(User $user, Notification $notification, string $fingerprint): ?Mailable
    {
        $items = [['type' => $notification->type, 'payload' => $notification->payload]];

        if (! hash_equals($this->links->fingerprint($items), $fingerprint)
            || NotificationMail::hasOneTimeLink($notification->type, $notification->payload)) {
            return null;
        }

        return (new NotificationMail($user, $notification->type, $notification->payload))->asWebPage();
    }

    /**
     * En sammanfattning sparas inte som en egen rad. Den är de
     * e-postleveranser till användaren som bokfördes som skickade i samma
     * stund som den första (App\Console\SendsWeeklyDigest).
     */
    private function digest(User $user, NotificationDelivery $first, string $fingerprint): ?Mailable
    {
        if ($first->status !== NotificationDelivery::STATUS_SENT || $first->sent_at === null) {
            return null;
        }

        $deliveries = NotificationDelivery::query()
            ->where('channel', NotificationDelivery::CHANNEL_EMAIL)
            ->where('digest', true)
            ->where('status', NotificationDelivery::STATUS_SENT)
            ->where('sent_at', $first->sent_at)
            ->whereHas('notification', fn ($query) => $query->where('user_id', $user->getKey()))
            ->with('notification')
            ->orderBy('id')
            ->get();

        $total = $deliveries->count();
        $items = $deliveries->take((int) config('notiser.digest.max_items', 50))
            ->map(fn (NotificationDelivery $delivery): array => [
                'type' => $delivery->notification->type,
                'payload' => $delivery->notification->payload,
            ])
            ->values()
            ->all();
        $more = max(0, $total - count($items));

        if (! hash_equals($this->links->fingerprint($items, $more, $total), $fingerprint)) {
            return null;
        }

        return new WeeklyDigestMail($items, $more, $total);
    }
}
