<?php

use App\Actions\Family\EndFamilyMembership;
use App\Models\Account;
use App\Models\FamilyMember;
use App\Models\Notification as NotificationModel;
use App\Models\Plan;
use App\Models\SecurityLog;
use App\Models\Subscription;
use App\Models\UsageCounter;
use App\Models\User;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * M177 · Pro+ Familj · issue 794 (utträdet). Se [[ADR-0128 Pro+ Familj]]
 * § Utformat av Claude och [[Planer och kvoter]] § family_member.
 *
 * EndFamilyMembership är det enda stället där en family_member-rad tas bort:
 * medlemmen lämnar, betalaren tar bort, betalarens plan upphör (issue 795)
 * och ett konto raderas (issue 795). Proven prövar alla fyra skälen.
 *
 * Hjälparna har prefixet familjUttrade — Pest delar namnrymd över hela sviten.
 */

beforeEach(function () {
    withoutVite();
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * En familj med betalare på Pro+, en medlem med eget konto och eventuell egen
 * prenumeration. Returnerar [betalare, betalarUser, medlemsrad, medlemsKonto,
 * medlemUser].
 *
 * @return array{0: Account, 1: User, 2: FamilyMember, 3: Account, 4: User}
 */
function familjUttradeKontext(?string $medlemmensPlan = null): array
{
    $betalare = Account::factory()->create(['name' => 'Betalarens familj']);
    $betalarUser = User::factory()->create(['name' => 'Betalaren']);
    $betalare->users()->attach($betalarUser, ['role' => 'owner']);

    Subscription::factory()
        ->for($betalare, 'account')
        ->for(Plan::query()->where('code', 'pro_plus')->firstOrFail(), 'plan')
        ->create();

    $medlemsKonto = Account::factory()->create(['name' => 'Medlemmens konto']);
    $medlemUser = User::factory()->create(['name' => 'Medlemmen']);
    $medlemsKonto->users()->attach($medlemUser, ['role' => 'owner']);

    if ($medlemmensPlan !== null) {
        Subscription::factory()
            ->for($medlemsKonto, 'account')
            ->for(Plan::query()->where('code', $medlemmensPlan)->firstOrFail(), 'plan')
            ->create();
    }

    $rad = FamilyMember::factory()
        ->for($betalare, 'payer')
        ->for($medlemsKonto, 'account')
        ->create(['storage_cap_bytes' => 1000]);

    return [$betalare, $betalarUser, $rad, $medlemsKonto, $medlemUser];
}

function familjUttradeForbrukning(Account $account, int $bytes): void
{
    UsageCounter::factory()->create([
        'account_id' => $account->id,
        'storage_bytes' => $bytes,
        'metadata_bytes' => 0,
        'container_count' => 0,
    ]);
}

it('låter medlemmen lämna med skälet left, säkerhetsloggen och notisen', function () {
    [$betalare, , $rad, $medlemsKonto, $medlemUser] = familjUttradeKontext();

    actingAs($medlemUser)
        ->delete('/settings/family/membership')
        ->assertRedirectContains('/settings/plan?account=')
        ->assertSessionHas('status', 'family-membership-left');

    expect(FamilyMember::query()->whereKey($rad->id)->exists())->toBeFalse();

    $logg = SecurityLog::query()
        ->where('action', SecurityLog::ACTION_FAMILY_MEMBER_LEFT)
        ->sole();

    expect($logg->account_id)->toBe($betalare->id)
        ->and($logg->user_id)->toBe($medlemUser->id)
        ->and($logg->meta['reason'])->toBe('left')
        ->and($logg->meta['member'])->toBe($rad->ulid);

    $notis = NotificationModel::query()
        ->where('type', NotificationModel::TYPE_FAMILY_MEMBERSHIP_ENDED)
        ->where('user_id', $medlemUser->id)
        ->sole();

    expect($notis->account_id)->toBe($medlemsKonto->id)
        ->and($notis->payload['reason'])->toBe('left')
        ->and($notis->payload['account'])->toBe('Betalarens familj');

    expect($medlemsKonto->fresh()->status)->toBe('active');
});

it('låter betalaren ta bort medlemmen med skälet removed', function () {
    [$betalare, $betalarUser, $rad, , $medlemUser] = familjUttradeKontext();

    actingAs($betalarUser)
        ->delete("/settings/family/members/{$rad->ulid}")
        ->assertRedirectContains('/settings/plan?account=')
        ->assertSessionHas('status', 'family-member-removed');

    expect(FamilyMember::query()->whereKey($rad->id)->exists())->toBeFalse();

    $logg = SecurityLog::query()
        ->where('action', SecurityLog::ACTION_FAMILY_MEMBER_LEFT)
        ->sole();

    expect($logg->account_id)->toBe($betalare->id)
        ->and($logg->user_id)->toBe($betalarUser->id)
        ->and($logg->meta['reason'])->toBe('removed');

    $notis = NotificationModel::query()
        ->where('type', NotificationModel::TYPE_FAMILY_MEMBERSHIP_ENDED)
        ->where('user_id', $medlemUser->id)
        ->sole();

    expect($notis->payload['reason'])->toBe('removed');
});

it('startar nedgraderingen med over_quota bara när medlemmen ligger över sin egen plan', function () {
    [$betalare, , $rad, $medlemsKonto, $medlemUser] = familjUttradeKontext();

    $freeLimit = (int) Plan::query()->where('code', 'free')->firstOrFail()->planLimit('storage_bytes');
    familjUttradeForbrukning($medlemsKonto, $freeLimit + 1);

    actingAs($medlemUser)
        ->delete('/settings/family/membership')
        ->assertRedirectContains('/settings/plan?account=');

    $medlemsKonto->refresh();

    expect($medlemsKonto->status)->toBe('read_only')
        ->and($medlemsKonto->read_only_reason)->toBe('over_quota');
});

it('nedgraderar inte när medlemmen ligger under sin egen plan', function () {
    [, , $rad, $medlemsKonto, $medlemUser] = familjUttradeKontext();

    $freeLimit = (int) Plan::query()->where('code', 'free')->firstOrFail()->planLimit('storage_bytes');
    familjUttradeForbrukning($medlemsKonto, $freeLimit);

    actingAs($medlemUser)
        ->delete('/settings/family/membership')
        ->assertRedirectContains('/settings/plan?account=');

    $medlemsKonto->refresh();

    expect($medlemsKonto->status)->toBe('active')
        ->and($medlemsKonto->read_only_reason)->toBeNull();
});

it('jämför med medlemmens egen Pro-plan, inte familjens pott', function () {
    [$betalare, , $rad, $medlemsKonto, $medlemUser] = familjUttradeKontext('pro');

    $proLimit = (int) Plan::query()->where('code', 'pro')->firstOrFail()->planLimit('storage_bytes');

    familjUttradeForbrukning($medlemsKonto, $proLimit + 1);

    app(EndFamilyMembership::class)->handle($rad, EndFamilyMembership::REASON_LEFT, $medlemUser);

    expect($medlemsKonto->fresh()->status)->toBe('read_only')
        ->and($medlemsKonto->fresh()->read_only_reason)->toBe('over_quota')
        ->and($medlemsKonto->fresh()->ownPlan()->code)->toBe('pro');
});

it('skapar ingen notis när kontot raderas men skriver loggen', function () {
    [$betalare, , $rad, , $medlemUser] = familjUttradeKontext();

    app(EndFamilyMembership::class)->handle($rad, EndFamilyMembership::REASON_ACCOUNT_DELETED);

    expect(FamilyMember::query()->whereKey($rad->id)->exists())->toBeFalse();

    $logg = SecurityLog::query()
        ->where('action', SecurityLog::ACTION_FAMILY_MEMBER_LEFT)
        ->sole();

    expect($logg->meta['reason'])->toBe('account_deleted')
        ->and($logg->user_id)->toBeNull();

    expect(NotificationModel::query()
        ->where('type', NotificationModel::TYPE_FAMILY_MEMBERSHIP_ENDED)
        ->exists())->toBeFalse();
});

it('skapar notisen med skälet plan_ended när planen upphör', function () {
    [, , $rad, , $medlemUser] = familjUttradeKontext();

    app(EndFamilyMembership::class)->handle($rad, EndFamilyMembership::REASON_PLAN_ENDED);

    $notis = NotificationModel::query()
        ->where('type', NotificationModel::TYPE_FAMILY_MEMBERSHIP_ENDED)
        ->where('user_id', $medlemUser->id)
        ->sole();

    expect($notis->payload['reason'])->toBe('plan_ended');
});

it('är idempotent när raden redan är borta', function () {
    [, , $rad, , $medlemUser] = familjUttradeKontext();

    $action = app(EndFamilyMembership::class);
    $action->handle($rad, EndFamilyMembership::REASON_LEFT, $medlemUser);
    $action->handle($rad, EndFamilyMembership::REASON_LEFT, $medlemUser);

    expect(SecurityLog::query()->where('action', SecurityLog::ACTION_FAMILY_MEMBER_LEFT)->count())->toBe(1)
        ->and(NotificationModel::query()->where('type', NotificationModel::TYPE_FAMILY_MEMBERSHIP_ENDED)->count())->toBe(1);
});

it('svarar 404 när den som inte är medlem försöker lämna', function () {
    [$betalare, $betalarUser] = familjUttradeKontext();

    actingAs($betalarUser)
        ->delete('/settings/family/membership')
        ->assertNotFound();

    expect(FamilyMember::query()->count())->toBe(1);
});
