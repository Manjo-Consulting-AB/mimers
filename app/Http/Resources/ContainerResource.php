<?php

namespace App\Http\Resources;

use App\Actions\Item\ResolveItemLinks;
use App\Models\Container;
use App\Models\User;
use App\Support\Auth\TwoFactorRequirement;
use App\Support\Plan\DormantContainers;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resursformatet för container, se issue 8 § Beslut 7 — blir prejudikat
 * för hela M1–M6. Löpnumret `id` exponeras aldrig; `account` är
 * ägarkontots ULID, inte dess löpnummer. Tidsstämplar i ISO 8601 med
 * UTC-offset (`toIso8601String()` — appens `config('app.timezone')` är
 * `UTC`, se AGENTS.md § Databaskonventioner "TIMESTAMP i UTC").
 *
 * Både enskild resurs (`ContainerController::show/store/update`) och lista
 * (`ContainerController::index`, via `ContainerResource::collection()`)
 * ligger under `data` — Laravels standardbeteende för `JsonResource` när
 * ingen egen `wrap`-nyckel satts, så en klient aldrig behöver två
 * avpackningsvägar.
 *
 * **`cover` kom med issue 159 · [[ADR-0047 Containerns bild]] § Beslut.** Det
 * är containerns bild, och den bor HÄR och inte bredvid resursen — tvärtemot
 * `can.update` i App\Http\Controllers\ContainerController::index(). Skälet är
 * att bilden ritas i containerns skal (resources/js/layouts/
 * ContainerLayout.vue), alltså på varje sida under layouten, och varje sådan
 * sida bär redan `container`-proppen ur den här resursen. Låg fältet bredvid
 * hade varje kontroller under layouten behövt lägga dit det, och en enda av
 * dem hade glömt — den sidans topprad hade tyst tappat bilden.
 *
 * Formen är `{ ulid, variants, focus, zoom }` eller `null`, aldrig utelämnad.
 * `focus` kom med issue 682 — den punkt på bilden som ska synas när ytan
 * beskär den, eller `null` för mitten (se `cover()`). `variants` är
 * samma sak som `variants`-proppen på itemets detaljvy (issue 61b § Beslut 1):
 * de derivatvarianter som faktiskt FINNS, så att vyn kan rita miniatyren
 * `?variant=thumb` när den finns och originalet annars — en `<img>` mot en
 * variant som saknas är en trasig bild (issue 19a § Beslut 5), och en
 * nyuppladdad bild har inga derivat förrän kön har kört.
 *
 * **Varje anropare eager-loadar relationen.** `cover` läses ovillkorligt av
 * `toArray()`, så varje kontroller som renderar den här resursen måste ha
 * laddat `coverAttachment.storedFile.derivatives` i förväg. Containrar UTAN
 * bild kostar ingenting — en nullbar främmande nyckel slår inte upp något
 * (BelongsTo::getResults()) — men en lista med N containrar MED bild blir
 * N+1, och en enkelradssida med bild får tre oplanerade lazy-load-frågor:
 * bilagan, filen och dess derivat. Det senare gäller varje sida under
 * containerns skal, eftersom skalets topprad ritar `cover` — inte bara
 * listorna. Mönstret finns i två former:
 * `->with([...])` i listorna (App\Http\Controllers\ContainerController::index(),
 * App\Http\Controllers\Api\ContainerController::index() och
 * App\Actions\Container\ListContainerSummaries) och `->loadMissing([...])` i
 * enkelradsvägarna (App\Http\Controllers\ContainerController::show/edit() och
 * de övriga kontrollerna som renderar containern).
 *
 * **`icon` och `icon_color` kom med issue 314 · [[ADR-0064 Containerns
 * ikon]] § 2.** De bär containerns egna presentationsval, i samma form som
 * itemets ([[ADR-0060 Itemets ikon]] § 7), och står ALLTID med — som `null`
 * när ingen ikon är vald, aldrig utelämnade, samma regel som `kind` och
 * `description`. Klienten ritar då rollen `container` (ADR-0064 § 4).
 *
 * **`allowed_currencies` kom med issue 1254 · [[ADR-0078 Valutor ur ISO
 * 4217]] § 4.** Det är containerns urval av valutor för kostnader, och det
 * står ALLTID med som en lista — en tom lista betyder alla valutor. Läsaren
 * ska inte behöva skilja "saknas" från "tomt": samma regel som `kind` och
 * `description` ovan. Relationen `allowedCurrencies` eager-loadas av
 * listningarna (App\Http\Controllers\ContainerController::index() och
 * App\Http\Controllers\Api\ContainerController::index()); en enkelradsväg
 * betalar högst en fråga.
 *
 * @mixin Container
 */
class ContainerResource extends JsonResource
{
    /**
     * Är containern LÅST för användaren — den kräver tvåfaktor, hon saknar
     * den och hon når containern bara genom en grant (ADR-0092, issue 449)?
     * Ägarkontots medlemmar är aldrig låsta. Anropas bara på rader ur
     * `accessibleBy(..., includeLocked: true)`.
     *
     * @param  list<int>  $accountIds  användarens kontons löpnummer
     */
    public static function isLocked(Container $container, User $user, array $accountIds): bool
    {
        return ! TwoFactorRequirement::satisfiedBy($user)
            && $container->requiresTwoFactor()
            && ! in_array($container->account_id, $accountIds, true);
    }

