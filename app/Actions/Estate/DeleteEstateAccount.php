<?php

namespace App\Actions\Estate;

use App\Actions\Account\DeleteAccount;
use App\Models\Account;
use App\Models\EstateCase;
use App\Models\LegalHold;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Raderar kontot åt dödsboet — den gemensamma vägen för `estate:delete`,
 * `estate:close` och det schemalagda jobbet, se [[ADR-0112 Konto efter
 * dödsfall]] § 8 och § 9.
 *
 * **Raderingen är App\Actions\Account\DeleteAccount.** Innehållet gallras med
 * containrarna, medlemmarna får `container.deleted` som vid varje annan
 * kontoradering, och `account.deleted` skrivs i `audit_log`. Skälet är
 * `account_inactive`, som är den systemdrivna vägen i DeleteAccount; ett
 * eget skäl för dödsboärendet kräver en ändring i den actionen (se PR:ns
 * frågor).
 *
 * **Samma skydd som jobbet.** En rättslig spärr eller en öppen invändning
 * stoppar raderingen, och kontot måste vara bekräftat dött — annars kunde
 * kommandot radera ett levande konto genom en felaktig koppling. Allt prövas
 * under radlås i samma transaktion som raderingen.
 *
 * Ärendet får `$finalStatus` (som standard `completed`) och `closed_at`, och
 * en `deleted`-händelse skrivs. Hela raderingen och händelsen ligger i EN
 * transaktion: ett fel lämnar varken ett halvt raderat konto eller en
 * händelse som beskriver en radering som inte hände.
 */
class DeleteEstateAccount
{
    /**
     * Händelsen i ärendet. `EstateCaseEvent::EVENT_TYPES` räknar redan upp
     * slaget; någon konstant finns ännu inte för det.
     */
    private const EVENT_TYPE = 'deleted';

    public function __construct(
        private readonly DeleteAccount $deleteAccount,
        private readonly RecordEstateCaseEvent $recordEvent,
    ) {}

    /**
     * @param  string  $actor  Handläggarens namn ur `--by`, eller `system`
     *                         när jobbet raderar.
     * @param  string  $finalStatus  Ärendets status efter raderingen.
     *
     * @throws InvalidArgumentException när ärendet saknar konto, dödsfallet
     *                                  inte är prövat, kontot inte är bekräftat,
     *                                  en invändning är öppen eller en
     *                                  rättslig spärr täcker kontot;
     *                                  ingenting har då skrivits.
     * @throws ModelNotFoundException när
     *                                ärendets konto inte finns; ingenting har då
     *                                skrivits.
     */
    public function handle(
        EstateCase $case,
        string $actor,
        string $finalStatus = EstateCase::STATUS_COMPLETED,
    ): Account {
        return DB::transaction(function () use ($case, $actor, $finalStatus): Account {
            $lockedCase = EstateCase::query()->whereKey($case->getKey())->lockForUpdate()->firstOrFail();

            EstateRequirements::requireAccount($lockedCase);
            EstateRequirements::requireDeathVerified($lockedCase);
            EstateRequirements::requireNoObjection($lockedCase);

            $account = Account::query()->whereKey($lockedCase->account_id)->lockForUpdate()->firstOrFail();

            if (! $account->isDeceasedConfirmed()) {
                throw new InvalidArgumentException('Kontot har inget bekräftat dödsfall; raderingen kräver estate:confirm-death.');
            }

            if (LegalHold::covers($account)) {
                throw new InvalidArgumentException('Kontot står under rättslig spärr; häv den först.');
            }

            $this->deleteAccount->handle($account, DeleteAccount::REASON_ACCOUNT_INACTIVE);

            $lockedCase->status = $finalStatus;
            $lockedCase->closed_at = now();
            $lockedCase->save();

            $this->recordEvent->handle(
                case: $lockedCase,
                type: self::EVENT_TYPE,
                actor: $actor,
                meta: ['account' => $account->ulid],
            );

            return $account;
        });
    }
}
