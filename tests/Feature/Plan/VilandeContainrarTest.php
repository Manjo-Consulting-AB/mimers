<?php

use App\Actions\Plan\ChooseActiveContainer;
use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\Container;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Plan\DormantContainers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;
use function Pest\Laravel\withoutVite;

/*
 * Issue 878 · Vilande containrar, valet av aktiv container. Se
 * [[ADR-0138 Vilande containrar]] § 1, 2 och 6. Regeln bor i
 * App\Support\Plan\DormantContainers; valet i
 * App\Actions\Plan\ChooseActiveContainer.
 */

beforeEach(function () {
    DormantContainers::flush();
});

afterEach(function () {
    Carbon::setTestNow();
    DormantContainers::flush();
});

/**
 * @return list<Container> äldst först
 */
function vilandeContainrar(Account $konto, int $antal): array
{
    $rader = [];

    for ($i = 0; $i < $antal; $i++) {
        $rader[] = Container::factory()->create([
            'account_id' => $konto->id,
            'created_at' => now()->subDays($antal - $i),
        ]);
    }

    return $rader;
}

function vilandeGePro(Account $konto, ?Carbon $slut = null): Subscription
{
    return Subscription::factory()->for($konto)->for(Plan::query()->where('code', 'pro')->firstOrFail())->create([
        'status' => 'active',
        'current_period_end' => $slut ?? now()->addMonth(),
    ]);
}

function vilandeId(Account $konto): array
{
    return (new DormantContainers)->idsForAccount($konto);
}

it('ett Free-konto med tre containrar har två vilande och den äldsta är aktiv före valet', function () {
    [$konto] = kontoMedMedlem();
    [$aldst, $mitten, $nyast] = vilandeContainrar($konto, 3);

    expect(vilandeId($konto))->toEqualCanonicalizing([$mitten->id, $nyast->id]);

    $dormant = new DormantContainers;
    expect($dormant->isDormant($aldst))->toBeFalse()
        ->and($dormant->isDormant($nyast))->toBeTrue();
});

it('en vald container är aktiv och de andra vilar', function () {
    [$konto] = kontoMedMedlem();
    [$aldst, $mitten, $nyast] = vilandeContainrar($konto, 3);
    $konto->active_container_id = $nyast->id;
    $konto->save();

    expect(vilandeId($konto))->toEqualCanonicalizing([$aldst->id, $mitten->id]);
});

it('ett Pro-konto har inga vilande, och en utgången plan väcker inget skrivet men vilar', function () {
    Carbon::setTestNow('2026-12-24 12:00:00');
    [$konto] = kontoMedMedlem();
    vilandeContainrar($konto, 3);
    vilandeGePro($konto, now()->addDay());

    expect(vilandeId($konto->fresh()))->toBe([]);

    // Planen löper ut utan att någon rad ändras.
    Carbon::setTestNow('2026-12-26 12:00:00');
    expect(vilandeId($konto->fresh()))->toHaveCount(2);

    // En ny plan väcker dem direkt.
    Subscription::query()->where('account_id', $konto->id)->update(['current_period_end' => now()->addMonth()]);
    expect(vilandeId($konto->fresh()))->toBe([]);
});

it('inboxen räknas inte och vilar aldrig', function () {
    [$konto, $user] = kontoMedMedlem();
    [$a] = vilandeContainrar($konto, 1);
    $inbox = Container::factory()->create(['account_id' => $konto->id, 'inbox_user_id' => $user->id]);

    expect(vilandeId($konto))->toBe([])
        ->and((new DormantContainers)->isDormant($inbox))->toBeFalse()
        ->and((new DormantContainers)->isDormant($a))->toBeFalse();
});

it('en delad container prövas mot ägarens plan även när mottagaren har Pro', function () {
    [$agare] = kontoMedMedlem();
    [$a, $b] = vilandeContainrar($agare, 2);

    [$mottagarKonto, $mottagare] = kontoMedMedlem();
    vilandeGePro($mottagarKonto);
    beviljaAccess($a, $mottagare, 'read', 'member');
    beviljaAccess($b, $mottagare, 'read', 'member');

    expect((new DormantContainers)->idsForUser($mottagare))->toBe([$b->id]);
});

it('idsForUser ställer lika många frågor för 2 som för 20 containrar', function () {
    [$konto, $user] = kontoMedMedlem();
    vilandeContainrar($konto, 2);

    $rakna = function () use ($user): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        (new DormantContainers)->idsForUser($user);
        $antal = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $antal;
    };

    $tva = $rakna();
    vilandeContainrar($konto, 18);

    expect($rakna())->toBe($tva);
});

/**
 * @return array<string, string>
 */
function vilandeKropp(Account $konto, Container $container): array
{
    return ['account' => $konto->ulid, 'container' => $container->ulid];
}

