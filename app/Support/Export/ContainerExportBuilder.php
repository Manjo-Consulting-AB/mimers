<?php

namespace App\Support\Export;

use App\Actions\Access\ResolveItemScope;
use App\Actions\Audit\ListAuditEvents;
use App\Actions\Audit\PresentAuditEvents;
use App\Http\Resources\ItemVersionResource;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Container;
use App\Models\Export;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldPoint;
use App\Models\ItemFieldValue;
use App\Models\ItemLink;
use App\Models\ItemTransaction;
use App\Models\ItemVersion;
use App\Models\Loan;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\Tag;
use App\Models\User;
use App\Support\Access\ItemScope;
use App\Support\Notification\LocaleResolver;
use App\Support\Sort\NameOrder;
use App\Support\Versioning\VersionLimit;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Byggaren av en export — läser en containers innehåll och packar det till
 * en ZIP med tre delar (issue 41 § Beslut 8):
 *
 * ```
 * container.json      maskinläsbar, fullständig
 * index.html          läsbar i en webbläsare, utan Mimers
 * filer/              originalbilagorna
 * ```
 *
 * Byggaren bor i Support snarare än i jobbet (Beslut 12): jobbet är bara
 * statusmaskinen (pending → running → ready/failed), allt som faktiskt läser
 * domänens tabeller och skriver byten ligger här, så att det går att öva och
 * felsöka utan att köa ett jobb.
 *
 * ZIP:en skrivs till en `.part`-sökväg och byts namn som sista steg (Beslut
 * 13): en avbruten körning lämnar aldrig en trasig fil som `ready`. All
 * diskåtkomst går genom Storage-abstraktionen ([[ADR-0007 Fillagring hos
 * inleed]]); ZipArchive kan inte skriva till en abstraktion, så precis som
 * GD i GenerateImageDerivatives nås bytena via Storage::disk('files')->path().
 *
 * Frågorna är N+1-fria (Beslut 14): relationerna laddas med `with()` i ett
 * fast antal frågor oavsett antalet items, och item_länkarna hämtas i en
 * enda fråga för hela containern.
 *
 * Mjukraderat innehåll följer inte med: SoftDeletes' globala scope gäller
 * automatiskt genom relationerna för item, kategori, tagg, schema, lån och
 * bilaga. Papperskorgen är inte containern (Beslut 9).
 *
 * Issue 74 § Beslut 8: exporten tar med exakt det BESTÄLLAREN når.
 * Omfånget är `$export->requested_by_user_id` — raden som redan finns på
 * Export — inte den inloggade användarens vid nedladdningen och inte
 * containerägarens: jobbet körs i kön långt efter att requesten är slut, och
 * den som beställde är den enda som är definierad då.
 *
 * Filtret läggs på `$items`, EN gång, tidigt. Följdverkningarna faller ut av
 * sig själva: bilagorna, schemana och lånen hänger på itemen och följer med
 * dem, `addLinks()` villkorar redan på BÅDA ändarna
 * mot `$items` så en länk till ett dolt item följer inte med, och
 * `index.html` renderas ur samma payload. Kategorierna och taggarna i
 * payloaden är containervida listor och tas för en omfångsbegränsad
 * beställare med bara i den mån de används av de exporterade itemen — samma
 * regel som issue 73 satte för `GET /categories` och `GET /tags`, och av
 * samma skäl (issue 74 § Beslut 8).
 *
 * Klassen är inte final — testsviten byter ut build() genom en anonym
 * underklass för att öva jobbets felhantering.
 */
class ContainerExportBuilder
{
    /**
     * Relationerna en container behöver för att skrivas. `coverAttachment.
     * storedFile` eagras: containerns bild följer alltid med i ZIP:en (issue
     * 158), och en lat läsning per bilaga vore en fråga per export i stället
     * för två.
     */
    public const CONTAINER_RELATIONS = ['categories', 'tags', 'fields', 'coverAttachment.storedFile'];

