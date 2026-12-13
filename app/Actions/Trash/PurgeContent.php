<?php

namespace App\Actions\Trash;

use App\Actions\Attachment\PurgeAttachment;
use App\Models\Attachment;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemLink;
use App\Models\ItemTransaction;
use App\Models\Loan;
use App\Models\Schedule;
use App\Models\Tag;
use App\Support\Usage\MetadataLedger;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Gallrar innehåll ur papperskorgen — den enda vägen till permanent radering
 * av mjukraderat innehåll (issue 20b). Varje metod tar en rad som redan fått
 * beskedet att den ska bort och lämnar databasen konsistent; den som anropar
 * (App\Console\PurgesExpiredTrash, 20c, issue 28) väljer vad som gallras och
 * ser till att retentionen har passerats — Actionen är verktyget, inte
 * grinden, precis som PurgeAttachment.
 *
 * Fyra publika metoder, en per typ (Beslut 2): `attachment()`, `item()`,
 * `category()`, `tag()` — och sedan issue 417 `field()`. Varje metod kapslar
 * sitt arbete i en transaktion — ett delvis genomfört item får aldrig lämnas
 * kvar med bilagor borta.
 *
 * Främmande nycklar är RESTRICT genomgående ([[Datamodell – översikt]]), så
 * ordningen är inte en detalj: bilagorna och pivotraderna måste bort före
 * itemet, pekarna in i en kategori måste nollställas före kategorin. Gör man
 * det i fel ordning faller gallringen på ett främmandenyckelfel varje natt.
 *
 * En bilaga gallras ALLTID genom PurgeAttachment (Beslut 3), aldrig med en
 * egen forceDelete: den Actionen minskar stored_file.reference_count och
 * sätter purge_after när räknaren når noll. En andra väg förbi den vore den
 * dubbla sanning som [[ADR-0006 Innehållsadresserad lagring]] varnar för —
 * räknaren och bytena glider isär och antingen läcker lagring för alltid
 * eller raderar bytes någon annan fortfarande äger.
 */
class PurgeContent
{
    public function __construct(
        private readonly PurgeAttachment $purgeAttachment,
    ) {}

    /**
     * Gallrar en bilaga. Hela poängen är delegationen: det här är den enda
     * väg som går genom PurgeAttachment (Beslut 3), som minskar räknaren och
     * markerar bytena för fysisk radering — den här metoden vet inget om
     * varken raden eller räknaren.
     *
     * Metoden tar vilken bilaga som helst och behövde därför ingen ändring när
     * `item_id` blev nullbar (issue 158): en containerbilaga — containerns
     * bild — gallras genom SAMMA väg. Det som skiljer är vem som anropar:
     * `item()` nedan når bara bilagor med ett item, och containerns bild tas
     * av App\Actions\Trash\PurgeContainer, som letar på `container_id`.
     */
    public function attachment(Attachment $attachment): void
    {
        $this->purgeAttachment->handle($attachment);
    }

