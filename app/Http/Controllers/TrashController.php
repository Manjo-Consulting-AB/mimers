<?php

namespace App\Http\Controllers;

use App\Actions\Trash\EmptyTrash;
use App\Actions\Trash\FindTrashedInContainer;
use App\Actions\Trash\ListTrash;
use App\Actions\Trash\RestoreAgentDeletionBatch;
use App\Actions\Trash\RestoreContent;
use App\Exceptions\Api\ApiException;
use App\Http\Requests\Trash\RestoreRequest;
use App\Http\Resources\ContainerResource;
use App\Http\Resources\TrashEntryResource;
use App\Models\Attachment;
use App\Models\Category;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemLink;
use App\Models\Tag;
use App\Models\User;
use App\Support\Frontend\ApiErrorTranslator;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Webbens papperskorg — det mjukraderade innehållet i en levande container,
 * den återstående tiden och återställningen, se issue 62a § Beslut 1–9.
 *
 * **Ingenting av `/api` görs om.** Listan och uppslaget av en enskild rad
 * är App\Actions\Trash\ListTrash respektive
 * App\Actions\Trash\FindTrashedInContainer — exakt de två Actions som
 * App\Http\Controllers\Api\TrashController anropar sedan issue 62a, och
 * återställningen är App\Actions\Trash\RestoreContent, orörd (§ Beslut 2).
 * `RestoreRequest` och `TrashEntryResource` delas rakt av.
 *
 * **Papperskorgen för raderade CONTAINERS är 62b.** Här finns ingen rad för en
 * mjukraderad container (den når aldrig fram: SoftDeletes' globala scope
 * löser inte upp `{container}`). Containerns papperskorg har däremot en
 * tömning: `destroy()` med App\Actions\Trash\EmptyTrash (issue 1058), och
 * `/trash` tömmer allt användaren får tömma med
 * App\Actions\Trash\EmptyAllTrash enligt [[ADR-0065 Den samlade
 * papperskorgen]] § Tillägg 2026-12-18.
 *
 * **Grinden per rad upprepas från `Api\TrashController::authorizeRestore()`
 * med flit** (§ Beslut 3): `item` och bilagans item mot
 * `ItemPolicy::delete()`, `category` och `tag` mot
 * `ContainerPolicy::update()`. Den flyttar inte in i en Action, för då hade
 * behörighetsbeslutet lämnat kontrollern ([[ADR-0024 Tunna controllers och
 * actions]]). Bilagans förälder slås upp med `withTrashed()` av exakt det
 * skäl som står i API-kontrollern: en bilaga vars item ligger i
 * papperskorgen ska nå `RestoreContent` och få `trash.parent_deleted`, inte
 * 403.
 *
 * **Flaggan `can_restore` är presentation** (§ Beslut 6). Den ritas ur
 * samma grind som `restore()` prövar, men rutten auktoriserar ändå — en
 * `read`-deltagare ser listan utan knappar och får 403 om hon postar.
 *
 * **Ingen text och inget tal avslöjar omfånget** (§ Beslut 5, issue 74
 * § Beslut 1 och issue 73 § Beslut 6). En tom papperskorg ger samma mening
 * för mottagaren som för ägaren, och vyn räknar aldrig rader.
 *
 * Rutterna ligger bakom `auth` (routes/web.php) — en utloggad besökare
 * skickas till /login av middlewaren och når aldrig de här metoderna.
 */