    public function build(Export $export): string
    {
        $disk = Storage::disk('files');

        // `coverAttachment.storedFile` eagras: containerns bild följer alltid
        // med i ZIP:en (issue 158), och en lat läsning per bilaga vore en
        // fråga per export i stället för två.
        $container = Container::query()
            ->with(self::CONTAINER_RELATIONS)
            ->findOrFail($export->container_id);

        // Upplösningen sker här och inte i konstruktorn: `scoped()` tömmer
        // memon mellan kö-jobb, vilket är precis vad den finns till för — en
        // property hade burit en användares omfång vidare till nästa jobb i
        // samma worker (issue 74 § Beslut 10, issue 70 § Beslut 10).
        //
        // En nollställd beställare (issue 142, [[ADR-0045 Radering av konto och
        // person]] § Beslut 2) har ingen rad att lösa omfånget ur. Exporten
        // byggs då för ett tomt omfång: innehållet får aldrig bli containerns
        // hela för att beställaren försvann, och jobbet får inte falla på en
        // `User` som inte finns. Filen blir kvar utan läsare — nedladdningen
        // kräver beställaren — så det tomma svaret kostar ingenting.
        $requester = $export->requestedBy;

        $scope = $requester === null
            ? ItemScope::restricted([])
            : app(ResolveItemScope::class)->handle($requester, $container);

        $dir = 'exports/'.$container->ulid;
        $partial = $dir.'/'.$export->ulid.'.zip.part';
        $final = $dir.'/'.$export->ulid.'.zip';

        $disk->makeDirectory($dir);
        $disk->delete($partial);

        $zip = new ZipArchive;

        if ($zip->open($disk->path($partial), ZipArchive::CREATE) !== true) {
            throw new RuntimeException("Kunde inte öppna ZIP:en för skrivning ({$partial}).");
        }

        try {
            $this->addContainerTo($zip, $container, $scope, $requester, '');
        } catch (Throwable $e) {
            $zip->close();
            throw $e;
        }

        if ($zip->close() === false) {
            throw new RuntimeException("ZIP:en kunde inte stängas ({$partial}).");
        }

        $disk->move($partial, $final);

        return $final;
    }

    /**
     * Skriver en container till en öppen ZIP under `$prefix`: `container.json`,
     * `index.html` och `filer/` (issue 1701 · [[ADR-0098 Kontoexporten]] § 5).
     * `build()` anropar den med prefixet `''`, så att containerexporten är
     * byte för byte densamma; kontoexporten anropar den en gång per container
     * med `containers/<slug>-<ulid>/`. Sökvägarna i `container.json` är
     * relativa till containerns mapp (`filer/...`) oavsett prefix, så
     * `index.html` fungerar var mappen än ligger.
     *
     * `$container` ska ha {@see self::CONTAINER_RELATIONS} laddade — en
     * anropare med många containrar laddar dem i en fråga. ZIP:en öppnas och
     * stängs av anroparen; ett fel kastas vidare utan att stänga den.
     *
     * Omfånget är anroparens val: containerexporten ger beställarens,
     * kontoexporten hela containern. `$requester` styr bara språket i
     * `index.html`.
     */
    public function addContainerTo(ZipArchive $zip, Container $container, ItemScope $scope, ?User $requester, string $prefix): void
    {
        $disk = Storage::disk('files');

        // Versionerna är de som itemets flik History visar: de nyaste först och
        // högst `VersionLimit::for($container)` per item (issue 538 · ADR-0088
        // § Riktning 6). Taket 0 eagras inte alls — en eager limit på 0 är inte
        // ett säkert tomt svar — utan ger `[]`. Raderna hänger på `$items`,
        // som redan är filtrerade på beställarens omfång.
        $versionLimit = VersionLimit::for($container);

        $with = ['category', 'tags', 'attachments.storedFile', 'schedules.occurrences', 'loans', 'ownFields', 'fieldValues',
            // Seriens alla värden, i tidsordning, för container.json (issue
            // 618 · [[ADR-0115 Seriefält]] § 10 och 15). En fråga för alla
            // seriefält på itemet.
            'fieldPoints' => fn ($query) => $query->orderBy('recorded_at')->orderBy('id'),
            'transactions' => fn ($query) => $query->orderBy('incurred_on')->orderBy('id'),
            // Transaktionernas bilagor (issue 571 · ADR-0109 § Riktning 11):
            // `attachment_ulids` pekar på bilagorna i samma items
            // `attachments`, så de laddas i samma fråga per item.
            'transactions.attachments' => fn ($query) => NameOrder::orderBy($query, $requester, 'filename'),
            // `tag_ulids` (ADR-0124 § 8).
            'transactions.tags'];

        if ($versionLimit > 0) {
            $with['versions'] = fn ($query) => $query->limit($versionLimit);
        }

        $items = $container->items()
            ->inScope($scope)
            ->with($with)
            ->orderBy('id')
            ->get();

        if ($versionLimit <= 0) {
            $items->each(fn (Item $item) => $item->setRelation('versions', new Collection));
        }

        // Ett anrop för alla versioner i containern: pekarna slås upp i ett
        // fast antal frågor oavsett antalet versioner.
        ItemVersionResource::prepare($items->flatMap(fn (Item $item) => $item->versions));

        $categories = $scope->isUnrestricted()
            ? $container->categories
            : $this->categoriesUsedBy($container->categories, $items);

        $tags = $scope->isUnrestricted()
            ? $container->tags
            : $this->tagsUsedBy($container->tags, $items);

        $itemArrays = $this->buildItems($items, $container, $zip, $disk, $prefix);

        $this->addLinks($itemArrays, $items);

        $payload = $this->payload($container, $itemArrays, $categories, $tags, $this->addCover($container, $zip, $disk, $prefix));
        $payload['events'] = $this->events($container, $items, $requester);

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($json === false) {
            throw new RuntimeException('container.json kunde inte serialiseras.');
        }

        $html = $this->renderIndexHtml($requester, $container, $payload);

        $this->addEntry($zip, $prefix.'container.json', $json);
        $this->addEntry($zip, $prefix.'index.html', $html);
    }