    /**
     * Gallrar ett item med allt som hänger på det (Beslut 4). Ett item som
     * gallras finns det inget att hänga en bilaga på längre, och FK:n är
     * RESTRICT — den kan alltså inte ligga kvar. Ordningen per item:
     *
     * 1. occurrence_dependency där någon av itemets förekomster är
     *    `occurrence_id` ELLER `depends_on_occurrence_id`, hårt — en annan
     *    items förekomst kan vänta på den här, och en hasMany i en riktning
     *    hittar bara hälften (issue 256 § Beslut 1),
     * 2. schedule_occurrence för itemets scheman, hårt — tabellen har ingen
     *    `deleted_at`,
     * 3. schedule_dependency där något av itemets scheman är `schedule_id`
     *    ELLER `depends_on_schedule_id`, hårt — samma skäl som ovan,
     * 4. schedule för itemet — ÄVEN de mjukraderade, med withTrashed():
     *    relationen följer det globala scopet (issue 256 § Beslut 2),
     * 5. loan för itemet — ÄVEN de mjukraderade, med withTrashed(): samma
     *    skäl som för schemat (issue 256 § Beslut 2),
     * 6. varje bilaga på itemet — ÄVEN de som aldrig mjukraderades — genom
     *    PurgeAttachment,
     * 7. item_tag-raderna för itemet, hårt (pivoten har varken `ulid` eller
     *    `deleted_at`, issue 13b § Beslut 3),
     * 8. besöksraderna på itemet, hårt (issue 160 · [[ADR-0049 Nyligen
     *    besökta]] § Beslut): `recent_visit.item_id` är ON DELETE RESTRICT,
     *    och ett item som inte finns ska inte ha någon historik. ALLA
     *    personers rader på itemet och inte bara den som gallrar — nyckeln
     *    gäller itemet, och raden är inget innehåll att återställa,
     * 9. item_link-raderna där itemet är `from_item_id` ELLER `to_item_id`,
     *    hårt — en länk kan peka på itemet från andra hållet, och en hasMany
     *    i en riktning hittar bara hälften,
     * 10. kostnadsraderna på itemet, hårt — ÄVEN de mjukraderade, med
     *    withTrashed() (issue 45a § Beslut 10): item_transaction.item_id är
     *    ON DELETE RESTRICT, så utan den här raden skulle forceDelete på
     *    itemet falla på ett främmandenyckelfel,
     * 11. itemåtkomsterna — container_access- och invitation-raderna med
     *    `item_id` satt, hårt (issue 69). Båda kolumnerna är ON DELETE
     *    RESTRICT, och PurgeContainer::handle() gallrar items FÖRE
     *    container_access-raderna, så utan den här raden faller den
     *    nattliga gallringen på ett främmandenyckelfel varje natt utan att
     *    någon ser det. Hårt, inte `revoked_at`: historiken om vem som
     *    haft åtkomst till ett item som fysiskt inte längre finns är inte
     *    historik värd att bevara, och `audit_log` har kvar sin rad — den
     *    pekar på ULID:er som strängar och har ingen FK hit,
     * 12. forceDelete på itemet.
     *
     * **Containerbilden rörs inte här** (issue 158): den hör till containern
     * och inte till itemet, och den enda vägen till den är
     * PurgeContainer::handle() — de bilagor den här metoden når har ett
     * `item_id`.
     *
     * Lån och scheman är oberoende av varandra — ordningen dem emellan
     * spelar ingen roll — men kedjan under ett schema (förekomster och
     * beroenden före själva schemat) måste gå nedifrån och upp. Allt i EN
     * transaktion: en bilaga som hunnit bort men inte itemet vore en
     * permanent radering av innehåll som papperskorgen fortfarande lovar att
     * kunna visa.
     */
    public function item(Item $item): void
    {
        DB::transaction(function () use ($item): void {
            $itemId = $item->getKey();

            // occurrence_dependency och schedule_dependency har ingen
            // `deleted_at` och tas hårt med DB::table, som item_tag. Båda
            // riktningarna: en rad kan peka på itemets rad från andra hållet,
            // och en hasMany åt ett håll hittar bara hälften (Beslut 1).
            $itemetsForekomster = DB::table('schedule_occurrence')
                ->join('schedule', 'schedule.id', '=', 'schedule_occurrence.schedule_id')
                ->where('schedule.item_id', $itemId)
                ->select('schedule_occurrence.id');

            DB::table('occurrence_dependency')
                ->whereIn('occurrence_id', $itemetsForekomster)
                ->orWhereIn('depends_on_occurrence_id', (clone $itemetsForekomster))
                ->delete();

            // Räknaren minskas med de rader som följer med itemet (issue 1302 ·
            // ADR-0081 § 2): summan per betalare räknas fram HÄR, före
            // raderingarna, eftersom raderna inte finns kvar efteråt. Alla
            // rader räknas, mjukraderade också. Raderna tas med query builder
            // och `forceDelete()` på en byggare, så ingen modellhändelse kan
            // göra avdraget åt oss.
            //
            // `item_version` (issue 414 · ADR-0088 Riktning 6) räknas här
            // även om dess rader tas av kaskaden: FK:n är ON DELETE CASCADE
            // på `item_id`, så `forceDelete()` nedan tar dem utan en egen
            // DELETE — men bara om räknaren minskas först. Ett mjukraderat
            // item behåller sina versioner tills hit.
            MetadataLedger::releaseWhere('schedule_occurrence', fn (Builder $query) => $query->where('schedule.item_id', $itemId));
            MetadataLedger::releaseWhere('schedule', fn (Builder $query) => $query->where('schedule.item_id', $itemId));
            MetadataLedger::releaseWhere('loan', fn (Builder $query) => $query->where('loan.item_id', $itemId));
            MetadataLedger::releaseWhere('item_transaction', fn (Builder $query) => $query->where('item_transaction.item_id', $itemId));
            MetadataLedger::releaseWhere('item_version', fn (Builder $query) => $query->where('item_version.item_id', $itemId));
            MetadataLedger::releaseWhere('item', fn (Builder $query) => $query->where('item.id', $itemId));

            // Förekomsterna måste bort före schemat — schedule_occurrence
            // pekar på schedule med ON DELETE RESTRICT. Delfrågan tar med
            // även mjukraderade scheman: DB::table känner inga globala scopet.
            DB::table('schedule_occurrence')
                ->whereIn('schedule_id', DB::table('schedule')->where('item_id', $itemId)->select('id'))
                ->delete();

            $itemetsScheman = DB::table('schedule')->where('item_id', $itemId)->select('id');

            DB::table('schedule_dependency')
                ->whereIn('schedule_id', $itemetsScheman)
                ->orWhereIn('depends_on_schedule_id', (clone $itemetsScheman))
                ->delete();

            // withTrashed() — ett schema som mjukraderats syns inte genom
            // relationen annars, och det måste med (Beslut 2). Samma mönster
            // som kostnadsraderna nedan.
            Schedule::withTrashed()->where('item_id', $itemId)->forceDelete();

            // withTrashed() — samma skäl som för schemat: en mjukraderad
            // utlåning ska också bort (Beslut 2).
            Loan::withTrashed()->where('item_id', $itemId)->forceDelete();

            // withTrashed() — bilagor som mjukraderats syns inte annars, och
            // de måste med (Beslut 4). Relationen följer också det globala
            // scopet, så uppslaget görs som en egen fråga.
            foreach (Attachment::withTrashed()->where('item_id', $itemId)->get() as $bilaga) {
                $this->purgeAttachment->handle($bilaga);
            }

            DB::table('item_tag')->where('item_id', $itemId)->delete();

            // Besöksraderna (issue 160 · [[ADR-0049 Nyligen besökta]]
            // § Beslut): `recent_visit.item_id` är ON DELETE RESTRICT, och
            // utan den här raden faller forceDelete nedan på ett
            // främmandenyckelfel. Hårt och inte mjukt — raden är inget
            // innehåll att återställa. Alla personers rader på itemet, inte
            // bara den som gallrar: nyckeln gäller itemet.
            //
            // Den här raden bär också containerns gallring: PurgeContainer
            // går genom den här metoden för varje item med `withTrashed()`,
            // så en rensad container tar sina besöksrader med sig utan att
            // PurgeContainer behöver veta att tabellen finns.
            DB::table('recent_visit')->where('item_id', $itemId)->delete();

            // withTrashed + forceDelete: ett gallrat item lämnar inga rader
            // alls, inte heller mjukraderade (ADR-0097 Beslut 5).
            ItemLink::withTrashed()
                ->where(fn ($query) => $query->where('from_item_id', $itemId)->orWhere('to_item_id', $itemId))
                ->forceDelete();

            // withTrashed() — en kostnadsrad som mjukraderats syns inte
            // annars, och den måste med (issue 45a § Beslut 10). Rader som
            // följer med ett mjukraderat item i papperskorgen har ofta
            // deleted_at satt.
            ItemTransaction::withTrashed()->where('item_id', $itemId)->forceDelete();

            // Itemåtkomsterna (issue 69): båda kolumnerna är ON DELETE
            // RESTRICT, och ett item som har — eller har haft — en
            // itemåtkomst går annars inte att forceDelete:a. Hårt, inte
            // `revoked_at`, se docblocken.
            DB::table('container_access')->where('item_id', $itemId)->delete();
            DB::table('invitation')->where('item_id', $itemId)->delete();

            // Issue 417: ett items egna fält följer itemet och gallras med
            // det ([[ADR-0089 Egna fält på items]] § Riktning 2 och 3),
            // och dess värden — både i egna och i containerns fält — likaså.
            // Räknaren minskas FÖRE raderingarna, som för de andra
            // tabellerna: `forceDelete()` på en byggare och `DB::table()`
            // känner inga modellhändelser.
            MetadataLedger::releaseWhere('item_field_value', fn (Builder $query) => $query->where('item.id', $itemId));
            MetadataLedger::releaseWhere('item_field_point', fn (Builder $query) => $query->where('item.id', $itemId));
            MetadataLedger::releaseWhere('item_field', fn (Builder $query) => $query->where('item_field.item_id', $itemId));

            DB::table('item_field_point')->where('item_id', $itemId)->delete();
            DB::table('item_field_value')->where('item_id', $itemId)->delete();
            DB::table('item_field')->where('item_id', $itemId)->delete();

            $item->forceDelete();
        });
    }

