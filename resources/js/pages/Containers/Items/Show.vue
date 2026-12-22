<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import ContainerLayout from '../../../layouts/ContainerLayout.vue';
import HistoryRow from '../../../components/HistoryRow.vue';
import ItemActivityPanel from '../../../components/ItemActivityPanel.vue';
import ItemAttachmentSection from '../../../components/ItemAttachmentSection.vue';
import ItemCostSection from '../../../components/ItemCostSection.vue';
import BinderItemDialog from '../../../components/BinderItemDialog.vue';
import ItemActionMenu from '../../../components/ItemActionMenu.vue';
import ItemFieldGrid from '../../../components/ItemFieldGrid.vue';
import ItemIcon from '../../../components/ItemIcon.vue';
import ItemLoanSection from '../../../components/ItemLoanSection.vue';
import ItemMapPanel from '../../../components/ItemMapPanel.vue';
import ItemBacklinks from '../../../components/ItemBacklinks.vue';
import ItemNotes from '../../../components/ItemNotes.vue';
import LinkedText from '../../../components/LinkedText.vue';
import ItemOverviewCover from '../../../components/ItemOverviewCover.vue';
import ItemPlacementsPanel from '../../../components/ItemPlacementsPanel.vue';
import UiEmptyState from '../../../components/UiEmptyState.vue';
import ItemQuickActions from '../../../components/ItemQuickActions.vue';
import ParentPicker from '../../../components/ParentPicker.vue';
import ItemStructurePanel from '../../../components/ItemStructurePanel.vue';
import ItemTagList from '../../../components/ItemTagList.vue';
import ItemVersionSection from '../../../components/ItemVersionSection.vue';
import ScheduleListSection from '../../../components/ScheduleListSection.vue';
import UiButton from '../../../components/UiButton.vue';
import UiConfirmDialog from '../../../components/UiConfirmDialog.vue';
import UiIcon from '../../../components/UiIcon.vue';
import UiTabs from '../../../components/UiTabs.vue';
import { coverUrl } from '../../../components/coverPresentation.js';
import { customFieldRows } from '../../../components/fields/fieldPresentation.js';
import { formatDateOnly } from '../../../components/itemPresentation.js';
import { countItems } from '../../../support/structureTree.js';
import { useCreationUpload } from '../../../composables/useCreationUpload.js';
import { useFormat } from '../../../composables/useFormat.js';
import { useTabAnchor } from '../../../composables/useTabAnchor.js';
import { useTranslations } from '../../../composables/useTranslations.js';

defineOptions({
    layout: (props) => [
        [AppLayout, { create: props.create }],
        [ContainerLayout, { hero: 'compact', container: props.container }],
    ],
});

/*
 * Itemets detaljvy, se issue 57a § Beslut 4, 5, 6, 7 och 8, och issue 58.
 *
 * Sidan ligger i ContainerLayout och bär den prop layouten kräver: `container`
 * ur App\Http\Resources\ContainerResource.
 *
 * **Itemets egna fält, kategorin, taggarna, relationerna, utlåningen,
 * schemana, bilagorna och kostnaderna.** Bilagesektionen kom med issue 60 och
 * bor i resources/js/components/ItemAttachmentSection.vue; listan kommer med
 * detaljvyns props och har ingen egen rutt. Sedan issue 1247 bär fliken också
 * växeln *Include child items* och ättlingarnas dokument (`descendantAttachments`)
 * — växeln och navigeringen delas med *Tasks* genom
 * IncludeChildrenSwitch.vue och useIncludeChildren.js. Schemana kom med issue
 * 63a och gör detsamma — ScheduleListSection.vue, propen `itemTasks` (grupperna
 * och de avbockade förekomsterna) och reglaget `includeChildren`. Regellistan
 * med pausa, redigera och radera bor på schemats egen sida sedan issue 226.
 * Utlåningen kom med issue 67a och gör detsamma —
 * ItemLoanSection.vue, proparna `openLoan`, `loanHistory`, `openLoanOverdue`
 * och `today`. Kostnaderna kom med issue 168 och gör detsamma —
 * ItemCostSection.vue, proparna `costs` och `costDefaults`, och
 * leverantörslistan som en optional `costSuppliers`. Sedan issue 1248 bär
 * kostnadsfliken också växeln *Include child items* och ättlingarnas
 * kostnadsrader (`descendantCosts`) samt summorna per valuta över det som
 * visas (`costTotals`) — samma växel och samma composable som *Documents*.
 * Relationerna har ingen flik sedan issue 1339 · [[ADR-0082 Kartan är
 * relationernas yta]]: de läggs till och knyts upp i den fulla kartan. De
 * övriga bär sitt eget formulär och sina egna fel, precis som ContainerAccessRow
 * gör för åtkomsterna, så ett fältfel på en relation, ett schema eller en fil
 * inte färgar resten av sidan. Ordningen på ytorna är itemets egna uppgifter,
 * sedan relationerna, sedan utlåningen, sedan schemana, sedan bilagorna.
 *
 * **Ett tomt fält utelämnas, aldrig påhittat** (Beslut 8). `fields` filtrerar
 * bort `null` och tomma strängar, så en rad utan beskrivning visar ingen
 * beskrivningsrad — den visar inte en tom etikett och inte ett streck.
 *
 * **Datumen är DATE-kolumner** och formateras med formatDateOnly(), som
 * bygger datumet i lokal tid i stället för att tolka strängen som UTC — se
 * modulens docblock. De räknas aldrig om till en annan tidszon.
 *
 * **`can` ritar skrivytorna** (Beslut 6 och issue 57b § Beslut 2 och 8). Varje
 * flagga är sin egen grind: `can.update` är `ItemPolicy::update()` (`write`-
 * pinnen), `can.delete` är `ItemPolicy::delete()` (`delete`-pinnen, en pinne
 * högre) och `can.create` är `ItemPolicy::create()` på ITEMET. En användare
 * med bara `read` får alla falska och ser ingen skrivyta alls; en
 * `write`-mottagare ser redigeringen men inte raderingsknappen.
 *
 * **`can.create` ritar länken *Nytt item under det här*** (issue 58 § Beslut
 * 7), som går till skapandeformuläret med `?parent`. Grinden är den
 * `ItemController::store()` prövar mot föräldern, så en `create`-mottagare
 * som nått det här itemet ser den och en `read`-mottagare inte.
 *
 * **Raderingen bekräftas och säger vad som händer** (§ Beslut 8). Den är mjuk
 * — `deleted_at` sätts och ingenting annat ([[ADR-0008 Soft delete och
 * papperskorg]]) — så texten säger papperskorgen och de 30 dagarna, aldrig
 * "raderas permanent", vilket vore osant. Ingen kaskadtext om bilagor, scheman
 * eller kostnader: de följer itemet, och papperskorgen är issue 62.
 *
 * Kategorinamnet slås upp i `categories` (ULID → namn), byggd bredvid
 * resursen i kontrollern — se App\Http\Controllers\ItemController. ItemResource
 * bär bara kategorins ULID.
 *
 * **Förekomsterna ritas som en brödsmula och en panel** (issue 95 och 633 ·
 * [[ADR-0041 Itemets vy]] § Beslut). Ett item som hänger under två föräldrar
 * har två vägar upp, och mockupen visar båda. Ingen kolumn pekar ut en
 * huvudplats: servern löser upp vägarna, querysträngen väljer vilken som är
 * den aktuella, och den här filen vandrar inte i grafen och sorterar inte om
 * listan (issue 57a § Beslut 8). Brödsmulan står överst i itemet; de övriga
 * vägarna ligger i ItemPlacementsPanel.vue, som den här filen ritar i
 * högerkolumnen under kartan från `lg:` och i mittenkolumnen under — samma
 * mönster som kartan.
 *
 * **Sidan är tre paneler** (issue 103 · [[M17 Designsystemet]] § 103):
 * strukturen till vänster, itemet i mitten, kartans plats till höger — allt
 * inuti containerns ram, för itemet bor i containern ([[ADR-0041 Itemets vy]]
 * § Beslut). Strukturen är issue 94:s upplösning (`structure`), kopplad till
 * förekomsterna i issue 95 (`paths`): panelen markerar den väg som är den
 * aktuella, och den här filen räknar ut ledet en gång — `activeTrail` — i
 * stället för att låta panelen läsa adressen själv. Kartan i panelen är
 * `ItemMap` i sin smala form (ItemMapPanel.vue, issue 313 · [[ADR-0063
 * Itemets karta i containerkartans form]] § 1). Under `lg:` staplas panelerna,
 * strukturen blir en utfällbar rad ovanför itemet och kartan flyttar in på
 * översikten (issue 335 · [[ADR-0068 Itemets sida och skapandet]] § 2 och 5).
 *
 * **Sidan är en flikrad med sex flikar** (issue 102, 116 och 154 ·
 * [[M17 Designsystemet]] § 102). Fram till issue 102 renderades fälten,
 * taggarna, relationerna, utlåningen, schemana och bilagorna på en enda lång
 * sida; nu ligger var och en i sin flik, och raden byggs av `UiTabs` (issue
 * 100) precis som containerns. Issue 102 var en omfördelning av det som redan
 * hämtas: ingen prop tillkom, ingen fråga ställdes och kontrollern rördes
 * inte. Issue 116 lade till historiken — den första fliken med en egen prop,
 * och den frågan ställs bara när fliken är aktiv. **Issue 154 flyttade
 * fältlistan från översikten till informationsfliken** (mobilmockupens
 * *Information*) och gav översikten *Snabbfakta* i stället: ingen ny prop,
 * ingen ny fråga — samma `item` som förut, läst på två ytor.
 *
 * **Flikraden ligger inuti containerns ram** ([[ADR-0041 Itemets vy]]
 * § Beslut). Itemet bor i containern, och bildens globala vänstermeny med
 * egna rader för Struktur, Karta, Uppgifter, Dokument och Kostnader tas inte
 * in — den är avvisad två gånger, i ADR-0041 och i [[ADR-0042
 * Designsystemet]] § Beslut. Ramen är `ContainerLayout`, och flikraden står
 * i dess slot: brödsmulan, namnet och radåtgärderna ovanför hör till itemets
 * huvud och står kvar på varje flik.
 *
 * **Den aktiva fliken läses ur adressen, aldrig ur ett eget tillstånd.**
 * `?tab=` väljer panel — samma konstruktion som `?path=` i issue 95 och
 * samma skäl: en flik man kan länka till är en flik man kan dela. `UiTabs`
 * läser samma adress och avgör vilken rad som lyser, så de två kan inte glida
 * isär; den här filen läser parametern för att veta vilken panel som ska
 * renderas och faller tillbaka på översikten när parametern inte är en fliks.
 * Den faller tillbaka på SAMMA flik som `UiTabs` tänder: en okänd `?tab=`
 * matchar ingen fliks `href`, och översikten är den enda som matchar på
 * sökvägen allena (issue 100).
 *
 * **Flikens href bär den aktuella förekomsten.** `?tab=` är flikradens egen
 * nyckel och `?path=` är vyns tillstånd, som raden bara bär med sig: varje
 * flik skriver samma `path` som adressen den står i, så ett flikbyte stannar
 * på samma förekomst. Tappade fliken vägen blev vyn en icke-delbar länk så
 * snart man klickat en gång, och den bytte dessutom rad i brödsmulan och i
 * *Förekomster i struktur* utan att någon bett om det — samma väg läses i
 * strukturpanelen i issue 103 § *Klart när*. Översikten är frånvaron av `tab`
 * och ingenting annat: den skrivs som itemets egen sökväg, med `?path=` när
 * adressen har en och utan när den inte har det. Ordningen är `path` före
 * `tab`, så att jämförelsen i `UiTabs` fortsätter hålla — den aktuella
 * adressen innehåller samma `path`.
 *
 * **Räknaren är antalet rader fliken ritar**, och `null` för översikten, som
 * bär itemets eget innehåll och ingen lista över något annat. En nolla är ett
 * påstående anroparen HAR gjort — fliken ritar noll rader — och `UiTabs`
 * skiljer den från `null`, som betyder att det inte finns något tal att visa
 * (issue 99 och 100).
 *
 * **Färgerna är roller och inte palettfärger** (issue 182 · [[ADR-0042
 * Designsystemet]] § Beslut): `text-ink`, `text-ink-muted`, `text-accent` och
 * `text-danger` ur `@theme` i `resources/css/app.css`. Radåtgärden som bär en
 * `@click` står kvar som rå `<button>`: GenomgangTest tillåter bara
 * webbläsarens egna element som klickbar yta, och en `<UiButton>` hade fallit
 * på den regeln. Beteendet är oförändrat.
 */