    /**
     * Händelseloggen: containerns läsbara `audit_log`-rader för beställaren,
     * nyast först och utan tak (M111 · [[ADR-0088 Versionshistorik för
     * items]] § Tillägg 2026-11-30). Läsregeln bor i ListAuditEvents, formen i
     * PresentAuditEvents; här läggs bara `item_ulid` till — itemets ulid när
     * itemet finns bland exportens items, annars null. Utan beställare finns
     * ingen läsare, och listan är tom. Raderna läses och presenteras i bitar,
     * så antalet frågor följer antalet bitar och inte antalet rader.
     *
     * @param  Collection<int, Item>  $items
     * @return list<array<string, mixed>>
     */
    private function events(Container $container, $items, ?User $requester): array
    {
        if ($requester === null) {
            return [];
        }

        $ulidById = $items->pluck('ulid', 'id');
        $presenter = app(PresentAuditEvents::class);
        $events = [];

        foreach (app(ListAuditEvents::class)->forContainerExport($requester, $container)->chunk(500) as $chunk) {
            $logs = new Collection($chunk->values()->all());

            foreach ($presenter->handle($logs) as $index => $row) {
                /** @var AuditLog $log */
                $log = $logs[$index];
                $row['item_ulid'] = $log->item_id === null ? null : ($ulidById[$log->item_id] ?? null);
                $events[] = $row;
            }
        }

        return $events;
    }

