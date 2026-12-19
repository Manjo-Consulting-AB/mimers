<?php

namespace App\Console;

use App\Actions\Family\EndFamilyMembership;
use App\Models\Account;
use App\Models\FamilyInvitation;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Familjen upphör med betalarens plan — issue 795. Se [[ADR-0128 Pro+
 * Familj]] § Utformat av Claude och [[Planer och kvoter]] § family_member.
 *
 * Jobbet letar efter betalarkonton som har minst en `family_member`, men vars
 * EGNA plan inte längre har `family_members` över 0. Det är samma regel som
 * Account::ownPlan() läser, uttryckt i SQL: en aktuell prenumeration
 * (`Subscription::scopeCurrent()`) vars plan har `family_members` över 0
 * räddar familjen; saknad prenumeration, `cancelled`, en utgången `active`
 * och ett byte till exempelvis Pro gör den förfallen. Under `past_due` bär
 * prenumerationen fortfarande sin plan, och familjen består — jobbet läser
 * aldrig `status` själv.
 *
 * För varje sådan betalare körs EndFamilyMembership med `plan_ended` för
 * varje medlem, och betalarens obesvarade inbjudningar får `revoked_at` i
 * samma körning. En omkörning gör ingenting mer: medlemsraderna är borta,
 * så betalaren matchar inte urvalet längre.
 *
 * Urvalet görs i SQL och läses med `chunkById` — antalet frågor växer inte
 * med antalet konton, och en fråga per konto behövs inte för att avgöra
 * vilka familjer som berörs. Ett fel för en betalare loggas och stoppar inte
 * de andra.
 *
 * Schemaläggs i routes/console.php med `Schedule::call(...)`, aldrig
 * `Schedule::command(...)` — se AGENTS.md § Subprocesser i driftmiljön.
 */
class EndsLapsedFamilies
{
    public function __construct(
        private readonly EndFamilyMembership $endFamilyMembership,
    ) {}

    /**
     * Avslutar familjer vars betalare inte längre har en plan med
     * `family_members` över 0, och återkallar deras obesvarade inbjudningar.
     */
    public function handle(): void
    {
        Account::query()
            ->whereHas('familyMembers')
            ->whereDoesntHave('subscription', function (Builder $q): void {
                /** @var Builder<Subscription> $q */
                $q->current()
                    ->whereHas('plan', function (Builder $plan): void {
                        /** @var Builder<Plan> $plan */
                        $plan->where('limits->family_members', '>', 0);
                    });
            })
            ->with('familyMembers')
            ->chunkById(100, function ($payers): void {
                foreach ($payers as $payer) {
                    try {
                        $this->endFamily($payer);
                    } catch (Throwable $e) {
                        Log::error('family.plan_ended_failed', [
                            'account_ulid' => $payer->ulid,
                            'exception' => $e->getMessage(),
                        ]);
                    }
                }
            });
    }

    /**
     * Avslutar ett betalarkontos familj: varje medlem får `plan_ended`, och
     * obesvarade inbjudningar återkallas. Villkorlig uppdatering
     * (`accepted_at` och `revoked_at` NULL) så att en accepterad eller redan
     * återkallad inbjudan aldrig ändras.
     */
    private function endFamily(Account $payer): void
    {
        foreach ($payer->familyMembers as $member) {
            $this->endFamilyMembership->handle($member, EndFamilyMembership::REASON_PLAN_ENDED);
        }

        FamilyInvitation::query()
            ->where('payer_account_id', $payer->getKey())
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->update([
                'revoked_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