const props = defineProps({
    container: { type: Object, required: true },
    item: { type: Object, required: true },
    /* Sant när containerns plan har PDF-pärmen (issue 447): menyraden syns bara då. */
    binderAvailable: { type: Boolean, default: false },
    /*
     * Anteckningen ritad som HTML, ur App\Actions\Item\RenderItemNotes
     * (M42 · issue 324 · [[ADR-0066 Itemets anteckning]] § 2 och 3), eller
     * null när anteckningen är tom. `item.notes` står kvar som rå text och är
     * vad fältet i ItemNotes.vue öppnas med: läsläget ritar den här formen,
     * redigeringsläget den användaren skrev.
     */
    notesHtml: { type: String, default: null },
    /*
     * Itemen som länkar hit, ur App\Actions\Item\FindItemBacklinks (M167 ·
     * issue 2486): `{ items: [{ulid, name, container}], more }`.
     */
    backlinks: { type: Object, default: () => ({ items: [], more: false }) },
    /*
     * Sant när containern är en inbox (M27 · issue 244, ADR-0054 § 1).
     * Skickas vidare till bilagesektionen, som döljer *Back to Inbox* för en
     * bilaga som redan ligger där.
     */
    containerIsInbox: { type: Boolean, default: false },
    /* Kategori-ULID → namn; tom när itemet saknar kategori. */
    categories: { type: Object, required: true },
    /*
     * Itemets förekomster i strukturen, ur
     * App\Actions\Item\ResolveItemPaths och byggda bredvid resursen i
     * kontrollern (issue 95): alla vägar från en rot ned till itemet, varje
     * väg som sina led `{ulid, name}`, i serverns ordning — namnen längs
     * vägen — och exakt en av dem märkt `current`.
     *
     * Listan är TOM för ett item utan väg: en ren cykel i grafen har ingen
     * rot, och då ritas varken brödsmulan eller listan. Det är rotregeln och
     * inte ett feltillstånd — se App\Actions\Item\ResolveItemPaths.
     *
     * En väg som inte längre finns är redan utbytt mot den första i ordningen
     * när den här proppen kommer hit: vyn får aldrig veta att något föll
     * bort, och den ska inte kunna räkna det ur svaret (issue 73 § Beslut 6).
     */
    paths: { type: Array, required: true },
    /*
     * Containerns struktur ur App\Actions\Item\ResolveItemTree (issue 94),
     * byggd bredvid resursen i kontrollern (issue 103): trädet i
     * vänsterpanelen, som `{ulid, name, children}` per nod och i serverns
     * ordning — namnet stigande på varje nivå. Ett item med två föräldrar
     * förekommer på båda ställena, som två noder.
     *
     * Panelen ställer ingen egen fråga och får därför inget mer än det den
     * ritar och navigerar med. Ingen räknare och ingen markering av vad som
     * filtrerats bort följer med: en omfångsbegränsad mottagares träd ska vara
     * ordagrant det hon hade sett om resten inte fanns (issue 73 § Beslut 6).
     */
    structure: { type: Array, required: true },
    /*
     * Trädet till flyttväljaren (issue 345 · [[ADR-0069 Flytta ett item inom
     * containern]] § 11): `structure` med `can_create` och `can_update` per
     * nod, eller null när användaren inte får ändra itemet. Egen prop så att
     * vänsterpanelens träd förblir ordagrant det det var.
     */
    moveStructure: { type: Array, default: null },
    /* Får användaren lägga ett item på toppnivån? Containerraden i flyttväljaren. */
    moveCanCreateRoot: { type: Boolean, default: false },
    /*
     * Itemets bilagor ur App\Http\Resources\AttachmentResource, nyast först —
     * samma lista och samma ordning som `/api` ger (issue 60 § Beslut 2).
     */
    attachments: { type: Array, required: true },
    /*
     * Ättlingarnas bilagor (issue 1247 · [[ADR-0068 Itemets sida och
     * skapandet]] § Uppföljning 2026-11-14 punkt 1–3), ur
     * AttachmentResource med `item: {ulid, name}` och radens `can`. Finns
     * BARA när fliken *Documents* är aktiv och växeln är på — servern lämnar
     * nyckeln helt annars (se ItemController::show()), och standarden är en
     * tom lista: en tom lista är samma sak som "ingen hämtad" här, för
     * sektionen ritas bara på fliken.
     */
    descendantAttachments: { type: Array, default: () => [] },
    /*
     * Bilagans ULID → de derivatvarianter som FINNS, byggd på servern bredvid
     * AttachmentResource (issue 61b § Beslut 1). Vyn gissar aldrig: en
     * `?variant=thumb` mot en bilaga utan derivat är 404, och en miniatyr
     * ritas därför bara när varianten står i den här tabellen.
     */
    variants: { type: Object, required: true },
    /*
     * Itemets omslagsbild på översikten (issue 307 · [[M35 Itemets ikon och
     * kartans kort]] § 307): `{ulid, variants}` ur
     * App\Actions\Item\ResolveItemCover, eller null när itemet saknar bild.
     * Varianterna har samma form som `variants` ovan, och adressen byggs av
     * `coverUrl(cover, 'medium')` — `medium` när den finns, originalet annars.
     */
    cover: { type: Object, default: null },
    /*
     * Sant när användarfiler levereras från en egen origin (issue 61b
     * § Beslut 2). Är den falsk är allt `attachment`, och då ritas varken
     * bildvisaren eller PDF-ramen — bilagesektionen ser ut som i 60a.
     */
    inlineEnabled: { type: Boolean, required: true },
    /*
     * Det TEKNISKA taket på en fil, ur `config('files.max_upload_bytes')`
     * (issue 60b § Beslut 5). Bilagesektionen avvisar en för stor fil med
     * det här talet innan bytena skickas; servern prövar samma tak igen i
     * StoreAttachmentRequest.
     */
    maxUploadBytes: { type: Number, required: true },
    /*
     * Relationerna grupperade i överordnade, underordnade och relaterade —
     * redan filtrerade per omfång av servern (issue 58 § Beslut 2 och 3).
     */
    links: { type: Object, required: true },
    /*
     * Itemets scheman ur App\Http\Resources\ScheduleResource, sorterade på
     * titel — samma lista och samma ordning som `/api` ger (issue 63a
     * § Beslut 1). Schemat är REGELN; förekomsterna är 63b och bor inte här.
     */
    schedules: { type: Array, required: true },
    /*
     * Itemets uppgifter för fliken *Tasks* (M24 · issue 227):
     * `{ groups, completed }` ur App\Actions\Schedule\ListItemTasks — samma
     * grupper och samma rad som containerns flik.
     *
     * **Proppen finns BARA när uppgiftsfliken är aktiv**, och standarden är ett
     * tomt svar — servern lämnar nyckeln helt annars (se ItemController::show()).
     * En tom `groups`/`completed` är här samma sak som "ingen hämtad": sektionen
     * ritas bara på fliken.
     */
    itemTasks: { type: Object, default: () => ({ groups: {}, completed: [] }) },
    /*
     * Reglaget *Include child items* (Beslut 3): sant som förval, och
     * `?children=0` stänger av det. Servern äger värdet, och vyn ritar sin
     * kontroll ur det så att den följer en bakåtknapp eller en omladdning.
     */
    includeChildren: { type: Boolean, default: true },
    /*
     * Den öppna utlåningen ur App\Http\Resources\LoanResource, eller `null`
     * (issue 67a § Beslut 2). Itemets enda status en annan medlem behöver se
     * på en sekund, och den kommer färdigräknad från servern: `returned_at IS
     * NULL` är den öppna.
     */
    openLoan: { type: Object, default: null },
    /*
     * Är den öppna utlåningen försenad? Räknat på serverns datum (Beslut 5) —
     * samma regel som `overdue` i ScheduleOccurrenceResource, så en klient med
     * fel klocka inte kan färga en utlåning röd.
     */
    openLoanOverdue: { type: Boolean, required: true },
    /* De avslutade utlåningarna, i samma ordning som `/api` ger dem. */
    loanHistory: { type: Array, required: true },
    /*
     * Ättlingarnas öppna lån (issue 1249 · [[ADR-0068 Itemets sida och
     * skapandet]] § Uppföljning 2026-11-14 punkt 2), ur LoanResource med
     * `item: {ulid, name}`, `overdue` och radens `can`. Finns BARA när fliken
     * *Loans* är aktiv och växeln är på — servern lämnar nyckeln helt annars
     * (se ItemController::show()), och standarden är en tom lista: sektionen
     * ritas bara på fliken.
     */
    descendantOpenLoans: { type: Array, default: () => [] },
    /*
     * Ättlingarnas stängda lån, i samma sortering som `loanHistory`, med
     * `item: {ulid, name}` och radens `can`. Samma regel: bara på fliken och
     * bara med växeln på.
     */
    descendantLoanHistory: { type: Array, default: () => [] },
    /* Serverns datum, `Y-m-d` — "Tillbaka idag" sätter det (Beslut 3). */
    today: { type: String, required: true },
    /*
     * Itemets kostnadsrader (issue 168 § Beslut 3) ur
     * App\Http\Resources\ItemTransactionResource, nyast först — samma ordning och
     * samma format som `Api\CostEntryController::index()` svarar med.
     */
    costs: { type: Array, required: true },
    /*
     * Ättlingarnas kostnadsrader (issue 1248 · [[ADR-0068 Itemets sida och
     * skapandet]] § Uppföljning 2026-11-14 punkt 2), ur ItemTransactionResource med
     * `item: {ulid, name}` och radens `can`. Finns BARA när fliken *Costs* är
     * aktiv och växeln är på — servern lämnar nyckeln helt annars (se
     * ItemController::show()), och standarden är en tom lista: sektionen ritas
     * bara på fliken.
     */
    descendantCosts: { type: Array, default: () => [] },
    /*
     * Summorna per valuta över de rader kostnadsfliken ritar (issue 1248 ·
     * ADR-0068 § Uppföljning punkt 4): `[{currency, amount, count}]` ur
     * ItemController::show(). Finns bara på *Costs*-fliken.
     */
    costTotals: { type: Array, default: () => [] },
    /*
     * Formulärets förval på kostnadsfliken: `{currency}` ur containerns arv
     * ([[ADR-0037 Valutans arv]]). Servern fyller samma tomrum när klienten
     * inte skickar en valuta, så förvalet och arvet är ETT värde och inte två.
     */
    costDefaults: { type: Object, required: true },
    /*
     * Historikens rader (issue 116 · [[ADR-0043 Tre loggar]]
     * § Händelseloggen), ur App\Actions\Audit\PresentAuditEvents — nyast
     * först, högst hundra, med namnen redan uppslagna.
     *
     * **Proppen finns BARA när fliken är aktiv, och standarden är `null`.**
     * Servern lämnar nyckeln helt när `?tab=` inte är `history` (se
     * ItemController::show()), så raderna kostar ingenting för den som öppnar
     * itemet för att se bilagorna. Skillnaden mellan "inte hämtad" och "hämtad
     * och tom" är hela räknarens giltighet — den ena ger inget tal och den
     * andra en nolla — och därför är standarden `null` och inte en tom lista:
     * en tom lista är ett svar servern HAR gett.
     *
     * Vyn ställer ingen fråga och filtrerar ingenting: vilka rader användaren
     * får läsa avgjorde App\Actions\Audit\ListAuditEvents på servern (issue
     * 108), och en gäst ser sina egna och ägaren allas ur samma svar.
     */
    history: { type: Array, default: null },
    /*
     * Versionerna (issue 413 · [[ADR-0088 Versionshistorik för items]]
     * Riktning 5), ur App\Http\Resources\ItemVersionResource — nyast först.
     *
     * **Proppen finns BARA när fliken är aktiv, och standarden är `null`.**
     * Servern lämnar nyckeln helt när `?tab=` inte är `history`, och skickar
     * en TOM lista när historiken är avstängd. Avsnittet *Earlier versions*
     * ritar därför ingenting i något av fallen — samma två tillstånd som
     * `history` ovan skiljer på, fast vyn här bara bryr sig om listans längd.
     */
    versions: { type: Array, default: null },
    /*
     * Omslagsbildens ULID som itemet pekar på NU (issue 413), eller null.
     * Ligger BREDVID resursen av samma skäl som `cover`: `ItemResource` bär
     * inte pekaren, och versionens dialog behöver den för att markera fältet
     * som ändrat. Finns bara på *History*-fliken.
     */
    itemCover: { type: String, default: null },
    /*
     * De fält en återställning hoppade över (issue 413), ur sessionen efter
     * omdirigeringen: `category`, `tags`, `cover`. Räknas upp jämte kvittot;
     * `flash.status` bär bara en kod och inga parametrar.
     */
    restoredSkipped: { type: Array, default: () => [] },
    /*
     * Översiktens händelserader (issue 213 · [[ADR-0043 Tre loggar]]
     * § Händelseloggen), ur App\Actions\Audit\PresentAuditEvents — nyast
     * först, högst fem, med namnen redan uppslagna.
     *
     * **Proppen finns BARA på översikten, och standarden är `null`.**
     * Servern lämnar nyckeln helt när `?tab=` är satt (se
     * ItemController::show()), så raderna kostar ingenting för den som öppnar
     * itemet för att se bilagorna. Skillnaden mellan "inte hämtad" och "hämtad
     * och tom" är densamma som för `history` ovan: en tom lista är ett svar
     * servern HAR gett, och panelen ritas bara när svaret finns.
     *
     * Vyn ställer ingen fråga och filtrerar ingenting: vilka rader användaren
     * får läsa avgjorde App\Actions\Audit\ListAuditEvents på servern (issue
     * 108), och en gäst ser sina egna och ägaren allas ur samma svar.
     */
    events: { type: Array, default: null },
    can: { type: Object, required: true },
    /*
     * Är itemet en av användarens favoriter? Se issue 105 och
     * [[ADR-0042 Designsystemet]] § Konsekvenser.
     *
     * Frågan är per ANVÄNDARE och besvaras av servern:
     * `App\Models\Favorite` är en pivot mellan personen och itemet, och
     * vyn kan inte sluta sig till svaret ur `item` — `ItemResource` bär
     * inget fält för markeringen, med flit. En flagga på itemet hade gjort
     * en användares markering till allas i en delad container.
     *
     * `false` är standarden: stjärnan ritas omärkt när svaret inte säger
     * något annat, och ett klick märker itemet.
     */
    isFavorite: { type: Boolean, default: false },
    /*
     * Plusknappens mål, ur App\Support\Frontend\CreateTarget (issue 152 ·
     * [[ADR-0048 Mobilen och plusknappen]] § 2), eller null. På ett item är
     * målet en MENY: `{ kind: 'menu', rows }`, där raderna är de användaren
     * får använda — *Item under*, *Relation*, *Bild eller dokument* och
     * *Uppgift*. Servern prövar dem mot samma policyer som flikarna och
     * formulären nedan, och en användare med bara `read` får inga rader: då är
     * proppen null och skalet ritar ingen knapp.
     *
     * Vyn bygger inga rader själv. Adresserna — som `?parent=` till
     * skapandeformuläret och `?tab=` till bilageflikarna — är
     * flikarnas egna, och `?path=` följer med ur samma skäl som i `tabs` ovan:
     * den som står på en väg ska stanna på den.
     */
    create: { type: Object, default: null },
    /*
     * Itemets karta (issue 312 och 313 · [[ADR-0063 Itemets karta i
     * containerkartans form]] § 2): containerkartans form med itemet som mitt,
     * `{center, container, path, parent, child, related, rows}`, ur
     * App\Actions\Item\ResolveItemMap.
     *
     * Noderna upplöses i samma omfång som trädet och listan, så en motpart
     * utanför användarens omfång finns inte här heller (issue 73 § Beslut 7).
     * `rows` är mittens menyrader ur App\Support\Frontend\CreateTarget::forNode()
     * med sidans `?path=`, så *Item under* hamnar i den förekomst man står i.
     *
     * Vyn vandrar inte i grafen, sorterar inte om en grupp och räknar
     * ingenting: servern äger noderna, taken och `total`, och `ItemMap` ritar
     * dem i den smala formen.
     */
    itemMap: { type: Object, required: true },
    /*
     * Statusen för mitten och de ritade noderna (issue 312), ur
     * App\Support\Item\ItemStatus: item-ULID → `ok` eller `overdue`.
     */
    itemMapStatuses: { type: Object, required: true },
});

