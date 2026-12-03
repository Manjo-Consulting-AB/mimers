<?php

namespace App\Console;

use App\Actions\Estate\DeleteEstateAccount;
use App\Actions\Estate\EstateRequirements;
use App\Actions\Notification\NotifyDeceasedDeletionAhead;
use App\Models\Account;
use App\Models\EstateCase;
use App\Models\LegalHold;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Taket efter ett bekräftat dödsfall — sex månader, se [[ADR-0112 Konto
 * efter dödsfall]] § 9 och [[Konton och åtkomst]] § Konto efter dödsfall.
 *
 * **Två steg i samma nattliga körning.** Från tre månader efter bekräftelsen
 * får medlemmarna ett besked om att containrarna raderas
 * (App\Actions\Notification\NotifyDeceasedDeletionAhead; `dedupe_key` gör att
 * det bara blir en gång). Från sex månader raderas kontot med
 * App\Actions\Estate\DeleteEstateAccount, som går genom
 * App\Actions\Account\DeleteAccount — medlemmarna får `container.deleted`
 * som vid varje annan kontoradering.
 *
 * **Två skäl att inte radera.** En rättslig spärr (LegalHold::covers) och en
 * öppen invändning (estate_case.objection_at) stoppar raderingen. Båda
 * prövas om under radlås i samma transaktion som raderingen: en kontroll
 * som förlitar sig på att urvalet gjorde rätt är ingen kontroll.
 *
 * **Ett konto i taget, en transaktion per konto, och ett fel stoppar inte de
 * andra** — samma form som App\Console\DeletesDormantAccounts. Schemaläggs i
 * routes/console.php med `Schedule::call(...)`, aldrig `Schedule::command
 * (...)`, se AGENTS.md § Subprocesser i driftmiljön.
 */
class DeletesDeceasedAccounts
{
    /**
     * Avsändaren på ärendets `deleted`-händelse när jobbet raderar. Ingen
     * handläggare finns; raden ska ändå gå att skilja från ett `--by`.
     */
    public const ACTOR = 'system';

    /**
     * Antalet månader efter bekräftelsen då medlemmarna får besked.
     */
    public const NOTICE_MONTHS = 3;

    /**
     * Antalet månader efter bekräftelsen då kontot raderas.
     */
    public const DELETE_MONTHS = 6;

    public function __construct(
        private readonly DeleteEstateAccount $deleteEstateAccount,
        private readonly NotifyDeceasedDeletionAhead $notifyDeletionAhead,
    ) {}

    /**
     * Kör ett steg: meddelar medlemmar och raderar de konton vars tak har
     * passerat.
     */
    public function handle(): void
    {
        $noticeCutoff = now()->subMonths(self::NOTICE_MONTHS);
        $deleteCutoff = now()->subMonths(self::DELETE_MONTHS);

        Account::query()
            ->where('deceased_status', Account::DECEASED_STATUS_CONFIRMED)
            ->whereNotNull('deceased_confirmed_at')
            ->chunkById(100, function ($accounts) use ($noticeCutoff, $deleteCutoff): void {
                foreach ($accounts as $account) {
                    try {
                        $this->processAccount($account, $noticeCutoff, $deleteCutoff);
                    } catch (Throwable $e) {
                        Log::error('account.deletion_failed', [
                            'account_ulid' => $account->ulid,
                            'exception' => $e->getMessage(),
                        ]);
                    }
                }
            });
    }

    /**
     * Ett konto: radera om taket passerat, annars meddela om
     * meddelandefristen passerat.
     */
    private function processAccount(Account $account, \DateTimeInterface $noticeCutoff, \DateTimeInterface $deleteCutoff): void
    {
        // Flera ärenden kan höra till samma konto. Det som bär
        // raderingsgrunden är det öppna ärendet med `death_verified_at`; ett
        // syskonärende som aldrig prövades får varken väljas här eller bli
        // det som stängs.
        $case = EstateCase::query()
            ->where('account_id', $account->getKey())
            ->whereNull('closed_at')
            ->whereNotNull('death_verified_at')
            ->orderByDesc('id')
            ->first();

        // Ett bekräftat konto har alltid ett öppet, dödsverifierat ärende;
        // saknas det finns ingen händelselogg att skriva i och ingen
        // radering att göra.
        if ($case === null) {
            return;
        }

        if ($account->deceased_confirmed_at->lte($deleteCutoff)) {
            if ($this->deleteEligibleAccount($account, $case)) {
                return;
            }
        }

        // Beskedet går från tre månader och framåt. Har kontot precis
        // raderats finns det ingen mottagare kvar och raden här nås inte.
        if ($account->deceased_confirmed_at->lte($noticeCutoff)) {
            $this->notifyDeletionAhead->handle($account, $case);
        }
    }

    /**
     * Raderar kontot om det fortfarande får raderas. Allt i EN transaktion:
     * raden läses om under radlåset, och varje spärr prövas på nytt — samma
     * mönster som App\Console\DeletesDormantAccounts::deleteEligibleAccount().
     *
     * Returnerar `true` när kontot raderades.
     */
    private function deleteEligibleAccount(Account $account, EstateCase $case): bool
    {
        return DB::transaction(function () use ($account, $case): bool {
            // Ärendet låses före kontot, i samma ordning som estate-kommandona;
            // omvänd ordning kan ge deadlock mot ett samtidigt kommando.
            $lockedCase = EstateCase::query()->whereKey($case->getKey())->lockForUpdate()->first();

            if ($lockedCase === null
                || $lockedCase->closed_at !== null
                || $lockedCase->death_verified_at === null) {
                return false;
            }

            $row = Account::query()
                ->whereKey($account->getKey())
                ->lockForUpdate()
                ->first();

            if ($row === null
                || ! $row->isDeceasedConfirmed()
                || $row->deceased_confirmed_at === null
                || $row->deceased_confirmed_at->gt(now()->subMonths(self::DELETE_MONTHS))) {
                return false;
            }

            // Den rättsliga spärren: kontots innehåll är bevis och får inte
            // gallras medan en utredning pågår.
            if (LegalHold::covers($row)) {
                Log::info('account.deletion_blocked', [
                    'account_ulid' => $row->ulid,
                    'reason' => 'legal_hold',
                ]);

                return false;
            }

            // En företrädare har invänt: ingenting verkställs medan den
            // gäller (ADR-0112 § 7). Invändningen kan sitta på ett
            // syskonärende, så frågan ställs över alla kontots öppna ärenden.
            if (EstateRequirements::hasOpenObjection($row)) {
                Log::info('account.deletion_blocked', [
                    'account_ulid' => $row->ulid,
                    'reason' => 'objection',
                ]);

                return false;
            }

            // DeleteEstateAccount prövar samma spärrar en gång till under
            // lås och skriver `deleted` i ärendet i samma transaktion.
            $this->deleteEstateAccount->handle($lockedCase, self::ACTOR);

            return true;
        });
    }
}