it('valet går att göra en gång och ett andra försök ger 409', function () {
    [$konto, $user] = kontoMedMedlem('owner');
    [$aldst, , $nyast] = vilandeContainrar($konto, 3);

    actingAs($user);
    post('/settings/plan/active-container', vilandeKropp($konto, $nyast))->assertRedirect();

    expect($konto->fresh()->active_container_id)->toBe($nyast->id);

    $andra = post('/settings/plan/active-container', vilandeKropp($konto, $aldst));
    $andra->assertSessionHasErrors('active_container');
    expect($konto->fresh()->active_container_id)->toBe($nyast->id);
});

it('en action utan tak eller utan överskott ger 409 not_needed', function () {
    [$konto] = kontoMedMedlem();
    [$a] = vilandeContainrar($konto, 1);

    expect(fn () => app(ChooseActiveContainer::class)->handle($konto, $a))
        ->toThrow(ApiException::class);

    try {
        app(ChooseActiveContainer::class)->handle($konto, $a);
    } catch (ApiException $e) {
        expect($e->errorCode())->toBe('plan.active_container_not_needed')
            ->and($e->toResponse(request())->getStatusCode())->toBe(409);
    }
});

it('ett andra val ger felkoden already_chosen med 409', function () {
    [$konto] = kontoMedMedlem();
    [$a, $b] = vilandeContainrar($konto, 2);
    $action = app(ChooseActiveContainer::class);
    $action->handle($konto, $b);

    $kod = null;
    $status = null;

    try {
        $action->handle($konto->fresh(), $a);
    } catch (ApiException $e) {
        $kod = $e->errorCode();
        $status = $e->toResponse(request())->getStatusCode();
    }

    expect($kod)->toBe('plan.active_container_already_chosen')->and($status)->toBe(409);
});

it('en vanlig medlem och en utomstående nekas, en admin och ett read_only-konto får välja', function () {
    [$konto, $medlem] = kontoMedMedlem('member');
    [, $b] = vilandeContainrar($konto, 2);
    $utomstaende = User::factory()->create();

    actingAs($medlem);
    post('/settings/plan/active-container', vilandeKropp($konto, $b))->assertForbidden();

    actingAs($utomstaende);
    post('/settings/plan/active-container', vilandeKropp($konto, $b))->assertForbidden();
    expect($konto->fresh()->active_container_id)->toBeNull();

    $admin = User::factory()->create();
    $konto->users()->attach($admin, ['role' => 'admin']);
    $konto->forceFill(['status' => 'read_only', 'read_only_reason' => 'over_quota'])->save();

    actingAs($admin);
    post('/settings/plan/active-container', vilandeKropp($konto, $b))->assertRedirect();
    expect($konto->fresh()->active_container_id)->toBe($b->id);
});

it('en container i papperskorgen gör valet ogiltigt, och en återställd vilar efter ett nytt val', function () {
    [$konto, $user] = kontoMedMedlem();
    [$aldst, $mitten] = vilandeContainrar($konto, 2);
    $konto->active_container_id = $mitten->id;
    $konto->save();
    expect(vilandeId($konto->fresh()))->toBe([$aldst->id]);

    $mitten->delete();
    $konto = $konto->fresh();
    expect(vilandeId($konto))->toBe([]);

    // Bara en container lever: inget över taket, så inget att välja.
    $mitten->restore();
    vilandeContainrar($konto, 1);
    $mitten->delete();

    // Två lever (aldst + ny) och valet pekar på papperskorgen: välj igen.
    actingAs($user);
    $ny = Container::query()->where('account_id', $konto->id)->orderByDesc('id')->first();
    post('/settings/plan/active-container', vilandeKropp($konto, $ny))->assertRedirect();
    expect($konto->fresh()->active_container_id)->toBe($ny->id);

    $mitten->restore();
    expect(vilandeId($konto->fresh()))->toContain($mitten->id);
});

it('plansidan ritar valet bara över taket och med valt namn efteråt', function () {
    withoutVite();
    [$konto, $user] = kontoMedMedlem();
    [$aldst, $nyast] = vilandeContainrar($konto, 2);

    actingAs($user)->get('/settings/plan?account='.$konto->ulid)
        ->assertInertia(fn ($p) => $p->where('activeContainer.chosen', null)
            ->where('activeContainer.containers.0.ulid', $aldst->ulid)
            ->where('activeContainer.containers.0.active', true)
            ->where('activeContainer.containers.1.active', false));

    post('/settings/plan/active-container', vilandeKropp($konto, $nyast));

    actingAs($user)->get('/settings/plan?account='.$konto->ulid)
        ->assertInertia(fn ($p) => $p->where('activeContainer.chosen.name', $nyast->name));

    vilandeGePro($konto);
    actingAs($user)->get('/settings/plan?account='.$konto->ulid)
        ->assertInertia(fn ($p) => $p->where('activeContainer', null));
});