const { t } = useTranslations();
const page = usePage();

/*
 * Felet från bilden vid skapandet (issue 341). Ritas på Documents-fliken
 * ovanför bilagorna, bara för det här itemet, och glöms när sidan lämnas.
 */
const { failure: creationFailure } = useCreationUpload();
const creationUploadFailed = computed(() => creationFailure.value?.item === props.item.ulid);

onBeforeUnmount(() => {
    creationFailure.value = null;
});

const { formatLocale } = useFormat();

/*
 * Flikradens ankare ([[ADR-0068 Itemets sida och skapandet]] § Tillägg
 * 2026-12-18): nollan-höga diven direkt före raden visar var raden står i
 * sidan, och `useTabAnchor` scrollar till den när ett flikbyte sker medan
 * raden är fastnad.
 */
const tabAnchor = ref(null);
useTabAnchor(tabAnchor);

/*
 * Itemets fältrader, filtrerade och formaterade i
 * resources/js/components/fields/fieldPresentation.js — se den modulens
 * docblock för varför tomma rader utelämnas och varför datumen inte räknas
 * om. Sedan issue 420 ([[ADR-0089 Egna fält på items]] § Riktning 5) räknas
 * containerns fält med på samma sätt som itemets egna; de sex fasta fälten
 * har ingen egen väg längre.
 *
 * Det här är FÄLTRADERNA på översiktsfliken, under itemets ledande stycken.
 * `description` och `notes` står inte bland dem: de är styckena och hade i en
 * lista bland tillverkare och modell varit två rader av fel sort (issue 96
 * och 102).
 */
