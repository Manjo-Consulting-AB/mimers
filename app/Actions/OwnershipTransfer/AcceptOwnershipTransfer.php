<?php

namespace App\Actions\OwnershipTransfer;

use App\Actions\Agent\SetContainerAgentRules;
use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Schedule\ReleaseUnreachableAssignees;
use App\Actions\Trash\PurgeContent;
use App\Actions\Usage\AdjustUsage;
use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Invitation;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\LegalHold;
use App\Models\OwnershipTransfer;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tag;
use App\Models\User;
use App\Support\Auth\TwoFactorRequirement;
use App\Support\Plan\Entitlements;
use App\Support\Usage\CountedRows;
use App\Support\Usage\MetadataLedger;
use App\Support\Usage\MetadataSize;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Accepterar ett ägarbyte — hela överlåtelsen i EN transaktion, se issue 39b
 * och [[Konton och åtkomst]] § ownership_transfer. Förlagan är
 * App\Actions\Invitation\AcceptInvitation, med samma engångsspärr och samma
 * "allt eller inget"-form.
 *
 * Det som sker, i ordningen i Beslut 4–13: utgånget ägarbyte avvisas innan
 * transaktionen öppnas, status flippas med en villkorad UPDATE först inne i
 * transaktionen, de items säljaren behåller lyfts ut till en egen container
 * (session 2, Beslut 10–13), kvotkontrollerna görs mot mottagarens NUVARANDE
 * plan, containern flyttas, förbrukningen flyttas mellan räknarna (den enda
 * vägen in i dem är App\Actions\Usage\AdjustUsage), åtkomsterna återkallas
 * och den kvarhållna åtkomsten skapas om sådan begärts, och mottagaren får
 * ett år Pro (ADR-0086 § 7). Sist i transaktionen skrivs `audit_log`-raden för
 * `container.transferred` (issue 40 § Beslut 9) — efter att containern
 * flyttats och innan transaktionen stängs, så loggen aldrig kan beskriva
 * ett ägarbyte som inte hände. Bonusspärren ("en gång per mottagande konto",
 * issue 49/M9) sitter i beviljaPro() sist i klassen: en villkorad UPDATE på
 * account.transfer_bonus_granted_at, inne i samma transaktion. Utebliven
 * bonus rullar aldrig tillbaka ägarbytet — bara Pro-tiden uteblir.
 *
 * Två steg till (issue 1048). Står avsändarkontot under rättslig spärr
 * (LegalHold::covers) nekas bytet helt, `transfer.legal_hold`, INNAN
 * transaktionen öppnas: ingenting får raderas fysiskt under en spärr och
 * innehåll som omfattas av den ska inte lämna kontot. Spärren på
 * MOTTAGARKONTOT hindrar inget — att ta emot raderar och flyttar inget ut.
 * Och containerns papperskorg töms fysiskt som en del av bytet
 * (tomPapperskorgen, genom PurgeContent) direkt efter utlyftet av de
 * behållna itemsen och FÖRE bytena räknas: det avsändaren slängt förblir
 * slängt, mottagaren får inget skräp och slängda bilagors `billed_account_id`
 * blir aldrig en fråga. Tömningen ligger i transaktionen, så ett fel — även
 * mottagarens kvot — rullar tillbaka den.
 *
 * Ett tredje steg (issue 414): alla versioner på containerns levande items
 * raderas i samma transaktion, efter tömningen och före bytena räknas
 * (ADR-0088 Riktning 6). Köparen ärver inte säljarens historik, och den
 * förra ägarens räknare frigörs.
 *
 * Anropas av App\Http\Controllers\Api\OwnershipTransferController efter att
 * den bevisat att raden är mottagarens (annars 404) och löst ut vilket
 * konto som tar emot. Mottagarkontot är upplåst (Beslut 3).
 */
class AcceptOwnershipTransfer
{
    public function __construct(
        private readonly ReleaseUnreachableAssignees $releaseUnreachableAssignees,
        private readonly CopyContainerStructure $copyContainerStructure,
    ) {}

