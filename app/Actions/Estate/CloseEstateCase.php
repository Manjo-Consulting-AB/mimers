<?php

namespace App\Actions\Estate;

use App\Models\Account;
use App\Models\EstateCase;
use App\Models\EstateCaseEvent;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Stänger ett dödsboärende — `estate:close`, se [[ADR-0112 Konto efter
 * dödsfall]] § 8 och § 9.
 *
 * **Pausen har ett tak: när ärendet stängs raderas det som är kvar.** Är
 * kontot bekräftat dött raderas det med App\Actions\Estate\
 * DeleteEstateAccount (och därmed App\Actions\Account\DeleteAccount), precis
 * som när sexmånaderstaket slår till. Ett ärende som saknar
 * `death_verified_at` får dock inte radera kontot medan ett annat öppet
 * ärende bär prövningen — då stängs bara det här ärendet. Är kontot bara
 * anmält — dödsfallet prövades aldrig — släpps pausen i stället:
 * `deceased_status` och tidsstämplarna nollställs, så att livscykeln kan
 * arbeta vidare.
 *
 * **En invändning stoppar stängningen**, eftersom den är det som skulle
 * verkställa raderingen. Invändningen prövas över alla kontots öppna ärenden:
 * ett syskonärende kan bära den. En rättslig spärr stoppar den på samma sätt,
 * genom DeleteEstateAccount.
 *
 * **Pausen släpps bara om inget annat öppet ärende finns.** Ett anmält konto
 * kan ha flera ärenden; att stänga ett av dem får inte öppna kontot medan ett
 * annat ärende fortfarande håller pausen. Finns ett syskon stängs bara det här
 * ärendet, och kontot lämnas `reported`.
 *
 * `closed` skrivs alltid i ärendet; en radering skriver dessutom `deleted`
 * genom den delade actionen.
 */
class CloseEstateCase
{
    /**
     * Händelsen i ärendet. `EstateCaseEvent::EVENT_TYPES` räknar redan upp
     * slaget; någon konstant finns ännu inte för det.
     */
    private const EVENT_TYPE = 'closed';

    public function __construct(
        private readonly DeleteEstateAccount $deleteAccount,
        private readonly RecordEstateCaseEvent $recordEvent,
    ) {}

    /**
     * @param  string  $actor  Handläggarens namn ur `--by`.
     * @param  bool  $deletionConfirmed  Har handläggaren bekräftat att kontot
     *                                   raderas? Utan det kastar en stängning
     *                                   som skulle radera kontot.
     *
     * @throws InvalidArgumentException när ärendet redan är stängt, en
     *                                  invändning är öppen, kontot inte har
     *                                  ett bekräftat dödsfall där radering
     *                                  krävs eller en rättslig spärr täcker
     *                                  kontot; ingenting har då skrivits.
     * @throws ModelNotFoundException när
     *                                ärendets konto inte finns; ingenting har då
     *                                skrivits.
     */
    public function handle(EstateCase $case, string $actor, bool $deletionConfirmed = false): EstateCase
    {
        return DB::transaction(function () use ($case, $actor, $deletionConfirmed): EstateCase {
            $lockedCase = EstateCase::query()->whereKey($case->getKey())->lockForUpdate()->firstOrFail();

            $account = $lockedCase->account_id === null
                ? null
                : Account::query()->whereKey($lockedCase->account_id)->lockForUpdate()->first();

            $deletesAccount = $this->willDeleteAccount($lockedCase);

            // Läget kan ha ändrats medan frågan väntade på svar.
            if ($deletesAccount && ! $deletionConfirmed) {
                throw new InvalidArgumentException('Stängningen raderar kontot, och det är inte bekräftat. Kör kommandot igen.');
            }

            if ($account !== null && $account->isDeceasedConfirmed()) {
                if (! $deletesAccount) {
                    $lockedCase->status = EstateCase::STATUS_CLOSED;
                    $lockedCase->closed_at = now();
                    $lockedCase->save();
                } else {
                    // Samma väg som `estate:delete` och jobbet. Den stänger
                    // ärendet med status `closed` och skriver `deleted` på
                    // det öppna ärende där dödsfallet prövades.
                    $this->deleteAccount->handle($lockedCase, $actor, EstateCase::STATUS_CLOSED);

                    // Är det här ett syskonärende utan prövningen stängs det
                    // också, så att det inte ligger kvar öppet mot ett konto
                    // som inte finns.
                    if ($lockedCase->refresh()->closed_at === null) {
                        $lockedCase->status = EstateCase::STATUS_CLOSED;
                        $lockedCase->closed_at = now();
                        $lockedCase->save();
                    }
                }
            } else {
                // Anmält men aldrig bekräftat: pausen släpps, ingenting
                // raderas — men bara om kontot inte har ett annat öppet
                // ärende som fortfarande håller pausen.
                $otherOpen = $account !== null && EstateCase::query()
                    ->where('account_id', $account->getKey())
                    ->whereKeyNot($lockedCase->getKey())
                    ->whereNull('closed_at')
                    ->exists();

                if ($account !== null && $account->deceased_status !== null && ! $otherOpen) {
                    $account->deceased_status = null;
                    $account->deceased_reported_at = null;
                    $account->deceased_confirmed_at = null;
                    $account->save();
                }

                $lockedCase->status = EstateCase::STATUS_CLOSED;
                $lockedCase->closed_at = now();
                $lockedCase->save();
            }

            $this->recordEvent->handle(
                case: $lockedCase->refresh(),
                type: self::EVENT_TYPE,
                actor: $actor,
            );

            return $lockedCase->refresh();
        });
    }

    /**
     * Raderar stängningen kontot? Det enda stället som avgör det: kommandot
     * frågar här innan det varnar, och `handle()` frågar igen under lås.
     *
     * @throws InvalidArgumentException när ärendet redan är stängt eller en
     *                                  invändning är öppen.
     */
    public function willDeleteAccount(EstateCase $case): bool
    {
        if ($case->closed_at !== null) {
            throw new InvalidArgumentException('Ärendet är redan stängt.');
        }

        $account = $case->account_id === null
            ? null
            : Account::query()->whereKey($case->account_id)->first();

        // Ett konto utan koppling har ingen syskonskara att fråga.
        if ($account === null) {
            EstateRequirements::requireNoObjection($case);

            return false;
        }

        // Invändningen gäller boet, inte bara det ärende kommandot pekar på.
        EstateRequirements::requireNoObjectionForAccount($account);

        if (! $account->isDeceasedConfirmed()) {
            return false;
        }

        // Ett ärende utan dödsfallprövningen får inte bli det som verkställer
        // raderingen när ett annat öppet ärende bär prövningen. Då stängs bara
        // det här ärendet (arkitektens fynd 4, ADR-0112 § 8–9).
        return $case->death_verified_at !== null || ! EstateCase::query()
            ->where('account_id', $account->getKey())
            ->whereKeyNot($case->getKey())
            ->whereNull('closed_at')
            ->whereNotNull('death_verified_at')
            ->exists();
    }
}