/*
 * Frågan är om itemet är oskrivet, och ett item vars enda uppgift står i ett
 * fält är skrivet. Rutnätet ritar fälten (ItemFieldGrid), så den här listan
 * är bara underlaget för `overviewEmpty` nedan.
 */
const fields = computed(() => customFieldRows(props.item, formatLocale.value, t, {
    timezone: page.props.timezone,
    canEdit: props.can.update,
}));

/*
 * Ett klick på en ja/nej-ruta ([[ADR-0099 Kryssrutefält]]): ett val sparas
 * direkt, med den befintliga PATCH:en av itemet och bara `fields`. Servern
 * tar partiella fält och skriver en version; svaret leder tillbaka hit med
 * flashen *The item has been saved.* `fieldPending` stänger rutan medan
 * begäran pågår, och ett fel visas under rutnätet.
 */
const fieldPending = ref(null);
const fieldError = ref(null);

function saveBooleanField(fieldId, value) {
    fieldError.value = null;

    router.patch(
        `/containers/${props.container.ulid}/items/${props.item.ulid}`,
        { fields: [{ field: fieldId, value }] },
        {
            preserveScroll: true,
            onStart: () => { fieldPending.value = fieldId; },
            onError: (errors) => { fieldError.value = Object.values(errors)[0] ?? null; },
            onFinish: () => { fieldPending.value = null; },
        },
    );
}

const categoryName = computed(() => props.categories[props.item.category] ?? null);

/*
 * Översikten med ingenting i: varken ledande stycken eller ett enda fält.
 * Raden är HELA ITEMETS tillstånd och inte den här panelens — ett item med en
 * tillverkare men utan beskrivning är skrivet, och "ingenting är skrivet om
 * det här itemet än" hade varit osant.
 *
 * Sedan issue 154 räknas fälten med även när de ritas på informationsfliken:
 * frågan är om itemet är oskrivet, inte om just den här fliken är tom. Ett
 * item vars enda uppgift är inköpsdatum visar därför ingen rad här — och
 * *Visa alla fält* leder till det som står.
 */
const overviewEmpty = computed(
    () => ! props.item.description
        && ! props.item.notes
        && fields.value.every((row) => row.type === 'boolean' && ! row.checked)
        && categoryName.value === null
        && (props.events === null || props.events.length === 0),
);

/* Adressen till historikfliken, för länken under *Recent activity*. */
const historyHref = computed(() => tabs.value.find((tab) => tab.key === 'history')?.href ?? null);

/*
 * Anteckningens egen rutt (M42 · issue 325 · [[ADR-0066 Itemets
 * anteckning]] § 6). Adressen byggs här och skickas som prop, så komponenten
 * inte behöver känna till containerns eller itemets form.
 */
const notesUrl = computed(
    () => `/containers/${props.container.ulid}/items/${props.item.ulid}/notes`,
);

/*
 * Hela kartan med itemet som mitt — målet för *Open in map* och *+N till* i
 * den smala formen (issue 313 · [[ADR-0063 Itemets karta i containerkartans
 * form]] § 6). Där står de relaterade på sidorna och linjerna ritas.
 */
const mapFocusHref = computed(
    () => `/containers/${props.container.ulid}/items?view=map&focus=${props.item.ulid}`,
);

/*
 * Sidopanelernas hopfällning (issue 335 · [[ADR-0068 Itemets sida och
 * skapandet]] § 2). Från `lg:` kan struktur- och kartpanelen fällas ihop var
 * för sig, och valet sparas per webbläsare i `localStorage`: värdet är
 * `collapsed`, och en utfälld panel har ingen nyckel alls.
 *
 * Läsning och skrivning ligger i `try/catch` — lagringen kan saknas, vara
 * spärrad eller kasta (privat fönster, blockerade webbplatsdata) — och sidan
 * ritar då båda panelerna utfällda, utan fel. Rutnätets spår beror på valet,
 * så tillståndet bor här och inte i panelerna.
 */
const STRUCTURE_PANEL_KEY = 'mimers.item.structure_panel';
const MAP_PANEL_KEY = 'mimers.item.map_panel';

function readPanelCollapsed(key) {
    try {
        return window.localStorage.getItem(key) === 'collapsed';
    } catch {
        return false;
    }
}

function writePanelCollapsed(key, collapsed) {
    try {
        if (collapsed) {
            window.localStorage.setItem(key, 'collapsed');
        } else {
            window.localStorage.removeItem(key);
        }
    } catch {
        /* Valet gäller då bara tills sidan laddas om. */
    }
}

const structureCollapsed = ref(readPanelCollapsed(STRUCTURE_PANEL_KEY));
const mapCollapsed = ref(readPanelCollapsed(MAP_PANEL_KEY));

function toggleStructurePanel() {
    structureCollapsed.value = ! structureCollapsed.value;
    writePanelCollapsed(STRUCTURE_PANEL_KEY, structureCollapsed.value);
}

function toggleMapPanel() {
    mapCollapsed.value = ! mapCollapsed.value;
    writePanelCollapsed(MAP_PANEL_KEY, mapCollapsed.value);
}

/*
 * Växeln *Expand all* i strukturpanelen (issue 592 · [[ADR-0068 Itemets sida
 * och skapandet]] § Tillägg 2026-12-02). Valet sparas per container och
 * webbläsare: nyckeln bär containerns ULID, och värdet är `on` eller `off`.
 *
 * **Förvalet räknar det användaren ser.** Saknas värdet — eller kastar
 * lagringen — är växeln på när containerns träd har högst 50 olika items och
 * annars av. `countItems` räknar olika ULID:n, så ett item med två föräldrar
 * räknas en gång.
 *
 * Läsning och skrivning ligger var för sig i `try/catch`, som panelernas
 * hopfällning: lagringen kan saknas, vara spärrad eller kasta, och sidan ritar
 * då trädet utan fel.
 */
const STRUCTURE_EXPAND_ALL_THRESHOLD = 50;

function structureExpandAllKey() {
    return `mimers.item.structure_expand_all.${props.container.ulid}`;
}

function readExpandAll() {
    try {
        const stored = window.localStorage.getItem(structureExpandAllKey());

        if (stored === 'on') {
            return true;
        }

        if (stored === 'off') {
            return false;
        }
    } catch {
        /* Lagringen kan saknas, vara spärrad eller kasta. */
    }

    return countItems(props.structure) <= STRUCTURE_EXPAND_ALL_THRESHOLD;
}

function writeExpandAll(expandAll) {
    try {
        window.localStorage.setItem(structureExpandAllKey(), expandAll ? 'on' : 'off');
    } catch {
        /* Valet gäller då bara tills sidan laddas om. */
    }
}

const structureExpandAll = ref(readExpandAll());

function toggleStructureExpandAll() {
    structureExpandAll.value = ! structureExpandAll.value;
    writeExpandAll(structureExpandAll.value);
}

/*
 * Rutnätets tre spår från `lg:`. Klasserna står utskrivna i sin helhet, så
 * att Tailwind hittar dem: en hopfälld panel är en list på `2.75rem` (en
 * knapp med träffyta 44 px), en utfälld har golv och tak i `rem`.
 */
const panelGridClass = computed(() => {
    if (structureCollapsed.value && mapCollapsed.value) {
        return 'lg:grid-cols-[2.75rem_minmax(0,1fr)_2.75rem]';
    }

    if (structureCollapsed.value) {
        return 'lg:grid-cols-[2.75rem_minmax(0,1fr)_minmax(18rem,24rem)]';
    }

    if (mapCollapsed.value) {
        return 'lg:grid-cols-[minmax(16rem,20rem)_minmax(0,1fr)_2.75rem]';
    }

    return 'lg:grid-cols-[minmax(16rem,20rem)_minmax(0,1fr)_minmax(18rem,24rem)]';
});