    /**
     * @param  string|null  $via  Vem som verkställer bytet, när det inte är
     *                            en vanlig accept: `estate_case` för
     *                            dödsboärendet (ADR-0112 § 11). Läggs i
     *                            `audit_log.meta.via`; null lämnar nyckeln
     *                            borta, så andra bytens rader är oförändrade.
     *
     * @throws ApiException 422 `transfer.expired`, 403
     *                      `transfer.account_frozen`, 422
     *                      `transfer.legal_hold`, 422
     *                      `transfer.recipient_two_factor_required`, 422
     *                      `transfer.not_pending`, 403 `quota.*`.
     */
    public function handle(OwnershipTransfer $transfer, Account $toAccount, ?string $via = null): Container
    {
        // Beslut 5: ett utgånget ägarbyte avvisas innan transaktionen öppnas.
        // Kolumnen står kvar på `pending` — utgången härleds ur `created_at`,
        // se App\Models\OwnershipTransfer::isExpired().
        if ($transfer->isExpired()) {
            throw ApiException::make('transfer.expired', [], 422);
        }

        // Beslut 3: ett fruset mottagarkonto nekas. Att lägga en container i ett
        // konto som inte får skrivas i är att låsa in den; `account.status`
        // rörs aldrig av den här transaktionen — att lyfta frysningen är
        // nedgraderingens jobb (issue 28).
        if (in_array($toAccount->status, ['read_only', 'closed'], true)) {
            throw ApiException::make('transfer.account_frozen', [], 403);
        }

        $fromAccount = Account::query()->findOrFail($transfer->from_account_id);

        // Issue 1048: rättslig spärr på AVSÄNDARKONTOT nekar bytet helt, före
        // transaktionen. Överlåtelsen står kvar som pending.
        if (LegalHold::covers($fromAccount)) {
            throw ApiException::make('transfer.legal_hold', [], 422);
        }

        // ADR-0092: kräver containern tvåfaktor får den inte byta till ett
        // konto utan bekräftad tvåfaktor. Prövas igen här — mottagaren kan ha
        // stängt av den sedan begäran. Före transaktionen: pending står kvar.
        $containerForCheck = Container::query()->with('account')->findOrFail($transfer->container_id);
        $kravFranKontot = (bool) $containerForCheck->account->require_two_factor;

        if ($containerForCheck->requiresTwoFactor() && self::lacksTwoFactor($toAccount)) {
            throw ApiException::make('transfer.recipient_two_factor_required', [], 422);
        }

        return DB::transaction(function () use ($transfer, $toAccount, $fromAccount, $kravFranKontot, $via): Container {
            // Beslut 5: statusövergången är en villkorad UPDATE, först i
            // transaktionen. Databasen serialiserar UPDATE-satser mot samma
            // rad, så två samtidiga accept-anrop kan aldrig båda lyckas —
            // den andra ser 0 rader och kastar. Aldrig läs-följt-av-skriv.
            $accepted = OwnershipTransfer::query()
                ->whereKey($transfer->getKey())
                ->where('status', 'pending')
                ->update(['status' => 'accepted', 'accepted_at' => now()]);

            if ($accepted !== 1) {
                throw ApiException::make('transfer.not_pending', [], 422);
            }

            // Radlås: under REPEATABLE READ läser en vanlig SELECT transaktionens
            // snapshot, och den kan vara äldre än ett byte som hunnit
            // committas. Den låsande läsningen ger senast committade ägare.
            $container = Container::query()->lockForUpdate()->findOrFail($transfer->container_id);

            // Invarianten som skyddar mot ett inaktuellt ägarbyte: raden får
            // bara accepteras av det konto som ÄR containerns ägare. Har
            // containern flyttats sedan raden skapades — av ett dödsboärende,
            // en betrodd kontakt eller en annan accept — nekas den som
            // `transfer.not_pending`, och transaktionen rullar tillbaka
            // statusflippen ovan. Gäller alla byten, inte bara dödsboets.
            if ((int) $container->account_id !== (int) $fromAccount->id) {
                throw ApiException::make('transfer.not_pending', [], 422);
            }

            // Session 2 (Beslut 10–13): de items säljaren behåller lyfts ut
            // till en egen container INNAN bytena räknas (Beslut 13) — annars
            // flyttas säljarens försäkringsbrevs-bilagor till köparens kvot,
            // och köparen nekas för byte hon aldrig får (Beslut 4). Är
            // `excluded_item_ids` tom skapas ingen container alls.
            $behallnaContainer = $this->lyftUtBehallnaItems($transfer, $container, $fromAccount);

            // ADR-0123 § 8: den nya containern ägs av säljaren och har inga
            // åtkomstrader, så en ansvarig som nådde ett undantaget item
            // genom en grant tappar `write` redan här. Utan anropet stod hon
            // kvar till timsvepet, trots att § 8 kräver nollställning i
            // samma transaktion.
            if ($behallnaContainer !== null) {
                $this->releaseUnreachableAssignees->handle($behallnaContainer);
            }

            // Issue 1048: papperskorgen töms efter utlyftet och FÖRE bytena
            // räknas — PurgeContent::item() raderar ett slängt items levande
            // bilagor och räknar ned avsändarens förbrukning.
            $this->tomPapperskorgen($container);

            // Issue 414 · ADR-0088 Riktning 6: versionerna raderas i
            // ägarbytets transaktion, efter papperskorgens tömning och FÖRE
            // bytena räknas. Annars ärver köparen det säljaren har rättat
            // bort. Räknaren frigörs från den förra ägaren i samma svep, och
            // ett byte som faller rullar raderingen tillbaka med sig.
            $this->raderaVersioner($container);

            $bytesSomFlyttas = $this->bytesAttFlytta($container, $fromAccount);

            // ADR-0093 (ersätter ADR-0086 § 7): bonusen avgörs FÖRE kvotprövningen.
            // Den ges bara om ägarbytet erbjöd den, mottagarkontot inte bär en
            // betald plan just nu och spärren är tom. Ges den prövas containertaket
            // och utrymmet mot Pro — mottagaren får ju Pro — annars mot nuvarande
            // plan som förut. Kastar något rullas transaktionen tillbaka och
            // ägarbytet står kvar som pending.
            $bonusEligible = (bool) $transfer->grants_bonus
                && $toAccount->currentPlan()->code === 'free'
                // Radlåset serialiserar samtida accepter till samma mottagarkonto:
                // den andra väntar tills den första är klar och ser då spärren satt,
                // så ingen kan pröva mot Pro-kvot utan att bonusen ges.
                && Account::query()->whereKey($toAccount->getKey())->lockForUpdate()->value('transfer_bonus_granted_at') === null;
            $kvotPlan = $bonusEligible ? Plan::query()->where('code', 'pro')->firstOrFail() : null;

            $entitlements = new Entitlements;
            $entitlements->assertCanCreateContainer($toAccount, $kvotPlan);
            // ADR-0081 § 1: mottagaren ska rymma både bilagorna och raderna. Det är
            // ingen enskild fil, så felet bär `added_bytes`, inte `file_bytes`.
            $entitlements->assertMetadataWithinLimit($toAccount, $bytesSomFlyttas + $this->radbytesAttFlytta($container, $fromAccount), $kvotPlan);

            // Beslut 6: containern flyttas. Ingen annan kolumn rörs — namn,
            // `kind` och `created_at` följer med containern.
            $container->account_id = $toAccount->id;

            // ADR-0092: kom kravet bara från det gamla kontots flagga sätts det
            // på containern, så att den inte tappar skyddet. Nya ägaren kan slå av det.
            if ($kravFranKontot) {
                $container->require_two_factor = true;
            }

            $container->save();

            // M95 · issue 512: den nya ägaren ärver inte regler hen inte
            // skrivit. Fältet nollställs genom SetContainerAgentRules utan
            // författare; revisionerna står kvar hos containern.
            app(SetContainerAgentRules::class)->handle($container, null, null);

            // Beslut 7: containerantalet flyttas mellan räknarna.
            (new AdjustUsage)->handle($fromAccount->id, containersDelta: -1);
            (new AdjustUsage)->handle($toAccount->id, containersDelta: +1);

            // Beslut 7: bytena flyttas — dras från säljaren, läggs till
            // köparen, och varje berörd attachment-rad får säljarens konto
            // bytt mot köparens. Bilagor bokförda på ett TREDJE konto rörs
            // inte: bytena belastar det uppladdande kontot ([[Planer och
            // kvoter]] § usage_counter), och en gästs uppladdning i containern
            // fortsätter belasta gästens konto. Det ser ut som en glömska och
            // är ett beslut.
            if ($bytesSomFlyttas > 0) {
                $this->flyttaBokfordaByten($container, $fromAccount, $toAccount, $bytesSomFlyttas);
            }

            // ADR-0081 § 4: raderna i containern som säljaren betalar för får
            // köparen som betalare, med bytena. Containerraden följer med
            // containern. Ingen kvotprövning: bytena flyttar som bilagornas,
            // och rader på ett tredje konto rörs inte.
            $this->flyttaRader($container, $fromAccount, $toAccount);

            // Beslut 8: alla återstående giltiga åtkomster återkallas och
            // öppna inbjudningar sätts till `revoked`. Den nya ägaren
            // bestämmer själv vem som får komma in — en delning säljaren
            // gjort med sin systerdotter ska inte följa med båten.
            ContainerAccess::query()
                ->where('container_id', $container->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            Invitation::query()
                ->where('container_id', $container->id)
                ->where('status', 'pending')
                ->where('expires_at', '>', now())
                ->update(['status' => 'revoked']);

            // Beslut 8: den kvarhållna åtkomsten, om avsändaren begärt en.
            if ($transfer->retain_access_level !== null) {
                $this->skapaKvarhallAtkomst($transfer);
            }

            // ADR-0123 § 8: alla åtkomster återkallades ovan och en eventuell
            // kvarhållen åtkomst har precis skapats. Den som varken är kvar i
            // det nya ägarkontot eller behöll `write` genom den kvarhållna
            // raden kan inte längre vara ansvarig.
            $this->releaseUnreachableAssignees->handle($container);

            // Beslut 9: tolv månader Pro till mottagarkontot — en gång per
            // mottagande konto (issue 49/Beslut 3). Nekar spärren lämnas
            // `false` tillbaka och ägarbytet fortsätter oberört.
            $proBonusGranted = $bonusEligible && $this->beviljaPro($toAccount);

            if ($proBonusGranted) {
                OwnershipTransfer::query()->whereKey($transfer->getKey())->update(['bonus_granted_at' => now()]);
            }

            // Beslut 9 (issue 40): loggraden skrivs INNE i transaktionen,
            // efter att containern flyttats och innan den stängs — en rad
            // som skrevs utanför transaktionen kunde överleva ett rollback
            // och beskriva ett ägarbyte som aldrig hände. `user_id` är den
            // inloggade som accepterade; saknas en request-kontext (ett jobb)
            // är den null, en legitim systemhändelse.
            //
            // `actingUser` läses här via auth() i stället för att tas emot
            // explicit: att låta OwnershipTransferController skicka in den
            // kräver en ändring i en fil utanför issue 40:s omfång, och den
            // refaktoreringen är utbruten till en egen fråga. Tills den är
            // löst är auth()-läsningen det enda sättet att nå den inloggade
            // inifrån omfånget.
            /** @var User|null $actingUser */
            $actingUser = auth('sanctum')->user();

            $meta = [
                'from_account' => $fromAccount->ulid,
                'to_account' => $toAccount->ulid,
                'excluded_item_count' => count($transfer->excluded_item_ids ?? []),
                'retain_access_level' => $transfer->retain_access_level,
                'pro_bonus_granted' => $proBonusGranted,
            ];

            // Dödsboets byte och den betrodda kontaktens (issue 589) bär
            // `via`; ett vanligt ägarbyte lämnar nyckeln borta, så de
            // befintliga raderna är oförändrade.
            if ($via !== null) {
                $meta['via'] = $via;
            }

            (new RecordAuditEvent)->handle(
                action: AuditLog::ACTION_CONTAINER_TRANSFERRED,
                account: $fromAccount,
                user: $actingUser,
                container: $container,
                subjectType: 'ownership_transfer',
                subjectUlid: $transfer->ulid,
                meta: $meta,
            );

            return $container;
        });
    }

    /**
     * Saknar kontot en medlem med bekräftad tvåfaktor? Ett konto har en
     * användare, så det betyder "mottagaren har ingen tvåfaktor". Sessionsoberoende
     * (bara TOTP): offer och accept ger samma svar, även när mottagaren själv
     * accepterar i en passkey-session.
     */
    public static function lacksTwoFactor(Account $account): bool
    {
        return ! $account->users()->get()->contains(fn (User $user): bool => TwoFactorRequirement::satisfiedByTotp($user));
    }

    /**
     * Summan av bytena som flyttas till köparen: stored_file.byte_size för
     * icke mjukraderade bilagor på icke mjukraderade items i containern, där
     * bilagan är bokförd på säljaren. Bytena bor på stored_file (issue 16a);
     * dokumentets "attachment.byte_size" är bilagans byten, mätt som den
     * logiska storlek UsageCounter räknar med. Frågan formuleras en gång och
     * delas av flyttaBokfordaByten() nedan, så summan och raderna som
     * bokförs om aldrig kan glida isär.
     */
    private function bytesAttFlytta(Container $container, Account $fromAccount): int
    {
        return (int) DB::table('attachment')
            ->join('stored_file', 'stored_file.id', '=', 'attachment.stored_file_id')
            ->where(fn ($query) => $this->begransaTillContainern($query, $container))
            ->where('attachment.billed_account_id', $fromAccount->id)
            ->whereNull('attachment.deleted_at')
            ->sum('stored_file.byte_size');
    }

    /**
     * Vikten av textraderna som flyttar till köparen: containerraden och de
     * rader i containern som säljaren betalar för (samma urval som
     * CountedRows::moveContainerPayer()). Läses före flytten, så kvoten kan
     * prövas innan något ändras.
     */
    private function radbytesAttFlytta(Container $container, Account $fromAccount): int
    {
        $bytes = CountedRows::containerBytes($container->id);

        foreach (array_keys(MetadataSize::COLUMNS) as $table) {
            if ($table === 'container') {
                continue;
            }

            CountedRows::query($table)
                ->where('container.id', $container->id)
                ->where("{$table}.billed_account_id", $fromAccount->id)
                ->chunkById(500, function ($rows) use ($table, &$bytes): void {
                    foreach ($rows as $row) {
                        $bytes += MetadataSize::ofAttributes($table, (array) $row);
                    }
                }, "{$table}.id", 'id');
        }

        return $bytes;
    }

    /**
     * Raderar alla versioner på containerns items — [[ADR-0088
     * Versionshistorik för items]] Riktning 6 (issue 414).
     *
     * **Efter papperskorgens tömning.** Ett slängt item är redan borta med
     * sina versioner genom PurgeContent::item(); det som återstår här är de
     * levande itemsens historik. Att radera den är beslutet (Tony
     * 2026-11-18): annars ärver köparen det säljaren har rättat bort.
     *
     * **Före bytena räknas.** Kvoten prövas på det som faktiskt flyttar, och
     * versionerna flyttar inte — de försvinner. `CountedRows::moveContainerPayer`
     * ser dem alltså aldrig.
     *
     * `MetadataLedger::releaseWhere()` minskar varje versions betalare —
     * containerns ägare när raden skrevs — i samma transaktion som raderingen.
     * Faller bytet, till exempel på mottagarens kvot, rullas både raderna och
     * räknaren tillbaka.
     */
    private function raderaVersioner(Container $container): void
    {
        MetadataLedger::releaseWhere(
            'item_version',
            fn ($query) => $query->where('container.id', $container->id),
        );

        DB::table('item_version')
            ->whereIn(
                'item_id',
                DB::table('item')->where('container_id', $container->id)->select('id'),
            )
            ->delete();
    }

    /**
     * Fysiskt raderar allt mjukraderat i containern (issue 1048), genom samma
     * PurgeContent som nattjobbet PurgesExpiredTrash och i dess ordning.
     * Fel fångas inte: de rullar tillbaka hela ägarbytet.
     */
    private function tomPapperskorgen(Container $container): void
    {
        $purge = app(PurgeContent::class);

        $itemIds = Item::withTrashed()->where('container_id', $container->id)->select('id');

        // Samma ordning som nattjobbet PurgesExpiredTrash. Inget fel fångas:
        // ett fel rullar tillbaka hela ägarbytet.
        Attachment::onlyTrashed()
            ->where(fn (Builder $query) => $query
                ->where('container_id', $container->id)
                ->orWhereIn('item_id', $itemIds))
            ->get()
            ->each(fn (Attachment $attachment) => $purge->attachment($attachment));

        Item::onlyTrashed()->where('container_id', $container->id)->get()
            ->each(fn (Item $item) => $purge->item($item));

        Category::onlyTrashed()->where('container_id', $container->id)->get()
            ->each(fn (Category $category) => $purge->category($category));

        Tag::onlyTrashed()->where('container_id', $container->id)->get()
            ->each(fn (Tag $tag) => $purge->tag($tag));

        // Fältet tar sina värden och serier med sig, också de på ett behållet
        // item: de kopplades inte om (ADR-0125 § 2).
        ItemField::onlyTrashed()->where('container_id', $container->id)->get()
            ->each(fn (ItemField $field) => $purge->field($field));
    }

    /**
     * Bilagorna som HÖR till containern, över båda slagen (issue 158 ·
     * [[ADR-0047 Containerns bild]]): en itembilaga genom sitt item, en
     * containerbilaga — containerns bild — genom sin egen kolumn.
     *
     * Formuleringen bor här och inte på de två anropsställena: `bytesAttFlytta()`
     * och `flyttaBokfordaByten()` måste se EXAKT samma mängd, annars glider
     * summan och raderna som bokförs om isär och räknarna stämmer inte.
     *
     * Containerbilden FÖLJER containern vid ägarbytet, precis som en
     * främmande itembilaga (ADR-0047 § Beslut, "Livscykeln följer
     * containern"). Utan den andra grenen hade säljaren fortsatt betala för
     * köparens bild.
     *
     * @param  \Illuminate\Database\Query\Builder  $query
     */
    private function begransaTillContainern($query, Container $container): void
    {
        $query->whereIn('attachment.item_id', $this->containerItemsSubquery($container))
            ->orWhere('attachment.container_id', $container->id);
    }

    /**
     * Flyttar bytena mellan räknarna och bokför om bilagorna, i samma
     * transaktion. Räknarna uppdateras av AdjustUsage — den enda vägen in
     * (issue 26a § Beslut 3) — aldrig med läs-ändra-skriv i PHP.
     */
    private function flyttaBokfordaByten(
        Container $container,
        Account $fromAccount,
        Account $toAccount,
        int $bytes,
    ): void {
        (new AdjustUsage)->handle($fromAccount->id, bytesDelta: -$bytes);
        (new AdjustUsage)->handle($toAccount->id, bytesDelta: +$bytes);

        DB::table('attachment')
            ->where(fn ($query) => $this->begransaTillContainern($query, $container))
            ->where('billed_account_id', $fromAccount->id)
            ->whereNull('deleted_at')
            ->update([
                'billed_account_id' => $toAccount->id,
                'updated_at' => now(),
            ]);
    }

    /**
     * Textraderna i containern flyttar från säljaren till köparen
     * (App\Support\Usage\CountedRows). Containerraden själv är redan flyttad
     * (`account_id`), så dess byte flyttas här mellan räknarna.
     */
    private function flyttaRader(Container $container, Account $fromAccount, Account $toAccount): void
    {
        CountedRows::moveContainerPayer($container->id, $fromAccount->id, $toAccount->id);

        $containerBytes = CountedRows::containerBytes($container->id);

        if ($containerBytes > 0) {
            (new AdjustUsage)->handle($fromAccount->id, metadataDelta: -$containerBytes);
            (new AdjustUsage)->handle($toAccount->id, metadataDelta: +$containerBytes);
        }
    }

    /**
     * Levande items i containern, som delsubquery. SoftDeletes' globala scope
     * gäller genom Item::query(), så mjukraderade items försvinner av sig
     * själva — samma villkor som bytesAttFlytta() ställer på item-sidan.
     */
    private function containerItemsSubquery(Container $container): Builder
    {
        return Item::query()
            ->where('container_id', $container->id)
            ->select('id');
    }

    /**
     * Session 2, Beslut 10–13: de items säljaren behåller — inköpspris,
     * försäkringsbrev — lyfts ut till en egen container ägd av säljaren, i
     * samma transaktion. De kan inte ligga kvar i containern som byter ägare
     * och de får inte kastas.
     *
     * Kvotkontrollen för säljarens nya container hoppas över MED FLIT: en
     * säljare som hunnit nedgraderas mellan initiering och accept skulle
     * annars blockera en accept köparen inte kan påverka, och containern är redan
     * initierad av ett Pro-konto.
     *
     * Returnerar den nya containern, eller `null` när inget lyftes ut — så
     * att accepten kan nollställa ansvariga även där (ADR-0123 § 8).
     */
    private function lyftUtBehallnaItems(
        OwnershipTransfer $transfer,
        Container $container,
        Account $fromAccount,
    ): ?Container {
        $excludedUlids = $transfer->excluded_item_ids ?? [];

        if ($excludedUlids === []) {
            return null;
        }

        // ULID:erna validerades mot containern vid initieringen (39a § Beslut
        // 5), men slås upp här av accepten igen och bara bland LEVANDE items i
        // DEN HÄR containern. Ett item som hunnit mjukraderas kan inte lyftas
        // ut, och en ULID som av någon anledning inte längre hör till
        // containern får inte flytta ett annat kontos item.
        $behallna = Item::query()
            ->whereIn('ulid', $excludedUlids)
            ->where('container_id', $container->id)
            ->get();

        if ($behallna->isEmpty()) {
            return null;
        }

        // Beslut 10: ny container ägd av säljaren, samma `kind` som
        // ursprungscontainern. Ingen annan kolumn ärvs — det här är en ny
        // container, inte en klon.
        $behallnaContainer = new Container;
        $behallnaContainer->account_id = $fromAccount->id;
        $behallnaContainer->name = $container->name.' (behållna poster)';
        $behallnaContainer->kind = $container->kind;
        $behallnaContainer->save();

        $ids = $behallna->pluck('id');

        // Beslut 11, ersatt av [[ADR-0125 Det säljaren behåller vid
        // ägarbyte]]: den nya containern får en kopia av originalets levande
        // kategoriträd, taggar och containerfält, och de behållna itemen, deras
        // transaktioner och deras fältdata kopplas om till kopiorna. Kopieringen sker före bytena
        // räknas, och originalets rader rörs inte. Det som ligger i
        // papperskorgen kopieras inte: ett item i en sådan kategori får NULL,
        // och en koppling till en sådan tagg tas bort.
        $kopior = $this->copyContainerStructure->handle($container, $behallnaContainer, $fromAccount);

        Item::query()
            ->whereIn('id', $ids)
            ->update([
                'container_id' => $behallnaContainer->id,
                'category_id' => $this->omkopplad('category_id', $kopior['categories']),
                'updated_at' => now(),
            ]);

        // `item_transaction.container_id` är denormaliserad från itemet och
        // följer med (issue 2371). DB::table, så att också mjukraderade
        // transaktioner flyttar. Före bytena räknas: rapporterna och kvotens
        // betalarflytt väljer rader på den här kolumnen.
        DB::table('item_transaction')
            ->whereIn('item_id', $ids)
            ->update([
                'container_id' => $behallnaContainer->id,
                'updated_at' => now(),
            ]);

        $this->kopplaOmTaggar(
            DB::table('item_tag')->whereIn('item_id', $ids),
            $kopior['tags'],
            ['updated_at' => now()],
        );

        // Taggarna på itemens transaktioner på samma sätt (ADR-0125 § 2).
        // DB::table i underfrågan, så att också mjukraderade transaktioner tas
        // med.
        $this->kopplaOmTaggar(
            DB::table('item_transaction_tag')
                ->whereIn('item_transaction_id', DB::table('item_transaction')->select('id')->whereIn('item_id', $ids)),
            $kopior['tags'],
        );

        $this->kopplaOmFalt($ids, $behallnaContainer, $kopior['fields']);

        // Beslut 12: beroenden och `item_link`-rader som efter flytten skulle
        // spänna över två containers tas bort — nu när itemen har sin
        // slutgiltiga container.
        $this->taBortSpanandeBeroenden($container, $behallnaContainer);
        $this->taBortSpanandeLankar($container, $behallnaContainer);

        // Beslut 10: säljarens räknare ökar med ett här, och nettoförändringen
        // blir noll när Beslut 7 dragit av ursprungscontainern.
        (new AdjustUsage)->handle($fromAccount->id, containersDelta: +1);

        return $behallnaContainer;
    }

    /**
     * Fältdatan följer de behållna itemen (ADR-0125 § 2). Itemens egna fält
     * flyttas med dem, också de i papperskorgen. Värden och serier i ett
     * containerfält pekas om till kopian; de i ett fält utan kopia — itemets
     * egna, eller ett containerfält i papperskorgen — rörs inte. Tre UPDATE,
     * oavsett antalet fält och värden.
     *
     * @param  Collection<int, mixed>  $itemIds
     * @param  array<int, int>  $fieldMap  Gammalt fält-id → nytt.
     */
    private function kopplaOmFalt(Collection $itemIds, Container $behallnaContainer, array $fieldMap): void
    {
        DB::table('item_field')
            ->whereIn('item_id', $itemIds)
            ->update([
                'container_id' => $behallnaContainer->id,
                'updated_at' => now(),
            ]);

        if ($fieldMap === []) {
            return;
        }

        foreach (['item_field_value', 'item_field_point'] as $table) {
            DB::table($table)
                ->whereIn('item_id', $itemIds)
                ->whereIn('item_field_id', array_keys($fieldMap))
                ->update([
                    'item_field_id' => $this->omkopplad('item_field_id', $fieldMap),
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * Pekar om kopplingsraderna i `$rader` till kopiorna av sina taggar. En
     * koppling till en tagg som inte kopierades tas bort. En DELETE och en
     * UPDATE, oavsett antalet taggar.
     *
     * @param  \Illuminate\Database\Query\Builder  $rader
     * @param  array<int, int>  $tagMap  Gammalt tagg-id → nytt.
     * @param  array<string, mixed>  $extra  Övriga kolumner att sätta vid omkopplingen.
     */
    private function kopplaOmTaggar($rader, array $tagMap, array $extra = []): void
    {
        (clone $rader)->whereNotIn('tag_id', array_keys($tagMap))->delete();

        if ($tagMap !== []) {
            $rader->update(['tag_id' => $this->omkopplad('tag_id', $tagMap)] + $extra);
        }
    }

    /**
     * `CASE`-uttrycket som byter ett gammalt id mot kopians. Ett värde utan
     * kopia blir NULL. Id:na är heltal ur databasen, så de får skrivas in i
     * satsen.
     *
     * @param  array<int, int>  $map
     */
    private function omkopplad(string $column, array $map): ?Expression
    {
        if ($map === []) {
            return null;
        }

        $fall = '';

        foreach ($map as $gammalt => $nytt) {
            $fall .= " WHEN {$gammalt} THEN {$nytt}";
        }

        return DB::raw("CASE {$column}{$fall} ELSE NULL END");
    }

    /**
     * Beslut 12: `schedule_dependency` och `occurrence_dependency` (issue
     * 23a/23b) kan efter utlyftet peka från ett schema i den nya containern till
     * ett i den gamla, eller tvärtom. Sådana rader raderas i samma
     * transaktion. Ett beroende mellan två items som hamnat i SAMMA container
     * — båda undantagna eller båda kvar — står kvar orört.
     *
     * Containrarna jämförs som de STÅR efter utlyftet; därför anropas den här
     * metoden efter att itemen fått sin nya container.
     */
    private function taBortSpanandeBeroenden(
        Container $container,
        Container $behallnaContainer,
    ): void {
        $containerIds = [$container->id, $behallnaContainer->id];

        $spanandeScheman = DB::table('schedule_dependency')
            ->join('schedule AS schema', 'schema.id', '=', 'schedule_dependency.schedule_id')
            ->join('item AS item', 'item.id', '=', 'schema.item_id')
            ->join('schedule AS motpart', 'motpart.id', '=', 'schedule_dependency.depends_on_schedule_id')
            ->join('item AS motpartsItem', 'motpartsItem.id', '=', 'motpart.item_id')
            ->whereIn('item.container_id', $containerIds)
            ->whereIn('motpartsItem.container_id', $containerIds)
            ->whereColumn('item.container_id', '!=', 'motpartsItem.container_id')
            ->pluck('schedule_dependency.id');

        if ($spanandeScheman->isNotEmpty()) {
            DB::table('schedule_dependency')->whereIn('id', $spanandeScheman)->delete();
        }

        $spanandeForekomster = DB::table('occurrence_dependency')
            ->join('schedule_occurrence AS forekomst', 'forekomst.id', '=', 'occurrence_dependency.occurrence_id')
            ->join('schedule AS schema', 'schema.id', '=', 'forekomst.schedule_id')
            ->join('item AS item', 'item.id', '=', 'schema.item_id')
            ->join('schedule_occurrence AS motpart', 'motpart.id', '=', 'occurrence_dependency.depends_on_occurrence_id')
            ->join('schedule AS motpartsSchema', 'motpartsSchema.id', '=', 'motpart.schedule_id')
            ->join('item AS motpartsItem', 'motpartsItem.id', '=', 'motpartsSchema.item_id')
            ->whereIn('item.container_id', $containerIds)
            ->whereIn('motpartsItem.container_id', $containerIds)
            ->whereColumn('item.container_id', '!=', 'motpartsItem.container_id')
            ->pluck('occurrence_dependency.id');

        if ($spanandeForekomster->isNotEmpty()) {
            DB::table('occurrence_dependency')->whereIn('id', $spanandeForekomster)->delete();
        }
    }

    /**
     * Beslut 12, `item_link`-sidan (issue 14): en länk mellan ett undantaget
     * och ett kvarvarande item pekar efter utlyftet över två containers, och
     * en sådan rad läcker den ena partens namn och ULID till den andra containern
     * (ItemLinkController slår upp motpartens namn utan containerfilter).
     * Rader där ändarna hamnat i SAMMA container — båda undantagna eller båda
     * kvar — står kvar orört. Tabellen har ingen egen container (§ Beslut 3),
     * så containrarna jämförs via itemen, som här har sin slutgiltiga
     * container.
     */
    private function taBortSpanandeLankar(
        Container $container,
        Container $behallnaContainer,
    ): void {
        $containerIds = [$container->id, $behallnaContainer->id];

        $spanande = DB::table('item_link')
            ->join('item AS fran', 'fran.id', '=', 'item_link.from_item_id')
            ->join('item AS till', 'till.id', '=', 'item_link.to_item_id')
            ->whereIn('fran.container_id', $containerIds)
            ->whereIn('till.container_id', $containerIds)
            ->whereColumn('fran.container_id', '!=', 'till.container_id')
            ->pluck('item_link.id');

        if ($spanande->isNotEmpty()) {
            DB::table('item_link')->whereIn('id', $spanande)->delete();
        }
    }

    /**
     * Beslut 8: den kvarhållna åtkomsten. `kind = 'managed'` för att
     * mottagaren är ett konto, inte en person — varvet behåller `write`
     * efter överlämning, och det är organisationen som behåller den, inte
     * den anställde som råkade klicka.
     */
    private function skapaKvarhallAtkomst(OwnershipTransfer $transfer): void
    {
        $access = new ContainerAccess;
        $access->container_id = $transfer->container_id;
        $access->grantee_type = 'account';
        $access->grantee_id = $transfer->from_account_id;
        $access->level = $transfer->retain_access_level;
        $access->kind = 'managed';
        $access->expires_at = null;
        $access->granted_by_user_id = $transfer->initiated_by_user_id;
        $access->save();
    }

    /**
     * Beslut 9, [[ADR-0014 Prismodell]] och [[ADR-0086 Pro, Pro+ och
     * grundarpris]] § 7: mottagaren får ett år Pro, men aldrig en lägre plan.
     * Bonusen ges dock **en gång per mottagande konto** — annars kan en
     * Pro-användare ringa den mellan egna konton och förlänga sin Pro-tid
     * gratis, se [[ADR-0017 Missbruksvektorer]] § 4 och issue 49.
     *
     * Saknar kontot en subscription-rad skapas en aktiv Pro-rad från idag.
     * Har kontot redan en aktiv rad på en betald plan FÖRLÄNGS perioden med ett år från
     * `max(now(), current_period_end)` — se nedan — aldrig från ett värde som
     * redan passerat. Ligger raden i något annat läge (uppsagd, obetald eller
     * free) sätts den till Pro, aktiv, från idag. `account.status`
     * rörs aldrig — ett `read_only`-konto blir inte aktivt av att få en
     * container, och här nekas accepten redan i Beslut 3.
     *
     * Returnerar `true` om bonusen gavs, `false` om kontot redan konsumerat
     * den. Anroparen lägger det i `audit_log`-radens `meta`, så skillnaden
     * mellan ett ägarbyte som gav Pro och ett som inte gjorde det syns.
     */
    private function beviljaPro(Account $account): bool
    {
        // Beslut 3 (issue 49): spärren är en villkorad UPDATE, inte en
        // läsning följd av ett `if`. Databasen serialiserar UPDATE-satser
        // mot samma rad, så två samtidiga accepter av två olika ägarbyten
        // till samma mottagarkonto kan aldrig båda se NULL. Ett
        // `if ($account->transfer_bonus_granted_at === null)` följt av ett
        // `save()` skulle kunna det — och det är precis vektorn ADR-0017
        // beskriver, eftersom den som ringer bonusen mellan egna konton
        // styr båda ändarna. Inget separat `lockForUpdate()` behövs;
        // UPDATE:n tar sitt eget radlås.
        $granted = Account::query()
            ->whereKey($account->getKey())
            ->whereNull('transfer_bonus_granted_at')
            ->update(['transfer_bonus_granted_at' => now()]);

        if ($granted !== 1) {
            // Redan konsumerad. Ägarbytet rullas INTE tillbaka och svaret
            // ändras inte (Beslut 4) — bara Pro-tiden uteblir.
            return false;
        }

        $pro = Plan::query()->where('code', 'pro')->firstOrFail();

        $subscription = Subscription::query()
            ->where('account_id', $account->id)
            ->lockForUpdate()
            ->first();

        if ($subscription === null) {
            $subscription = new Subscription;
            $subscription->account_id = $account->id;
            $subscription->plan_id = $pro->id;
            $subscription->status = 'active';
            $subscription->current_period_end = now()->addYear();
            $subscription->grace_until = null;
            $subscription->source = 'transfer_bonus';
            $subscription->save();

            return true;
        }

        // ADR-0093: bonusen förlänger aldrig en befintlig plan; den här raden
        // bär ingen betald plan just nu, så den skrivs som Pro från idag.
        $subscription->plan_id = $pro->id;
        $subscription->status = 'active';
        $subscription->current_period_end = now()->addYear();
        $subscription->grace_until = null;
        $subscription->source = 'transfer_bonus';
        // En avslutad betald rad släpper Paddle-spåren: annars kunde en sen
        // händelse om det gamla abonnemanget känna igen raden som sin.
        $subscription->external_ref = null;
        $subscription->cancels_at = null;
        $subscription->paddle_updated_at = null;
        $subscription->price_currency = null;
        $subscription->save();

        return true;
    }
}
