<?php

use App\Actions\Family\EndFamilyMembership;
use App\Console\EndsLapsedFamilies;
use App\Models\Account;
use App\Models\FamilyInvitation;
use App\Models\FamilyMember;
use App\Models\Notification as NotificationModel;
use App\Models\Plan;
use App\Models\SecurityLog;
use App\Models\Subscription;
use App\Models\UsageCounter;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\artisan;

/*
 * M177 · Pro+ Familj · issue 795 (familjen upphör med betalarens plan). Se
 * [[ADR-0128 Pro+ Familj]] § Utformat av Claude och [[Planer och kvoter]]
 * § family_member.
 *
 * EndsLapsedFamilies letar efter betalarkonton med minst en family_member
 * vars egen plan inte längre har `family_members` över 0, kör
 * EndFamilyMembership med plan_ended för varje medlem och återkallar
 * betalarens obesvarade inbjudningar i samma körning.
 *
 * Hjälparna har prefixet familjUpphor — Pest delar namnrymd över hela sviten.
 */

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ett betalarkonto med ägare och, om koden inte är tom, en prenumeration på
 * planen.
 *
 * @param  array<string, mixed>  $prenumeration
 * @return array{0: Account, 1: User}
 */
function familjUpphorBetalare(string $plan = 'pro_plus', array $prenumeration = []): array
{
    $betalare = Account::factory()->create(['name' => 'Betalarens familj']);
    $betalarUser = User::factory()->create(['name' => 'Betalaren']);
    $betalare->users()->attach($betalarUser, ['role' => 'owner']);

    if ($plan !== '') {
        Subscription::factory()
            ->for($betalare, 'account')
            ->for(Plan::query()->where('code', $plan)->firstOrFail(), 'plan')
            ->create($prenumeration);
    }

    return [$betalare, $betalarUser];
}

/**
 * En medlem i familjen med eget konto och ägare, och eventuell förbrukning.
 *
 * @return array{0: FamilyMember, 1: Account, 2: User}
 */
function familjUpphorMedlem(Account $betalare, string $namn = 'Medlemmen', ?int $forbrukning = null): array
{
    $konto = Account::factory()->create(['name' => $namn]);
    $user = User::factory()->create(['name' => $namn]);
    $konto->users()->attach($user, ['role' => 'owner']);

    $rad = FamilyMember::factory()
        ->for($betalare, 'payer')
        ->for($konto, 'account')
        ->create();

    if ($forbrukning !== null) {
        UsageCounter::factory()->create([
            'account_id' => $konto->id,
            'storage_bytes' => $forbrukning,
            'metadata_bytes' => 0,
            'container_count' => 0,
        ]);
    }

    return [$rad, $konto, $user];
}

function familjUpphorKör(): void
{
    app(EndsLapsedFamilies::class)->handle();
}

it('avslutar varje medlemskap med plan_ended när betalarens plan inte längre har familj', function (string $fall) {
    Carbon::setTestNow('2026-12-19 12:00:00');

    [$betalare] = familjUpphorBetalare();
    $subscription = Subscription::query()->where('account_id', $betalare->id)->sole();

    match ($fall) {
        'cancelled' => Subscription::query()->whereKey($subscription->id)->update(['status' => 'cancelled']),
        'expired' => Subscription::query()->whereKey($subscription->id)->update(['current_period_end' => now()->subDay()]),
        'pro' => Subscription::query()->whereKey($subscription->id)->update([
            'plan_id' => Plan::query()->where('code', 'pro')->firstOrFail()->id,
        ]),
        default => throw new InvalidArgumentException("Okänt fall [{$fall}]."),
    };

    [, $underKonto, $underUser] = familjUpphorMedlem($betalare, 'Under gränsen');
    $freeLimit = (int) Plan::query()->where('code', 'free')->firstOrFail()->planLimit('storage_bytes');
    [, $overKonto, $overUser] = familjUpphorMedlem($betalare, 'Över gränsen', $freeLimit + 1);

    familjUpphorKör();

    expect(FamilyMember::query()->count())->toBe(0)
        ->and(SecurityLog::query()->where('action', SecurityLog::ACTION_FAMILY_MEMBER_LEFT)->count())->toBe(2)
        ->and(SecurityLog::query()->where('action', SecurityLog::ACTION_FAMILY_MEMBER_LEFT)->get()
            ->every(fn (SecurityLog $logg): bool => $logg->meta['reason'] === 'plan_ended'))->toBeTrue();

    $underKonto->refresh();
    $overKonto->refresh();

    expect($underKonto->status)->toBe('active')
        ->and($underKonto->currentPlan()->code)->toBe('free')
        ->and($overKonto->status)->toBe('read_only')
        ->and($overKonto->read_only_reason)->toBe('over_quota');

    foreach ([$underUser, $overUser] as $user) {
        $notis = NotificationModel::query()
            ->where('type', NotificationModel::TYPE_FAMILY_MEMBERSHIP_ENDED)
            ->where('user_id', $user->id)
            ->sole();

        expect($notis->payload['reason'])->toBe('plan_ended');
    }
})->with(['cancelled', 'expired', 'pro']);

it('ger medlemmen sin egen plan tillbaka i stället för Free', function () {
    Carbon::setTestNow('2026-12-19 12:00:00');

    [$betalare] = familjUpphorBetalare();
    Subscription::query()->where('account_id', $betalare->id)->update(['status' => 'cancelled']);

    [, $medlemsKonto] = familjUpphorMedlem($betalare);
    Subscription::factory()
        ->for($medlemsKonto, 'account')
        ->for(Plan::query()->where('code', 'pro')->firstOrFail(), 'plan')
        ->create();

    familjUpphorKör();

    expect(FamilyMember::query()->count())->toBe(0)
        ->and($medlemsKonto->fresh()->currentPlan()->code)->toBe('pro')
        ->and($medlemsKonto->fresh()->status)->toBe('active');
});