    /**
     * Bygger item-arrayerna för container.json och skriver varje bilagas
     * byten till ZIP:en under `filer/{item-ulid}/{filnamn}` (Beslut 10).
     * Nyckeln är itemets löpnummer så att addLinks() kan hitta rätt array;
     * payload() gör om den till en lista.
     *
     * **Fälten, inte de sex kolumnerna** (issue 420 · [[ADR-0089 Egna fält på
     * items]] § Riktning 5 och 9): varje item bär `fields` med rubrik, typ och
     * värde — containerns fält först i `position`-ordning och sedan itemets
     * egna. Raderna är redan eager-laddade, så exporten förblir N+1-fri.
     *
     * @param  Collection<int, Item>  $items
     * @return array<int, array<string, mixed>>
     */
    private function buildItems($items, Container $container, ZipArchive $zip, FilesystemAdapter $disk, string $prefix): array
    {
        $itemArrays = [];

        foreach ($items as $item) {
            $usedNames = [];

            $attachments = [];

            foreach ($item->attachments as $attachment) {
                $entry = $this->attachmentEntry($attachment);

                $stored = $attachment->storedFile;

                if ($stored !== null && $disk->exists($stored->storage_path)) {
                    $filename = $this->uniqueFilename($attachment->filename, $usedNames);
                    $innerPath = 'filer/'.$item->ulid.'/'.$filename;

                    $this->addFile($zip, $disk->path($stored->storage_path), $prefix.$innerPath);

                    $entry['path'] = $innerPath;
                } else {
                    $entry['missing'] = true;
                }

                $attachments[] = $entry;
            }

            $itemArrays[$item->id] = [
                'ulid' => $item->ulid,
                'name' => $item->name,
                'description' => $item->description,
                // Den nuvarande anteckningen (ADR-0066), eller null. Versionerna
                // bär de äldre. Alltid med som nyckel.
                'notes' => $item->notes,
                // Itemets fält med värden (issue 420). Ett fält utan värde
                // står kvar med `value: null`, som varje annan nullbar nyckel
                // i filen; vyn ritar det inte.
                'fields' => $this->fieldEntries($item, $container),
                // Itemets ikon och palettnyckel (issue 301 ·
                // [[ADR-0060 Itemets ikon]] § 7). Alltid med som nycklar,
                // även som null, som resten av itemets innehåll.
                'icon' => $item->icon,
                'icon_color' => $item->icon_color,
                'category_ulid' => $item->category_id !== null
                    ? $this->categoryUlid($item)
                    : null,
                'tags' => $item->tags->pluck('ulid')->values()->all(),
                'links' => [],
                'schedules' => $item->schedules->map(fn (Schedule $schedule): array => $this->scheduleEntry($schedule))->values()->all(),
                'loans' => $item->loans->map(fn (Loan $loan): array => $this->loanEntry($loan))->values()->all(),
                'attachments' => $attachments,
                // Versioner och kostnadsrader (issue 538). Alltid med som
                // nycklar, även som tom lista. Inget om konton: `supplier`-
                // aliaset och `created_by_account` står inte med.
                'versions' => $item->versions
                    ->map(fn (ItemVersion $version): array => (new ItemVersionResource($version))->resolve())
                    ->values()
                    ->all(),
                'transactions' => $item->transactions
                    ->map(fn (ItemTransaction $transaction): array => $this->transactionEntry($transaction))
                    ->values()
                    ->all(),
                'created_at' => self::toTime($item->created_at),
                'updated_at' => self::toTime($item->updated_at),
            ];
        }

        return $itemArrays;
    }

    /**
     * Containerns bild, skriven till ZIP:en under
     * `filer/{container-ulid}/{filnamn}` — samma plats som itemens filer,
     * men i containerns egen mapp (issue 158 · [[ADR-0047 Containerns
     * bild]]).
     *
     * **Bilden följer ALLTID med, även för en omfångsbegränsad beställare.**
     * Den är inte en del av omfånget så som itemen är: den som når
     * containern ser dess bild, och den som får beställa en export når
     * containern (ADR-0047 § Beslut, "Vem som får göra vad"). Att filtrera
     * den på `$items` hade dolt containerns ansikte för just den läsare
     * bilden finns till för.
     *
     * `uniqueFilename()` med en egen, tom uppsättning: containern har högst
     * en bild, så det finns inget att krocka med — anropet sanerar namnet
     * och ger det en ändelse, samma väg som itemens filer tar.
     *
     * @return array<string, mixed>|null
     */
    private function addCover(Container $container, ZipArchive $zip, FilesystemAdapter $disk, string $prefix): ?array
    {
        $attachment = $container->coverAttachment;

        if ($attachment === null) {
            return null;
        }

        $entry = $this->attachmentEntry($attachment);
        $stored = $attachment->storedFile;

        if ($stored === null || ! $disk->exists($stored->storage_path)) {
            $entry['missing'] = true;

            return $entry;
        }

        $used = [];
        $innerPath = 'filer/'.$container->ulid.'/'.$this->uniqueFilename($attachment->filename, $used);

        $this->addFile($zip, $disk->path($stored->storage_path), $prefix.$innerPath);

        $entry['path'] = $innerPath;

        return $entry;
    }

