<?php

namespace App\Http\Controllers;

use App\Actions\Access\ResolveItemScope;
use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Security\RecordSecurityEvent;
use App\Exceptions\Api\ApiException;
use App\Http\Resources\ContainerResource;
use App\Http\Resources\ExportResource;
use App\Jobs\BuildContainerExport;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\Export;
use App\Models\Item;
use App\Models\SecurityLog;
use App\Support\Frontend\ApiErrorTranslator;
use App\Support\Sort\NameOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Webbens exportyta — knappen som beställer en påse med hela containern, väntan
 * medan jobbet packar, nedladdningen och de sju dagarna, se issue 67c
 * § Beslut 1–8. API-motsvarigheten är
 * App\Http\Controllers\Api\ExportController.
 *
 * **Exporten är fri på alla plannivåer, med flit** (Beslut 2). Grinden är
 * `view()` och ingenting annat: den som får läsa containern får exportera den.
 * Ingen ExportPolicy, ingen ny policymetod, ingen plangrind och inget anrop
 * till Entitlements — `/api` sätter `view` på alla tre metoderna (issue 41a
 * § Beslut 3), och vyn skärper inte det. En `read`-deltagare som kan se allt i
 * containern kan också ta ut det, och det är produktlöftet gjort till en knapp:
 * *"påminnelserna skapar vanan, exporten skapar förtroendet"*
 * ([[Planer och kvoter]] § Gränserna i MVP, [[ADR-0014 Prismodell]]).
 *
 * **Ingenting av `/api` byggs om.** `ExportResource` delas rakt av — samma
 * sex nycklar som `/api` svarar med, så vyn formulerar ingen egen form av en
 * exportrad — och nedladdningen går till den befintliga
 * `/exports/{export}/download` (issue 41b). Ingen ny leveransrutt och ingen
 * kopia av `ExportDownloadController`.
 *
 * **`BuildContainerExport` rörs inte** (omfångsrutan). Jobbet är
 * statusmaskinen `pending` → `running` → `ready`/`failed` och sätter
 * `expires_at`; formatet och innehållet är 41a:s beslut. Den här ytan köar
 * det och läser raden.
 *
 * **Ingen ny FormRequest** (Beslut "Ingen ny FormRequest" i omfångsrutan):
 * beställningen har ingen kropp.
 *
 * **`createExport()` är medvetet en andra kopia** av den transaktion som
 * `Api\ExportController::store()` gör — dubblettspärren, låset på
 * containerraden och raden. `app/Http/Controllers/Api/**` och
 * `app/Actions/**` ligger båda utanför den här issuens omfång, så skrivningen
 * kan inte brytas ut; två formuleringar av "högst en pågående export per
 * container" får inte glida isär. Ändras den ena ska den andra ändras. Samma
 * avvägning som `OwnershipTransferController::createTransfer()` gjorde i 67b
 * och `LoanController::assertNoOpenLoan()` i 67a.
 *
 * Rutterna ligger bakom `auth` (routes/web.php) — en utloggad besökare
 * skickas till /login av middlewaren och når aldrig de här metoderna.
 */