/*
 * Flikraden i den form `UiTabs` vill ha: `{ key, label, href, count }`.
 *
 * **Raden har sex flikar** i den ordning [[ADR-0068 Itemets sida och
 * skapandet]] § 4 anger, utan Relations sedan issue 1339 · [[ADR-0082 Kartan
 * är relationernas yta]] § 1: Overview, Documents, Costs, To do, Loans,
 * History. En gammal `?tab=relations` ger översikten. Informationsfliken och taggfliken utgår (issue 332): fälten ritas
 * på översikten och taggarna i huvudet. Nycklarna i adressen (`attachments`,
 * `schedules`) står still; ett `?tab=` som inte längre är någon fliks ger
 * översikten, som varje annat okänt värde.
 *
 * **Etiketten är sektionens eget ord.** Fem av flikarna bär samma rubrik som
 * sektionen de visar — `item.links.heading`, `item.attachment.heading`,
 * `item.cost.heading`, `item.schedule.heading`, `item.loan.heading` och
 * `audit.history.heading` — så att fliken och rubriken strax under den aldrig
 * kan säga olika saker. Bara översikten lånar inget ord: ingen sektion äger
 * den, och den har därför en egen nyckel. Historikens nyckel ligger under
 * `audit` och inte under `item` med flit: ordet är detsamma som containerns
 * flik bär, och två nycklar för samma ord hade kunnat glida isär.
 *
 * **`href` byggs ur itemets egen adress och bär den aktuella förekomsten.**
 * Flikarna ligger på samma sökväg och skiljs av `?tab=` (issue 100); `path`
 * är vyns tillstånd och skrivs FÖRE `tab`, i samma ordning som adressen vyn
 * står i, så att `UiTabs` känner igen den aktuella raden även när en väg är
 * vald. `tab` och `path` är engelska med flit (AGENTS.md § Språk i koden).
 *
 * **`count` räknas ur proparna och aldrig ur en egen förfrågan.** Det är
 * antalet rader fliken ritar: motparterna i sina tre grupper, bilagorna,
 * kostnaderna, schemana och utlåningarna — den öppna är en rad. **En flik med
 * noll rader bär ingen räknare** ([[ADR-0068 Itemets sida och skapandet]]
 * § 4): `count` är `null` när talet är `0`. Regeln gäller bara itemets flikar.
 * Översikten bär `null` — den ritar itemets eget innehåll och ingen lista över
 * något annat.
 */
const tabs = computed(() => {
    const base = `/containers/${props.container.ulid}/items/${props.item.ulid}`;
    const path = new URLSearchParams(page.url.split('?')[1] ?? '').get('path');
    const here = path === null ? '' : `?path=${path}`;

    const tabHref = (key) => (path === null ? `${base}?tab=${key}` : `${base}?path=${path}&tab=${key}`);

    /*
     * En flik med noll rader bär ingen räknare ([[ADR-0068 Itemets sida och
     * skapandet]] § 4): `null` när talet är `0`, annars talet.
     */
    const rows = (n) => (n === 0 ? null : n);

    return [
        { key: 'overview', label: t('item.show.overview'), href: `${base}${here}`, count: null },
        { key: 'attachments', label: t('item.attachment.heading'), href: tabHref('attachments'), count: rows(props.attachments.length) },
        { key: 'costs', label: t('item.cost.heading'), href: tabHref('costs'), count: rows(props.costs.length) },
        { key: 'schedules', label: t('item.schedule.heading'), href: tabHref('schedules'), count: rows(props.schedules.length) },
        { key: 'loans', label: t('item.loan.heading'), href: tabHref('loans'), count: rows(props.loanHistory.length + (props.openLoan ? 1 : 0)) },
        /*
         * Historiken ligger sist: den är vad som HAR hänt och inte en yta man
         * arbetar i. Räknaren är `null` så länge raderna inte är hämtade —
         * servern skickar dem bara när fliken är aktiv — och för en hämtad
         * men tom lista.
         */
        { key: 'history', label: t('audit.history.heading'), href: tabHref('history'), count: props.history === null ? null : rows(props.history.length) },
    ];
});

/*
 * Fliken vars panel renderas, läst ur adressen — se docblocken ovan.
 *
 * Bara EN panel ritas: sidan var en enda lång rad av sektioner, och det är
 * hela skillnaden issuen gör. Panelen är därför inte gömd med CSS utan
 * frånvarande, och de sektioner som inte visas mountas inte alls.
 *
 * Fallbacken är översikten, och den är inte en gissning: en `?tab=` som inte
 * är någon fliks matchar ingen `href`, och översikten är den enda flik som
 * matchar på sökvägen allena (issue 100). `UiTabs` tänder alltså samma rad som
 * den här raden visar panel för.
 */
const activeTab = computed(() => {
    const requested = new URLSearchParams(page.url.split('?')[1] ?? '').get('tab');

    return tabs.value.some((tab) => tab.key === requested) ? requested : 'overview';
});

/*
 * `create=1` i adressen (issue 1212 · [[ADR-0074 Registrering i vyn]],
 * tillägget om itemets flikar): plusmenyns och snabbknapparnas rader för
 * bilaga, uppgift och kostnad landar på fliken med formuläret öppet.
 *
 * Ett val i menyn är en `<Link>` utan `preserve-state`, alltså ett vanligt
 * GET-besök: `@inertiajs/vue3` ger sidkomponenten en ny nyckel
 * (`key.value = options.preserveState ? key.value : Date.now()`) och monterar
 * om den här sidan och sektionerna. Det är sektionernas `immediate`
 * (respektive `onMounted`) som öppnar formuläret. Värdet bevakas ändå, för ett
 * besök som BEVARAR tillståndet: då monteras inget om, och sektionerna öppnar
 * på att värdet slår om.
 */
const startOpen = computed(
    () => new URLSearchParams(page.url.split('?')[1] ?? '').get('create') === '1',
);

/*
 * Den AKTUELLA förekomsten — den väg servern märkte. Vyn sorterar aldrig om
 * listan och väljer aldrig själv: markeringen kommer ur querysträngen, och
 * den som inte pekar på en väg som finns får den första i ordningen märkt utan
 * att vyn ser någon skillnad.
 *
 * `null` bara när `paths` är tom, alltså för ett item utan väg — då ritas
 * varken brödsmulan eller listan.
 */
const currentPath = computed(() => props.paths.find((path) => path.current) ?? null);

/*
 * Den aktuella vägens led, som ULID:n — strukturens markering, och samma
 * uppslag som brödsmulan och listan gör, en gång.
 *
 * Markeringen kommer ur `paths` och därmed ur serverns svar, aldrig ur en
 * egen läsning av adressen: en väg som inte längre finns är redan utbytt mot
 * den första i ordningen när proppen kommer hit (issue 95), och panelen får
 * inte veta att något föll bort. Tom när itemet inte har någon väg — en ren
 * cykel har ingen rot — och då markerar trädet ingenting.
 */
const activeTrail = computed(() => currentPath.value?.nodes.map((node) => node.ulid) ?? []);

/*
 * Länken till en förekomst: ledets SISTA item med sin egen väg i
 * querysträngen. Ett klick på ett led i brödsmulan landar därför på samma
 * förekomst och inte på en godtycklig — vägen följer med upp, och `?path=`
 * betyder samma sak på varje items sida. Det är samma regel som filtret i
 * issue 59a § Beslut 1: ett läge är en delbar länk.
 */
function pathHref(nodes) {
    const last = nodes[nodes.length - 1];
    const chain = nodes.map((node) => node.ulid).join('.');

    return `/containers/${props.container.ulid}/items/${last.ulid}?path=${chain}`;
}

/*
 * Raderingen. Bekräftelsen är webbläsarens egen dialog med serverns mening ur
 * `lang/` — ingen modal komponent och ingen sträng i JavaScript.
 *
 * `router.delete` och inte en <Link method="delete">: bekräftelsen måste
 * kunna AVBRYTA navigeringen, och en knapp vars enda väg vidare är ett
 * klick-handtag är lättare att läsa än en länk vars klick går att stoppa.
 * CSRF-tokenet skickar Inertia åt oss.
 *
 * `pending` är radens eget vänteläge (issue 68a § Beslut 4 och 5): knappen är
 * stängd och byter ord medan servern svarar, så ett långsamt svar inte ser ut
 * som en död sida.
 */
const pending = ref(false);

/*
 * Bekräftelsen är appens egen dialog (issue 330 · [[ADR-0068 Itemets sida
 * och skapandet]] § 6), inte `window.confirm`. Knappen öppnar den och är
 * dialogens `trigger`, dit fokus går tillbaka; *Cancel* stänger den, och
 * *Delete* skickar raderingen. Dagarna är papperskorgens retention
 * ([[ADR-0008 Soft delete och papperskorg]]).
 */
const TRASH_DAYS = 30;

const confirmOpen = ref(false);
const destroyTrigger = ref(null);

function askDestroy(trigger) {
    destroyTrigger.value = trigger;
    confirmOpen.value = true;
}

/*
 * Huvudet (issue 331 · [[ADR-0068 Itemets sida och skapandet]] § 3 och 7).
 * Miniatyren ritas bara när omslaget har varianten `thumb` — `coverUrl` faller
 * annars tillbaka på originalet, och en stor bild i en liten ruta är fel
 * åtgärd — och annars står ikonen som förut. *Edit* är UiButtons primärknapp
 * och navigerar med Inertia; *New item under this one* och *Move to trash* bor
 * i ItemActionMenu, bakom `can.create` och `can.delete`.
 */
const thumbUrl = computed(() => (props.cover?.variants?.includes('thumb') ? coverUrl(props.cover, 'thumb') : null));

const editUrl = computed(() => `/containers/${props.container.ulid}/items/${props.item.ulid}/edit`);
const createChildUrl = computed(() => `/containers/${props.container.ulid}/items/create?parent=${props.item.ulid}`);

/*
 * Flytten (issue 345). Menyraden *Move* öppnar ParentPicker i flyttläget; valet
 * skickas som POST mot `containers.items.move` med `to_parent` och, när itemet
 * har en synlig förälder, `from_parent` (den valda eller enda placeringen; servern kräver den bara vid flera, men prövar den alltid, och listan är omfångsfiltrerad). Lyckas flytten svarar servern med en
 * omdirigering till den här sidan (flashen `item-moved`) och väljaren stängs;
 * misslyckas den kommer felet på `to_parent` och visas i väljaren.
 */
const moveOpen = ref(false);
const moveTrigger = ref(null);
const moveError = ref(null);
const movePending = ref(false);

const itemParents = computed(() => props.links.parent.map((link) => link.item));

/*
 * PDF-pärmen om det här itemet (issue 447). Menyraden öppnar dialogen, och
 * ⋯-knappen är dialogens `trigger`.
 */
const binderOpen = ref(false);
const binderTrigger = ref(null);

function askBinder(trigger) {
    binderTrigger.value = trigger;
    binderOpen.value = true;
}

