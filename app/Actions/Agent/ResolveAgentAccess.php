<?php

namespace App\Actions\Agent;

use App\Actions\Access\ResolveItemScope;
use App\Models\Account;
use App\Models\Agent;
use App\Models\AgentAccountGrant;
use App\Models\AgentContainerGrant;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Support\Access\AccessLevel;
use App\Support\Agent\AgentGroup;
use App\Support\Agent\AgentLevels;
use App\Support\Plan\DormantContainers;
use Illuminate\Support\Facades\DB;

/**
 * Vilken nivå har agenten i en grupp för en container, eller för ett item i
 * den? Det enda stället som svarar, se [[ADR-0087 MCP-server för agenter]]
 * Riktning 6 och [[ADR-0028 Åtkomst på itemnivå]].
 *
 * Nivån är den lägsta av
 *
 * 1. kontots nivå för gruppen (`agent_account_grant`),
 * 2. containerns nivå för gruppen (`agent_container_grant`),
 * 3. ägarens tak (`container_access.agent_level`) när containern inte är
 *    användarens egen,
 * 4. användarens egen nivå, ur `ResolveItemScope`.
 *
 * En saknad rad i 1 eller 2 är ingen åtkomst, och en `null` i något lager gör
 * hela svaret `null`. Dessutom är svaret `null` när agenten är pausad, när
 * agentens användare inte har Pro eller Pro+, och när containerns ägarkonto
 * inte har det (Riktning 4). Planerna prövas vid varje anrop, så en
 * nedgradering tar åtkomsten utan att någon rad ändras.
 *
 * **Ägarens tak räknas på de rader som täcker itemet.** `agent_level` sitter
 * på varje `container_access`-rad. För en container är det de container-breda
 * raderna; för ett item de container-breda plus rader på itemet självt eller
 * på en förfader (`parent`-kanter uppåt). Taket är den lägsta `agent_level`
 * bland dem, och en täckande rad med NULL stänger ute agenten helt — annars
 * kunde en item-rad med högt tak lyfta en container-bred rad som ägaren
 * stängt. Taket gäller medlemmens agenter gemensamt (Riktning 6, *Takets regler*).
 *
 * Är kontot fruset (`read_only` eller `closed`) eller bär det ett bekräftat
 * dödsfall kapas nivån till `read`: agenten kan läsa men inte skriva, som
 * användaren (Riktning 11, [[ADR-0112 Konto efter dödsfall]] § 9). Spärren
 * gäller agentens eget konto och containerns ägarkonto lika, se regel 4 i
 * [[Konton och åtkomst]] § Behörighetsregler. Ett bekräftat dödsfall står
 * utanför `status`, så det måste prövas för sig.
 *
 * Inkorgen är användarens egen när hen äger den; någon annans inkorg ger
 * `ResolveItemScope` ingen åtkomst alls.
 */
class ResolveAgentAccess
{
    public function __construct(private readonly ResolveItemScope $resolveItemScope) {}

    /**
     * @param  bool  $respectWriteLock  `false` ger nivån utan skrivspärren.
     *                                  `McpTool::requireLevel` använder det för
     *                                  att skilja ett tillfälligt låst konto
     *                                  (`auth.forbidden`) från en för låg nivå
     *                                  (`agent.forbidden`).
     */
    public function handle(
        Agent $agent,
        AgentGroup $group,
        Container $container,
        ?Item $item = null,
        bool $respectWriteLock = true,
    ): ?string {
        if ($agent->isPaused()) {
            return null;
        }

        $user = $agent->user;

        if (! $this->planIncludesMcpFor($agent->account)
            || ! $this->planIncludesMcpFor($container->account)) {
            return null;
        }

        $accountLevel = AgentAccountGrant::query()
            ->where('agent_id', $agent->id)
            ->where('group', $group->value)
            ->value('level');

        if ($accountLevel === null) {
            return null;
        }

        $containerLevel = AgentContainerGrant::query()
            ->where('agent_id', $agent->id)
            ->where('container_id', $container->id)
            ->where('group', $group->value)
            ->value('level');

        if ($containerLevel === null) {
            return null;
        }

        if ($item !== null && (int) $item->container_id !== (int) $container->id) {
            return null;
        }

        $scope = $this->resolveItemScope->handle($user, $container);
        $userLevel = $item === null ? $scope->unrestrictedLevel() : $scope->levelFor($item->id);

        $ceiling = $item === null
            ? $this->containerCeiling($agent, $container)
            : ($this->isOwnContainer($agent, $container) ? AccessLevel::DELETE : $this->ownerCeiling($agent, $container, $item));

        $level = AgentLevels::min($accountLevel, $containerLevel, $ceiling, $userLevel);

        // Skrivspärren (regel 4): ett fruset konto — `read_only`, `closed`
        // eller ett bekräftat dödsfall — tillåter läsning men inte skrivning,
        // och det gäller agenten som användaren. Policyn prövar det för
        // användaren men ligger utanför MCP-verktygens väg, så taket sätts
        // här (issue 409, issue 586). Både agentens eget konto och
        // containerns ägarkonto räknas (#1456).
        if ($respectWriteLock
            && $level !== null
            && AccessLevel::rank($level) > AccessLevel::rank(AccessLevel::READ)
            && $this->isWriteLocked($agent, $container)) {
            return AccessLevel::READ;
        }

        return $level;
    }

