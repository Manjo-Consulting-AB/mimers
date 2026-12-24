<?php

namespace App\Console;

use App\Actions\Plan\NotifyDormantContainers;
use App\Models\Account;
use App\Models\Container;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Det dagliga jobbet för vilande containrar — issue 882 ·
 * [[ADR-0138 Vilande containrar]] § 7. Logiken bor i
 * App\Actions\Plan\NotifyDormantContainers; här finns urvalet och skyddet.
 *
 * **Två urval.** Konton som kan ha vilande containrar eller vars spärr
 * (`container.dormant_notified_at`) eller aktiva val behöver nollas, och
 * konton vars tidsbegränsade Pro (`voucher`, `transfer_bonus`) tar slut inom
 * sju dagar.
 *
 * Ett fel för ett konto stoppar inte de andra: varje konto ligger i ett eget
 * try/catch och ett fångat fel loggas som en varning.
 *
 * Schemaläggs i routes/console.php med `Schedule::call`, aldrig
 * `Schedule::command` — se AGENTS.md § Subprocesser i driftmiljön.
 */
class NotifiesDormantContainers
{
    public function handle(): void
    {
        $action = app(NotifyDormantContainers::class);

        Account::query()
            ->where(function ($query): void {
                $query->whereNotNull('active_container_id')
                    ->orWhereIn('id', Container::query()->select('account_id')->whereNotNull('dormant_notified_at'))
                    ->orWhereIn('id', Container::query()
                        ->select('account_id')
                        ->whereNull('inbox_user_id')
                        ->groupBy('account_id')
                        ->havingRaw('COUNT(*) > 1'));
            })
            ->chunkById(100, function ($accounts) use ($action): void {
                foreach ($accounts as $account) {
                    try {
                        $action->handle($account);
                    } catch (Throwable $e) {
                        $this->log($account, 'dormant_containers.notify_failed', $e);
                    }
                }
            });

        Account::query()
            ->whereHas('subscription', fn ($subscription) => $subscription
                ->where(fn ($ends) => $ends
                    ->where(fn ($timed) => $timed
                        ->whereIn('source', ['voucher', 'transfer_bonus'])
                        ->where('current_period_end', '<=', now()->addDays(NotifyDormantContainers::WARN_DAYS)))
                    // Issue 2815: ett uppsagt betalt abonnemang.
                    ->orWhere(fn ($paid) => $paid
                        ->where('source', 'paid')
                        ->whereNotNull('cancels_at')
                        ->where('cancels_at', '<=', now()->addDays(NotifyDormantContainers::WARN_DAYS)))))
            ->with('subscription')
            ->chunkById(100, function ($accounts) use ($action): void {
                foreach ($accounts as $account) {
                    try {
                        $action->warnBeforeEnd($account);
                    } catch (Throwable $e) {
                        $this->log($account, 'dormant_containers.warning_failed', $e);
                    }
                }
            });
    }

    private function log(Account $account, string $event, Throwable $e): void
    {
        Log::warning($event, [
            'account_ulid' => $account->ulid,
            'exception' => $e->getMessage(),
        ]);
    }
}