class TrashController extends Controller
{
    /**
     * GET /containers/{container}/trash.
     *
     * Grinden är `view()` — varje deltagare ser papperskorgen, också en
     * `read`-guest, precis som på `/api` (issue 74 § Beslut 3). Att se den
     * och att få återställa ur den är två skilda pinnar.
     *
     * `entries` är `TrashEntryResource`-rader, samma sex nycklar som `/api`
     * svarar med, så vyn formulerar ingen egen form av en papperskorgspost.
     * `canRestore` är uppslaget `ulid → bool` BREDVID raderna (§ Beslut 6):
     * resursen är delad med `/api` och får inget nytt fält, samma regel som
     * kategorinamnen i issue 57a § Beslut 1.
     *
     * `subcategoryCounts` är uppslaget `ulid → antal` BREDVID raderna av
     * EXAKT samma skäl (issue 150): en kategori som raderades med sitt
     * underträd listas som EN rad — den översta — och raden säger hur många
     * underkategorier som följde med. Talet kan inte bo i
     * `TrashEntryResource`, som är delad med `/api`, och `app/Http/Resources/**`
     * ligger utanför issuen. Det kommer ur App\Actions\Trash\ListTrash, som
     * räknar det ur den redan hämtade kategorisamlingen — ingen fråga per rad.
     *
     * Ägarkontot laddas uttryckligen: `ContainerResource::make()` läser
     * `$container->account`, och `ItemPolicy` läser samma relation genom
     * varje rads grindobjekt — utan den hade den kostat ett uppslag.
     */
    public function index(Request $request, Container $container, ListTrash $listTrash): Response
    {
        Gate::authorize('view', $container);

        $user = $request->user();

        $container->loadMissing(['account', 'coverAttachment.storedFile.derivatives']);

        $list = $listTrash->handle($user, $container);

        return Inertia::render('Containers/Trash', [
            'container' => ContainerResource::make($container)->resolve($request),
            'entries' => TrashEntryResource::collection($list['entries'])->resolve($request),
            'canRestore' => (object) $this->canRestore($user, $container, $list),
            'subcategoryCounts' => (object) $list['subcategory_counts'],
            'canEmpty' => Gate::forUser($request->user())->allows('emptyTrash', $container),
        ]);
    }

    /**
     * POST /containers/{container}/trash/restore — 302 tillbaka till
     * papperskorgen.
     *
     * Kroppen är `/api`:s: `type` och `ulid`, inte en URL per typ, eftersom
     * fyra typer delar en lista (issue 20a § Beslut 1). `RestoreRequest` är
     * delad och svarar på samma sätt: en ULID ur en annan container eller en
     * levande rad är ett valideringsfel, och på webben blir det ett fältfel
     * på `ulid` i stället för en 422-kropp ([[ADR-0020 Plattformsidentitet
     * och frontendgräns]] § Konsekvenser).
     *
     * **Ett utgånget innehåll är 404.** Uppslaget tillämpar retentionen, och
     * hittar det inget finns raden inte — varken i listan eller som en
     * återställning (§ Beslut 5). Valideringen släpper med flit igenom
     * utgångna rader, se RestoreRequest.
     *
     * **Ett domänfel blir ett formulärfel, aldrig en JSON-kropp** (§ Beslut
     * 7). `RestoreContent` kastar `ApiException` för `trash.parent_deleted`
     * — en bilaga vars item ligger kvar i papperskorgen, eller en
     * underkategori vars förälder gör det — och App\Support\Frontend\
     * ApiErrorTranslator gör koden till en mening på användarens språk.
     * Nyckeln är `trash` och inte ett fältnamn: felet handlar inte om vad
     * användaren skrev, och vyn renderar `errors.trash` som en ruta ovanför
     * listan — samma mönster som issue 55b valde för en obesvarad inbjudan.
     */
    public function restore(
        RestoreRequest $request,
        Container $container,
        FindTrashedInContainer $findTrashed,
        RestoreContent $restoreContent,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        $type = $request->validated('type');
        $model = $findTrashed->handle($container, $type, $request->validated('ulid'));

        abort_if($model === null, 404);

        $this->authorizeRestore($container, $model);

        try {
            $restoreContent->handle($type, $model, $request->user());
        } catch (ApiException $e) {
            throw ValidationException::withMessages(['trash' => $translator->message($e)]);
        }

        return back()->with('status', 'trash-restored');
    }

