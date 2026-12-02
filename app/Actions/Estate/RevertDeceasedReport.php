<?php

namespace App\Actions\Estate;

use App\Models\Account;
use App\Models\EstateCase;
use App\Models\EstateCaseEvent;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Avbryter en anmälan om dödsfall — länken i mejlet, se [[ADR-0112 Konto
 * efter dödsfall]] § 9.
 *
 * `deceased_status` och `deceased_reported_at` nollställs, och ärendet får en
 * händelse `reverted`. Ingenting annat rörs: kontot fungerade som vanligt
 * redan före anmälan, och det fortsätter att göra det. En länk som redan
 * använts, eller som pekar på ett ärende vars konto inte väntar på ett
 * avbrytande, avvisas — webbkontrollern svarar 404.
 *
 * `by` är `self-service` och inte ett handläggarnamn: det är användaren
 * själv som avbröt, utan `--by`, och händelsen ska visa det.
 */
class RevertDeceasedReport
{
    /**
     * Avsändaren på händelsen när användaren själv avbryter.
     */
    public const ACTOR = 'self-service';

    public function __construct(
        private readonly RecordEstateCaseEvent $recordEvent,
    ) {}

    /**
     * @throws InvalidArgumentException när ärendet inte är kopplat till ett
     *                                  konto som väntar på ett avbrytande,
     *                                  eller när ärendet redan har avbrutits;
     *                                  ingenting har då skrivits.
     */
    public function handle(EstateCase $case): Account
    {
        return DB::transaction(function () use ($case): Account {
            // Ärendet läses under radlås före kontot, samma ordning som i
            // LinkEstateCaseToAccount. Det serialiserar två samtidiga POST
            // (dubbelklick, två flikar): den andra ser `reverted`-händelsen
            // och avvisas i stället för att skriva en andra gång.
            $lockedCase = EstateCase::query()->whereKey($case->getKey())->lockForUpdate()->firstOrFail();

            // Ett ärende som redan avbrutits är förbrukat. Länken i mejlet bär
            // bara ärendets ULID, och en använd länk får aldrig börja gälla
            // igen — varken efter en omlänkning eller när ett nytt ärende
            // kopplats till samma konto (Klart när 4).
            if ($lockedCase->events()->where('type', EstateCaseEvent::TYPE_REVERTED)->exists()) {
                throw new InvalidArgumentException('Anmälan har redan avbrutits.');
            }

            $account = $lockedCase->account_id === null
                ? null
                : Account::query()->whereKey($lockedCase->account_id)->lockForUpdate()->first();

            if ($account === null || $account->deceased_status !== Account::DECEASED_STATUS_REPORTED) {
                throw new InvalidArgumentException('Anmälan väntar inte på ett avbrytande.');
            }

            $account->deceased_status = null;
            $account->deceased_reported_at = null;
            $account->save();

            $this->recordEvent->handle(
                case: $lockedCase,
                type: EstateCaseEvent::TYPE_REVERTED,
                actor: self::ACTOR,
            );

            return $account;
        });
    }
}
