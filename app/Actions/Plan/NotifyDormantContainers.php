<?php

namespace App\Actions\Plan;

use App\Actions\Notification\CreateNotification;
use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Notification;
use App\Models\Plan;
use App\Models\ScheduleOccurrence;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Plan\DormantContainers;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Beskeden när containrar börjar vila och sju dagar innan en tidsbegränsad
 * Pro tar slut — issue 882 · [[ADR-0138 Vilande containrar]] § 7 och 8. Körs
 * per konto av App\Console\NotifiesDormantContainers.
 *
 * **`container.dormant_notified_at` är spärren.** Vilan räknas fram och
 * lagras inte (App\Support\Plan\DormantContainers), så det är kolumnen som
 * minns att beskedet gått ut. NULL på en vilande container betyder att den
 * ännu inte annonserats; kolumnen sätts efter utskicket och nollas när
 * containern vaknar, så en ny vila ger ett nytt besked. Notiserna och
 * kolumnen skrivs i en transaktion.
 *
 * **Två sorters mottagare.** Ägarkontots ägare och administratörer får ETT
 * `account.containers_paused` per körning, med namnen, den aktiva containern
 * och högst fem öppna uppgifter ur de vilande, närmast först. Var och en
 * som har giltig åtkomst utanför ägarkontot får `container.paused` med
 * containerns namn och ingenting om ägarens plan eller betalning (§ 6).
 *
 * **Varningen före slutet** gäller `voucher` och `transfer_bonus` samt, sedan
 * issue 2815, ett betalt abonnemang som är uppsagt (`cancels_at`). Ett betalt
 * abonnemang utan uppsägning förnyas och varnas inte. Avdubblingen bär
 * prenumerationen, mottagaren och slutdatumet.
 */
class NotifyDormantContainers
{
    /** Hur många dagar före slutet varningen går ut. */
    public const WARN_DAYS = 7;

    /** Högst så många uppgifter bär beskedet. */
    private const MAX_TASKS = 5;

    /** @var list<string> */
    private const TIMED_SOURCES = ['voucher', 'transfer_bonus'];

    public function __construct(
        private readonly CreateNotification $createNotification,
        private readonly DormantContainers $dormant,
    ) {}

    /**
     * Annonserar nya vilande containrar och nollar de som vaknat.
     */
    public function handle(Account $account): void
    {
        $dormantIds = $this->dormant->idsForAccount($account);

        // Vaknade containrar får ett nytt besked nästa gång de vilar.
        Container::query()
            ->where('account_id', $account->id)
            ->whereNotNull('dormant_notified_at')
            ->when($dormantIds !== [], fn ($query) => $query->whereNotIn('id', $dormantIds))
            ->update(['dormant_notified_at' => null]);

        // Utan containertak finns inget val att minnas; ägaren får välja på
        // nytt nästa gång planen har ett (ADR-0138 § 2).
        if (! is_int($account->planLimit('containers')) && $account->active_container_id !== null) {
            $account->forceFill(['active_container_id' => null])->save();
        }

        if ($dormantIds === []) {
            return;
        }

        $fresh = Container::query()
            ->whereIn('id', $dormantIds)
            ->whereNull('dormant_notified_at')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        if ($fresh->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($account, $dormantIds, $fresh): void {
            $this->notifyOwners($account, $dormantIds);

            foreach ($fresh as $container) {
                $this->notifySharedWith($container, $account);
            }

            Container::query()->whereIn('id', $fresh->modelKeys())->update(['dormant_notified_at' => now()]);
        });
    }

    /**
     * Varnar ägarkontot sju dagar innan en tidsbegränsad Pro tar slut.
     *
     * @return int antalet notiser som skapades
     */
    public function warnBeforeEnd(Account $account): int
    {
        $subscription = $account->subscription;

        if (! $subscription instanceof Subscription || ! $subscription->isCurrent()) {
            return 0;
        }

        // Issue 2815: ett uppsagt betalt abonnemang slutar när Paddle säger
        // (`cancels_at`); en kod eller bonus när perioden tar slut.
        $endsAt = $subscription->source === 'paid'
            ? $subscription->cancels_at
            : (in_array($subscription->source, self::TIMED_SOURCES, true) ? $subscription->current_period_end : null);

        if ($endsAt === null || $endsAt->greaterThan(now()->addDays(self::WARN_DAYS))) {
            return 0;
        }

        // En familjeplan som täcker kontot gäller kvar när den egna går ut.
        if ($account->currentPlan()->getKey() !== $account->ownPlan()->getKey()) {
            return 0;
        }

        $free = Plan::query()->where('code', 'free')->first();
        $limit = $free?->planLimit('containers');

        if (! is_int($limit) || $this->livingContainers($account)->count() <= $limit) {
            return 0;
        }

        $payload = [
            'ends_on' => $endsAt->toDateString(),
            'has_choice' => $account->active_container_id !== null,
        ];

        $created = 0;

        foreach ($this->ownerRecipients($account) as $recipient) {
            $key = "account.containers_pausing:{$subscription->ulid}:{$recipient->ulid}:{$endsAt->getTimestamp()}";
            $before = Notification::query()->where('dedupe_key', $key)->exists();

            $this->createNotification->handle(
                type: Notification::TYPE_ACCOUNT_CONTAINERS_PAUSING,
                account: $account,
                user: $recipient,
                payload: $payload,
                dedupeKey: $key,
            );

            if (! $before) {
                $created++;
            }
        }

        return $created;
    }

