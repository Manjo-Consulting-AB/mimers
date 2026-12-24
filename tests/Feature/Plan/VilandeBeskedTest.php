<?php

use App\Actions\Plan\NotifyDormantContainers;
use App\Console\NotifiesDormantContainers;
use App\Mail\NotificationMail;
use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\Plan;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Notification\NotificationPreferences;
use App\Support\Plan\DormantContainers;
use Illuminate\Console\Scheduling\Schedule as Schemalaggare;
use Illuminate\Support\Carbon;

/*
 * Issue 882 · M191. Beskeden när containrar börjar vila och varningen sju
 * dagar före slutet av en tidsbegränsad Pro, se
 * [[ADR-0138 Vilande containrar]] § 7 och 8. Jobbet är
 * App\Console\NotifiesDormantContainers, logiken
 * App\Actions\Plan\NotifyDormantContainers.
 *
 * Hjälparna har prefixet vilbesked — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

beforeEach(function () {
    DormantContainers::flush();
});

afterEach(function () {
    Carbon::setTestNow();
    DormantContainers::flush();
});

/**
 * Ett konto vars Pro löpt ut och som har tre containrar, äldst först.
 *
 * @return array{konto: Account, agare: User, admin: User, medlem: User, containrar: list<Container>}
 */
function vilbeskedKonto(int $antal = 3): array
{
    $konto = Account::factory()->create();
    $agare = User::factory()->create();
    $admin = User::factory()->create();
    $medlem = User::factory()->create();
    $konto->users()->attach($agare, ['role' => 'owner']);
    $konto->users()->attach($admin, ['role' => 'admin']);
    $konto->users()->attach($medlem, ['role' => 'member']);

    Subscription::factory()->for($konto)->for(Plan::query()->where('code', 'pro')->firstOrFail())->create([
        'status' => 'active',
        'source' => 'voucher',
        'current_period_end' => now()->subDay(),
    ]);

    $containrar = [];

    for ($i = 0; $i < $antal; $i++) {
        $containrar[] = Container::factory()->create([
            'account_id' => $konto->id,
            'name' => 'Container '.($i + 1),
            'created_at' => now()->subDays($antal - $i + 10),
        ]);
    }

    return compact('konto', 'agare', 'admin', 'medlem', 'containrar');
}

function vilbeskedUppgift(Container $container, User $user, Account $konto, string $titel, string $datum): ScheduleOccurrence
{
    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $konto->id,
    ]);
    $schema = Schedule::factory()->for($item, 'item')->create(['title' => $titel, 'is_active' => true]);

    return ScheduleOccurrence::factory()->for($schema, 'schedule')->create([
        'due_at' => $datum,
        'visible_from' => $datum,
        'status' => 'open',
    ]);
}

function vilbeskedKor(): void
{
    DormantContainers::flush();
    app(NotifiesDormantContainers::class)->handle();
}

it('ger ett besked per ägare och administratör och inget vid en andra körning', function () {
    ['konto' => $konto, 'agare' => $agare, 'admin' => $admin, 'medlem' => $medlem] = vilbeskedKonto();

    vilbeskedKor();

    $rader = Notification::query()->where('type', Notification::TYPE_ACCOUNT_CONTAINERS_PAUSED)->get();

    expect($rader)->toHaveCount(2)
        ->and($rader->pluck('user_id')->all())->toEqualCanonicalizing([$agare->id, $admin->id])
        ->and($rader->pluck('user_id')->all())->not->toContain($medlem->id)
        ->and($rader->first()->payload['containers'])->toBe(['Container 2', 'Container 3'])
        ->and($rader->first()->payload['active'])->toBe('Container 1')
        ->and($rader->first()->payload['has_choice'])->toBeFalse();

    vilbeskedKor();

    expect(Notification::query()->where('type', Notification::TYPE_ACCOUNT_CONTAINERS_PAUSED)->count())->toBe(2);
    expect(Container::query()->where('account_id', $konto->id)->whereNotNull('dormant_notified_at')->count())->toBe(2);
});