    /**
     * POST /trash/batches/restore — återställer hela ett tillfälle av
     * agentraderingar, se [[ADR-0087 MCP-server för agenter]] Riktning 8 och
     * issue 406 § 3.
     *
     * **Batchen är en ULID i kroppen**, som `ulid` i de andra
     * återställningsrutterna: den kommer ur en rad i listan, inte ur
     * adressen. Retentionen och urvalet bor i
     * App\Actions\Trash\RestoreAgentDeletionBatch.
     *
     * **Rader användaren inte får återställa hoppas över.** Ett tillfälle kan
     * rymma raderingar i flera containrar — agentens användare ser allt,
     * medan en annan ägare bara ser sina egna. Att avvisa hela anropet för
     * en rad utanför användarens räckvidd hade gjort ägarens knapp obrukbar;
     * att återställa den hade varit en behörighetsläcka. Grinden är samma som
     * `restore()` prövar, per rad och i kontrollern
     * ([[ADR-0024 Tunna controllers och actions]]).
     *
     * Blir ingenting kvar att återställa är svaret 403 — en ULID utanför
     * användarens räckvidd avslöjas inte som 404, samma svar som en postad
     * rad han inte får återställa får.
     *
     * **Överhoppade rader når användaren.** Ett tillfälle kan innehålla en
     * rad som inte går att återställa ännu — en bilaga vars item hör till en
     * annan batch, en container som möter kvoten. Actionen räknar dem, och
     * svaret bär antalet som ett fältfel på `trash`, samma ruta som ett
     * domänfel vid en enskild återställning (granskningsfynd 4).
     */
    public function restoreBatch(Request $request, RestoreAgentDeletionBatch $restoreBatch): RedirectResponse
    {
        $args = $request->validate(['batch' => ['required', 'string', 'size:26']]);
        $user = $request->user();

        $models = $restoreBatch->models($args['batch']);

        // Containerns grind först: en container i samma tillfälle återställs
        // före sitt innehåll, så en rad i den ska prövas mot containern även
        // när den ännu ligger i papperskorgen.
        $containers = $models['containers']->filter(
            fn (Container $container): bool => Gate::forUser($user)->allows('delete', $container),
        )->keyBy('id');

        $containerFor = function (int $id) use ($containers): ?Container {
            return Container::query()->find($id) ?? $containers->get($id);
        };

        $allowed = [
            'containers' => $containers,
            'items' => $models['items']->filter(function (Item $item) use ($user, $containerFor): bool {
                $container = $containerFor((int) $item->container_id);

                return $container !== null
                    && Gate::forUser($user)->allows('delete', $item->setRelation('container', $container));
            }),
            'categories' => $models['categories']->filter(function (Category $category) use ($user, $containerFor): bool {
                $container = $containerFor((int) $category->container_id);

                return $container !== null && Gate::forUser($user)->allows('update', $container);
            }),
            'tags' => $models['tags']->filter(function (Tag $tag) use ($user, $containerFor): bool {
                $container = $containerFor((int) $tag->container_id);

                return $container !== null && Gate::forUser($user)->allows('update', $container);
            }),
            'links' => $models['links']->filter(function (ItemLink $link) use ($user, $containerFor): bool {
                foreach ([$link->from_item_id, $link->to_item_id] as $itemId) {
                    $item = Item::withTrashed()->find($itemId);
                    $container = $item === null ? null : $containerFor((int) $item->container_id);

                    if ($container === null || ! Gate::forUser($user)->allows('update', $item->setRelation('container', $container))) {
                        return false;
                    }
                }

                return true;
            }),
            'attachments' => $models['attachments']->filter(function (Attachment $attachment) use ($user, $containerFor): bool {
                $item = Item::withTrashed()->find($attachment->item_id);
                $container = $item === null ? null : $containerFor((int) $item->container_id);

                return $container !== null
                    && Gate::forUser($user)->allows('delete', $item->setRelation('container', $container));
            }),
        ];

        $total = array_sum(array_map(fn ($rows): int => $rows->count(), $allowed));

        abort_if($total === 0, 403);

        $resultat = $restoreBatch->handle($user, $allowed);

        $svar = back()->with('status', 'trash-restored');

        // En rad som inte kunde återställas — en bilaga vars item ligger i en
        // annan batch, en container som möter kvoten — stannar i
        // papperskorgen medan resten kommer tillbaka. Utan raden trodde
        // användaren att hela tillfället var tillbaka (granskningsfynd 4).
        if ($resultat['skipped'] > 0) {
            $svar->withErrors([
                'trash' => __('ui.trash.overview.agent_batch_skipped', ['count' => $resultat['skipped']]),
            ]);
        }

        return $svar;
    }