const binderItem = computed(() => ({
    ulid: props.item.ulid,
    name: props.item.name,
    attachments: props.attachments.map((a) => ({ ulid: a.ulid, filename: a.filename })),
}));

function askMove(trigger) {
    moveTrigger.value = trigger;
    moveError.value = null;
    moveOpen.value = true;
}

function move(node, fromParent) {
    const data = { to_parent: node === null ? null : node.ulid };

    if (fromParent !== null && fromParent !== undefined) {
        data.from_parent = fromParent;
    }

    router.post(`/containers/${props.container.ulid}/items/${props.item.ulid}/move`, data, {
        preserveScroll: true,
        onStart: () => {
            movePending.value = true;
            moveError.value = null;
        },
        onSuccess: () => { moveOpen.value = false; },
        onError: (errors) => { moveError.value = errors.to_parent ?? Object.values(errors)[0] ?? null; },
        onFinish: () => { movePending.value = false; },
    });
}

/*
 * Flyttvarningen (issue 1402 · [[ADR-0069 Flytta ett item inom containern]]
 * § Uppföljning 2026-11-18): väljaren frågar servern VILKA som får åtkomst
 * innan den skickar POST:en. Rutten flyttar ingenting och bär samma
 * behörighet som flytten; svaret är `{widens, names?}`, där `names` bara
 * kommer med för ägarkontot.
 *
 * Ett misslyckat anrop — nätet, en gammal flik, ett oväntat svar — behandlas
 * som `widens: true` utan namn: väljaren visar då texten för övriga och
 * frågar en gång för mycket i stället för att flytta tyst.
 */
async function checkMoveAudience(node, fromParent) {
    const params = new URLSearchParams();
    params.set('to_parent', node === null ? '' : node.ulid);

    if (fromParent !== null && fromParent !== undefined) {
        params.set('from_parent', fromParent);
    }

    try {
        const response = await fetch(`/containers/${props.container.ulid}/items/${props.item.ulid}/move/audience?${params.toString()}`, {
            headers: { Accept: 'application/json' },
        });

        return response.ok ? await response.json() : { widens: true };
    } catch {
        return { widens: true };
    }
}

function goEdit() {
    router.visit(editUrl.value);
}

function destroy() {
    router.delete(`/containers/${props.container.ulid}/items/${props.item.ulid}`, {
        onStart: () => { pending.value = true; },
        onFinish: () => {
            pending.value = false;
            confirmOpen.value = false;
        },
    });
}

/*
 * Stjärnan (issue 105). En VÄXLING: POST märker itemet, DELETE tar bort
 * markeringen, och båda svarar `back()` med en flash-kod. `preserveScroll`
 * håller kvar läsaren där hon stod — ett klick på stjärnan är ingen
 * navigering, och svaret är ändå samma sida.
 *
 * Adressen är itemets, och markeringen är användarens egen: den som stjärnan
 * tillhör är den inloggade, aldrig en propp i kroppen (samma regel som
 * `account` i de andra skrivningarna — servern läser subjektet ur sessionen).
 *
 * `favoritePending` är stjärnans eget vänteläge, samma mönster som `pending`
 * för raderingen (issue 68a § Beslut 4 och 5): knappen är stängd medan
 * servern svarar, så ett dubbelklick inte blir två skrivningar. Servern tål
 * dem ändå — paret `(user_id, item_id)` är unikt — men en knapp som svarar
 * på det första klicket är ärligare än en som tiger.
 */
const favoritePending = ref(false);

function toggleFavorite() {
    const url = `/containers/${props.container.ulid}/items/${props.item.ulid}/favorite`;
    const options = {
        preserveScroll: true,
        onStart: () => { favoritePending.value = true; },
        onFinish: () => { favoritePending.value = false; },
    };

    if (props.isFavorite) {
        router.delete(url, options);
    } else {
        router.post(url, {}, options);
    }
}
</script>