    /**
     * Fyller varje items `links` med item_link-raderna där itemet är ena
     * änden, sedda från just det itemet. En fråga för hela containern
     * (Beslut 14). En länk vars motpart är mjukraderad följer inte med —
     * motparten finns inte i $items, så villkoret whereIn på båda ändarna
     * exkluderar raden (Beslut 9).
     *
     * @param  array<int, array<string, mixed>>  $itemArrays
     * @param  Collection<int, Item>  $items
     */
    private function addLinks(array &$itemArrays, $items): void
    {
        $ids = $items->pluck('id');

        $links = ItemLink::query()
            ->whereIn('from_item_id', $ids)
            ->whereIn('to_item_id', $ids)
            ->get();

        $ulidById = $items->keyBy('id')->map(fn (Item $item): string => $item->ulid)->all();

        foreach ($links as $link) {
            $fromId = $link->from_item_id;
            $toId = $link->to_item_id;

            if (isset($itemArrays[$fromId])) {
                $itemArrays[$fromId]['links'][] = [
                    'relation' => $link->relationSeenFromItem($fromId),
                    'item_ulid' => $ulidById[$toId],
                ];
            }

            if (isset($itemArrays[$toId])) {
                $itemArrays[$toId]['links'][] = [
                    'relation' => $link->relationSeenFromItem($toId),
                    'item_ulid' => $ulidById[$fromId],
                ];
            }
        }
    }

    /**
     * Toppnivån i container.json (Beslut 9): containern själv, kategorierna
     * (med förälderns ULID), taggarna och items. Inga löpnummer, inga interna
     * id:n, ingenting om container_access, inbjudningar, konton eller
     * e-postadresser.
     *
     * Kategorierna och taggarna kommer färdigfiltrerade från build() (issue
     * 74 § Beslut 8) — för ett omfattande omfång är de containerns egna
     * samlingar, oförändrade.
     *
     * @param  array<int, array<string, mixed>>  $itemArrays
     * @param  Collection<int, Category>  $categories
     * @param  Collection<int, Tag>  $tags
     * @param  array<string, mixed>|null  $cover  containerns bild, ur addCover()
     * @return array<string, mixed>
     */
    private function payload(Container $container, array $itemArrays, $categories, $tags, ?array $cover): array
    {
        $categoryUlidById = $categories->keyBy('id')->map(fn (Category $category): string => $category->ulid);

        return [
            'exported_at' => self::toTime(now()),
            'format_version' => 1,
            'container' => [
                'ulid' => $container->ulid,
                'name' => $container->name,
                'kind' => $container->kind,
                'created_at' => self::toTime($container->created_at),
                // Containerns bild, eller null (issue 158). Alltid med som
                // nyckel — samma regel som `kind` i ContainerResource.
                'cover' => $cover,
                // Containerns ikon och palettnyckel (issue 314 · [[ADR-0064
                // Containerns ikon]] § 2). Alltid med som nycklar, även som
                // null, som itemets `icon`/`icon_color` i buildItems().
                'icon' => $container->icon,
                'icon_color' => $container->icon_color,
                // Containerns urval av valutor för kostnader (issue 1254 ·
                // [[ADR-0078 Valutor ur ISO 4217]] § 4). Tom lista betyder
                // alla valutor — samma regel som i ContainerResource — och
                // standardvalutan står inte med om den inte är markerad.
                'allowed_currencies' => $container->allowedCurrencyCodes(),
                // Containerns aktuella agentregler, eller null (M95 ·
                // issue 512). Revisionerna följer inte med.
                'agent_rules' => $container->agent_rules,
            ],
            'categories' => $categories->map(fn (Category $category): array => [
                'ulid' => $category->ulid,
                'name' => $category->name,
                'position' => $category->position,
                'parent_ulid' => $category->parent_id !== null
                    ? ($categoryUlidById[$category->parent_id] ?? null)
                    : null,
            ])->values()->all(),
            'tags' => $tags->map(fn (Tag $tag): array => [
                'ulid' => $tag->ulid,
                'name' => $tag->name,
                'color' => $tag->color,
            ])->values()->all(),
            'items' => array_values($itemArrays),
        ];
    }

