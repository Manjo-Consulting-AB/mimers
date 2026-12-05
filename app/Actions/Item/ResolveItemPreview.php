<?php

namespace App\Actions\Item;

use App\Actions\Access\ResolveItemScope;
use App\Actions\Audit\ListAuditEvents;
use App\Actions\Audit\PresentAuditEvents;
use App\Actions\Schedule\ListItemTasks;
use App\Actions\Schedule\ListTodo;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use App\Support\Field\ItemFieldValues;
use App\Support\Item\ItemStatus;
use App\Support\Transaction\CostReport;
use Illuminate\Http\Request;

/**
 * Kartans förhandsvisning för ETT item — M115 · issue 574 ·
 * [[ADR-0110 Kartans förhandsvisning]] § 1–6.
 *
 * **Ingenting av det här räknas ut på nytt.** Statusen kommer ur
 * App\Support\Item\ItemStatus, uppgifterna ur App\Actions\Schedule\ListItemTasks
 * (med ättlingarna, samma rader och samma behörighet per rad som itemets
 * flik), fälten ur App\Support\Field\ItemFieldValues (samma värdeformat som
 * `ItemResource`), kostnaderna ur App\Support\Transaction\CostReport::forItem()
 * och aktiviteten ur App\Actions\Audit\ListAuditEvents + PresentAuditEvents.
 * Ingen egen regel för status, gruppering, summor eller loggens läsbarhet bor
 * här — en andra formulering hade glidit isär från ytan den beskriver.
 *
 * **Frågorna är fasta.** Antalet beror inte på hur många ättlingar, uppgifter,
 * fält, bilagor eller transaktioner itemet har: varje källa ställer ett fast
 * antal frågor, och sammanställningen sker i minnet. Det är hela skälet att
 * kartans data inte växer — noden bär namn, ikon och status, och resten hämtas
 * först när någon tittar.
 *
 * **Behörigheten är itemets, inte kartans.** Anroparen har redan prövat
 * `ItemPolicy::view`; den här actionen läser samma underträd som itemets sida
 * och visar aldrig mer än den. Läsregeln i [[ADR-0043 Tre loggar]] gäller
 * aktiviteten, så en gäst ser bara sina egna rader.
 *
 * Requesten injiceras i konstruktorn och inte i `handle()`: signaturen är
 * issuens (`handle(User, Container, Item): array`), och `ListItemTasks::row()`
 * behöver requesten för att räkna användarens dag. Det är samma request som
 * rutten körde, inte en ny.
 */
final class ResolveItemPreview
{
    /** Högst två uppgiftsrader i förhandsvisningen (ADR-0110 § 3). */
    public const ROW_LIMIT = 2;

    /** Högst fem fält i förhandsvisningen (ADR-0110 § 4). */
    public const FIELD_LIMIT = 5;

    /** Grupperna i den ordning förhandsvisningen väljer kommande rader ur. */
    private const UPCOMING_GROUPS = [
        ListTodo::GROUP_TODAY,
        ListTodo::GROUP_THIS_WEEK,
        ListTodo::GROUP_UPCOMING,
    ];

    public function __construct(
        private readonly Request $request,
        private readonly ItemStatus $itemStatus,
        private readonly ListItemTasks $listItemTasks,
        private readonly ItemFieldValues $itemFieldValues,
        private readonly CostReport $costReport,
        private readonly ResolveItemScope $resolveItemScope,
        private readonly ListAuditEvents $listAuditEvents,
        private readonly PresentAuditEvents $presentAuditEvents,
    ) {}

    /**
     * Förhandsvisningen: `item`, `tasks`, `fields`, `attachments`,
     * `finances` och `activity`, i den ordningen.
     *
     * @return array{
     *     item: array{ulid: string, name: string, icon: string|null, icon_color: string|null, category: string|null, status: string, updated_at: string},
     *     tasks: array{counts: array<string, int>, rows: list<array<string, mixed>>},
     *     fields: list<array{label: string, type: string, value: string|bool}>,
     *     attachments: array{count: int},
     *     finances: array{count: int, totals: list<array{currency: string, expenses: int, income: int}>},
     *     activity: array<string, mixed>|null
     * }
     */
    public function handle(User $user, Container $container, Item $item): array
    {
        $item->loadMissing(['category', 'container.fields', 'latestFieldPoints', 'ownFields', 'fieldValues']);

        return [
            'item' => [
                'ulid' => $item->ulid,
                'name' => $item->name,
                'icon' => $item->icon,
                'icon_color' => $item->icon_color,
                'category' => $item->category?->name,
                'status' => $this->status($user, $container, $item),
                'updated_at' => $item->updated_at->toIso8601String(),
            ],
            'tasks' => $this->tasks($user, $container, $item),
            'fields' => $this->fields($item),
            'attachments' => ['count' => $item->attachments()->count()],
            'finances' => $this->finances($user, $container, $item),
            'activity' => $this->activity($user, $item),
        ];
    }

