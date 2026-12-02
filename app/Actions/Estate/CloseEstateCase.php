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
 * som när sexmånaderstaket slår till. Är kontot bara anmält — dödsfallet
 * prövades aldrig — släpps pausen i stället: `deceased_status` och
 * tidsstämplarna nollställs, så att livscykeln kan arbeta vidare.
 *
 * **En invändning stoppar stängningen**, eftersom den är det som skulle
 * verkställa raderingen. En rättslig spärr stoppar den på samma sätt, genom
 * DeleteEstateAccount.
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
    public function handle(EstateCase $case, string $actor): EstateCase
    {
        return DB::transaction(function () use ($case, $actor): EstateCase {
            $lockedCase = EstateCase::query()->whereKey($case->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedCase->closed_at !== null) {
                throw new InvalidArgumentException('Ärendet är redan stängt.');
            }

            EstateRequirements::requireNoObjection($lockedCase);

            $account = $lockedCase->account_id === null
                ? null
                : Account::query()->whereKey($lockedCase->account_id)->lockForUpdate()->first();

            if ($account !== null && $account->isDeceasedConfirmed()) {
                // Samma väg som `estate:delete` och jobbet. Den stänger
                // ärendet med status `closed` och skriver `deleted`.
                $this->deleteAccount->handle($lockedCase, $actor, EstateCase::STATUS_CLOSED);
            } else {
                // Anmält men aldrig bekräftat: pausen släpps, ingenting
                // raderas.
                if ($account !== null && $account->deceased_status !== null) {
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
}
