<?php

use App\Http\Resources\PlanResource;
use App\Models\Account;
use App\Models\FamilyMember;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * M177 · Pro+ Familj · issue #2558 (planen följer familjen). Se
 * [[ADR-0128 Pro+ Familj]] § Utformat av Claude och [[Planer och kvoter]]
 * § family_member.
 *
 * Ett konto i en familj vars betalare har `family_members` över 0 får
 * betalarens plan ur Account::currentPlan(). Account::ownPlan() är kontots
 * egen plan och läses av betalaren, så frågan kan inte gå i ring.
 *
 * Hjälparna har prefixet familjPlan — Pest delar namnrymd över hela sviten.
 */

/**
 * En planrad med angiven kod.
 */
function familjPlanPlan(string $kod): Plan
{
    return Plan::query()->where('code', $kod)->firstOrFail();
}

/**
 * En prenumeration på $kod för kontot.
 */
function familjPlanPrenumerera(Account $account, string $kod): Subscription
{
    return Subscription::factory()
        ->for($account, 'account')
        ->for(familjPlanPlan($kod), 'plan')
        ->create();
}

/**
 * Betalare på Pro+ med en medlem. Returnerar [betalare, medlem, medlemsrad].
 *
 * @return array{0: Account, 1: Account, 2: FamilyMember}
 */
function familjPlanFamilj(?int $tak = null, string $betalarplan = 'pro_plus'): array
{
    $betalare = Account::factory()->create();
    $medlem = Account::factory()->create();

    if ($betalarplan !== '') {
        familjPlanPrenumerera($betalare, $betalarplan);
    }

    $rad = FamilyMember::factory()
        ->for($betalare, 'payer')
        ->for($medlem, 'account')
        ->create(['storage_cap_bytes' => $tak]);

    return [$betalare, $medlem, $rad];
}

it('en medlem får betalarens Pro+ i currentPlan men behåller sin egen plan i ownPlan', function (string $betalarplan) {
    [$betalare, $medlem] = familjPlanFamilj(betalarplan: $betalarplan);

    familjPlanPrenumerera($medlem, 'pro');

    expect($medlem->fresh()->currentPlan()->code)->toBe($betalarplan)
        ->and($medlem->fresh()->ownPlan()->code)->toBe('pro')
        ->and($betalare->fresh()->currentPlan()->code)->toBe($betalarplan)
        ->and($betalare->fresh()->ownPlan()->code)->toBe($betalarplan);
})->with(['pro_plus', 'pro_plus_founder']);

it('en medlem vars egen prenumeration är Pro får Pro+ ur currentPlan', function () {
    [$betalare, $medlem] = familjPlanFamilj();

    familjPlanPrenumerera($medlem, 'pro');

    expect($medlem->fresh()->currentPlan()->code)->toBe('pro_plus');

    // Betalarens plan läses via ownPlan och kan inte fångas av medlemmens
    // egen prenumeration.
    expect($betalare->fresh()->currentPlan()->code)->toBe('pro_plus');
});

it('medlemmen får sin egen plan igen när betalarens plan saknar family_members', function () {
    [$betalare, $medlem] = familjPlanFamilj();
    familjPlanPrenumerera($medlem, 'pro');

    expect($medlem->fresh()->currentPlan()->code)->toBe('pro_plus');

    // Betalaren byter till Pro — familjegränsen blir 0, och medlemmen faller
    // tillbaka på sin egen prenumeration.
    Subscription::query()->where('account_id', $betalare->id)->update([
        'plan_id' => familjPlanPlan('pro')->id,
    ]);

    expect($medlem->fresh()->currentPlan()->code)->toBe('pro');
});

it('en medlem utan egen prenumeration faller till free när betalarens plan inte har familj', function () {
    [$betalare, $medlem] = familjPlanFamilj();

    expect($medlem->fresh()->currentPlan()->code)->toBe('pro_plus')
        ->and($medlem->fresh()->ownPlan()->code)->toBe('free');

    Subscription::query()->where('account_id', $betalare->id)->update([
        'plan_id' => familjPlanPlan('pro')->id,
    ]);

    expect($medlem->fresh()->currentPlan()->code)->toBe('free');
});

it('en medlem i en familj vars betalare saknar Pro+ får sin egen plan', function () {
    [$betalare, $medlem] = familjPlanFamilj(betalarplan: 'pro');

    familjPlanPrenumerera($medlem, 'free');
    $medlem->subscription()->delete();

    expect($medlem->fresh()->currentPlan()->code)->toBe('free');
});

it('PlanResource och de delade propsen visar samma plan som currentPlan för en medlem', function () {
    withoutVite();

    [, $medlem] = familjPlanFamilj();
    familjPlanPrenumerera($medlem, 'pro');

    $medlem->refresh();
    $ägare = User::factory()->create();
    $medlem->users()->attach($ägare, ['role' => 'owner']);

    expect(PlanResource::forAccount($medlem)->resolve(request())['code'])
        ->toBe($medlem->currentPlan()->code)
        ->toBe('pro_plus');

    actingAs($ägare)->get('/dashboard')->assertInertia(fn ($page) => $page
        ->where('auth.accounts.0.plan.code', 'pro_plus')
    );
});

it('ett konto utan familj får sin egen plan oförändrat', function () {
    $account = Account::factory()->create();
    familjPlanPrenumerera($account, 'pro');

    expect($account->fresh()->currentPlan()->code)->toBe('pro')
        ->and($account->fresh()->ownPlan()->code)->toBe('pro');
});
