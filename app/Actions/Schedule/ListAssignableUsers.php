<?php

namespace App\Actions\Schedule;

use App\Actions\Access\ResolveItemScope;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\User;
use App\Support\Access\AccessLevel;
use App\Support\Sort\NameOrder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Vilka som får vara ansvariga för en uppgift — [[ADR-0123 Ansvarig för en
 * uppgift]] § 4, och § 12 för inboxen.
 *
 * Regeln är densamma som för att bocka av uppgiften: personen ska nå itemet
 * på minst `write`. Grinden är `App\Actions\Access\ResolveItemScope`, samma
 * som App\Console\GeneratesTaskNotifications använder, så de två ytorna
 * aldrig kan säga olika saker om vem som kan stänga en uppgift.
 *
 * Kandidaterna är ägarkontots användare, användaren bakom varje GILTIG
 * `user`-rad i `container_access` och användarna i kontot bakom varje giltig
 * `account`-rad. Giltigheten läses ur `ContainerAccess::scopeValid()` och
 * formuleras inte om här — två formuleringar av "giltig" glider isär (se
 * modellens docblock). En kandidat som bara har `read` eller `create`, eller
 * vars rad är avgränsad till ett annat item, faller på grinden.
 *
 * En inbox har ingen ansvarig (§ 12): den ligger på personens eget
 * inbox-item, och där finns ingen annan att lämna uppgiften till.
 *
 * Memon i ResolveItemScope töms FÖRE och EFTER varje anrop. Efter, för att
 * `handle()` löser omfånget för varje kandidat och en nattlig genomgång över
 * hela tabellen annars skulle hålla dem alla samtidigt; anropet står i
 * `finally`, så ett kastat fel inte lämnar memon kvar heller. Före, för att
 * memon kan ha fyllts av en behörighetsprövning som beskriver grafen INNAN
 * ändringen: `ItemMoveController::authorizeMove()` prövar `update` på itemet
 * med `Gate::authorize()` innan `MoveItem` körs, och en flytt som tar itemet
 * ur någons omfång skulle då prövas mot grafen före flytten. Svepet och
 * ReleaseUnreachableAssignees måste alltid se det som gäller nu.
 */
class ListAssignableUsers
{
    public function __construct(
        private readonly ResolveItemScope $scopes,
    ) {}

    /**
     * Personerna som får vara ansvariga för en uppgift på $item, sorterade på
     * `name` och sedan `id`.
     *
     * @return Collection<int, User>
     */
    public function handle(Item $item, ?User $viewer = null): Collection
    {
        $container = $item->container;

        if ($container === null || $container->isInbox()) {
            return new Collection;
        }

        try {
            $this->scopes->flush();

            return $this->candidates($container, $viewer)
                ->filter(fn (User $user): bool => $this->scopes
                    ->forContainers($user, [$container->id])[$container->id]
                    ->allows($item->id, AccessLevel::WRITE))
                ->values();
        } finally {
            $this->scopes->flush();
        }
    }

    /**
     * Samma prövning för en person — den fråga
     * App\Actions\Schedule\ReleaseUnreachableAssignees ställer per schema.
     */
    public function allows(Item $item, User $user): bool
    {
        $container = $item->container;

        if ($container === null || $container->isInbox()) {
            return false;
        }

        try {
            $this->scopes->flush();

            return $this->scopes
                ->forContainers($user, [$container->id])[$container->id]
                ->allows($item->id, AccessLevel::WRITE);
        } finally {
            $this->scopes->flush();
        }
    }

    /**
     * Kandidaterna innan grinden prövas: ägarkontots användare, de giltiga
     * `user`-radernas användare och användarna i kontona bakom de giltiga
     * `account`-raderna. Sorteringen står här och inte efter filtreringen,
     * så att ordningen är densamma oavsett vem som faller.
     *
     * @return Collection<int, User>
     */
    private function candidates(Container $container, ?User $viewer = null): Collection
    {
        $accesses = ContainerAccess::query()
            ->where('container_id', $container->id)
            ->valid()
            ->get(['grantee_type', 'grantee_id']);

        /** @var list<int> $accountIds */
        $accountIds = [(int) $container->account_id];

        /** @var list<int> $userIds */
        $userIds = [];

        foreach ($accesses as $access) {
            if ($access->grantee_type === 'user') {
                $userIds[] = (int) $access->grantee_id;

                continue;
            }

            $accountIds[] = (int) $access->grantee_id;
        }

        $accountIds = array_values(array_unique($accountIds));

        foreach (DB::table('account_user')->whereIn('account_id', $accountIds)->pluck('user_id') as $id) {
            $userIds[] = (int) $id;
        }

        return NameOrder::orderBy(User::query()->whereIn('id', array_values(array_unique($userIds))), $viewer, 'name')
            ->orderBy('id')
            ->get();
    }
}
