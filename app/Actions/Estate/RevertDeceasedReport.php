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
     *                                  konto som väntar på ett avbrytande;
     *                                  ingenting har då skrivits.
     */
    public function handle(EstateCase $case): Account
    {
        return DB::transaction(function () use ($case): Account {
            $account = $case->account_id === null
                ? null
                : Account::query()->whereKey($case->account_id)->lockForUpdate()->first();

            if ($account === null || $account->deceased_status !== Account::DECEASED_STATUS_REPORTED) {
                throw new InvalidArgumentException('Anmälan väntar inte på ett avbrytande.');
            }

            $account->deceased_status = null;
            $account->deceased_reported_at = null;
            $account->save();

            $this->recordEvent->handle(
                case: $case,
                type: EstateCaseEvent::TYPE_REVERTED,
                actor: self::ACTOR,
            );

            return $account;
        });
    }
}