    /**
     * Gallrar en kategori genom att först nollställa pekarna in i sig
     * (Beslut 5): `item.category_id` och `category.parent_id` är båda
     * nullbara och RESTRICT, så ingendera kan peka på en borta kategori.
     * Båda uppslagen tar med mjukraderade rader — underkategorin som ligger
     * i papperskorgen med en förälder som gallras blir rotkategori, och ett
     * mjukraderat item tappar sin kategorikoppling precis som ett levande.
     *
     * Kategorin har då legat raderad i 30 dagar och har i praktiken redan
     * varit osynlig för de items som pekade på den. Alternativet — att vägra
     * gallra så länge något pekar — ger en papperskorg som aldrig töms.
     */
    public function category(Category $category): void
    {
        DB::transaction(function () use ($category): void {
            $categoryId = $category->getKey();

            Item::withTrashed()
                ->where('category_id', $categoryId)
                ->update(['category_id' => null]);

            Category::withTrashed()
                ->where('parent_id', $categoryId)
                ->update(['parent_id' => null]);

            MetadataLedger::releaseWhere('category', fn (Builder $query) => $query->where('category.id', $categoryId));

            $category->forceDelete();
        });
    }

    /**
     * Gallrar en tagg (Beslut 6). `item_tag`-pivotraderna tas hårt, sedan
     * forceDelete på taggen. Kopplingarna i `item_transaction_tag`
     * försvinner genom ON DELETE CASCADE (ADR-0124 § 6).
     */
    public function tag(Tag $tag): void
    {
        DB::transaction(function () use ($tag): void {
            MetadataLedger::releaseWhere('tag', fn (Builder $query) => $query->where('tag.id', $tag->getKey()));

            DB::table('item_tag')->where('tag_id', $tag->getKey())->delete();

            $tag->forceDelete();
        });
    }