it('går i appen och som mejl och kan inte stängas av för ägarens besked', function () {
    ['agare' => $agare] = vilbeskedKonto();

    foreach ([NotificationDelivery::CHANNEL_EMAIL, NotificationDelivery::CHANNEL_IN_APP] as $kanal) {
        foreach ([Notification::TYPE_ACCOUNT_CONTAINERS_PAUSED, Notification::TYPE_ACCOUNT_CONTAINERS_PAUSING] as $typ) {
            NotificationPreference::factory()->create([
                'user_id' => $agare->id,
                'type' => $typ,
                'channel' => $kanal,
                'enabled' => false,
            ]);
        }
    }

    vilbeskedKor();

    $rad = Notification::query()->where('type', Notification::TYPE_ACCOUNT_CONTAINERS_PAUSED)->where('user_id', $agare->id)->firstOrFail();

    expect($rad->deliveries()->pluck('channel')->all())->toEqualCanonicalizing([
        NotificationDelivery::CHANNEL_EMAIL,
        NotificationDelivery::CHANNEL_IN_APP,
    ]);

    $preferenser = app(NotificationPreferences::class);

    expect($preferenser->isMandatoryEmail(Notification::TYPE_ACCOUNT_CONTAINERS_PAUSING))->toBeTrue()
        ->and($preferenser->isMandatoryInApp(Notification::TYPE_ACCOUNT_CONTAINERS_PAUSING))->toBeTrue()
        ->and($preferenser->isMandatoryEmail(Notification::TYPE_CONTAINER_PAUSED))->toBeFalse();
});

it('bär högst fem uppgifter, närmast först, och bara ur de vilande containrarna', function () {
    ['konto' => $konto, 'agare' => $agare, 'containrar' => [$aktiv, $vilande1, $vilande2]] = vilbeskedKonto();

    vilbeskedUppgift($aktiv, $agare, $konto, 'Aktiv uppgift', '2026-01-01');

    foreach (range(1, 4) as $i) {
        vilbeskedUppgift($vilande1, $agare, $konto, "Sen {$i}", '2026-03-0'.$i);
    }

    vilbeskedUppgift($vilande2, $agare, $konto, 'Närmast', '2026-02-01');
    vilbeskedUppgift($vilande2, $agare, $konto, 'Längst bort', '2026-12-01');

    vilbeskedKor();

    $tasks = Notification::query()->where('type', Notification::TYPE_ACCOUNT_CONTAINERS_PAUSED)->where('user_id', $agare->id)->firstOrFail()->payload['tasks'];

    expect($tasks)->toHaveCount(5)
        ->and($tasks[0]['title'])->toBe('Närmast')
        ->and(collect($tasks)->pluck('title')->all())->not->toContain('Aktiv uppgift', 'Längst bort');
});

it('ger en delad person container.paused utan ord om ägarens plan, och inget vid utgången åtkomst', function () {
    ['konto' => $konto, 'containrar' => [, $vilande]] = vilbeskedKonto();

    $gast = User::factory()->create();
    $utgangen = User::factory()->create();
    $kontoGast = Account::factory()->create();
    $kontoUser = User::factory()->create();
    $kontoGast->users()->attach($kontoUser, ['role' => 'owner']);

    beviljaAccess($vilande, $gast, 'read', 'member');
    beviljaAccess($vilande, $utgangen, 'read', 'member', now()->subDay());
    beviljaAccess($vilande, $kontoGast, 'read', 'managed');

    vilbeskedKor();

    $rader = Notification::query()->where('type', Notification::TYPE_CONTAINER_PAUSED)->where('container_id', $vilande->id)->get();

    expect($rader->pluck('user_id')->all())->toEqualCanonicalizing([$gast->id, $kontoUser->id])
        ->and($rader->pluck('user_id')->all())->not->toContain($utgangen->id);

    $rad = $rader->firstWhere('user_id', $gast->id);
    $mejl = new NotificationMail($gast, $rad->type, $rad->payload);
    $text = json_encode($rad->payload).' '.$mejl->envelope()->subject.' '.trans('notiser.container_paused.line');

    expect($rad->payload['container'])->toBe($vilande->name)
        ->and($mejl->envelope()->subject)->toBe($vilande->name.' is paused')
        ->and(mb_strtolower($text))->not->toContain('plan')->not->toContain('pro ')->not->toContain('payment')
        ->and($mejl->render())->toContain('You can still read what is there');

    // Ägarkontots medlemmar får bara ägarens besked.
    expect(Notification::query()->where('type', Notification::TYPE_CONTAINER_PAUSED)->whereIn('user_id', $konto->users()->pluck('user.id'))->count())->toBe(0);
});