    /**
     * Är något av kontona låst för skrivning? Regel 4 gäller utan skillnad
     * agentens eget konto och containerns ägarkonto: ett `read_only` eller
     * `closed` konto, eller ett konto med bekräftat dödsfall, nekar allt
     * skrivande oavsett behörighet.
     */
    public function isWriteLocked(Agent $agent, Container $container): bool
    {
        return $this->accountIsWriteLocked($agent->account)
            || $this->accountIsWriteLocked($container->account);
    }

    /**
     * Vilar containern ([[ADR-0138 Vilande containrar]] § 3)? Läses genom
     * DormantContainers; en vilande container går att läsa och radera men
     * inte att ändra, för agenten som för användaren.
     */
    public function isDormant(Container $container): bool
    {
        return app(DormantContainers::class)->isDormant($container);
    }

    private function accountIsWriteLocked(Account $account): bool
    {
        return $account->isDeceasedConfirmed()
            || in_array($account->status, ['read_only', 'closed'], true);
    }

    /**
     * Ingår MCP i kontots plan? Ett bekräftat dödsfall avslutar
     * prenumerationen i samma transaktion ([[ADR-0112 Konto efter dödsfall]]
     * § 9), så `currentPlan()` faller till `free` — men läsrätten för
     * medlemmarnas agenter ska bestå. Den avslutade prenumerationens plan
     * räknas därför fortfarande, och bara för ett konto med bekräftat
     * dödsfall. Nivån kapas sedan till `read` av skrivspärren nedan.
     *
     * **Bara prenumerationen som var aktiv när dödsfallet bekräftades
     * räknas.** `ConfirmDeath` flyttar slutet på en rad som bar sin plan då
     * (`isCurrent()`); en rad som redan löpt ut rörs inte. Undantaget kräver
     * därför att slutet ligger vid eller efter `deceased_confirmed_at` — en
     * sedan länge utgången Pro-rad ger ingen MCP-åtkomst (arkitektsvar på
     * PR #2021, 2026-12-02).
     *
     * Publik eftersom `ContainerGate` prövar containerns ägarkonto på samma
     * sätt som verktygen gör; annars kunde listan och verktygen glida isär.
     */
    public function planIncludesMcpFor(Account $account): bool
    {
        if (AgentLevels::planIncludesMcp($account)) {
            return true;
        }

        $subscription = $account->subscription;

        return $account->isDeceasedConfirmed()
            && $account->deceased_confirmed_at !== null
            && $subscription?->plan !== null
            && in_array($subscription->plan->code, AgentLevels::PLAN_CODES, true)
            && $subscription->current_period_end->greaterThanOrEqualTo($account->deceased_confirmed_at);
    }

    /**
     * Taket för agentens användare i en hel container: högsta nivån i
     * användarens egen container, annars ägarens `agent_level` (issue 408).
     * `null` är inget tak alls, alltså ingen åtkomst.
     */
    public function containerCeiling(Agent $agent, Container $container): ?string
    {
        return $this->isOwnContainer($agent, $container)
            ? AccessLevel::DELETE
            : $this->ownerCeiling($agent, $container, null);
    }

    public function isOwnContainer(Agent $agent, Container $container): bool
    {
        if ($container->inbox_user_id !== null) {
            return (int) $container->inbox_user_id === (int) $agent->user_id;
        }

        return $agent->user->accounts()->whereKey($container->account_id)->exists();
    }

    private function ownerCeiling(Agent $agent, Container $container, ?Item $item): ?string
    {
        $user = $agent->user;
        $accountIds = $user->accounts->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $itemIds = $item === null ? [] : $this->selfAndAncestors((int) $item->id);

        $rows = ContainerAccess::query()
            ->where('container_id', $container->id)
            ->where(function ($query) use ($itemIds): void {
                $query->whereNull('item_id');

                if ($itemIds !== []) {
                    $query->orWhereIn('item_id', $itemIds);
                }
            })
            ->validFor($user, $accountIds)
            ->get(['agent_level']);

        if ($rows->isEmpty()) {
            return null;
        }

        return AgentLevels::min(...$rows->pluck('agent_level')->all());
    }

    /**
     * @return list<int> itemet självt och dess förfäder längs `parent`-kanter
     */
    private function selfAndAncestors(int $itemId): array
    {
        $seen = [$itemId => true];
        $frontier = [$itemId];

        while ($frontier !== []) {
            $parents = DB::table('item_link')
                ->whereNull('item_link.deleted_at')
                ->whereIn('to_item_id', $frontier)
                ->where('relation', 'parent')
                ->pluck('from_item_id');

            $frontier = [];

            foreach ($parents as $parent) {
                $parent = (int) $parent;

                if (! isset($seen[$parent])) {
                    $seen[$parent] = true;
                    $frontier[] = $parent;
                }
            }
        }

        return array_keys($seen);
    }
}
