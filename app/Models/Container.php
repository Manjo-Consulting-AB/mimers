<?php

namespace App\Models;

use App\Exceptions\Api\ApiException;
use App\Models\Concerns\HasUlid;
use App\Models\Concerns\RecordsAgentDeletion;
use App\Support\Auth\TwoFactorRequirement;
use Database\Factories\ContainerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Det ägda objektet — båten, husvagnen, huset — se [[Konton och åtkomst]] §
 * container och [[ADR-0002 Konto äger container]]. Ägs av exakt ett konto,
 * aldrig en användare.
 *
 * `kind` är ett FRITT textfält som användaren själv namnger — se
 * [[ADR-0036 Containerns art]]. Det styr bara presentationen: systemet beter
 * sig aldrig olika beroende på värdet, och kategorimallarna väljs av
 * användaren i stället för att härledas ur det. Ingen `match`/`if` på `kind`
 * hör hemma i den här klassen eller i kod som använder den. Regeln skärptes
 * när fältet blev fritt: en sluten lista som styr logik är illa, ett fritt
 * fält som gör det är värre.
 *
 * Fältet är FRIVILLIGT, och kolumnen är nullbar: ingen art angiven lagras som
 * `null` och aldrig som en tom sträng, som är just den sentinel
 * [[ADR-0004 Fria taggar och kategorier]] vill undvika. Ett värde som bara är
 * blanksteg blir `null` vid inmatningen (App\Http\Requests\Container) och
 * lagras i övrigt ordagrant — ingen skiftlägesnormalisering, ingen hopslagning
 * av stavningsvarianter ([[ADR-0016 Kostnadsregistrering]] § Motivering).
 *
 * `description` är containerns ENDA fritextfält utöver `name`, se
 * [[ADR-0039 Containerns översikt]] § Beslut. Det är nullbart och frivilligt,
 * och det visas ORDAGRANT: ingen kod plockar isär det i delar, och den
 * formaterade underrubrik mockupen ville ha — modell och årtal — utgår
 * eftersom den bara går att generera ur fält som inte finns och inte ska
 * finnas ([[ADR-0033 Produktens omfång]]). Ingen `explode`, ingen parsning,
 * ingen presentation byggd ur innehållet.
 *
 * `account_id` och `template_source_id` är medvetet UTESLUTNA ur
 * `#[Fillable]`: `account_id` kan bara sättas vid skapande (issue 8 §
 * Beslut 9, ägarbyte är issue 39) och `template_source_id` är förberedd för
 * mallar men aldrig påslagen (issue 8 § Att se upp med) — ingendera får
 * sättas via massildelning, vare sig från en request eller ett API-anrop.
 * `App\Http\Controllers\Api\ContainerController::store()` sätter
 * `account_id` explicit efter att `ContainerPolicy::create()` godkänt det.
 *
 * `currency` är containerns EGEN valuta, och den är NULLBAR: en container
 * utan egen valuta följer kontots. Se effectiveCurrency() nedan —
 * arvsregeln formuleras där och ingen annanstans.
 *
 * `icon` och `icon_color` (issue 314 · [[ADR-0064 Containerns ikon]] § 1
 * och 2) är containerns egna presentationsval, i samma form och med samma
 * palett som itemets ([[ADR-0060 Itemets ikon]] § 4 och 5). Båda är
 * nullbara och frivilliga: ingen ikon vald lagras som `null` och ritas som
 * rollen `container`. Namnet kontrolleras bara till formatet — listan över
 * Lucide-ikoner bor i klientens bygge.
 */
#[Fillable(['name', 'kind', 'description', 'currency', 'icon', 'icon_color'])]
#[RouteKey('ulid')]
class Container extends Model
{
    /** @use HasFactory<ContainerFactory> */
    use HasFactory, HasUlid, RecordsAgentDeletion, SoftDeletes;

    /**
     * Tabellen heter `container`, inte Eloquents standardplural `containers`.
     */
    protected $table = 'container';

