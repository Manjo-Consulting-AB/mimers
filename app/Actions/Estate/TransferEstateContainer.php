<?php

namespace App\Actions\Estate;

use App\Actions\Export\RequestAccountExport;
use App\Actions\OwnershipTransfer\AcceptOwnershipTransfer;
use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\Container;
use App\Models\EstateCase;
use App\Models\OwnershipTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Överlåter en container till ett namngivet Mimers-konto — `estate:transfer`,
 * se [[ADR-0112 Konto efter dödsfall]] § 8 och [[Konton och åtkomst]]
 * § ownership_transfer.
 *
 * **Samma regler som App\Actions\OwnershipTransfer\AcceptOwnershipTransfer.**
 * Raden skapas utan bonus (`grants_bonus = false`) och accepteras genom
 * samma action, så kvoten prövas mot mottagarens nuvarande plan, den
 * rättsliga spärren på avsändarkontot gäller, papperskorgen och historiken
 * hanteras som vid andra ägarbyten, och `container.transferred` skrivs i
 * `audit_log`. Skillnaden är `meta.via = 'estate_case'`, som skiljer
 * dödsboets byte från en betrodd kontakts och från ett vanligt ägarbyte.
 *
 * **Mottagaren måste ha ett konto.** Adressen slås upp mot `user`; en adress
 * utan konto är ett fel, inte en väntande inbjudan. Mottagarkontot är
 * personens eget personkonto, samma uppslag som App\Actions\Export\
 * RequestAccountExport använder.
 *
 * **Kraven är trappade.** Behörigheten att företräda boet krävs, en öppen
 * invändning stoppar bytet, och containern måste tillhöra kontot. Faller
 * något — även kvoten — rullas hela yttre transaktionen tillbaka, så ingen
 * `pending`-rad blir kvar och ingen händelse skrivs.
 */
class TransferEstateContainer
{
    /**
     * Händelsen i ärendet. `EstateCaseEvent::EVENT_TYPES` räknar redan upp
     * slaget; någon konstant finns ännu inte för det.
     */
    private const EVENT_TYPE = 'transferred';

    /**
     * Värdet i `audit_log.meta.via` — [[ADR-0112 Konto efter dödsfall]] § 11.
     */
    public const VIA = 'estate_case';

    public function __construct(
        private readonly AcceptOwnershipTransfer $acceptTransfer,
        private readonly RecordEstateCaseEvent $recordEvent,
    ) {}

    /**
     * @param  string  $containerUlid  Containerns ULID.
     * @param  string  $toEmail  Mottagarens adress; måste ha ett konto.
     * @param  string  $actor  Handläggarens namn ur `--by`.
     *
     * @throws InvalidArgumentException när ärendet saknar konto, behörigheten
     *                                  inte är prövad, en invändning är öppen,
     *                                  containern inte hör till kontot eller
     *                                  mottagaren saknar konto; ingenting har
     *                                  då skrivits.
     * @throws ApiException när ägarbytet nekas av samma regler som en vanlig
     *                      accept — kvot, fryst konto eller tvåfaktorskrav.
     * @throws ModelNotFoundException när
     *                                ärendets konto eller containern inte finns;
     *                                ingenting har då skrivits.
     */
    public function handle(
        EstateCase $case,
        string $containerUlid,
        string $toEmail,
        string $actor,
    ): Container {
        $toEmail = trim($toEmail);

        if ($toEmail === '') {
            throw new InvalidArgumentException('Ange --to: mottagarens e-postadress.');
        }

        return DB::transaction(function () use ($case, $containerUlid, $toEmail, $actor): Container {
            $lockedCase = EstateCase::query()->whereKey($case->getKey())->lockForUpdate()->firstOrFail();

            EstateRequirements::requireAccount($lockedCase);
            EstateRequirements::requireAuthorityVerified($lockedCase);
            EstateRequirements::requireNoObjection($lockedCase);

            $fromAccount = Account::query()->whereKey($lockedCase->account_id)->lockForUpdate()->firstOrFail();

            $container = Container::query()
                ->where('ulid', $containerUlid)
                ->where('account_id', $fromAccount->id)
                ->firstOrFail();

            $recipient = User::query()
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($toEmail)])
                ->first();

            if ($recipient === null) {
                throw new InvalidArgumentException("Inget Mimers-konto har adressen {$toEmail}.");
            }

            $toAccount = RequestAccountExport::personalAccountFor($recipient);

            if ($toAccount === null) {
                throw new InvalidArgumentException("{$toEmail} har inget personkonto att ta emot containern.");
            }

            if ((int) $toAccount->id === (int) $fromAccount->id) {
                throw new InvalidArgumentException('Containern kan inte överlåtas till sitt eget konto.');
            }

            $transfer = new OwnershipTransfer;
            $transfer->container_id = $container->id;
            $transfer->from_account_id = $fromAccount->id;
            $transfer->to_account_id = $toAccount->id;
            $transfer->to_email = null;
            $transfer->excluded_item_ids = [];
            $transfer->retain_access_level = null;
            $transfer->status = 'pending';
            $transfer->grants_bonus = false;
            $transfer->initiated_by_user_id = null;
            $transfer->save();

            // Samma action som den vanliga accepten. `via` skiljer dödsboets
            // byte i audit_log utan att lägga till något för andra byten.
            $moved = $this->acceptTransfer->handle($transfer, $toAccount, self::VIA);

            $this->recordEvent->handle(
                case: $lockedCase,
                type: self::EVENT_TYPE,
                actor: $actor,
                meta: [
                    'container' => $moved->ulid,
                    'to_account' => $toAccount->ulid,
                    'transfer' => $transfer->ulid,
                ],
            );

            return $moved;
        });
    }
}