    /**
     * Containerns bild i det format vyerna ritar ur, eller null när ingen är
     * satt — se klassens docblock.
     *
     * **`focus` kom med issue 682.** Det är den punkt på bilden som ska synas
     * när ytan beskär den (`object-position: x% y%`), och den läses ur
     * `cover_focus_x`/`cover_focus_y` på containerraden — samma rad som
     * `cover_attachment_id`, så ingen ny fråga ställs. Formen är
     * `{x, y}` i procent, eller `null` när ingen punkt är vald (NULL betyder
     * mitten). Är `cover` null finns ingen bild och ingen punkt att läsa.
     *
     * Publik och statisk därför att App\Actions\Container\ListContainerSummaries
     * bygger sina kort ur en egen fråga och inte genom den här resursen.
     * Kortet bär samma `cover` som containerlistan, och två formuleringar av
     * samma form hade glidit isär — samma skäl som `Container::
     * scopeAccessibleBy()` bär för urvalet.
     *
     * **`zoom` kom med issue 433 · [[ADR-0090 Dashboardens hjälte]] § 5.** Det
     * är hur mycket som skärs bort runt fokuspunkten, i procent 100–300, eller
     * `null` när inget utsnitt är valt (NULL betyder 100). Den läses ur
     * `cover_zoom` på samma rad som `cover_attachment_id`, så ingen ny fråga
     * ställs, och formen är densamma på alla ytor som bär `cover`.
     *
     * @return array{ulid: string, variants: list<string>, focus: array{x: int, y: int}|null, zoom: int|null}|null
     */
    public static function cover(Container $container): ?array
    {
        $bilaga = $container->coverAttachment;

        if ($bilaga === null) {
            return null;
        }

        return [
            'ulid' => $bilaga->ulid,
            // Sorterad: relationen har ingen egen ordning, och en prop vars
            // innehåll byter plats mellan två anrop mot samma rad är brus i
            // varje svar Inertia skickar (samma regel som `variants()` i
            // ItemController).
            'variants' => $bilaga->storedFile->derivatives
                ->pluck('variant')
                ->sort()
                ->values()
                ->all(),
            // Kolumnerna är satta TILLSAMMANS (CHECK-villkoret
            // container_cover_focus_pair, 2026_10_04_000000), så x är null
            // exakt när ingen punkt är vald.
            'focus' => $container->cover_focus_x === null
                ? null
                : ['x' => $container->cover_focus_x, 'y' => $container->cover_focus_y],
            // NULL betyder 100 %, samma utgångsläge som en bild utan valt
            // utsnitt. Kolumnen castas till heltal av App\Models\Container,
            // så en sträng aldrig glider vidare till klienten.
            'zoom' => $container->cover_zoom,
        ];
    }

    /**
     * Länkkartan för containerns beskrivning, eller ingenting alls.
     *
     * **Bara sidans egen container får kartan.** Beskrivningen ritas av
     * `ContainerHero.vue` och `Containers/Overview.vue`, alltså bara den
     * container som sidan handlar om — den som ligger i rutten
     * `{container}`. Listorna (`/containers`, `/api/containers`,
     * skalets containerlista och dashboardens kort) bygger antingen sina
     * rader själva eller frågar rutten utan `{container}`; de får aldrig
     * kartan, och antalet frågor växer därför inte med antalet containrar
     * (M139 · [[ADR-0120 Länkar mellan items i fler fält]] § 4).
     *
     * Jämförelsen är `Model::is()` — samma rad, inte samma objekt — så en
     * route-bunden container som controllern har laddat om räknas som
     * sidans egen. Utan en sådan container, eller när texten saknar en
     * länk, kostar anropet noll frågor.
     *
     * Texten är orörd; kartan är ULID → relativ adress för de items
     * läsaren får öppna, och `App\Actions\Item\ResolveItemLinks` äger
     * åtkomstprövningen (ADR-0120 § 4).
     *
     * @return array{item_links: array<string, string>}|array{}
     */
    private function descriptionLinks(Request $request): array
    {
        $container = $request->route('container');

        if (! $container instanceof Container || ! $this->resource instanceof Container || ! $this->resource->is($container)) {
            return [];
        }

        $description = $this->description;

        if (! is_string($description) || $description === '') {
            return ['item_links' => []];
        }

        $user = $request->user();

        return [
            'item_links' => app(ResolveItemLinks::class)->resolve(
                $user instanceof User ? $user : null,
                $description,
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Container $container */
        $container = $this->resource;

        return [
            'ulid' => $this->ulid,
            'name' => $this->name,
            'kind' => $this->kind,
            'cover' => self::cover($container),
            // ALLTID med, som `null` när den saknas — aldrig utelämnad. En
            // klient som måste skilja "saknas" från "tomt" ska inte behöva
            // hantera två fall (issue 8 § Beslut 7, och samma linje för
            // `kind` ovan).
            'description' => $this->description,
            // Kartan hör till beskrivningen och följer bara med där den
            // ritas — se `descriptionLinks()`.
            ...$this->descriptionLinks($request),
            // Containerns ikon och palettnyckel (issue 314 · [[ADR-0064
            // Containerns ikon]] § 2). Alltid med som nycklar, även som
            // `null`, som `kind` och `description` ovan.
            'icon' => $this->icon,
            'icon_color' => $this->icon_color,
            // Containerns urval av valutor för kostnader (issue 1254 ·
            // [[ADR-0078 Valutor ur ISO 4217]] § 4). ALLTID med, som en lista:
            // en TOM lista betyder alla valutor, aldrig "inga". Standardvalutan
            // står bara med när ägaren har markerat den — den är ändå alltid
            // tillåten, se App\Models\Container::permitsCurrency().
            'allowed_currencies' => $container->allowedCurrencyCodes(),
            'account' => $this->account->ulid,
            // Vilar containern — ägarens plan rymmer inte alla (ADR-0138 § 3
            // och 6)? Beräknad ur DormantContainers, som minns svaret under
            // requesten. Skild från `locked`, som betyder tvåfaktor.
            'dormant' => app(DormantContainers::class)->isDormant($container),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