    /**
     * @param  list<int>  $dormantIds
     */
    private function notifyOwners(Account $account, array $dormantIds): void
    {
        $names = Container::query()
            ->whereIn('id', $dormantIds)
            ->orderBy('created_at')
            ->orderBy('id')
            ->pluck('name')
            ->all();

        $active = $this->livingContainers($account)
            ->reject(fn (Container $container): bool => in_array($container->id, $dormantIds, true))
            ->pluck('name')
            ->implode(', ');

        $payload = [
            'containers' => $names,
            'active' => $active,
            'has_choice' => $account->active_container_id !== null,
            'tasks' => $this->upcomingTasks($dormantIds),
        ];

        foreach ($this->ownerRecipients($account) as $recipient) {
            $this->createNotification->handle(
                type: Notification::TYPE_ACCOUNT_CONTAINERS_PAUSED,
                account: $account,
                user: $recipient,
                payload: $payload,
            );
        }
    }

    /**
     * Personerna med giltig åtkomst utanför ägarkontot. Beskedet nämner bara
     * containern: ägarens plan och betalning rör inte dem (ADR-0138 § 6).
     */
    private function notifySharedWith(Container $container, Account $owner): void
    {
        $grants = ContainerAccess::query()->valid()->where('container_id', $container->id)->get();

        $userIds = $grants->where('grantee_type', 'user')->pluck('grantee_id')->map(fn ($id): int => (int) $id);

        $accountIds = $grants->where('grantee_type', 'account')->pluck('grantee_id')->all();

        if ($accountIds !== []) {
            $userIds = $userIds->merge(
                DB::table('account_user')->whereIn('account_id', $accountIds)->pluck('user_id')->map(fn ($id): int => (int) $id),
            );
        }

        $members = DB::table('account_user')->where('account_id', $owner->id)->pluck('user_id')->map(fn ($id): int => (int) $id)->all();

        $recipients = User::query()->whereIn('id', $userIds->unique()->diff($members)->values()->all())->get();

        foreach ($recipients as $recipient) {
            $this->createNotification->handle(
                type: Notification::TYPE_CONTAINER_PAUSED,
                account: $owner,
                user: $recipient,
                container: $container,
                payload: ['container' => $container->name, 'container_ulid' => $container->ulid],
            );
        }
    }

    /**
     * Öppna uppgifter med datum ur de vilande containrarna, närmast först.
     *
     * @param  list<int>  $dormantIds
     * @return list<array{title: string, container: string, date: string}>
     */
    private function upcomingTasks(array $dormantIds): array
    {
        $occurrences = ScheduleOccurrence::query()
            ->active()
            ->whereNotNull('due_at')
            ->whereHas('schedule', fn ($schedule) => $schedule
                ->where('is_active', true)
                ->whereHas('item', fn ($item) => $item->whereIn('item.container_id', $dormantIds)))
            ->with('schedule.item.container')
            ->orderBy('due_at')
            ->orderBy('id')
            ->limit(self::MAX_TASKS)
            ->get();

        $tasks = [];

        foreach ($occurrences as $occurrence) {
            $schedule = $occurrence->schedule;

            $tasks[] = [
                'title' => (string) $schedule?->title,
                'container' => (string) $schedule?->item?->container?->name,
                'date' => $occurrence->due_at->toDateString(),
            ];
        }

        return $tasks;
    }

    /**
     * @return Collection<int, User>
     */
    private function ownerRecipients(Account $account)
    {
        return $account->users()->wherePivotIn('role', ['owner', 'admin'])->get();
    }

    /**
     * Kontots levande containrar utom inboxar, äldst först.
     *
     * @return Collection<int, Container>
     */
    private function livingContainers(Account $account)
    {
        return Container::query()
            ->where('account_id', $account->id)
            ->whereNull('inbox_user_id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }
}