    /**
     * Gallrar en fältdefinition med dess värden (issue 417 § 5). Värdena har
     * ingen `deleted_at` och ligger kvar medan definitionen ligger i
     * papperskorgen — de syns inte, kommer tillbaka med fältet och gallras
     * först här. Både definitionen och värdena räknas i `metadata_bytes`
     * ([[ADR-0081 All lagrad data räknas mot kvoten]] § 2), så räknaren
     * minskas FÖRE raderingarna.
     *
     * Värdena tas före definitionen: `item_field_value.item_field_id` är
     * RESTRICT i praktiken genom kaskaden, och ordningen ska vara densamma
     * oavsett vilken nyckel databasen prövar först.
     */
    public function field(ItemField $field): void
    {
        DB::transaction(function () use ($field): void {
            $fieldId = $field->getKey();

            MetadataLedger::releaseWhere(
                'item_field_value',
                fn (Builder $query) => $query->where('item_field_value.item_field_id', $fieldId),
            );
            MetadataLedger::releaseWhere(
                'item_field_point',
                fn (Builder $query) => $query->where('item_field_point.item_field_id', $fieldId),
            );
            MetadataLedger::releaseWhere(
                'item_field',
                fn (Builder $query) => $query->where('item_field.id', $fieldId),
            );

            DB::table('item_field_point')->where('item_field_id', $fieldId)->delete();
            DB::table('item_field_value')->where('item_field_id', $fieldId)->delete();

            $field->forceDelete();
        });
    }

    /**
     * Gallrar en mjukraderad relation på riktigt (ADR-0097 § 6). Raden har
     * inga barn: itemen och loggraderna rörs inte, och `audit_log` pekar på
     * ULID:er som strängar utan FK.
     */
    public function link(ItemLink $link): void
    {
        $link->forceDelete();
    }
}