class ExportController extends Controller
{
    /**
     * GET /containers/{container}/export — containerns exporter, nyast först.
     *
     * Listan är anroparens egna beställningar, precis som API-kontrollerns
     * index(): en export är byggd för exakt det beställaren nådde och hör till
     * henne — andras exporter av samma container syns inte.
     *
     * Ordningen är `created_at` fallande och därefter `id` fallande, samma som
     * kontoexportens lista (issue 1932): två beställningar i samma sekund
     * hamnar annars i godtycklig ordning, och den nyaste ska alltid stå överst.
     *
     * `exports` är `ExportResource`-rader, samma sex nycklar som `/api`
     * svarar med. Ingen `can`-flagga: grinden för att beställa är samma
     * `view()` som släppte in användaren hit, så det finns inget svar att
     * rita olika för två användare (Beslut 2).
     *
     * **Väntan hanteras i vyn, inte här** (Beslut 3). En rad som är `pending`
     * eller `running` ritas som "påsen packas", och sidan laddar om BARA den
     * här propen tills raden är klar eller misslyckad. Servern svarar alltså
     * alltid med sanningen om den här sidladdningen — ingen pollrutt, ingen
     * websocket och inget paket.
     *
     * Ägarkontot laddas uttryckligen: `ContainerResource::make()` läser
     * `$container->account`, och `ContainerPolicy::view()` läser samma
     * relation — utan den hade den kostat ett uppslag.
     */
    public function index(Request $request, Container $container, ResolveItemScope $scope): Response
    {
        Gate::authorize('view', $container);

        $container->loadMissing(['account', 'coverAttachment.storedFile.derivatives']);

        $exports = $container->exports()
            ->with('item')
            ->where('requested_by_user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        // Issue 446: pärmen ingår i Pro. Fria konton får en rad om planen och
        // ingen formulärdata alls — itemlistan läses bara när formuläret ritas.
        $canBinder = $container->account->planLimit('pdf_binder') !== false;

        return Inertia::render('Containers/Export', [
            'container' => ContainerResource::make($container)->resolve($request),
            'exports' => ExportResource::collection($exports)->resolve($request),
            'binder' => [
                'available' => $canBinder,
                'items' => $canBinder ? $this->itemsWithAttachments($scope, $request, $container) : [],
            ],
        ]);
    }

    /**
     * POST /containers/{container}/export — beställer en export, 302 tillbaka
     * till sidan.
     *
     * **En pågående export blockerar en ny, och det är ett svar — inte ett
     * fel** (Beslut 4). `export.already_running` bär den pågående radens ULID,
     * och på webben blir koden en mening som pekar på den raden i listan i
     * stället för en rå JSON-kropp — samma mönster som `transfer` i
     * App\Http\Controllers\OwnershipTransferController::store() och `quota` i
     * ContainerController::store(). **En färdig export hindrar däremot inte en
     * ny**: innehållet ändras, och användaren ska kunna ta en ny påse.
     *
     * Nyckeln är `export` och inte ett fältnamn: felet handlar om containerns
     * tillstånd och inte om vad användaren skrev, och beställningen har inget
     * fält att sätta det på.
     *
     * Jobbet köas EFTER transaktionen är klar (Beslut 1 i `Api\
     * ExportController`), precis som `GenerateImageDerivatives`: en köad
     * körning som hann läsa raden innan den var committad hade kunnat packa en
     * påse som aldrig blev till.
     */
    public function store(
        Request $request,
        Container $container,
        ApiErrorTranslator $translator,
        RecordSecurityEvent $recordSecurityEvent,
    ): RedirectResponse {
        Gate::authorize('view', $container);

        try {
            $export = $this->createExport($request, $container);
        } catch (ApiException $e) {
            throw ValidationException::withMessages(['export' => $translator->message($e)]);
        }

        // Issue 113: en beställd export. En export är hela containern i en
        // fil — den lämnar systemet. En dubblettspärrad beställning kastade
        // ovanför och loggar ingenting, för ingenting hände.
        $recordSecurityEvent->handle(
            action: SecurityLog::ACTION_EXPORT_REQUESTED,
            account: $container->account,
            user: $request->user(),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            meta: ['export' => $export->ulid],
        );

        BuildContainerExport::dispatch($export);

        // Issue 565: ingen flash. Raden finns redan i listan när sidan ritas —
        // redirecten skickar med den i `exports` — och ett meddelande bredvid
        // hade fått läsaren att tro att raden var den gamla.
        return redirect()->route('containers.export', $container);
    }

    /**
     * DELETE /containers/{container}/exports/{export} — tar bort en export ur
     * listan, 302 tillbaka till sidan. Issue 1564.
     *
     * Grinden är `view` på containern, som resten av sidan, och raden måste
     * vara anroparens egen. Listan visar bara ens egna beställningar, så en
     * annans export svarar 404 och inte 403. Vi bekräftar inte att den finns.
     *
     * **En export som packas raderas inte.** Jobbet skriver filen och raden
     * efter oss, och en radering mitt i ett bygge hade lämnat en fil utan rad.
     * Svaret är ett formulärfel på nyckeln `export`, som dubblettspärren.
     *
     * **Bara en aktiv export loggas.** `ready` med `expires_at` i framtiden
     * är en fil man kunde hämta, och att den försvinner hör hemma i
     * containerns historik. En utgången eller misslyckad rad hade ingen fil att
     * hämta, och att den plockas bort ur listan är ingen händelse.
     *
     * Raden raderas helt (ingen papperskorg, ADR-0008 § Uppföljning
     * 2026-09-26). Filen tas bort i samma låsta transaktion som raden, i samma
     * form som App\Console\PurgesExpiredExports: bytena först och raden sedan.
     * En fil som redan saknas på disken är inget fel.
     */
    public function destroy(
        Request $request,
        Container $container,
        Export $export,
        ApiErrorTranslator $translator,
        RecordAuditEvent $recordAuditEvent,
    ): RedirectResponse {
        Gate::authorize('view', $container);

        abort_unless($export->requested_by_user_id === $request->user()->id, 404);

        $container->loadMissing('account');

        try {
            DB::transaction(function () use ($request, $container, $export, $recordAuditEvent): void {
                $locked = Export::query()->whereKey($export->getKey())->lockForUpdate()->first();

                if ($locked === null) {
                    return;
                }

                if (in_array($locked->status, [Export::STATUS_PENDING, Export::STATUS_RUNNING], true)) {
                    throw ApiException::make('export.still_running', ['export' => $locked->ulid], 422);
                }

                $active = $locked->status === Export::STATUS_READY
                    && $locked->expires_at !== null
                    && $locked->expires_at->isFuture();

                if ($locked->storage_path !== null) {
                    Storage::disk('files')->delete($locked->storage_path);
                }

                $locked->delete();

                if ($active) {
                    $recordAuditEvent->handle(
                        action: AuditLog::ACTION_EXPORT_DELETED,
                        account: $container->account,
                        user: $request->user(),
                        container: $container,
                        subjectType: 'export',
                        subjectUlid: $locked->ulid,
                        meta: ['kind' => $locked->kind],
                    );
                }
            });
        } catch (ApiException $e) {
            throw ValidationException::withMessages(['export' => $translator->message($e)]);
        }

        return redirect()
            ->route('containers.export', $container)
            ->with('status', 'export-deleted');
    }

    /**
     * Beställningen: raden och dubblettspärren, i EN transaktion med
     * containerraden låst — se klassens docblock om varför den står här en
     * andra gång och `Api\ExportController::store()` om varför låset krävs.
     *
     * Två samtidiga POST:ar mot samma container måste köa på låset, så bara den
     * första hinner skapa sin `pending`-rad — den andra läser den och får
     * 422. Utan låset hade ett dubbelklick, två flikar eller en klients retry
     * kunnat skapa två rader, och två `BuildContainerExport` hade packat
     * samma container till två påsar.
     *
     * `container_id`, `requested_by_user_id` och `status` sätts explicit på
     * modellinstansen, aldrig via massildelning: App\Models\Export har
     * `#[Fillable([])]`.
     *
     * Delas av BinderController (issue 446): pärmen är en exportrad med
     * `kind = binder` och sina val i `options`, och spärren "högst en pågående
     * export" gäller båda slagen — därför ingen tredje kopia av transaktionen.
     *
     * @param  array<string, mixed>|null  $options
     *
     * @throws ApiException
     */
    public function createExport(Request $request, Container $container, string $kind = Export::KIND_ZIP, ?array $options = null, ?Item $item = null): Export
    {
        return DB::transaction(function () use ($request, $container, $kind, $options, $item): Export {
            Container::whereKey($container->id)->lockForUpdate()->first();

            $existing = $container->exports()
                ->whereIn('status', [Export::STATUS_PENDING, Export::STATUS_RUNNING])
                ->first();

            if ($existing instanceof Export) {
                throw ApiException::make('export.already_running', ['export' => $existing->ulid], 422);
            }

            $export = new Export;
            $export->container_id = $container->id;
            $export->requested_by_user_id = $request->user()->id;
            $export->status = Export::STATUS_PENDING;
            $export->kind = $kind;
            $export->options = $options;
            $export->item_id = $item?->id;
            $export->save();

            return $export;
        });
    }

    /**
     * Items med bilagor inom beställarens omfång, för urvalet i pärmformuläret.
     * Omfånget är samma som BinderBuilder löser: ett item beställaren inte når
     * visas aldrig, och en bilaga som ändå skickas in för det tas inte med av
     * byggaren.
     *
     * @return list<array{ulid: string, name: string, attachments: list<array{ulid: string, filename: string}>}>
     */
    private function itemsWithAttachments(ResolveItemScope $scope, Request $request, Container $container): array
    {
        $ids = $scope->handle($request->user(), $container)->itemIds();

        $user = $request->user();

        return NameOrder::orderBy(
            Item::query()
                ->where('container_id', $container->id)
                ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
                ->whereHas('attachments')
                ->with(['attachments' => fn ($q) => NameOrder::orderBy($q, $user, 'filename')->orderBy('id')]),
            $user,
            'name',
        )
            ->orderBy('id')
            ->get()
            ->map(fn (Item $item): array => [
                'ulid' => $item->ulid,
                'name' => $item->name,
                'attachments' => $item->attachments
                    ->map(fn ($a): array => ['ulid' => $a->ulid, 'filename' => $a->filename])
                    ->values()
                    ->all(),
            ])
            ->all();
    }
}