    /**
     * De kategorier en omfångsbegränsad beställares export bär: de som de
     * exporterade itemen pekar på, PLUS deras förfäder — issue 74 § Beslut 8,
     * samma regel som issue 73 § Beslut 5 satte för `GET /categories`.
     * Förfäderna följer med för att `parent_ulid` annars pekar ut en rad som
     * inte finns i filen; ett träd med hål i är obegripligt, och föräldern
     * avslöjar ingenting utöver det barnet redan avslöjat.
     *
     * Vandringen går UPPÅT längs `parent_id` på den redan hämtade
     * trädkollektionen, i minnet — samma teknik som CategoryController::
     * categoriesWithinScope(). En besökt mängd gör den säker även om en cykel
     * skulle ha skrivits förbi MoveCategory.
     *
     * @param  Collection<int, Category>  $categories  containerns hela träd
     * @param  Collection<int, Item>  $items
     * @return Collection<int, Category>
     */
    private function categoriesUsedBy($categories, $items)
    {
        $parentById = $categories->pluck('parent_id', 'id');

        $visible = [];
        $pending = $items->pluck('category_id')->filter()->unique()->values()->all();

        while ($pending !== []) {
            $id = (int) array_pop($pending);

            if (isset($visible[$id])) {
                continue;
            }

            $visible[$id] = true;

            $parentId = $parentById[$id] ?? null;

            if ($parentId !== null) {
                $pending[] = (int) $parentId;
            }
        }

        return $categories->filter(fn (Category $category): bool => isset($visible[$category->id]))->values();
    }