    /**
     * Fokuspunkten på containerns bild — `cover_focus_x`/`cover_focus_y`, se
     * issue 682 och [[ADR-0047 Containerns bild]].
     *
     * Båda är procent (0–100) och läses som HELTAL. Kolumnerna är TINYINT
     * UNSIGNED och en `integer`-cast gör värdet till en int i stället för
     * strängen `"30"` som drivrutinen annars kan ge — resursen skickar dem
     * vidare orörda (App\Http\Resources\ContainerResource::cover()), och en
     * sträng där hade varit en tyst typglidning mot klienten.
     *
     * `cover_zoom` (issue 433 · [[ADR-0090 Dashboardens hjälte]] § 5) är hur
     * mycket som skärs bort runt punkten, i procent 100–300 där `NULL` är
     * 100. Den nollställs tillsammans med punkten när bilden byts eller tas
     * bort, av samma skäl: ett utsnitt valt på en bild säger ingenting om
     * nästa.
     *
     * Alla tre står UTANFÖR #[Fillable] och sätts bara av
     * App\Actions\Container\SetContainerCoverFocus — samma regel som
     * `cover_attachment_id`.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cover_focus_x' => 'integer',
            'cover_focus_y' => 'integer',
            'cover_zoom' => 'integer',
            'versioning_max_versions' => 'integer',
            'require_two_factor' => 'boolean',
            // Issue 882 · ADR-0138 § 7: när vilan annonserades; NULL = inte
            // annonserad. Sätts bara av NotifyDormantContainers.
            'dormant_notified_at' => 'datetime',
        ];
    }

    /**
     * Kräver containern tvåfaktor av den som når den? Containerns egen flagga
     * ELLER ägarkontots — se [[ADR-0092 Tvåfaktor som krav för delade
     * containrar]]. Den enda formuleringen i PHP; scopeAccessibleBy() och
     * ResolveItemScope uttrycker samma villkor i SQL och ska läsas ihop med
     * den här.
     */
    public function requiresTwoFactor(): bool
    {
        return (bool) $this->require_two_factor || (bool) $this->account->require_two_factor;
    }