it('låter container.paused följa mottagarens inställningar', function () {
    ['containrar' => [, $vilande]] = vilbeskedKonto();
    $gast = User::factory()->create();
    beviljaAccess($vilande, $gast, 'read', 'member');

    NotificationPreference::factory()->create([
        'user_id' => $gast->id,
        'type' => Notification::TYPE_CONTAINER_PAUSED,
        'channel' => NotificationDelivery::CHANNEL_EMAIL,
        'enabled' => false,
    ]);

    vilbeskedKor();

    $rad = Notification::query()->where('type', Notification::TYPE_CONTAINER_PAUSED)->where('user_id', $gast->id)->firstOrFail();

    expect($rad->deliveries()->pluck('channel')->all())->toBe([NotificationDelivery::CHANNEL_IN_APP]);
});

it('ger ett nytt besked när containern vaknar och börjar vila igen, och ägaren väljer på nytt', function () {
    ['konto' => $konto, 'agare' => $agare, 'containrar' => [, $vilande]] = vilbeskedKonto();

    vilbeskedKor();

    expect($vilande->fresh()->dormant_notified_at)->not->toBeNull();

    $konto->forceFill(['active_container_id' => $vilande->id])->save();

    // En plan utan containertak: Pro+ eller motsvarande.
    $obegransad = Plan::query()->get()->first(fn (Plan $plan) => $plan->planLimit('containers') === null);
    expect($obegransad)->not->toBeNull();

    $konto->subscription->forceFill(['plan_id' => $obegransad->id, 'current_period_end' => now()->addMonth()])->save();

    vilbeskedKor();

    expect($vilande->fresh()->dormant_notified_at)->toBeNull()
        ->and($konto->fresh()->active_container_id)->toBeNull();

    // De somnar igen: ett nytt besked går ut och valet är fritt.
    $konto->subscription->forceFill(['current_period_end' => now()->subMinute()])->save();

    vilbeskedKor();

    expect(Notification::query()->where('type', Notification::TYPE_ACCOUNT_CONTAINERS_PAUSED)->where('user_id', $agare->id)->count())->toBe(2)
        ->and($vilande->fresh()->dormant_notified_at)->not->toBeNull();
});

it('varnar sju dagar före slutet för voucher och transfer_bonus, en gång', function (string $kalla) {
    Carbon::setTestNow('2026-12-24 06:00:00');
    ['konto' => $konto, 'agare' => $agare, 'admin' => $admin] = vilbeskedKonto();

    $konto->subscription->forceFill(['source' => $kalla, 'current_period_end' => now()->addDays(6)])->save();

    vilbeskedKor();
    vilbeskedKor();

    $rader = Notification::query()->where('type', Notification::TYPE_ACCOUNT_CONTAINERS_PAUSING)->get();

    expect($rader)->toHaveCount(2)
        ->and($rader->pluck('user_id')->all())->toEqualCanonicalizing([$agare->id, $admin->id])
        ->and($rader->first()->payload['ends_on'])->toBe('2026-12-30');

    $mejl = (new NotificationMail($agare, $rader->first()->type, $rader->first()->payload))->render();

    expect($mejl)->toContain('After that your plan includes one container')->and($mejl)->toContain('Choose your active container');
})->with(['voucher', 'transfer_bonus']);

it('varnar inte för en betald prenumeration, för långt före slutet eller för ett konto med en container', function () {
    Carbon::setTestNow('2026-12-24 06:00:00');
    ['konto' => $konto] = vilbeskedKonto();

    $konto->subscription->forceFill(['source' => 'paid', 'current_period_end' => now()->addDays(3)])->save();
    vilbeskedKor();
    expect(Notification::query()->where('type', Notification::TYPE_ACCOUNT_CONTAINERS_PAUSING)->count())->toBe(0);

    $konto->subscription->forceFill(['source' => 'voucher', 'current_period_end' => now()->addDays(8)])->save();
    vilbeskedKor();
    expect(Notification::query()->where('type', Notification::TYPE_ACCOUNT_CONTAINERS_PAUSING)->count())->toBe(0);

    ['konto' => $ensam] = vilbeskedKonto(1);
    $ensam->subscription->forceFill(['current_period_end' => now()->addDays(3)])->save();
    vilbeskedKor();
    expect(Notification::query()->where('type', Notification::TYPE_ACCOUNT_CONTAINERS_PAUSING)->where('account_id', $ensam->id)->count())->toBe(0);
});