    /**
     * De taggar en omfångsbegränsad beställares export bär: de som sitter på
     * minst ett exporterat item (issue 74 § Beslut 8, samma regel som issue
     * 73 § Beslut 5 för `GET /tags`) eller på en av dess transaktioner, så
     * att varje `tag_ulids` pekar på en tagg i exporten (ADR-0124 § 8).
     * Taggarna läses ur redan eager-laddade relationer — ingen extra fråga, och SoftDeletes'
     * globala scope har redan rensat bort mjukraderade taggar.
     *
     * @param  Collection<int, Tag>  $tags  containerns alla taggar
     * @param  Collection<int, Item>  $items
     * @return Collection<int, Tag>
     */
    private function tagsUsedBy($tags, $items)
    {
        $usedIds = $items
            ->flatMap(fn (Item $item) => $item->tags->pluck('id')
                ->concat($item->transactions->flatMap(
                    fn (ItemTransaction $transaction) => $transaction->tags->pluck('id'),
                )))
            ->unique()
            ->all();

        return $tags->filter(fn (Tag $tag): bool => in_array($tag->id, $usedIds, true))->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function transactionEntry(ItemTransaction $transaction): array
    {
        return [
            'ulid' => $transaction->ulid,
            'incurred_on' => self::toDate($transaction->incurred_on),
            'kind' => $transaction->kind,
            'amount' => (int) $transaction->amount,
            'quantity' => $transaction->quantity,
            'currency' => $transaction->currency,
            'description' => $transaction->description,
            'counterparty' => $transaction->counterparty,
            // De levande bilagornas ULID, sorterade (ADR-0109 § Riktning 11).
            // De pekar på samma items `attachments`.
            'attachment_ulids' => $transaction->attachments->pluck('ulid')->sort()->values()->all(),
            // De levande taggarnas ULID, sorterade (ADR-0124 § 8). De pekar
            // på containerns `tags`.
            'tag_ulids' => $transaction->tags->pluck('ulid')->sort()->values()->all(),
            'created_at' => self::toTime($transaction->created_at),
            'updated_at' => self::toTime($transaction->updated_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function scheduleEntry(Schedule $schedule): array
    {
        return [
            'ulid' => $schedule->ulid,
            'title' => $schedule->title,
            'notes' => $schedule->notes,
            'recurrence_type' => $schedule->recurrence_type,
            'interval_unit' => $schedule->interval_unit,
            'interval_count' => $schedule->interval_count,
            'anchor_date' => self::toDate($schedule->anchor_date),
            'lead_days' => $schedule->lead_days,
            'is_active' => $schedule->is_active,
            'occurrences' => $schedule->occurrences->map(fn (ScheduleOccurrence $occurrence): array => $this->occurrenceEntry($occurrence))->values()->all(),
            'created_at' => self::toTime($schedule->created_at),
            'updated_at' => self::toTime($schedule->updated_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function occurrenceEntry(ScheduleOccurrence $occurrence): array
    {
        return [
            'ulid' => $occurrence->ulid,
            'visible_from' => self::toDate($occurrence->visible_from),
            'due_at' => self::toDate($occurrence->due_at),
            'status' => $occurrence->status,
            'completed_at' => self::toTime($occurrence->completed_at),
            'completion_note' => $occurrence->completion_note,
            'created_at' => self::toTime($occurrence->created_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loanEntry(Loan $loan): array
    {
        return [
            'ulid' => $loan->ulid,
            'borrower_name' => $loan->borrower_name,
            'borrower_email' => $loan->borrower_email,
            'lent_at' => self::toDate($loan->lent_at),
            'due_at' => self::toDate($loan->due_at),
            'returned_at' => self::toDate($loan->returned_at),
            'note' => $loan->note,
            'created_at' => self::toTime($loan->created_at),
            'updated_at' => self::toTime($loan->updated_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function attachmentEntry(Attachment $attachment): array
    {
        $stored = $attachment->storedFile;

        return [
            'ulid' => $attachment->ulid,
            'filename' => $attachment->filename,
            'kind' => $attachment->kind,
            'byte_size' => $stored?->byte_size,
            'mime_type' => $stored?->mime_type,
            'content_hash' => $stored?->content_hash,
        ];
    }

    private function categoryUlid(Item $item): ?string
    {
        // Kategorin är eager-loadad på itemet; `category_id` pekar alltid på
        // en levande kategori, men en kategori som mjukraderats efter att
        // itemet lästs ska inte fälla exporten.
        return $item->category?->ulid;
    }

    /**
     * Itemets fältrader i exporten: containerns fält i `position`-ordning
     * först, sedan itemets egna, med rubrik, typ och värde (issue 420 ·
     * [[ADR-0089 Egna fält på items]] § Riktning 9). Fält i papperskorgen
     * följer med SoftDeletes-scopet och syns därför inte — samma regel som i
     * App\Http\Resources\ItemResource::fields().
     *
     * **Ett seriefält bär hela serien**, i tidsordning och med tidpunkten i
     * UTC och med varje värdes `note` (null utan), under `points`; `value`
     * är det senaste värdet som `{at, value}`
     * ([[ADR-0115 Seriefält]] § 10 och 15). Det gör container.json
     * maskinläsbar utan en andra fråga per fält.
     *
     * `container` har redan sina `fields` eager-laddade; itemets `ownFields`,
     * `fieldValues` och `fieldPoints` laddades i build(). Serien läses ur
     * itemets redan laddade `fieldPoints` — en fråga per item, aldrig en per
     * fält.
     *
     * @return list<array{label: string, type: string, value: string|bool|array{at: string, value: string}|null, points?: list<array{at: string, value: string, note: string|null}>}>
     */
    public function fieldEntries(Item $item, Container $container): array
    {
        $values = $item->fieldValues->keyBy('item_field_id');
        $points = $item->fieldPoints->groupBy('item_field_id');

        return $container->fields
            ->concat($item->ownFields)
            ->map(function (ItemField $field) use ($values, $points): array {
                if ($field->type === 'series') {
                    $series = $points->get($field->id, collect())->values();
                    $latest = $series->last();

                    return [
                        'label' => $field->label,
                        'type' => 'series',
                        'value' => $this->fieldValue($field, null, $latest),
                        'points' => $series
                            ->map(fn (ItemFieldPoint $point): array => [
                                ...$point->apiValue(),
                                'note' => $point->note,
                            ])
                            ->values()
                            ->all(),
                    ];
                }

                $row = $values->get($field->id);

                return [
                    'label' => $field->label,
                    'type' => $field->type,
                    'value' => $this->fieldValue($field, $row),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Värdet som en sträng, eller null när raden saknas. Ett tal är alltid
     * en decimalsträng, ett datum `Y-m-d` — samma form som
     * App\Http\Resources\ItemResource::fieldValue() ger
     * ([[ADR-0089 Egna fält på items]] § Riktning 9).
     *
     * Ett seriefält ger `{at, value}` från den senaste punkten, eller `null`
     * utan värden ([[ADR-0115 Seriefält]] § 10).
     *
     * @return string|bool|array{at: string, value: string}|null
     */
    private function fieldValue(ItemField $field, ?ItemFieldValue $row, ?ItemFieldPoint $latestPoint = null): string|bool|array|null
    {
        if ($field->type === 'series') {
            return $latestPoint?->apiValue();
        }

        // Ett ja/nej-fält är aldrig null: en saknad rad är `false`.
        if ($field->type === 'boolean') {
            return $row !== null && $row->value_boolean === true;
        }

        if ($row === null) {
            return null;
        }

        return match ($field->type) {
            'number' => $row->value_number,
            'date' => $row->value_date?->toDateString(),
            default => $row->value_text,
        };
    }

    /**
     * Renderar index.html — en enda självständig fil utan externa resurser
     * (Beslut 11). Språket väljs från den beställande användarens locale,
     * samma regel som mejlen (AGENTS.md § Serverrenderat innehåll). Texterna
     * ligger i lang/en/export.php, samma form som mejlen mot
     * lang/en/notiser.php.
     *
     * Appens locale sätts runt renderingen och återställs i finally — jobbet
     * kör i en kö där appens locale är processens, inte den beställande
     * användarens, och en kvarglömd locale vore en bugg som smittar allt som
     * renderas efter det här jobbet (samma mönster som CalendarFeedDownload).
     */
    private function renderIndexHtml(?User $requester, Container $container, array $payload): string
    {
        $locale = (new LocaleResolver)->forUser($requester);

        $tidigare = App::getLocale();

        try {
            App::setLocale($locale);

            return view('export.index', [
                'payload' => $payload,
                'containerName' => $container->name,
                'locale' => $locale,
                'timezone' => $requester?->preferredTimezone() ?? config('app.timezone'),
            ])->render();
        } finally {
            App::setLocale($tidigare);
        }
    }

    private function addEntry(ZipArchive $zip, string $name, string $content): void
    {
        if ($zip->addFromString($name, $content) === false) {
            throw new RuntimeException("Kunde inte lägga {$name} i ZIP:en.");
        }
    }

    private function addFile(ZipArchive $zip, string $sourcePath, string $innerPath): void
    {
        if ($zip->addFile($sourcePath, $innerPath) === false) {
            throw new RuntimeException("Kunde inte lägga {$innerPath} i ZIP:en.");
        }
    }

    /**
     * Filnamnet inne i ZIP:en, unikt inom itemet (Beslut 10): två bilagor med
     * samma filnamn på samma item får `-2`, `-3` före filändelsen. Namnet har
     * redan sanerats av StoreAttachment, men saneras igen här — ett filnamn
     * ur databasen är indata och får aldrig bli en sökväg utan att gå genom
     * basename() och en saneringsfunktion.
     *
     * @param  array<string, true>  $used
     */
    private function uniqueFilename(string $filename, array &$used): string
    {
        $base = basename(str_replace('\\', '/', $filename));
        $base = preg_replace('/[\x00-\x1F\x7F]/u', '', $base) ?? '';
        $base = ltrim($base, '.');
        $base = trim($base);

        if ($base === '') {
            $base = 'fil';
        }

        $base = mb_substr($base, 0, 255);

        $info = pathinfo($base);
        $extension = ($info['extension'] ?? '') !== '' ? '.'.$info['extension'] : '';
        $stem = $info['filename'];

        $candidate = $base;
        $counter = 1;

        while (isset($used[$candidate])) {
            $counter++;
            $candidate = $stem.'-'.$counter.$extension;
        }

        $used[$candidate] = true;

        return $candidate;
    }

    private static function toDate(?CarbonInterface $date): ?string
    {
        return $date?->toDateString();
    }

    private static function toTime(?CarbonInterface $time): ?string
    {
        return $time?->toIso8601String();
    }
}