    /**
     * DELETE /containers/{container}/trash — 302 tillbaka med
     * `status = trash-emptied`.
     *
     * Samma grind och action som `/api`. En rättslig spärr (`ApiException`)
     * blir ett formulärfel på nyckeln `trash`, som i `restore()`.
     */
    public function destroy(
        Request $request,
        Container $container,
        EmptyTrash $emptyTrash,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        Gate::authorize('emptyTrash', $container);

        try {
            $deleted = $emptyTrash->handle($container);
        } catch (ApiException $e) {
            throw ValidationException::withMessages(['trash' => $translator->message($e)]);
        }

        Log::info('trash.emptied', [
            'container_ulid' => $container->ulid,
            'user_ulid' => $request->user()->ulid,
            'deleted' => $deleted,
        ]);

        return back()->with('status', 'trash-emptied');
    }

    /**
     * Grinden för EN återställning, vald på radens typ — en medveten kopia
     * av `Api\TrashController::authorizeRestore()`, se klassens docblock och
     * § Beslut 3.
     *
     * `item` grindas mot sitt eget item, `attachment` mot itemet den hänger
     * på, och de två containervida typerna mot containern: en tagg eller
     * kategori är containerns organisation och inte någons item, så en
     * omfångsbegränsad mottagare får 403 här.
     *
     * **Publik sedan issue 319**, av samma skäl som den ligger kvar här:
     * den samlade papperskorgens återställning (`TrashOverviewController`)
     * prövar exakt samma grind för item och bilaga, och den ska anropas —
     * inte kopieras och inte flyttas (ADR-0065 § 8,
     * [[ADR-0024 Tunna controllers och actions]]).
     */
    public function authorizeRestore(Container $container, Item|Attachment|Category|Tag|ItemField|ItemLink $model): void
    {
        if ($model instanceof Item) {
            Gate::authorize('delete', $model);

            return;
        }

        if ($model instanceof Attachment) {
            $item = Item::withTrashed()->find($model->item_id);

            abort_if($item === null, 404);

            Gate::authorize('delete', $item);

            return;
        }

        // ADR-0097: en relation tas bort och kommer tillbaka av den som får
        // `update` på BÅDA ändarna (issue 71 § Beslut 4).
        if ($model instanceof ItemLink) {
            foreach ([$model->from_item_id, $model->to_item_id] as $itemId) {
                $item = Item::withTrashed()->find($itemId);

                abort_if($item === null, 404);

                Gate::authorize('update', $item);
            }

            return;
        }

        // Issue 417: ett items eget fält grindas mot itemet, som på `/api`.
        if ($model instanceof ItemField && $model->item_id !== null) {
            $item = Item::withTrashed()->findOrFail($model->item_id);

            Gate::authorize('update', $item);

            return;
        }

        Gate::authorize('update', $container);
    }

