<?php

namespace App\Console;

use App\Actions\Plan\StartDowngrade;
use App\Models\Account;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageCounter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Konton som blivit utan plan och ligger över Free:s utrymme — nattligt, se
 * [[Planer och kvoter]] § Nedgradering och [[ADR-0139 Betalningen genom
 * Paddle]] § Sanningen om abonnemanget. Utan det här startar nedgraderingen
 * bara när någon lämnar en familj, så en kod eller bonus som tar slut leder
 * inte till något.
 *
 * Urvalet: status `active`, en prenumerationsrad som inte längre bär sin plan
 * (`Subscription::scopeCurrent()` är tvärtemot), oavsett `source`, inte
 * medlem i en familj, och förbrukningen över Free:s `storage_bytes`. De får
 * StartDowngrade med `over_quota`; ett konto som redan är `read_only` matchar
 * inte, så nedgraderingen startar en gång.
 *
 * Ett konto som redan gått igenom hela nedgraderingen (`downgraded_at` på
 * raden, satt av EnforcesDowngrades) fryses inte igen — märket gäller bara
 * så länge det inte är äldre än periodens slut, så ett senare abonnemang
 * nollställer det av sig självt.
 *
 * Schemaläggs i routes/console.php med `Schedule::call`, aldrig
 * `Schedule::command` — se AGENTS.md § Subprocesser i driftmiljön.
 */
class StartsDowngradeForLapsedPlans
{
    public function __construct(private readonly StartDowngrade $startDowngrade) {}

    /** @return int Antalet konton som fick en nedgradering. */
    public function handle(): int
    {
        $limit = Plan::query()->where('code', 'free')->first()?->planLimit('storage_bytes');

        if (! is_int($limit)) {
            return 0;
        }

        $started = 0;

        Account::query()
            ->where('status', 'active')
            ->whereDoesntHave('familyMembership')
            ->whereHas('subscription', function (Builder $q): void {
                /** @var Builder<Subscription> $q */
                $q->whereNotIn('id', Subscription::query()->current()->select('id'))
                    ->where(function (Builder $q): void {
                        $q->whereNull('downgraded_at')
                            ->orWhereColumn('downgraded_at', '<', 'current_period_end');
                    });
            })
            ->orderBy('id')
            ->each(function (Account $account) use ($limit, &$started): void {
                try {
                    if (UsageCounter::usedBytes((int) $account->getKey()) <= $limit) {
                        return;
                    }

                    $this->startDowngrade->handle($account, 'over_quota');
                    $started++;
                } catch (Throwable $e) {
                    Log::error('downgrade.lapsed_failed', [
                        'account_ulid' => $account->ulid,
                        'exception' => $e::class,
                    ]);
                }
            });

        return $started;
    }
}