    /**
     * Statusen är `ItemStatus::forItems()`:s, alltså samma prick som kartan
     * ritar — ingen egen regel (ADR-0110 § 3).
     */
    private function status(User $user, Container $container, Item $item): string
    {
        return $this->itemStatus->forItems($container, $user, [$item])[$item->ulid] ?? ItemStatus::OK;
    }

    /**
     * Uppgifterna i underträdet: antalet per grupp och högst två rader.
     *
     * **Försenade vinner.** Finns rader i `overdue` visas de två första och
     * ingen kommande rad — en förfallen uppgift är det användaren behöver se.
     * Annars visas de två närmaste kommande, i ordningen `today`,
     * `this_week`, `upcoming`. `no_date` räknas men väljs aldrig som rad
     * (ADR-0110 § 3).
     *
     * Raden är `ListTodo::row()`:s, projektion till de fem nycklarna
     * `ulid`, `title`, `due_at`, `group` och `item`; `item` är `null` när
     * uppgiften hör till itemet självt och ättlingens `{ulid, name}` när den
     * hör till en ättling.
     *
     * @return array{counts: array<string, int>, rows: list<array<string, mixed>>}
     */
    private function tasks(User $user, Container $container, Item $item): array
    {
        $groups = $this->listItemTasks
            ->handle($user, $this->request, $container, $item, true)['groups'];

        $counts = [];

        foreach ([ListTodo::GROUP_OVERDUE, ...self::UPCOMING_GROUPS, ListTodo::GROUP_NO_DATE] as $group) {
            $counts[$group] = count($groups[$group] ?? []);
        }

        $chosen = $groups[ListTodo::GROUP_OVERDUE] !== []
            ? $this->tagGroup($groups[ListTodo::GROUP_OVERDUE], ListTodo::GROUP_OVERDUE)
            : [];

        if ($chosen === []) {
            foreach (self::UPCOMING_GROUPS as $group) {
                $chosen = [...$chosen, ...$this->tagGroup($groups[$group] ?? [], $group)];
            }
        }

        $rows = [];

        foreach (array_slice($chosen, 0, self::ROW_LIMIT) as [$group, $row]) {
            $rows[] = [
                'ulid' => $row['ulid'],
                'title' => $row['schedule']['title'],
                'due_at' => $row['due_at'],
                'group' => $group,
                'item' => $row['item']['ulid'] === $item->ulid ? null : $row['item'],
            ];
        }

        return ['counts' => $counts, 'rows' => $rows];
    }

    /**
     * Raderna med sin grupp, så gruppen följer med när grupperna läggs ihop.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function tagGroup(array $rows, string $group): array
    {
        return array_map(fn (array $row): array => [$group, $row], $rows);
    }

    /**
     * De första fem fälten med ett värde, i fältordningen — containerns
     * efter `position`, därefter itemets egna. Ett tomt fält hoppas över, och
     * ett ja/nej-fält räknas som ett värde bara när det är ja: annars hade en
     * rad *No* tagit platsen från ett fält som säger något (ADR-0110 § 4).
     *
     * @return list<array{label: string, type: string, value: string|bool}>
     */
    private function fields(Item $item): array
    {
        $fields = array_filter(
            $this->itemFieldValues->forItem($item),
            fn (array $field): bool => $field['value'] !== null && $field['value'] !== false,
        );

        $fields = array_slice(array_values($fields), 0, self::FIELD_LIMIT);

        return array_map(fn (array $field): array => [
            'label' => $field['label'],
            'type' => $field['type'],
            'value' => $field['value'],
        ], $fields);
    }

    /**
     * Antalet transaktioner och summorna per valuta i underträdet. Valutorna
     * slås aldrig ihop ([[ADR-0040 Underträdets summor]] § Konsekvenser):
     * `totals` är en post per valuta, med utgifter och intäkter var för sig
     * (ADR-0110 § 5).
     *
     * @return array{count: int, totals: list<array{currency: string, expenses: int, income: int}>}
     */
    private function finances(User $user, Container $container, Item $item): array
    {
        $report = $this->costReport->forItem(
            $container,
            $item,
            $this->resolveItemScope->handle($user, $container),
        );

        return [
            'count' => $report['count'],
            'totals' => array_map(fn (array $total): array => [
                'currency' => $total['currency'],
                'expenses' => $total['amount'],
                'income' => $total['income'],
            ], $report['totals']),
        ];
    }

    /**
     * Den senaste händelsen användaren får läsa, i samma form som
     * historikfliken — eller `null` när ingen rad är läsbar. Läsregeln bor i
     * App\Actions\Audit\ListAuditEvents ([[ADR-0043 Tre loggar]]).
     *
     * @return array<string, mixed>|null
     */
    private function activity(User $user, Item $item): ?array
    {
        return $this->presentAuditEvents
            ->handle($this->listAuditEvents->forItem($user, $item, 1))[0] ?? null;
    }
}