it('behåller familjen under betalarens past_due-frist', function () {
    Carbon::setTestNow('2026-12-19 12:00:00');

    [$betalare] = familjUpphorBetalare('pro_plus', [
        'status' => 'past_due',
        'current_period_end' => now()->subMonth(),
    ]);

    [$rad, $medlemsKonto] = familjUpphorMedlem($betalare);
    $inbjudan = FamilyInvitation::factory()->create(['payer_account_id' => $betalare->id]);

    familjUpphorKör();

    expect(FamilyMember::query()->whereKey($rad->id)->exists())->toBeTrue()
        ->and($medlemsKonto->fresh()->currentPlan()->code)->toBe('pro_plus')
        ->and($inbjudan->fresh()->revoked_at)->toBeNull()
        ->and(SecurityLog::query()->where('action', SecurityLog::ACTION_FAMILY_MEMBER_LEFT)->count())->toBe(0);
});

it('återkallar betalarens obesvarade inbjudningar i samma körning och rör inte besvarade eller redan återkallade', function () {
    Carbon::setTestNow('2026-12-19 12:00:00');
    $tidigare = Carbon::parse('2026-12-01 12:00:00');

    [$betalare] = familjUpphorBetalare();
    Subscription::query()->where('account_id', $betalare->id)->update(['status' => 'cancelled']);
    familjUpphorMedlem($betalare);

    $obesvarad = FamilyInvitation::factory()->create(['payer_account_id' => $betalare->id]);
    $besvarad = FamilyInvitation::factory()->create([
        'payer_account_id' => $betalare->id,
        'accepted_at' => now(),
    ]);
    $återkallad = FamilyInvitation::factory()->create([
        'payer_account_id' => $betalare->id,
        'revoked_at' => $tidigare,
    ]);

    familjUpphorKör();

    expect($obesvarad->fresh()->revoked_at->toDateTimeString())->toBe('2026-12-19 12:00:00')
        ->and($besvarad->fresh()->revoked_at)->toBeNull()
        ->and($återkallad->fresh()->revoked_at->toDateTimeString())->toBe('2026-12-01 12:00:00');
});

it('gör ingenting mer vid en omkörning', function () {
    Carbon::setTestNow('2026-12-19 12:00:00');

    [$betalare] = familjUpphorBetalare();
    Subscription::query()->where('account_id', $betalare->id)->update(['status' => 'cancelled']);
    familjUpphorMedlem($betalare);
    $inbjudan = FamilyInvitation::factory()->create(['payer_account_id' => $betalare->id]);

    familjUpphorKör();

    $första = DB::table('family_invitation')->where('id', $inbjudan->id)->first();

    Carbon::setTestNow('2026-12-19 13:00:00');
    familjUpphorKör();

    $andra = DB::table('family_invitation')->where('id', $inbjudan->id)->first();

    expect(FamilyMember::query()->count())->toBe(0)
        ->and(SecurityLog::query()->where('action', SecurityLog::ACTION_FAMILY_MEMBER_LEFT)->count())->toBe(1)
        ->and(NotificationModel::query()->where('type', NotificationModel::TYPE_FAMILY_MEMBERSHIP_ENDED)->count())->toBe(1)
        ->and($andra->revoked_at)->toBe($första->revoked_at)
        ->and($andra->updated_at)->toBe($första->updated_at);
});

it('antalet frågor växer inte med antalet förfallna familjer', function () {
    Carbon::setTestNow('2026-12-19 12:00:00');

    // EndFamilyMembership gör frågor per medlem. Den byts ut mot en tom
    // attrapp så att provet mäter urvalets frågor och inget annat.
    $aktion = Mockery::mock(EndFamilyMembership::class);
    $aktion->shouldReceive('handle')->andReturnNull();
    app()->instance(EndFamilyMembership::class, $aktion);

    $räknaSelect = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            familjUpphorKör();

            return collect(DB::getQueryLog())
                ->filter(fn (array $fråga): bool => str_starts_with(
                    strtolower(ltrim($fråga['query'])),
                    'select',
                ))
                ->count();
        } finally {
            DB::disableQueryLog();
        }
    };

    $skapaFörfallenFamilj = function (): void {
        [$betalare] = familjUpphorBetalare();
        Subscription::query()->where('account_id', $betalare->id)->update(['status' => 'cancelled']);
        familjUpphorMedlem($betalare);
    };

    foreach (range(1, 3) as $ignored) {
        $skapaFörfallenFamilj();
    }
    $förstaVarvet = $räknaSelect();

    foreach (range(1, 20) as $ignored) {
        $skapaFörfallenFamilj();
    }
    $andraVarvet = $räknaSelect();

    expect($förstaVarvet)->toBeGreaterThan(0)
        ->and($andraVarvet)->toBe($förstaVarvet);
});

it('jobbet är schemalagt dagligen med call, inte command', function () {
    artisan('inspire');

    $händelse = collect(app(Schedule::class)->events())
        ->first(fn ($event) => $event->description === 'end-lapsed-families');

    expect($händelse)->not->toBeNull();
    expect($händelse->getExpression())->toBe('0 0 * * *');
    expect($händelse->command ?? null)->toBeNull();
});
