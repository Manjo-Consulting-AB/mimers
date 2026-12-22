<?php

namespace App\Http\Controllers;

use App\Actions\Tag\ListTags;
use App\Actions\Transaction\ListAccessibleTransactions;
use App\Actions\Transaction\ResolveFinanceScopes;
use App\Http\Requests\Transaction\FinanceFilterRequest;
use App\Models\Tag;
use App\Models\User;
use App\Support\Access\ItemScope;
use App\Support\Transaction\CostReport;
use App\Support\Transaction\ReportRange;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Finances över hela kontot — `GET /finances`, issue 1806 · [[ADR-0103
 * Finances över hela kontot]] Riktning 1–5.
 *
 * Containerns flik *Finances* över varje container användaren når, på samma
 * sätt som `/documents` är dokumentfliken över allt. Grinden är `auth` och
 * inget mer: en användare utan containrar får tomma summor.
 *
 * **Kontrollern räknar ingenting** ([[ADR-0024 Tunna controllers och
 * actions]]). Urvalet kommer ur ResolveFinanceScopes, summorna ur CostReport
 * och raderna ur ListAccessibleTransactions (issue 1805).
 *
 * **Den fria halvan** — `totals`, `yearTotals`, `byContainer`, `year` — räknas
 * över `all` och läser aldrig querysträngen, så brickorna och donuten är
 * desamma med och utan filter. Året räknas i användarens tidszon, som i
 * ContainerCostController.
 *
 * **Rapporten** följer ContainerCostController::report(). Är `reportable`
 * tom är `report` `null` och querysträngen läses aldrig: ett filter ger
 * varken fel eller 403 (Riktning 5). Annars är nedbrytningen per container,
 * eller per kategori när exakt en container är vald (CostReport avgör), och
 * perioden är de senaste tolv månaderna när ingen gräns är vald (ADR-0131).
 *
 * **`rows`:** utan filter hela `all`, inom förvalsperiodens datum; med filter bara `reportable`, så att ett
 * filter aldrig når en container vars ägare inte betalat för rapporten.
 */
class FinanceController extends Controller
{
    public function __invoke(
        Request $request,
        ResolveFinanceScopes $resolveScopes,
        CostReport $report,
        ListAccessibleTransactions $listTransactions,
        ListTags $listTags,
    ): Response {
        $user = $request->user();

        $scopes = $resolveScopes->handle($user);

        $year = Carbon::now($user->preferredTimezone())->format('Y');

        $finances = $report->financesForContainers($scopes['all']);

        $filter = $scopes['reportable'] === []
            ? []
            : app(FinanceFilterRequest::class)->validated();

        $reportData = $scopes['reportable'] === []
            ? null
            : $this->report($report, $scopes['reportable'], $scopes['excluded'], $user, $filter);

        $filtered = $reportData !== null && $this->isFiltered($filter);

        // Taggar hör till en container: väljaren finns bara när exakt en
        // rapporterbar container är vald (ADR-0124 § 4).
        $selected = $report->selectedContainer($scopes['reportable'], $filter);

        return Inertia::render('Finances/Index', [
            'totals' => $finances['totals'],
            'yearTotals' => $report->yearForContainers($scopes['all'], $year)['totals'],
            'byContainer' => $finances['breakdown'],
            'year' => (int) $year,
            // withQueryString: sidlänkarna bär exakt det som står i adressen,
            // inte rapportens förvalda månad (annars byter sida 2 fråga).
            // Utan filter och med en rapport: alla containrar, avgränsade till
            // förvalsperiodens datum. Utan rapport oavgränsat som förr.
            'rows' => ($filtered
                ? $listTransactions->handle($user, $scopes['reportable'], $this->rowFilter($reportData['filter']))
                : $listTransactions->handle($user, $scopes['all'], $reportData === null ? [] : $this->rowFilter(
                    ['from' => $reportData['filter']['from'], 'to' => $reportData['filter']['to']],
                )))->withQueryString(),
            'report' => $reportData,
            'tagOptions' => $selected === null ? [] : $listTags->handle($user, $selected)
                ->map(static fn (Tag $tag): array => ['ulid' => $tag->ulid, 'name' => $tag->name, 'color' => $tag->color])
                ->values()
                ->all(),
        ]);
    }

    /**
     * Är något filter satt? `kind=all` är förvalet och räknas inte.
     *
     * @param  array<string, mixed>  $filter
     */
    private function isFiltered(array $filter): bool
    {
        foreach ($filter as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            if ($key === 'kind' && $value === 'all') {
                continue;
            }

            // Förvalsperioden är inget filter (ADR-0131).
            if ($key === 'range' && $value === ReportRange::LAST_12_MONTHS) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $applied
     * @return array<string, mixed>
     */
    private function rowFilter(array $applied): array
    {
        // `range` är en period, inte en radkolumn: datumen bär den (ADR-0131).
        unset($applied['range']);

        return array_filter($applied, static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    /**
     * @param  array<int, ItemScope>  $scopes  bara `reportable`
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    private function report(CostReport $report, array $scopes, int $excluded, User $user, array $filter): array
    {
        // Perioden (ADR-0131): utan parametrar de senaste tolv månaderna.
        ['range' => $range, 'from' => $from, 'to' => $to] = ReportRange::resolve($filter, $user);

        $kind = $filter['kind'] ?? 'all';
        $counterparty = $filter['counterparty'] ?? $filter['supplier'] ?? null;
        $containers = array_values((array) ($filter['container'] ?? []));

        $params = array_filter([
            'from' => $from,
            'to' => $to,
            'item' => $filter['item'] ?? null,
            'category' => $filter['category'] ?? null,
            'counterparty' => $counterparty,
        ], static fn (?string $value): bool => $value !== null);

        if ($containers !== []) {
            $params['container'] = $containers;
        }

        $tags = array_values((array) ($filter['tags'] ?? []));

        if ($tags !== []) {
            $params['tags'] = $tags;
        }

        // Som på fliken: grafen följer riktningen, nedbrytningen och
        // jämförelsen räknar bara utgifter.
        $period = $report->buildForContainers($scopes, $params + ['kind' => $kind, 'group_by' => 'period', 'period' => 'month']);

        // Periodens totaler över alla filter utom riktningen.
        $totals = $kind === 'all'
            ? $period['totals']
            : $report->buildForContainers($scopes, $params + ['kind' => 'all', 'group_by' => 'container'])['totals'];

        $params['kind'] = 'expense';
        $breakdown = $report->buildForContainers($scopes, $params + ['group_by' => 'category', 'tree' => true]);
        $items = $report->buildForContainers($scopes, $params + ['group_by' => 'item']);

        return [
            'filter' => [
                'range' => $range,
                'from' => $from,
                'to' => $to,
                'item' => $params['item'] ?? null,
                'category' => $params['category'] ?? null,
                'supplier' => $counterparty,
                'counterparty' => $counterparty,
                'kind' => $kind,
                'container' => $containers,
                'tags' => $tags,
            ],
            'period' => $period,
            'breakdown' => $breakdown,
            'items' => $items,
            'totals' => $totals,
            'comparison' => $report->comparisonForContainers($scopes, $params),
            'excluded' => $excluded,
        ];
    }
}