it('låter ett konto som faller inte stoppa de andra', function () {
    ['konto' => $forsta] = vilbeskedKonto();
    ['konto' => $andra] = vilbeskedKonto();

    $forsta->users()->detach();

    $atgard = Mockery::mock(NotifyDormantContainers::class);
    $atgard->shouldReceive('handle')->twice()->andReturnUsing(function (Account $konto) use ($forsta) {
        if ($konto->is($forsta)) {
            throw new RuntimeException('fel');
        }
    });
    $atgard->shouldReceive('warnBeforeEnd')->zeroOrMoreTimes();
    app()->instance(NotifyDormantContainers::class, $atgard);

    app(NotifiesDormantContainers::class)->handle();
})->throwsNoExceptions();

it('är schemalagd dagligen med Schedule::call', function () {
    $handelse = collect(app(Schemalaggare::class)->events())->first(fn ($e) => $e->description === 'notify-dormant-containers');

    expect($handelse)->not->toBeNull()
        ->and($handelse->expression)->toBe('0 0 * * *')
        ->and(file_get_contents(base_path('routes/console.php')))->toContain('Schedule::call(fn () => app(NotifiesDormantContainers::class)->handle())');
});

it('har texterna på båda språken i mejl, plansida och hjälpartikel', function () {
    expect(trans('notiser.account_containers_paused.subject', [], 'en'))->toBe('Some of your containers are paused')
        ->and(trans('notiser.account_containers_paused.subject', [], 'sv'))->toBe('Några av dina containrar vilar')
        ->and(trans('notiser.account_containers_paused.line', ['active' => 'A', 'containers' => 'B, C'], 'en'))
        ->toBe('Your plan includes one container, and A is the active one. These are paused: B, C. Nothing has been deleted, but reminders from them have stopped.')
        ->and(trans('notiser.account_containers_paused.tasks', [], 'sv'))->toBe('På gång i de vilande containrarna:')
        ->and(trans('notiser.account_containers_pausing.subject', ['date' => 'X'], 'en'))->toBe('Your Pro period ends on X')
        ->and(trans('notiser.account_containers_pausing.subject', ['date' => 'X'], 'sv'))->toBe('Din tid med Pro slutar X')
        ->and(trans('notiser.account_containers_pausing.line', [], 'sv'))->toBe('Därefter har din plan en container. De andra vilar, och deras påminnelser upphör. Inget raderas.')
        ->and(trans('notiser.container_paused.subject', ['container' => 'Hem'], 'en'))->toBe('Hem is paused')
        ->and(trans('notiser.container_paused.subject', ['container' => 'Hem'], 'sv'))->toBe('Hem vilar')
        ->and(trans('notiser.container_paused.line', [], 'en'))->toBe('You can still read what is there, but not change it, and it sends no reminders.')
        ->and(trans('notiser.account_containers_paused.action_choose', [], 'en'))->toBe('Choose your active container')
        ->and(trans('notiser.account_containers_paused.action_choose', [], 'sv'))->toBe('Välj aktiv container')
        ->and(trans('notiser.account_containers_paused.action', [], 'sv'))->toBe('Visa din plan')
        ->and(trans('ui.plan.downgrade.intro', [], 'en'))->toEndWith('Containers beyond what your plan includes are paused.')
        ->and(trans('ui.plan.downgrade.intro', [], 'sv'))->toEndWith('Containrar utöver dem som ingår i planen vilar.');

    $en = file_get_contents(base_path('lang/en/help/articles/what-happens-if-i-downgrade-my-plan.md'));
    $sv = file_get_contents(base_path('lang/sv/help/articles/what-happens-if-i-downgrade-my-plan.md'));

    expect($en)->toContain("If you have more containers than your new plan includes, none of them are deleted. You choose one that stays active, and you can only choose once. The others are paused: you can read, export and delete what is in them, but not change it. They send no reminders and are left out of your overviews and search. If you upgrade again, they all become active.\n\nIf your account uses more storage than the new plan allows")
        ->and($en)->toContain('For example, when moving to Free, your account must fit within 500 MB of storage.')
        ->and($en)->not->toContain('exceeds the new plan')
        ->and($sv)->toContain('Om du har fler containrar än den nya planen tillåter raderas ingen av dem. Du väljer en som förblir aktiv, och du kan bara välja en gång. De andra vilar: du kan läsa, exportera och radera innehållet, men inte ändra det. De ger inga påminnelser och är inte med i översikterna eller sökningen. Uppgraderar du igen blir alla aktiva.')
        ->and($sv)->not->toContain('och en container.');
});