    /**
     * `ulid → bool` för återställningsknappen, ur SAMMA grind som
     * `restore()` prövar (§ Beslut 6).
     *
     * Kostnaden är konstant, aldrig en fråga per rad:
     *
     * - `item`-rader grindas mot itemet som listan redan laddat.
     * - `attachment` grindas mot sitt ITEM (issue 74 § Beslut 2), och det
     *   itemet kan leva — då finns det inte bland papperskorgens rader.
     *   Bilagornas items hämtas därför i EN fråga för hela listan.
     * - `category` och `tag` grindas mot containern, och den frågan ställs EN
     *   gång: `ContainerPolicy::update()` kostar ett `exists()` per anrop
     *   (`isMemberOfOwnerAccount()`), och svaret är detsamma för varje
     *   containervid rad.
     *
     * Itemets container sätts i minnet i stället för att slås upp:
     * `ItemPolicy::allows()` läser `$item->container->account`, och en lat
     * hämtning per rad är precis den N+1 mätningen ska fånga. Själva omfånget
     * kostar ingenting extra — App\Actions\Access\ResolveItemScope är
     * registrerad `scoped` och memoiserad per `{user}:{container}`, och
     * ListTrash har redan löst upp det.
     *
     * @param  array{entries: list<array{type: string, ulid: string, label: string, context: string|null, deleted_at: Carbon|null, expires_at: Carbon|null}>, subjects: array<string, Item|Attachment|Category|Tag|ItemLink>, subcategory_counts: array<string, int>}  $list
     * @return array<string, bool>
     */
    private function canRestore(?User $user, Container $container, array $list): array
    {
        $parents = $this->attachmentItems($list);

        $containerWide = null;

        $flags = [];

        foreach ($list['entries'] as $entry) {
            $subject = $list['subjects'][$entry['ulid']];

            $flags[$entry['ulid']] = match (true) {
                $subject instanceof Item => Gate::forUser($user)->allows('delete', $this->inContainer($subject, $container)),
                $subject instanceof Attachment => ($parent = $parents[$subject->item_id] ?? null) !== null
                    && Gate::forUser($user)->allows('delete', $this->inContainer($parent, $container)),
                // Relationen: `update` på båda ändarna, som i restore(). Itemen
                // lades i minnet av ListTrash.
                $subject instanceof ItemLink => $subject->relationLoaded('fromItem') && $subject->relationLoaded('toItem')
                    && Gate::forUser($user)->allows('update', $subject->getRelation('fromItem'))
                    && Gate::forUser($user)->allows('update', $subject->getRelation('toItem')),
                // Kategori och tagg — containervida, som i restore(). EN fråga
                // för hela listan, se docblocken.
                default => $containerWide ??= Gate::forUser($user)->allows('update', $container),
            };
        }

        return $flags;
    }

    /**
     * Bilagornas items, i EN fråga för hela listan och nycklade på sitt
     * löpnummer.
     *
     * `withTrashed()`: en bilaga vars item ligger i papperskorgen ska ge
     * samma svar här som rutten ger — den når `RestoreContent` och får
     * `trash.parent_deleted`, den blir inte 403. Exakt samma uppslag och
     * samma skäl som i `authorizeRestore()` och i
     * App\Actions\Trash\RestoreContent.
     *
     * @param  array{entries: list<array{type: string, ulid: string, label: string, context: string|null, deleted_at: Carbon|null, expires_at: Carbon|null}>, subjects: array<string, Item|Attachment|Category|Tag|ItemLink>, subcategory_counts: array<string, int>}  $list
     * @return array<int, Item>
     */
    private function attachmentItems(array $list): array
    {
        $itemIds = [];

        foreach ($list['subjects'] as $subject) {
            if ($subject instanceof Attachment) {
                $itemIds[] = $subject->item_id;
            }
        }

        if ($itemIds === []) {
            return [];
        }

        return Item::withTrashed()
            ->whereIn('id', array_unique($itemIds))
            ->get()
            ->keyBy('id')
            ->all();
    }

    /**
     * Itemet med sin container satt i minnet. Alla rader i listan hör till
     * samma container — den är redan laddad, och `ItemPolicy` läser
     * `$item->container->account` för varje grind.
     */
    private function inContainer(Item $item, Container $container): Item
    {
        $item->setRelation('container', $container);

        return $item;
    }
}