<template>
    <Head :title="item.name" />

    <!--
        Trepanelslayouten (issue 103, 181 · [[ADR-0042 Designsystemet]]
        § Beslut och [[ADR-0041 Itemets vy]] § Beslut): strukturen till
        vänster, itemet i mitten, kartan till höger — allt inuti containerns
        ram, som i `docs/Design/struktur - item.jpeg`.

        Under `lg:` staplas panelerna i dokumentordningen: strukturen
        först, itemet sedan. Strukturen blir där en utfällbar rad, hopfälld
        från början — se ItemStructurePanel.vue — och aldrig en egen sida: en
        andra sida hade varit bildens globala navigering, som är avvisad två
        gånger. Kartan har ingen egen rad där: den står på översikten
        (ADR-0068 § 5, punkt 5).

        **`lg:` och uppåt — tre spår** (`panelGridClass`):
        `minmax(16rem,20rem) minmax(0,1fr) minmax(18rem,24rem)`, alltså
        struktur, item, karta. Sidopanelerna har ett golv och ett tak i
        rem i stället för en andel: strukturträdets längsta rad bestämmer
        golvet, kartans teckenförklaring taket, och itemet tar resten. En
        andel hade krympt trädet under läsbarhet på en smalare skärm och
        låtit itemet svälla på en bredare. En hopfälld sidopanel är en list
        på `2.75rem`, och itemet tar utrymmet.

        `min-w-0` behövs för att en lång rad i itemet ska brytas i stället
        för att tvinga ut kolumnen — samma skäl som ContainerLayouts egen
        slot bär den.
    -->
    <div class="grid grid-cols-1 gap-6" :class="panelGridClass">
        <ItemStructurePanel
            :nodes="structure"
            :container-ulid="container.ulid"
            :active-trail="activeTrail"
            :collapsed="structureCollapsed"
            :expand-all="structureExpandAll"
            @toggle="toggleStructurePanel"
            @toggle-expand-all="toggleStructureExpandAll"
        />

        <div class="min-w-0">
            <!--
                Brödsmulan (issue 95): vägen från roten ned till itemet, den
                aktuella förekomsten. Sista ledet är itemet självt, alltså ingen
                länk — rubriken strax under säger samma namn. Sista ledet bär
                `aria-current="page"`, och <nav> bär sitt namn ur `lang/`:
                `breadcrumb` är ordet för ytan, inte för någon av förekomsterna.
            -->
            <nav
                :aria-label="t('item.show.breadcrumb')"
                class="mb-2 text-sm text-ink-muted"
            >
                <ol class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <!--
                        Första ledet är containerns namn (issue 331 · ADR-0068
                        § 3) och leder till itemfliken.
                    -->
                    <li class="flex items-center gap-2">
                        <Link
                            :href="`/containers/${container.ulid}/items`"
                            class="inline-flex min-h-11 items-center font-medium text-accent hover:underline"
                        >
                            {{ container.name }}
                        </Link>

                        <span v-if="currentPath" aria-hidden="true">›</span>
                    </li>

                    <template v-if="currentPath">
                        <li
                            v-for="(node, index) in currentPath.nodes"
                            :key="`${node.ulid}-${index}`"
                            class="flex items-center gap-2"
                        >
                            <Link
                                v-if="index < currentPath.nodes.length - 1"
                                :href="pathHref(currentPath.nodes.slice(0, index + 1))"
                                class="inline-flex min-h-11 items-center font-medium text-accent hover:underline"
                            >
                                {{ node.name }}
                            </Link>
                            <span v-else aria-current="page">{{ node.name }}</span>

                            <span v-if="index < currentPath.nodes.length - 1" aria-hidden="true">›</span>
                        </li>
                    </template>
                </ol>
            </nav>

            <!--
                Rubriken och stjärnan (issue 105) på samma rad: namnet är
                vad läsaren söker, och markeringen hör till itemet och inte
                till någon av handlingarna i raden under. `items-start` och
                inte `items-center`, så att en rubrik som bryts över två
                rader behåller stjärnan i höjd med den första.

                Stjärnan är en VÄXLING och ingen länk: `aria-pressed` bär
                tillståndet, och den tillgängliga namnens text säger vad
                ett tryck GÖR — *Add to favourites* eller *Remove from
                favourites* ur `lang/` — så den flippar med tillståndet.
                Fyllningen är en form och inte bara en färg (fylld stjärna
                mot kontur), så markeringen syns också utan färgseende.

                Färgen kommer ur en ROLL och inte ur en färgkod
                ([[ADR-0042 Designsystemet]] § Beslut): `text-accent` när
                itemet är märkt, `text-ink-subtle` när det inte är det.
                Vill designern ha en annan ton är det en rad i `app.css`,
                inte ett svep genom komponenterna.

                Fokusringen får aldrig tas bort — samma
                `focus-visible:ring-focus` som UiButton bär, för fokuset
                sätts av en tabb och inte av kod.
            -->
            <!--
                Rubrik och knappar (M184): raden är sin egen container, och
                knapparna ligger under rubriken tills det finns plats för dem
                bredvid. Det är kolumnens bredd som avgör och inte skärmens —
                mittkolumnen är bara 400 px på 1440 px. Ett ord som ändå är för
                långt bryts.
            -->
            <div class="@container">
                <div class="flex flex-col items-start gap-3 @xl:flex-row @xl:justify-between @xl:gap-4">
                <div class="flex min-w-0 items-start gap-3">
                    <!--
                        Omslagets miniatyr när itemet har ett omslag med
                        `thumb`, annars itemets egen ikon i storleken 24
                        (issue 303 · [[ADR-0060 Itemets ikon]] § 6 och 9, och
                        issue 331). Ett item utan ikon ritar den neutrala i
                        samma storlek, så att rubriken står på samma plats.
                        Miniatyren är pynt bredvid namnet, alltså tom alt-text.
                    -->
                    <img
                        v-if="thumbUrl"
                        :src="thumbUrl"
                        alt=""
                        class="h-12 w-12 shrink-0 rounded-control object-contain"
                    >
                    <ItemIcon
                        v-else
                        :name="item.icon"
                        :color="item.icon_color"
                        :size="24"
                        tile
                        class="shrink-0"
                    />

                    <div class="min-w-0">
                        <h1 class="text-2xl font-semibold [overflow-wrap:anywhere]">{{ item.name }}</h1>

                        <!--
                            Kategorin och taggarna som chips under namnet
                            (ADR-0068 § 3). Ett item utan taggar säger det i en
                            mening, och bara med `can.update` följer länken dit
                            taggarna sätts (§ 7).
                        -->
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <span
                                v-if="categoryName"
                                class="rounded-control bg-surface-sunken px-2 py-0.5 text-xs text-ink-muted"
                            >
                                {{ categoryName }}
                            </span>

                            <ItemTagList v-if="item.tags.length > 0" :tags="item.tags" />

                            <p v-else class="text-sm text-ink-muted">
                                {{ t('item.show.tags_empty') }}
                                <Link
                                    v-if="can.update"
                                    :href="editUrl"
                                    class="ml-1 font-medium text-accent hover:underline"
                                >
                                    {{ t('item.show.tags_add') }}
                                </Link>
                            </p>
                        </div>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <button
                        type="button"
                        :aria-pressed="isFavorite ? 'true' : 'false'"
                        :aria-label="isFavorite ? t('item.show.favorite_remove') : t('item.show.favorite_add')"
                        :disabled="favoritePending"
                        class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-control outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 disabled:opacity-50"
                        :class="isFavorite ? 'text-accent' : 'text-ink-subtle'"
                        @click="toggleFavorite"
                    >
                        <UiIcon
                            name="favorite"
                            :size="24"
                            class="h-6 w-6"
                            :class="isFavorite ? 'fill-current' : ''"
                        />
                    </button>

                    <UiButton v-if="can.update" @click="goEdit">
                        {{ t('item.edit.action') }}
                    </UiButton>

                    <ItemActionMenu
                        :can-create="can.create"
                        :can-delete="can.delete"
                        :can-move="can.update"
                        :can-binder="binderAvailable"
                        :create-href="createChildUrl"
                        @trash="askDestroy"
                        @move="askMove"
                        @binder="askBinder"
                    />
                </div>
            </div>
            </div>

            <!--
                Flyttväljaren (issue 345): ParentPicker i flyttläget. Ritas bara
                för den som får ändra itemet — `moveStructure` är annars null.
            -->
            <ParentPicker
                v-if="moveStructure !== null"
                move
                :open="moveOpen"
                :container-name="container.name"
                :structure="moveStructure"
                :can-create-root="moveCanCreateRoot"
                :item-ulid="item.ulid"
                :item-name="item.name"
                :parents="itemParents"
                :error="moveError"
                :pending="movePending"
                :trigger="moveTrigger"
                :check="checkMoveAudience"
                @choose="move"
                @close="moveOpen = false"
            />

            <BinderItemDialog
                v-if="binderAvailable"
                :open="binderOpen"
                :container-ulid="container.ulid"
                :item="binderItem"
                :trigger="binderTrigger"
                @close="binderOpen = false"
            />

            <UiConfirmDialog
                :open="confirmOpen"
                :heading="t('item.destroy.confirm_heading', { name: item.name })"
                :body="t('item.destroy.confirm_body', { name: item.name, days: TRASH_DAYS })"
                :confirm-label="t('item.destroy.action')"
                tone="danger"
                :pending="pending"
                :trigger="destroyTrigger"
                @confirm="destroy"
                @cancel="confirmOpen = false"
            />

            <!--
                Förekomstpanelen under `lg:` (issue 95, 633 och 335 ·
                ItemPlacementsPanel.vue). Under brytpunkten är högerkolumnen
                dold, och panelen ritas därför en gång till här i
                mittenkolumnen — samma mönster och samma skäl som kartan,
                som står i högerpanelen från `lg:` och på översikten
                (FokuskartaTest). Samma yta två gånger på samma skärm
                hade varit samma väg två gånger, och därför bär den här
                kopian `lg:hidden` (utom när kartan är hopfälld).

                Villkoret — itemet ska ha MER än en förekomst — bor i
                panelen och inte här: anroparen ritar den två gånger och
                ska inte behöva komma ihåg samma regel på två ställen.
            -->
            <ItemPlacementsPanel
                :class="mapCollapsed ? 'mt-6' : 'mt-6 lg:hidden'"
                :paths="paths"
                :path-href="pathHref"
            />

            <!--
                Flikraden (issue 102). `label` är tablistens tillgängliga namn och
                är itemets namn — samma namn rubriken ovanför bär, och det som
                säger vilket item raden hör till (issue 100, samma val som
                containerns layout gör).

                **Raden fastnar överst** ([[ADR-0068 Itemets sida och
                skapandet]] § Tillägg 2026-12-18): `sticky top-0` fäster den mot
                fönstrets överkant när man scrollat förbi den, eftersom skalets
                topprad är `relative` och ingen förälder har `overflow`.
                `bg-surface` är sidans bakgrundsfärg, så innehållet bakom inte
                syns genom raden — radens egen underkant är en gradient och
                ligger som bakgrundsbild ovanpå.

                **Ankaret före raden är noll högt** och rullar med sidan: en
                sticky rads egen `getBoundingClientRect()` visar den fastnade
                platsen, inte var raden hör hemma. `useTabAnchor` läser
                ankarets topp vid ett flikbyte: står raden kvar på sin plats rör
                sig sidan inte (`preserve-scroll`), och är ankaret ovanför
                fönstret scrollas raden till toppen innan den nya fliken
                hämtas.
            -->
            <div ref="tabAnchor" aria-hidden="true" class="mt-8" />

            <UiTabs
                class="sticky top-0 z-20 bg-surface"
                :tabs="tabs"
                :label="item.name"
                preserve-scroll
            />

            <!--
                Panelerna ligger i en yta som är minst en fönsterhöjd hög
                ([[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-18):
                en kort flik kan annars inte scrollas så långt att flikraden
                når toppen, och då hade den fastnade raden hamnat mitt på
                sidan. Panelerna själva är oförändrade.
            -->
            <div class="min-h-dvh">
            <!--
                Översikten ([[ADR-0068 Itemets sida och skapandet]] § 5):
                bilden och fältrutnätet, beskrivningen, snabbåtgärderna, den
                pågående utlåningen, anteckningen och till sist
                händelsepanelen med länken till historiken.

                **Fälten bor i `ItemFieldGrid`** och beskrivningen under dem.
                Det finns ingen rubrik *Quick facts* och ingen länk *Show all
                fields*: varje ifyllt fält står här, och informationsfliken
                är borta. Ingen sektion listar fler än fem rader.

                Ett item utan fält, beskrivning, anteckning och aktivitet är
                oskrivet och inte trasigt, och raden i stället för innehållet
                säger vilket: fliken är den första en läsare möter, och en
                tom panel där hade sagt att sidan är sönder. Åtgärden *Edit*
                visas bara för den som får ändra.
            -->
            <section v-if="activeTab === 'overview'" class="mt-8 space-y-8">
                <!--
                    Omslagsbilden och fälten (issue 307, ADR-0068 § 5): bilden
                    till vänster och fältrutnätet med beskrivningen under det
                    till höger från `md:`, och bilden ovanför under `md:`.
                    Utan bild ritas ingen bildruta och spalten tar hela
                    bredden — flexraden har då bara ett barn.
                -->
                <div class="flex flex-col gap-6 md:flex-row md:items-start">
                    <ItemOverviewCover
                        v-if="cover"
                        :cover="cover"
                        :alt="item.name"
                        class="md:w-64 md:shrink-0"
                    />
                    <div class="flex min-w-0 flex-col gap-6 md:flex-1">
                        <ItemFieldGrid :item="item" :locale="formatLocale" :category-name="categoryName" :container-ulid="container.ulid" :timezone="page.props.timezone" :editable="can.update" :pending-field="fieldPending" :error="fieldError" @toggle="saveBooleanField" />
                        <!--
                            Beskrivningen ritas i sin helhet, alltså med
                            länkarna (M134 · issue 649 · [[ADR-0120 Länkar
                            mellan items i fler fält]] § 4): `ItemResource` bär
                            kartan `item_links`, och `LinkedText.vue` delar
                            texten i segment utan `v-html`. En länk läsaren får
                            öppna blir en länk i samma flik; en länk till ett
                            item hon inte når ritas struken. `whitespace-pre-line`
                            står kvar på stycket, som förut.
                        -->
                        <p v-if="item.description" class="whitespace-pre-line text-ink"><LinkedText
                            :text="item.description"
                            :links="item.item_links ?? {}"
                            class="[&_a]:text-accent [&_a]:underline"
                        /></p>
                    </div>
                </div>

                <ItemQuickActions :create="create" />

                <!--
                    Den pågående utlåningen (ADR-0068 § 5, punkt 4): en rad med
                    låntagare och återlämningsdatum, bara när itemet är utlånat.
                    Flaggan för försening är serverns, aldrig klientens
                    jämförelse. Raden leder till utlåningsfliken.
                -->
                <Link
                    v-if="openLoan"
                    :href="tabs.find((tab) => tab.key === 'loans').href"
                    preserve-scroll
                    class="flex min-h-11 flex-wrap items-center gap-x-4 gap-y-1 rounded border border-border bg-surface px-4 py-3 text-sm"
                >
                    <span class="font-medium text-ink">{{ t('item.loan.borrowed_by', { name: openLoan.borrower_name }) }}</span>
                    <span class="text-ink-muted">
                        {{ openLoan.due_at ? t('item.loan.due_at', { date: formatDateOnly(openLoan.due_at, formatLocale) }) : t('item.loan.no_due_at') }}
                    </span>
                    <span v-if="openLoanOverdue" class="font-medium text-danger">{{ t('item.loan.overdue') }}</span>
                </Link>

                <!--
                    Kartan i sin smala form, bara under `lg:` (issue 335 ·
                    ADR-0068 § 5, punkt 5): mellan den pågående utlåningen
                    och anteckningarna. Från `lg:` står den i högerpanelen och
                    översikten ritar ingen — relationerna visas en gång på
                    varje bredd. Panelen här har ingen hopfällningsknapp.
                -->
                <ItemMapPanel
                    class="lg:hidden"
                    :map="itemMap"
                    :statuses="itemMapStatuses"
                    :container-ulid="container.ulid"
                    :overflow-href="mapFocusHref"
                />

                <!--
                    Anteckningen (M42 · issue 325 · [[ADR-0066 Itemets
                    anteckning]] § 3–8): den ritade Markdown-HTML:en i
                    läsläget, och det redigerbara fältet för den som har
                    `update`. Komponenten äger sin egen sparning och sin egen
                    statusrad; vyn skickar itemet, HTML:en, grinden och
                    rutten.
                -->
                <ItemNotes
                    :item="item"
                    :notes-html="notesHtml"
                    :can-edit="can.update"
                    :update-url="notesUrl"
                />

                <ItemBacklinks :backlinks="backlinks" :container-ulid="container.ulid" />

                <p v-if="overviewEmpty" class="text-sm text-ink-muted">
                    {{ t('item.show.overview_empty') }}
                    <Link
                        v-if="can.update"
                        :href="editUrl"
                        class="ml-1 inline-flex min-h-11 items-center font-medium text-accent hover:underline"
                    >
                        {{ t('item.edit.action') }}
                    </Link>
                </p>

                <!--
                    Händelsepanelen (issue 213): itemets fem senaste
                    händelser, sist i översiktspanelen. Mittkolumnen syns på
                    alla bredder — högerkolumnen är `hidden md:block` och
                    fick därför inte panelen. `docs/Design/struktur -
                    item.jpeg` ritar ingen aktivitetspanel; panelen kom
                    efter testarnas fynd 2026-10-03.

                    Proppen finns bara på översikten (`events !== null`) —
                    se ItemController::show() och `events`-proppen ovan.
                -->
                <ItemActivityPanel v-if="events !== null" :events="events" />
                <Link
                    v-if="events !== null && historyHref !== null"
                    :href="historyHref"
                    preserve-scroll
                    class="-mt-4 inline-flex min-h-11 items-center text-sm font-medium text-accent hover:underline"
                >
                    {{ t('item.show.activity_all') }}
                </Link>
            </section>

            <!-- Bilagorna (issue 60 § Beslut 1): itemets innehåll och inte en egen
                 vy. `container.account` är containerns ägarkonto — sektionens
                 förval när användaren är medlem i det. -->
            <div
                v-if="activeTab === 'attachments' && creationUploadFailed"
                role="alert"
                class="mb-4 rounded-control border border-danger p-3 text-body text-danger"
            >
                <p class="font-medium">{{ t('item.create.image_failed') }}</p>
                <p v-if="creationFailure.message">{{ creationFailure.message }}</p>
            </div>

            <ItemAttachmentSection
                v-if="activeTab === 'attachments'"
                :start-open="startOpen"
                :container-ulid="container.ulid"
                :item-ulid="item.ulid"
                :attachments="attachments"
                :descendant-attachments="descendantAttachments"
                :include-children="includeChildren"
                :variants="variants"
                :inline-enabled="inlineEnabled"
                :max-upload-bytes="maxUploadBytes"
                :container-account="container.account"
                :container-is-inbox="containerIsInbox"
                :cover-ulid="cover?.ulid ?? null"
                :can="can"
            />

            <!--
                Uppgifterna (M24 · issue 227): förekomsterna på itemet och —
                med reglaget på — ättlingarna, i samma grupper och med samma
                rad som containerns flik (se ScheduleListSection.vue).
                Regellistan med pausa, redigera och radera bor på schemats
                egen sida sedan issue 226, dit radens titel länkar.
            -->
            <ScheduleListSection
                v-if="activeTab === 'schedules'"
                :start-open="startOpen"
                :container-ulid="container.ulid"
                :item-ulid="item.ulid"
                :groups="itemTasks.groups"
                :completed="itemTasks.completed"
                :include-children="includeChildren"
                :can="can"
            />

            <!--
                Utlåningen (issue 67a § Beslut 2): den öppna utlåningen överst,
                historiken under. Sektionen får `today` — serverns datum — och
                `openLoanOverdue` från detaljvyns props och jämför aldrig något
                datum själv; se ItemLoanSection.vue.

                Den har ingen flik i bilden (issue 102) och får en ändå: itemets
                enda status en annan medlem behöver se på en sekund får inte
                försvinna i en omfördelning, och en yta ingen hittar är samma sak
                som en yta som inte finns.
            -->
            <ItemLoanSection
                v-if="activeTab === 'loans'"
                :container-ulid="container.ulid"
                :item-ulid="item.ulid"
                :open-loan="openLoan"
                :open-loan-overdue="openLoanOverdue"
                :loan-history="loanHistory"
                :descendant-open-loans="descendantOpenLoans"
                :descendant-loan-history="descendantLoanHistory"
                :include-children="includeChildren"
                :today="today"
                :can="can"
            />

            <!--
                Kostnaderna (issue 168 · [[ADR-0050 Desktopdesignen]] § 8):
                itemets rader, nyast först, och formuläret som lägger till,
                ändrar och tar bort dem. Sektionen får `costs`,
                `costDefaults` och `can` ur detaljvyns props — och hämtar
                leverantörslistan själv med en partiell omladdning när
                formuläret ritas, se ItemCostSection.vue.

                Serverns regler är API:ets, och skrivningarna går mot
                App\Http\Controllers\ItemTransactionController. Rubriken är samma
                ord som flikens etikett, så raden och ytan under den inte
                kan säga olika saker.
            -->
            <ItemCostSection
                v-if="activeTab === 'costs'"
                :start-open="startOpen"
                :container-ulid="container.ulid"
                :item-ulid="item.ulid"
                :costs="costs"
                :descendant-costs="descendantCosts"
                :include-children="includeChildren"
                :cost-totals="costTotals"
                :cost-defaults="costDefaults"
                :can="can"
            />

            <!--
                Historiken (issue 116 · [[ADR-0043 Tre loggar]]
                § Händelseloggen): itemets rader, nyast först, ur
                `history`-proppen — som servern BARA skickar när den här
                fliken är aktiv. Raderna är desamma som containerns
                historikflik visar för itemet, genom samma läsregel (issue
                108): en gäst ser sina egna rader här och ägaren allas.

                Raden formulerar sig själv i HistoryRow.vue — meningen, de
                två ersättarna och datumet ur `lang/` — och den här panelen
                ritar bara listan. Rubriken är samma ord som flikens
                etikett, så raden och ytan under den inte kan säga olika
                saker.

                Ett item utan rader är inte trasigt: `audit_log` börjar
                tomt och fylls av det som händer, och raden i stället för
                listan säger vilket — samma val som översiktsfliken gör.
            -->
            <section v-if="activeTab === 'history'" class="mt-8">
                <!--
                    *Earlier versions* (issue 413 · [[ADR-0088
                    Versionshistorik för items]] Riktning 5): itemets sparade
                    versioner överst på fliken, nyast först. Avsnittet ritar
                    ingenting när listan är tom eller historiken är avstängd —
                    servern skickar `versions` bara när fliken är aktiv och en
                    tom lista när taket är noll.
                -->
                <ItemVersionSection
                    v-if="versions !== null"
                    :versions="versions"
                    :item="item"
                    :can="can"
                    :container="container"
                    :categories="categories"
                    :item-cover="itemCover"
                    :restored-skipped="restoredSkipped"
                />

                <h2 class="text-sm font-medium text-ink-muted">{{ t('audit.history.heading') }}</h2>

                <UiEmptyState v-if="history.length === 0" class="mt-2">
                    {{ t('audit.history.empty') }}
                </UiEmptyState>

                <ul v-else class="mt-2">
                    <HistoryRow v-for="row in history" :key="row.ulid" :row="row" />
                </ul>
            </section>
            </div>
        </div>

        <!--
            Kartans plats (issue 156, 181, 335): kartan i högerpanelen från
            `lg:`. Under `lg:` är panelen dold med flit — där står kartan på
            översikten (ADR-0068 § 5), och samma karta två gånger på samma
            skärm hade varit samma nod två gånger.

            Strukturen, itemet och kartan står i samma ordning i källan på
            varje bredd ([[ADR-0041 Itemets vy]] § Beslut), och
            tangentbordsordningen följer den. Spåren sätts av rutnätet
            (`panelGridClass`), som också håller de hopfällda listerna.
            Kartan får ingen egen höjdberäkning: ItemMap växer med sitt
            innehåll, och den smalare kolumnen bryter rader i stället för att
            klippa.

            Förekomstpanelen följer med kartans kolumn. Är kartan hopfälld är
            kolumnen en list utan plats för den, och panelen ritas då i
            mittenkolumnen i stället — aldrig på båda ställena.
        -->
        <div class="hidden min-w-0 lg:block">
            <ItemMapPanel
                :map="itemMap"
                :statuses="itemMapStatuses"
                :container-ulid="container.ulid"
                :overflow-href="mapFocusHref"
                collapsible
                :collapsed="mapCollapsed"
                @toggle="toggleMapPanel"
            />

            <!--
                Förekomstpanelen från `lg:` (issue 633 ·
                `docs/Design/struktur - item.jpeg`, panelen under kartan):
                samma vägar som brödsmulan visar en av, med den aktuella
                utmärkt. Raderna kommer i serverns ordning och sorteras
                aldrig här — för samma användare står brödsmulan och
                panelen därför alltid i samma ordning (issue 57a § Beslut 8).
            -->
            <ItemPlacementsPanel
                v-if="! mapCollapsed"
                class="mt-6"
                :paths="paths"
                :path-href="pathHref"
            />
        </div>
    </div>
</template>