    /**
     * Ägarkontot. Exakt ett, se [[ADR-0002 Konto äger container]].
     *
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * Inboxens ägare, när containern är en inbox — se [[ADR-0054 Inboxen]]
     * § 1 och issue 243. Relationen är den ena halvan av `inbox_user_id`;
     * den andra är `isInbox()` nedan.
     *
     * `inbox_user_id` är det ENDA som gör containern till en inbox, och det
     * är en person och inte ett konto: en inkorg är där man fångar tankar
     * innan de är färdiga, och den som delar sitt konto med en sambo ska inte
     * dela sina halvfärdiga anteckningar (ADR-0054 § Motivering). Därför
     * når `inboxUser()`s person den även när hon inte är medlem i
     * ägarkontot, och ingen annan medlem når den (ADR-0054 § 2).
     *
     * @return BelongsTo<User, $this>
     */
    public function inboxUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inbox_user_id');
    }

    /**
     * Är containern en inbox? Frågan ställs av åtkomstlagret
     * (App\Actions\Access\ResolveItemScope, App\Policies\ContainerPolicy) och
     * av listningarna, som alla behandlar en inbox som något annat än en
     * vanlig container. Se [[ADR-0054 Inboxen]] § 1.
     */
    public function isInbox(): bool
    {
        return $this->inbox_user_id !== null;
    }

    /**
     * Containerns bild — en pekare till en av containerns EGNA bilagor, se
     * [[ADR-0047 Containerns bild]] och issue 158. Nullbar och frivillig,
     * som itemets omslag ([[ADR-0041 Itemets vy]] § Beslut).
     *
     * Pekaren är en PREFERENS och inte data: den som inte väljer någon bild
     * får ingen. Ingen upplösning med fallback som för itemet — en container
     * har ingen samling bilder att falla tillbaka på, den har högst en
     * (ADR-0047 § Beslut, tredje stycket).
     *
     * Relationen läses av App\Actions\Container\SetContainerCover och
     * RemoveContainerCover, som är de enda som sätter den; att bilagan
     * verkligen är containerns egen upprätthålls där, eftersom ett
     * CHECK-villkor inte kan uttrycka "egen".
     *
     * @return BelongsTo<Attachment, $this>
     */
    public function coverAttachment(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'cover_attachment_id');
    }

    /**
     * Valutan en ny kostnadsrad i den här containern föreslås — containerns
     * egen om den har en, annars kontots. Se [[ADR-0037 Valutans arv]] och
     * issue 85.
     *
     * **Det här är arvsregeln, och den formuleras bara här.** Containern är
     * nivån som ärver; kontot är botten, och itemet är inte en nivå alls —
     * det är bara stället där formuläret öppnas ([[ADR-0037 Valutans arv]]).
     * En andra `?? $container->account->currency` i en kontroller, en resurs
     * eller en Vue-sida vore en andra sanning om samma sak, och de två
     * kunde glida isär utan att något test faller.
     *
     * Värdet är ett FÖRSLAG, aldrig ett tvång: raden bär sin egen valuta,
     * obligatorisk, och användaren får välja en annan ([[ADR-0016
     * Kostnadsregistrering]] § Vad som ingår). Metoden läser kontot genom
     * relationen — är den inte laddad gör Eloquent en fråga, vilket är
     * billigare än att varje anropare själv ska komma ihåg `with('account')`.
     *
     * Ändras containerns eller kontots valuta ändras svaret härifrån, men
     * aldrig en redan skriven `item_transaction`-rad: det som står i en rad är vad
     * som betalades ([[ADR-0037 Valutans arv]] § Beslut).
     */
    public function effectiveCurrency(): string
    {
        return $this->currency ?? $this->account->currency;
    }

    /**
     * Containerns urval av valutor för kostnader — issue 1254 ·
     * [[ADR-0078 Valutor ur ISO 4217]] § 4.
     *
     * Relationen bär de valutor ägaren har MARKERAT, och ingenting mer.
     * Ett tomt urval betyder ALLA valutor, och standardvalutan är alltid
     * tillåten utan att stå här — se permitsCurrency() och
     * permittedCurrencyCodes() nedan. Läs inte den här relationen som
     * svaret på "vilka valutor får användas"; det svaret bor i de två
     * metoderna.
     *
     * @return HasMany<ContainerAllowedCurrency, $this>
     */
    public function allowedCurrencies(): HasMany
    {
        return $this->hasMany(ContainerAllowedCurrency::class);
    }

    /**
     * Det MARKERADE urvalet, sorterat — eller en TOM lista när alla valutor
     * är tillåtna.
     *
     * Det här är inställningen som ägaren ser och redigerar, och den enda
     * formen som skrivs till tabellen. Standardvalutan läggs INTE till här;
     * den är alltid tillåten ändå, och att blanda in den hade gjort ett tomt
     * urval till en lista med ett element. Formuläret lägger till den när
     * det ritar valen — se permittedCurrencyCodes() för den mängden.
     *
     * @return list<string>
     */
    public function allowedCurrencyCodes(): array
    {
        return $this->allowedCurrencies->pluck('currency')->sort()->values()->all();
    }

    /**
     * Får en kostnadsrad i den här containern använda $code? — issue 1254 ·
     * [[ADR-0078 Valutor ur ISO 4217]] § 4.
     *
     * Sant i tre fall, och regeln formuleras bara här:
     *
     * 1. urvalet är TOMT — ingen markering betyder alla, inte "inga";
     * 2. koden står i urvalet;
     * 3. koden är containerns standardvaluta (`effectiveCurrency()`, alltså
     *    containerns egen eller kontots enligt [[ADR-0037 Valutans arv]]).
     *    Standardvalutan ingår alltid, utan att stå i urvalet.
     *
     * Koden normaliseras till versaler, samma regel som valideringen i
     * App\Rules\IsoCurrency: anroparen ska inte behöva känna till
     * skiftläget.
     */
    public function permitsCurrency(string $code): bool
    {
        $code = mb_strtoupper($code);

        if ($code === $this->effectiveCurrency()) {
            return true;
        }

        $allowed = $this->allowedCurrencies->pluck('currency')->all();

        return $allowed === [] || in_array($code, $allowed, true);
    }

    /**
     * De valutor en kostnadsrad i containern kan välja mellan, sorterade —
     * eller en TOM lista när alla är tillåtna.
     *
     * Urvalet PLUS standardvalutan: det är den mängd formuläret ritar och
     * den lista ett avvisat val hänvisar till. Att lägga standardvalutan
     * här i stället för att spara den i tabellen är poängen med
     * [[ADR-0078 Valutor ur ISO 4217]] § 4 — ett byte av containerns
     * standardvaluta ändrar inget i urvalet, eftersom standardvalutan
     * alltid ingår.
     *
     * @return list<string>
     */
    public function permittedCurrencyCodes(): array
    {
        $codes = $this->allowedCurrencyCodes();

        if ($codes === []) {
            return [];
        }

        $codes[] = $this->effectiveCurrency();
        $codes = array_values(array_unique($codes));
        sort($codes);

        return $codes;
    }

    /**
     * Kastar `currency.not_allowed` när containern inte tillåter $code —
     * issue 1254 · [[ADR-0078 Valutor ur ISO 4217]] § 4.
     *
     * Kontrollen bor här därför att BÅDA skrivvägarna (skapa och ändra en
     * kostnadsrad) behöver exakt samma svar, och en avskrift i varje action
     * hade varit två sanningar om vilka valutor som är tillåtna. `data`
     * bär valutan och den lista klienten kan välja ur, så webbsidan kan
     * formulera meningen och API-klienten kan rita rätt fält
     * (AGENTS.md § Felformat i API:et).
     */
    public function ensurePermitsCurrency(string $code): void
    {
        if ($this->permitsCurrency($code)) {
            return;
        }

        throw ApiException::make('currency.not_allowed', [
            'currency' => mb_strtoupper($code),
            'allowed' => implode(', ', $this->permittedCurrencyCodes()),
        ]);
    }

    /**
     * Delegerade åtkomster till containern, utöver ägarskapet — se
     * [[Konton och åtkomst]] § container_access och issue 9a. Bara
     * relationen läggs till här; policyn som använder den bor i
     * App\Policies\ContainerPolicy och API-ytan för att bevilja, lista och
     * återkalla är issue 9b.
     *
     * @return HasMany<ContainerAccess, $this>
     */
    public function accesses(): HasMany
    {
        return $this->hasMany(ContainerAccess::class);
    }

    /**
     * Inbjudningar att dela containern med någon som ännu inte har konto —
     * se [[Konton och åtkomst]] § invitation och issue 10a. Bara
     * relationen läggs till här; avsändarytan bor i
     * App\Http\Controllers\Api\ContainerInvitationController och
     * mottagarsidan (accept, avvisning, mejlet) är issue 10b.
     *
     * ALLA rader, oavsett `status` — listningen visar även tillbakadragna
     * och utgångna (issue 10a § Beslut 14), och duplikatspärren filtrerar
     * själv på `pending`.
     *
     * @return HasMany<Invitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    /**
     * Containerns kategoriträd, se [[Items och organisation]] § category
     * och issue 11. Bara relationen läggs till här — den behövs för nästlad
     * routebindning: `routes/api.php`s `->scopeBindings()` löser
     * `{category}` genom den HÄR relationen, vilket är hela skyddet mot att
     * en kategori-ULID från container A löses upp under container B (issue
     * 11 § Beslut 1). API-ytan bor i
     * App\Http\Controllers\Api\CategoryController.
     *
     * @return HasMany<Category, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    /**
     * Containerns taggar — platt lista, se [[ADR-0004 Fria taggar och
     * kategorier]] och issue 12. Bara relationen läggs till här; den krävs
     * av `scopeBindings()` i routes/api.php för att en tagg-ULID från en
     * annan container inte ska lösa upp under den här (issue 12 § Beslut
     * 1). API-ytan bor i App\Http\Controllers\Api\TagController.
     *
     * @return HasMany<Tag, $this>
     */
    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class);
    }

    /**
     * Containerns egna fältdefinitioner — de som gäller alla items i
     * containern, alltså de med `item_id` NULL, se [[ADR-0089 Egna fält på
     * items]] § Riktning 1 och issue 417. Ett items egna fält ligger i
     * App\Models\Item::ownFields(), inte här.
     *
     * Ordningen är `position` stigande med `id` som tiebreak, så listningen
     * är densamma varje gång även när två fält delar position. Relationen
     * krävs dessutom av `scopeBindings()` i routes: `{field}` under
     * containern löses genom den, och en ULID för ett items eget fält — eller
     * för en annan container — blir därför 404.
     *
     * Globala SoftDeletes-scopet gäller: ett fält i papperskorgen är inte
     * med.
     *
     * @return HasMany<ItemField, $this>
     */
    public function fields(): HasMany
    {
        return $this->hasMany(ItemField::class)
            ->whereNull('item_id')
            ->orderBy('position')
            ->orderBy('id');
    }

    /**
     * The container's items, see [[Items och organisation]] § item and
     * issue 13a — the table M2 (files), M3 (tasks), M6 (loans) and M8
     * (costs) all hang off. The relation is required by `scopeBindings()`
     * in routes/api.php: `{item}` is resolved through THIS relation, which
     * is the whole protection against an item ULID from container A
     * resolving under container B (issue 13a § Beslut 1). The CRUD surface
     * lives in App\Http\Controllers\Api\ItemController.
     *
     * @return HasMany<Item, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    /**
     * Containerns ICS-kalenderfeeds, se [[Notiser]] § ICS-kalenderfeed och
     * issue 36a. Bara relationen läggs till här — den krävs av
     * `scopeBindings()` i routes/api.php för att en feed-ULID från en annan
     * container inte ska lösa upp under den här (issue 36a § Beslut 3),
     * samma mönster som accesses()/invitations() ovan. API-ytan bor i
     * App\Http\Controllers\Api\CalendarFeedController; själva feeden (36b)
     * rör aldrig den här relationen — den slår upp på token_hash direkt.
     *
     * ALLA rader, oavsett `revoked_at` — listningen visar även återkallade
     * feeder, och en användare kan ha flera rader till samma container
     * (Beslut 2).
     *
     * @return HasMany<CalendarFeed, $this>
     */
    public function calendarFeeds(): HasMany
    {
        return $this->hasMany(CalendarFeed::class);
    }

    /**
     * Ägarbytena av containern — se [[Konton och åtkomst]] §
     * ownership_transfer och issue 39a. Bara relationen läggs till här; den
     * krävs av `scopeBindings()` i routes/api.php för att en transfer-ULID
     * från en annan container inte ska lösas upp under den här (Beslut 14),
     * samma mönster som invitations() ovan. ALLA rader, oavsett `status` —
     * avsändarlistan visar även tillbakadragna och utgångna, och
     * dubblettspärren filtrerar själv på `pending`. API-ytan bor i
     * App\Http\Controllers\Api\OwnershipTransferController.
     *
     * @return HasMany<OwnershipTransfer, $this>
     */
    public function transfers(): HasMany
    {
        return $this->hasMany(OwnershipTransfer::class);
    }

    /**
     * Containerns exporter — beställda fullständiga uttag av innehållet, se
     * [[Backlog]] M6 § 41 och App\Models\Export. Bara relationen läggs till
     * här; den krävs av `scopeBindings()` i routes/api.php för att en
     * export-ULID från en annan container inte ska lösa upp under den här
     * (issue 41 § Beslut 5), samma mönster som transfers() ovan. API-ytan
     * bor i App\Http\Controllers\Api\ExportController, själva bygget i
     * App\Jobs\BuildContainerExport.
     *
     * ALLA rader, oavsett `status` — listningen visar historiken, och
     * duplikatspärren (högst en `pending`/`running` i taget) filtrerar själv
     * på status.
     *
     * @return HasMany<Export, $this>
     */
    public function exports(): HasMany
    {
        return $this->hasMany(Export::class);
    }

    /**
     * Begränsar till containers $user når: medlem i ägarkontot (regel 1 i
     * [[Konton och åtkomst]] § Behörighetsregler) ELLER en giltig
     * `container_access` som träffar henne eller ett av hennes konton
     * (regel 2, via ContainerAccess::scopeValidFor()).
     *
     * Utbrutet ur App\Http\Controllers\Api\ContainerController::index() i
     * issue 15b § Beslut 4, som den här metoden anropas från — och från
     * fritextsökningen (App\Http\Controllers\Api\ItemSearchController), som
     * behöver exakt samma villkor. Formulera INTE "containers jag når" en
     * andra gång någon annanstans — två formuleringar av åtkomstvillkoret
     * kan glida isär, och en sökning som läcker mellan containers är en
     * allvarlig incident ([[ADR-0012 Sök]] § Konsekvenser). Samma slags
     * utbrytning, av samma skäl, som ContainerAccess::scopeValid() i issue
     * 9c § Beslut 5.
     *
     * `$accountIds` ska vara löpnumren (inte ULID:erna) för de konton
     * $user är medlem i — anroparen hämtar dem med
     * `$user->accounts->pluck('id')`. SoftDeletes' globala scope gäller
     * här: en mjukraderad container matchar aldrig, eftersom scopet läggs
     * på samma byggare (issue 15b § Att se upp med).
     *
     * **En inbox som tillhör någon annan utesluts** (issue 243 ·
     * [[ADR-0054 Inboxen]] § 2). Ett personkonto kan ha fler medlemmar, och
     * `whereHas('account.users')` ovan skulle annars ge var och en av dem
     * hela kontots inboxar. Den EGNA inboxen passerar — den nås genom sina
     * egna ytor — men den filtreras bort ur listningarna av `listable()`
     * nedan.
     *
     * @param  Builder<Container>  $query
     * @param  list<int>  $accountIds
     * @return Builder<Container>
     */
    public function scopeAccessibleBy(Builder $query, User $user, array $accountIds, bool $includeLocked = false): Builder
    {
        // Tvåfaktorkravet (ADR-0092): en grant ger ingenting i en container
        // som kräver tvåfaktor när $user saknar den. Ägarkontots medlemmar
        // berörs inte — de når containern genom `account.users` ovan.
        // `$includeLocked` är för listorna som visar den låsta containerns
        // namn och märke (issue 449) och ska inte användas av något annat.
        $lockGrants = ! $includeLocked && ! TwoFactorRequirement::satisfiedBy($user);
        $column = $query->getModel()->qualifyColumn('require_two_factor');

        return $query
            ->where(function (Builder $query) use ($user) {
                $query->whereNull('inbox_user_id')->orWhere('inbox_user_id', $user->id);
            })
            ->where(function (Builder $query) use ($user, $accountIds, $lockGrants, $column) {
                $query->whereHas('account.users', function (Builder $query) use ($user) {
                    $query->whereKey($user->id);
                })->orWhere(function (Builder $query) use ($user, $accountIds, $lockGrants, $column) {
                    $query->whereHas('accesses', function (Builder $query) use ($user, $accountIds) {
                        /** @var Builder<ContainerAccess> $query */
                        $query->validFor($user, $accountIds);
                    });

                    if ($lockGrants) {
                        $query->where($column, false)
                            ->whereHas('account', fn (Builder $query) => $query->where('require_two_factor', false));
                    }
                });
            });
    }

    /**
     * Containrar som får synas i en LISTA över containrar — alltså varje
     * container utom en inbox. Se [[ADR-0054 Inboxen]] § 2 och issue 243.
     *
     * **Inboxen nås av sina egna ytor och av ingen lista.** Användaren ser
     * aldrig containern, bara *Inbox* — fliken på `/tasks`, sidan `/inbox`
     * och sökträffarna för hennes egna bilagor och uppgifter. Containerlistan,
     * sidopanelen, dashboardens kort, sökningens containerfilter och
     * `/api/containers` bär den därför inte.
     *
     * Scopet läggs OVANPÅ `accessibleBy()` och ersätter det inte: den egna
     * inboxen är åtkomlig men inte listbar. Att lägga `whereNull` i
     * `accessibleBy()` i stället hade gjort den onåbar för den väg som ska
     * nå den, och `ResolveItemScope` hade tappat sin regel 0.
     *
     * **Alla listor över containrar ska bära det här scopet**, men alla
     * listor över ITEMS eller UPPGIFTER ska inte: inboxens uppgifter syns på
     * `/tasks` och i ICS-flödet som alla andra (ADR-0054 § 5 och 7), så
     * `ListTodo`, `ScheduleOccurrence::scopeTodoFor()`,
     * `CalendarFeedDownloadController` och `ListAuditEvents` lämnas orörda.
     *
     * @param  Builder<Container>  $query
     * @return Builder<Container>
     */
    public function scopeListable(Builder $query): Builder
    {
        return $query->whereNull('inbox_user_id');
    }
}
