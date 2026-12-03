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
 * **Mottagaren måste ha ett konto med bekräftad adress.** Adressen slås upp
 * mot `user`; en adress utan konto är ett fel, inte en väntande inbjudan.
 * Adressen måste dessutom vara verifierad: annars kunde den som registrerat
 * någon annans adress utan att kunna öppna brevlådan få boets container.
 * Resten av ägarbytet ställer samma krav för att koppla en adress till en
 * person ([[Konton och åtkomst]] § ownership_transfer). Mottagarkontot är
 * personens eget personkonto, samma uppslag som App\Actions\Export\
 * RequestAccountExport använder. Mottagarkontot får inte heller självt ha ett
 * bekräftat dödsfall: ett sådant konto kan inte logga in och kan därför
 * aldrig acceptera ett vanligt ägarbyte.
 *
 * **Kraven är trappade.** Dödsfallet **och** behörigheten att företräda
 * boet krävs, kontot måste vara bekräftat dött, ärendet får inte vara stängt,
 * och en öppen invändning i något av kontots ärenden stoppar bytet.
 * Containern måste tillhöra kontot och får inte vara en inbox — en inbox nås
 * bara av sin person och kan aldrig överlåtas ([[ADR-0054 Inboxen]] § 2).
 * Faller något — även kvoten — rullas hela yttre transaktionen tillbaka, så
 * ingen `pending`-rad blir kvar och ingen händelse skrivs.
 *
 * **Väntande ägarbyten på containern återkallas.** Ett ägarbyte som redan
 * ligger `pending` på samma container skulle annars kunna accepteras efter
 * bytet och flytta containern tillbaka till ett konto som inte längre äger
 * den. Det sätts till `revoked` i samma transaktion som det nya bytet.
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
     * @throws InvalidArgumentException när ärendet saknar konto, dödsfallet
     *                                  eller behörigheten inte är prövad,
     *                                  ärendet är stängt, kontot inte är
     *                                  bekräftat, en invändning är öppen,
     *                                  containern inte hör till kontot, är en
     *                                  inbox, mottagaren saknar konto eller
     *                                  inte har bekräftat sin adress, eller
     *                                  mottagarkontot har ett bekräftat
     *                                  dödsfall; ingenting har då skrivits.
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
            EstateRequirements::requireDeathVerified($lockedCase);
            EstateRequirements::requireAuthorityVerified($lockedCase);
            EstateRequirements::requireOpen($lockedCase);

            $fromAccount = Account::query()->whereKey($lockedCase->account_id)->lockForUpdate()->firstOrFail();

            if (! $fromAccount->isDeceasedConfirmed()) {
                throw new InvalidArgumentException('Kontot har inget bekräftat dödsfall; ägarbytet kräver estate:confirm-death.');
            }

            EstateRequirements::requireNoObjectionForAccount($fromAccount);

            $container = Container::query()
                ->where('ulid', $containerUlid)
                ->where('account_id', $fromAccount->id)
                ->firstOrFail();

            // Inboxen är personlig och kan aldrig delas eller överlåtas
            // ([[ADR-0054 Inboxen]] § 2). Den kan dessutom bära någon annans
            // halvfärdiga anteckningar, som inte hör till boet.
            if ($container->isInbox()) {
                throw new InvalidArgumentException('Inboxen kan inte överlåtas; välj en annan container.');
            }

            $recipient = User::query()
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($toEmail)])
                ->first();

            if ($recipient === null) {
                throw new InvalidArgumentException("Inget Mimers-konto har adressen {$toEmail}.");
            }

            // En obekräftad adress får inte bära ett ägarbyte. Annars kunde
            // den som registrerat någon annans adress utan att kunna öppna
            // brevlådan få boets container, och bytet kan inte ångras.
            if (! $recipient->hasVerifiedEmail()) {
                throw new InvalidArgumentException("Mottagaren {$toEmail} har inte bekräftat sin e-postadress.");
            }

            $toAccount = RequestAccountExport::personalAccountFor($recipient);

            if ($toAccount === null) {
                throw new InvalidArgumentException("{$toEmail} har inget personkonto att ta emot containern.");
            }

            if ((int) $toAccount->id === (int) $fromAccount->id) {
                throw new InvalidArgumentException('Containern kan inte överlåtas till sitt eget konto.');
            }

            // Ett konto med bekräftat dödsfall kan inte logga in och kan
            // därför aldrig acceptera ett vanligt ägarbyte. Att flytta
            // containern dit vore utan återvändo — bytet kan inte ångras och
            // containern skulle sedan raderas med det kontots tak.
            if ($toAccount->isDeceasedConfirmed()) {
                throw new InvalidArgumentException("Mottagaren {$toEmail} har ett bekräftat dödsfall och kan inte ta emot containern.");
            }

            // Ett väntande ägarbyte på containern återkallas i samma
            // transaktion. Annars hade det kunnat accepteras efter det här
            // bytet och flytta containern tillbaka — AcceptOwnershipTransfer
            // nekar dessutom en rad vars container redan bytt ägare.
            OwnershipTransfer::query()
                ->where('container_id', $container->id)
                ->where('status', 'pending')
                ->update(['status' => 'revoked']);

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
