<?php

use App\Actions\Estate\ConfirmDeath;
use App\Actions\Estate\RevertDeceasedConfirmation;
use App\Actions\Notification\CreateNotification;
use App\Actions\Notification\NotifyContainerLocked;
use App\Models\Account;
use App\Models\CalendarFeed;
use App\Models\Container;
use App\Models\EstateCase;
use App\Models\Item;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\Passkey;
use App\Models\Plan;
use App\Models\SecurityLog;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Notifications\DeceasedConfirmedNotification;
use App\Notifications\MagicLinkNotification;
use App\Support\Auth\MagicLinkBroker;
use Illuminate\Auth\SessionGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withCookie;
use function Pest\Laravel\withoutVite;

/*
 * M119 · Bekräftelsen och låsningen (issue 586). Se
 * App\Actions\Estate\ConfirmDeath, App\Actions\Estate\RevertDeceasedConfirmation,
 * App\Console\Commands\Estate\EstateConfirmDeath, App\Console\Commands\Estate\EstateRevert,
 * [[ADR-0112 Konto efter dödsfall]] § 9–11 och [[Konton och åtkomst]]
 * § Konto efter dödsfall och § Behörighetsregler.
 *
 * Varje "Klart när"-punkt i issuen motsvarar ett namngivet test här. Dödsbo-
 * ärendets övriga kommandon prövas i DodsboarendeTest; pausen i
 * DodsfallsPausenTest.
 *
 * **Passkey-ceremonin körs utan webbläsare**, som i
 * tests/Feature/Auth/PasskeyInloggningTest: en egen P-256-nyckel per prov och
 * en riktig signatur mot `web-auth/webauthn-lib`. Hjälparna har prefixet
 * `dodsfallPasskey` — Pests funktioner är globala och hela sviten körs i en
 * process.
 */

beforeEach(function () {
    NotificationFacade::fake();
});

/**
 * Ett konto med sin enda person.
 *
 * @return array{0: Account, 1: User}
 */
function dodsfallKonto(string $epost = 'avliden@example.com'): array
{
    $konto = Account::factory()->create();
    $person = User::factory()->create(['email' => $epost]);
    $konto->users()->attach($person, ['role' => 'owner']);

    return [$konto, $person];
}

/**
 * Ett ärende kopplat till kontot och ett anmält dödsfall.
 */
function dodsfallArende(Account $konto, User $person, array $attribut = []): EstateCase
{
    $arende = EstateCase::factory()->create(array_merge([
        'account_id' => $konto->id,
        'user_id' => $person->id,
    ], $attribut));

    $konto->deceased_status = Account::DECEASED_STATUS_REPORTED;
    $konto->deceased_reported_at = now();
    $konto->save();

    return $arende;
}

/**
 * Kör `estate:confirm-death` med intagets obligatoriska värden.
 *
 * @param  array<string, mixed>  $overstyr
 * @return array{0: int, 1: string}
 */
function dodsfallBekrafta(EstateCase $arende, array $overstyr = []): array
{
    $utgang = Artisan::call('estate:confirm-death', array_merge([
        'reference' => $arende->reference,
        '--document' => 'Dödsfallsintyg, Skatteverket, 2026-12-01',
        '--by' => 'Anna Handläggare',
    ], $overstyr));

    return [$utgang, Artisan::output()];
}

/**
 * Utfärdar en magic link och läser ut adressen ur den fejkade notifikationen.
 *
 * @return array{email: string, token: string}
 */
function dodsfallMagicLink(User $person): array
{
    NotificationFacade::fake();
    MagicLinkBroker::issue($person->email);

    $url = null;

    NotificationFacade::assertSentTo(
        $person,
        MagicLinkNotification::class,
        function (MagicLinkNotification $notis) use (&$url): bool {
            $url = $notis->url;

            return true;
        }
    );

    parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $parametrar);

    return ['email' => $person->email, 'token' => (string) $parametrar['token']];
}

// --- Klart när 5: kommandot avbryts utan underlag -------------------------

it('avbryter estate:confirm-death utan --document och ändrar ingenting', function () {
    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);

    $utgang = Artisan::call('estate:confirm-death', [
        'reference' => $arende->reference,
        '--by' => 'Anna Handläggare',
    ]);

    expect($utgang)->toBe(Command::FAILURE)
        ->and($konto->refresh()->deceased_status)->toBe(Account::DECEASED_STATUS_REPORTED)
        ->and($konto->deceased_confirmed_at)->toBeNull()
        ->and($arende->refresh()->death_document)->toBeNull()
        ->and($arende->death_verified_at)->toBeNull()
        ->and($arende->status)->toBe(EstateCase::STATUS_RECEIVED)
        ->and(SecurityLog::query()->where('action', ConfirmDeath::SECURITY_ACTION)->exists())->toBeFalse()
        ->and($arende->events()->where('type', 'death_verified')->exists())->toBeFalse();
});

it('avbryter estate:confirm-death utan kopplat konto och ändrar ingenting', function () {
    $arende = EstateCase::factory()->create();

    [$utgang] = dodsfallBekrafta($arende);

    expect($utgang)->toBe(Command::FAILURE)
        ->and($arende->refresh()->death_document)->toBeNull()
        ->and($arende->death_verified_at)->toBeNull()
        ->and($arende->status)->toBe(EstateCase::STATUS_RECEIVED)
        ->and($arende->events()->where('type', 'death_verified')->exists())->toBeFalse();
});

// --- Bekräftelsen ---------------------------------------------------------

it('estate:confirm-death bekräftar, låser och återkallar i samma transaktion', function () {
    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);
    $container = Container::factory()->for($konto, 'account')->create();

    // En webbsession, ett API-token och en passkey som fungerade före.
    DB::table(config('session.table'))->insert([
        'id' => Str::random(40),
        'user_id' => $person->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'prov',
        'payload' => base64_encode(''),
        'last_activity' => time(),
    ]);
    $person->createToken('api');
    Passkey::factory()->create(['user_id' => $person->id]);

    // M126 · 623 · en ihågkommen webbläsare: dödsfallet ska glömma den.
    $person->forceFill(['remember_token' => 'gammal-remember-token'])->save();

    // En ansluten agent med behörigheter.
    $agentId = DB::table('agent')->insertGetId([
        'ulid' => (string) Str::ulid(),
        'user_id' => $person->id,
        'account_id' => $konto->id,
        'oauth_client_id' => (string) Str::uuid(),
        'name' => 'Claude',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('agent_account_grant')->insert([
        'agent_id' => $agentId,
        'group' => 'items',
        'level' => 'delete',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('agent_container_grant')->insert([
        'agent_id' => $agentId,
        'container_id' => $container->id,
        'group' => 'items',
        'level' => 'delete',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Ett kalenderflöde som fungerade före.
    $plainToken = Str::random(64);
    CalendarFeed::factory()->create([
        'container_id' => $container->id,
        'user_id' => $person->id,
        'token_hash' => hash('sha256', $plainToken),
    ]);

    // En prenumeration som löper.
    Subscription::factory()
        ->for($konto, 'account')
        ->for(Plan::query()->where('code', 'pro')->firstOrFail(), 'plan')
        ->create(['current_period_end' => now()->addYear()]);

    [$utgang] = dodsfallBekrafta($arende);

    expect($utgang)->toBe(Command::SUCCESS);

    $konto->refresh();
    $arende->refresh();

    expect($konto->deceased_status)->toBe(Account::DECEASED_STATUS_CONFIRMED)
        ->and($konto->deceased_confirmed_at)->not->toBeNull()
        ->and($arende->status)->toBe(EstateCase::STATUS_DEATH_VERIFIED)
        ->and($arende->death_document)->toBe('Dödsfallsintyg, Skatteverket, 2026-12-01')
        ->and($arende->death_verified_at)->not->toBeNull();

    // Säkerhetsloggen och ärendets händelse.
    expect(SecurityLog::query()
        ->where('action', ConfirmDeath::SECURITY_ACTION)
        ->where('account_id', $konto->id)
        ->where('user_id', $person->id)
        ->exists())->toBeTrue()
        ->and($arende->events()->where('type', 'death_verified')->exists())->toBeTrue();

    // Sessioner, token, passkeys och agentbehörigheter är borta.
    expect(DB::table(config('session.table'))->where('user_id', $person->id)->count())->toBe(0)
        ->and($person->tokens()->count())->toBe(0)
        ->and(Passkey::query()->where('user_id', $person->id)->count())->toBe(0)
        // M126 · 623 · ADR-0116 § 7: remember-token nollställd.
        ->and($person->fresh()->remember_token)->toBeNull()
        ->and(DB::table('agent_account_grant')->where('agent_id', $agentId)->count())->toBe(0)
        ->and(DB::table('agent_container_grant')->where('agent_id', $agentId)->count())->toBe(0);

    // Kalenderflödet är återkallat.
    expect(CalendarFeed::query()->where('user_id', $person->id)->value('revoked_at'))->not->toBeNull();

    // Prenumerationen har fått sitt slut utan ny period.
    $prenumeration = Subscription::query()->where('account_id', $konto->id)->sole();

    expect($prenumeration->status)->toBe('cancelled')
        ->and($prenumeration->current_period_end->lte(now()))->toBeTrue();

    // Mejlet med länken för den som lever.
    NotificationFacade::assertSentTo($person, DeceasedConfirmedNotification::class, function (DeceasedConfirmedNotification $notis) use ($arende): bool {
        return str_contains($notis->url, $arende->ulid)
            && str_contains($notis->url, '/estate/')
            && str_contains($notis->url, '/objection');
    });
});

it('tystar den avlidnes gäst-notiser men behåller levande medlemmars', function () {
    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);
    $container = Container::factory()->for($konto, 'account')->create();

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    beviljaAccess($container, $mottagare, 'write', 'guest');

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    // Den avlidne som gäst i någon annans container: ingen leverans.
    [$annansKonto] = dodsfallKonto('levande-agare@example.com');
    $annansContainer = Container::factory()->for($annansKonto, 'account')->create();

    $gast = app(CreateNotification::class)->handle(
        type: Notification::TYPE_TASK_DUE,
        account: $annansKonto,
        user: $person,
        container: $annansContainer,
        payload: ['title' => 'Olja', 'item' => 'Motor', 'container' => 'Båten', 'date' => '2026-12-02'],
    );

    expect(NotificationDelivery::query()->where('notification_id', $gast->id)->count())->toBe(0);

    // En levande medlem i den avlidnes container har ett eget konto och ska
    // fortfarande få sin uppgiftspåminnelse.
    $levande = app(CreateNotification::class)->handle(
        type: Notification::TYPE_TASK_DUE,
        account: $konto->refresh(),
        user: $mottagare,
        container: $container,
        payload: ['title' => 'Olja', 'item' => 'Motor', 'container' => 'Båten', 'date' => '2026-12-02'],
    );

    expect(NotificationDelivery::query()->where('notification_id', $levande->id)->exists())->toBeTrue();
});

it('stänger leveranser som redan väntade när dödsfallet bekräftas', function () {
    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);
    $container = Container::factory()->for($konto, 'account')->create();

    // Kontots egen endpoint prenumererar, så notisen får en väntande
    // webhookleverans bredvid e-postraden (task.due går som digest).
    WebhookEndpoint::factory()->for($konto, 'account')->create();

    $notis = app(CreateNotification::class)->handle(
        type: Notification::TYPE_TASK_DUE,
        account: $konto,
        user: $person,
        container: $container,
        payload: ['title' => 'Olja', 'item' => 'Motor', 'container' => 'Båten', 'date' => '2026-12-02'],
    );

    $leverans = NotificationDelivery::query()
        ->where('notification_id', $notis->id)
        ->where('channel', NotificationDelivery::CHANNEL_EMAIL)
        ->sole();
    $webhook = WebhookDelivery::query()->where('notification_id', $notis->id)->sole();

    expect($leverans->status)->toBe(NotificationDelivery::STATUS_PENDING)
        ->and($leverans->digest)->toBeTrue()
        ->and($webhook->status)->toBe(WebhookDelivery::STATUS_PENDING);

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    // E-posten stängs som suppressed, webhookraden finns inte kvar.
    expect($leverans->refresh()->status)->toBe(NotificationDelivery::STATUS_SUPPRESSED)
        ->and($leverans->claimed_at)->toBeNull()
        ->and(WebhookDelivery::query()->whereKey($webhook->id)->exists())->toBeFalse();
});

// --- Klart när 4: mottagarna får container.locked -------------------------

it('en medlem med giltig åtkomst får container.locked och texten nämner inte dödsfall', function () {
    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);
    $container = Container::factory()->for($konto, 'account')->create(['name' => 'Båten']);

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    beviljaAccess($container, $mottagare, 'write', 'guest');

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    $notis = Notification::query()
        ->where('type', NotifyContainerLocked::TYPE)
        ->where('user_id', $mottagare->id)
        ->sole();

    expect($notis->account_id)->toBe($mottagarKonto->id)
        ->and($notis->container_id)->toBe($container->id)
        ->and($notis->payload['container'])->toBe('Båten')
        ->and(NotificationDelivery::query()
            ->where('notification_id', $notis->id)
            ->where('channel', NotificationDelivery::CHANNEL_IN_APP)
            ->exists())->toBeTrue();

    $mening = (string) Lang::get('ui.notifications.list.type.container.locked', [], 'en');

    expect($mening)->toContain(':container')
        ->and(mb_stripos($mening, 'death'))->toBeFalse()
        ->and(mb_stripos($mening, 'died'))->toBeFalse()
        ->and(mb_stripos($mening, 'deceased'))->toBeFalse();
});

// --- Klart när 1: inloggningen nekas --------------------------------------

it('inloggning med lösenord nekas med auth.account_closed på webben och i API:et', function () {
    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    post('/login', ['email' => $person->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('auth.account_closed')]);

    assertGuest();

    postJson('/api/login', ['email' => $person->email, 'password' => 'password'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'auth.account_closed');

    assertGuest();
});

it('inloggning med magic link nekas med auth.account_closed på webben och i API:et', function () {
    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);

    // Länken utfärdas före bekräftelsen, som en riktig användare hade fått.
    $lank = dodsfallMagicLink($person);

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    post('/login/magic-link/confirm', $lank)
        ->assertSessionHasErrors(['email' => __('auth.account_closed')]);

    assertGuest();

    $lank = dodsfallMagicLink($person);

    postJson('/api/login/magic-link/consume', $lank)
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'auth.account_closed');
});

it('nekas med auth.account_closed före tvåfaktorsteget i magic link', function () {
    [$konto, $person] = dodsfallKonto();

    // Bekräftad tvåfaktor: annars hade provet gått genom samma gren som
    // provet ovan och aldrig träffat kodsidan.
    $person->forceFill(['totp_confirmed_at' => now()])->save();

    $arende = dodsfallArende($konto, $person);
    $lank = dodsfallMagicLink($person);

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    post('/login/magic-link/confirm', $lank)
        ->assertSessionHasErrors(['email' => __('auth.account_closed')]);

    // Ingen kodsida: väntetillståndet startas inte för ett låst konto.
    expect(session('auth.magic-link-pending'))->toBeNull();

    assertGuest();
});

it('inloggning med passkey nekas med auth.account_closed', function () {
    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    // Passkeyn skapas efter bekräftelsen, så att provet träffar kontokontrollen
    // och inte bara den återkallelse som redan tagit bort den gamla raden.
    $enhet = dodsfallPasskeyEnhet($person);
    $alternativ = dodsfallPasskeyAlternativ();

    $svar = postJson('/login/passkey', ['credential' => dodsfallPasskeySvar($enhet, $alternativ)])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'auth.account_closed');

    // usePasskey.js läser bara `message`; utan den hade användaren sett den
    // allmänna "passkey failed" i stället för orsaken.
    expect($svar->json('message'))->toBe(__('auth.account_closed'));

    assertGuest();
});

// --- Klart när 2: token, agent och kalenderflöde nekas --------------------

it('en API-token som fungerade före bekräftelsen nekas efter den', function () {
    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);

    $token = $person->createToken('api')->plainTextToken;

    // Token fungerade före bekräftelsen — efter-provet visar att det är
    // återkallelsen som nekar, inte en token som aldrig gällde. Guardarna
    // nollställs så att det andra anropet prövar token och inte det redan
    // inloggade användarobjektet.
    getJson('/api/containers', ['Authorization' => 'Bearer '.$token])->assertOk();
    auth()->forgetGuards();

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    getJson('/api/containers', ['Authorization' => 'Bearer '.$token])
        ->assertStatus(401);
});

it('en token som skapas efter bekräftelsen nekas av middlewaret', function () {
    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    $token = $person->createToken('api')->plainTextToken;

    getJson('/api/containers', ['Authorization' => 'Bearer '.$token])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'auth.account_closed');
});

it('loggar ut en webbsession som skapats efter bekräftelsen med formulärfelet', function () {
    config(['session.driver' => 'database', 'session.encrypt' => false]);

    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    // Sessionen skapas EFTER bekräftelsen, så provet träffar middlewarets
    // webbgren och inte den återkallelse som redan tömt tabellen. Id:t är
    // 40 tecken, annars förkastas det tyst.
    $id = str_repeat('s', 40);
    DB::table(config('session.table'))->insert([
        'id' => $id,
        'user_id' => $person->id,
        'payload' => base64_encode(json_encode([
            'login_web_'.sha1(SessionGuard::class) => $person->getKey(),
        ])),
        'last_activity' => now()->timestamp,
    ]);

    withCookie(config('session.cookie'), $id)->get('/containers')
        ->assertRedirect(route('login.create'))
        ->assertSessionHasErrors(['email' => __('auth.account_closed')]);

    expect(DB::table(config('session.table'))->where('id', $id)->exists())->toBeFalse();
});

/*
 * Issue 2895: en adress som ger 404 i routbindningen går förbi webbgruppens
 * middleware, och spärren körs då i respond()-closurens reservväg.
 */

/**
 * En databassession för personen, skapad efter bekräftelsen. Id:t är 40
 * tecken, annars förkastas det tyst.
 */
function dodsfallWebbsession(User $person): string
{
    $id = str_repeat('s', 40);
    DB::table(config('session.table'))->insert([
        'id' => $id,
        'user_id' => $person->id,
        'payload' => base64_encode(json_encode([
            'login_web_'.sha1(SessionGuard::class) => $person->getKey(),
        ])),
        'last_activity' => now()->timestamp,
    ]);

    return $id;
}

/**
 * Adressen till något som inte går att binda i den givna containern.
 */
function dodsfallSaknadAdress(string $fall, Container $container): string
{
    if ($fall === 'container') {
        return '/containers/'.Str::ulid();
    }

    if ($fall === 'objekt') {
        return '/containers/'.$container->ulid.'/items/'.Str::ulid();
    }

    $item = Item::factory()->for($container, 'container')->create();
    $item->delete();

    return '/containers/'.$container->ulid.'/items/'.$item->ulid;
}

it('loggar ut en kvarvarande session också när adressen ger 404 i routbindningen', function (string $fall) {
    withoutVite();
    config(['app.debug' => false, 'session.driver' => 'database', 'session.encrypt' => false]);

    [$konto, $person] = dodsfallKonto();
    $container = Container::factory()->for($konto, 'account')->create();
    $adress = dodsfallSaknadAdress($fall, $container);

    [$utgang] = dodsfallBekrafta(dodsfallArende($konto, $person));
    expect($utgang)->toBe(Command::SUCCESS);

    $id = dodsfallWebbsession($person);

    withCookie(config('session.cookie'), $id)->get($adress)
        ->assertRedirect(route('login.create'))
        ->assertSessionHasErrors(['email' => __('auth.account_closed')]);

    expect(DB::table(config('session.table'))->where('id', $id)->exists())->toBeFalse();
})->with(['container', 'objekt', 'objekt i papperskorgen' => 'papperskorg']);

// vakt: ett levande konto ska få 404-sidan också före ändringen
it('ger en levande medlem 404-sidan i en container som ägs av ett låst konto', function (string $fall) {
    withoutVite();
    config(['app.debug' => false]);

    [$konto, $person] = dodsfallKonto();
    $container = Container::factory()->for($konto, 'account')->create();
    [, $mottagare] = kontoMedMedlem();
    beviljaAccess($container, $mottagare, 'write', 'guest');
    $adress = dodsfallSaknadAdress($fall, $container);

    [$utgang] = dodsfallBekrafta(dodsfallArende($konto, $person));
    expect($utgang)->toBe(Command::SUCCESS);

    actingAs($mottagare)->get($adress)
        ->assertNotFound()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Error')
            ->where('status', 404)
            ->where('auth.user.ulid', $mottagare->ulid)
        );
})->with(['container', 'objekt', 'objekt i papperskorgen' => 'papperskorg']);

// vakt: en gästs svar ändras inte
it('skickar en gäst till inloggningen utan fel på samma adresser', function (string $fall) {
    withoutVite();
    config(['app.debug' => false]);

    [$konto, $person] = dodsfallKonto();
    $container = Container::factory()->for($konto, 'account')->create();
    $adress = dodsfallSaknadAdress($fall, $container);

    [$utgang] = dodsfallBekrafta(dodsfallArende($konto, $person));
    expect($utgang)->toBe(Command::SUCCESS);

    get($adress)
        ->assertRedirect(route('login.create'))
        ->assertSessionHasNoErrors();
})->with(['container', 'objekt', 'objekt i papperskorgen' => 'papperskorg']);

// vakt: JSON-anrop går inte genom reservvägen
it('svarar ett JSON-anrop 404 som förut på en saknad adress', function () {
    config(['app.debug' => false]);

    [$konto, $person] = dodsfallKonto();

    [$utgang] = dodsfallBekrafta(dodsfallArende($konto, $person));
    expect($utgang)->toBe(Command::SUCCESS);

    actingAs($person->refresh())->getJson('/containers/'.Str::ulid())
        ->assertNotFound();
});

// vakt: /api går inte genom reservvägen
it('svarar /api resource.not_found som förut på en saknad adress', function () {
    config(['app.debug' => false]);

    [$konto, $person] = dodsfallKonto();

    [$utgang] = dodsfallBekrafta(dodsfallArende($konto, $person));
    expect($utgang)->toBe(Command::SUCCESS);

    // Token skapas efter bekräftelsen, annars är den redan återkallad.
    $token = $person->createToken('api')->plainTextToken;

    getJson('/api/containers/'.Str::ulid(), ['Authorization' => "Bearer {$token}"])
        ->assertNotFound()
        ->assertJsonPath('error.code', 'resource.not_found');
});

it('en agent via MCP nekas efter bekräftelsen', function () {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();

    [$agent, $token, $person] = mcpAgentMedToken();
    $konto = Account::query()->findOrFail($agent->account_id);
    $arende = dodsfallArende($konto, $person);

    // Agenten fungerade före bekräftelsen.
    mcpAnropa($token, 'tools/list')->assertOk();

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    mcpAnropa($token, 'tools/list')->assertUnauthorized();

    expect(DB::table('agent_account_grant')->where('agent_id', $agent->id)->count())->toBe(0)
        ->and(DB::table('agent_container_grant')->where('agent_id', $agent->id)->count())->toBe(0);
});

it('en agenttoken som finns efter bekräftelsen nekas av ResolveAgent', function () {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();

    [$konto, $person] = dodsfallKonto();

    // Anslutningen kräver Pro vid godkännandet.
    Subscription::factory()
        ->for($konto, 'account')
        ->for(Plan::query()->where('code', 'pro')->firstOrFail(), 'plan')
        ->create(['current_period_end' => now()->addYear()]);

    $arende = dodsfallArende($konto, $person);

    // Auktoriseringskoden hämtas före bekräftelsen. Den återkallas inte när
    // kontot låses, så den kan växlas mot en token EFTER — samma sak som en
    // token som hann skapas i en kapplöpning.
    $klient = mcpKlient();
    $redirectUri = mcpRedirectUri($klient);
    $props = mcpSidprops(mcpAuktorisera($person, $klient, $redirectUri));
    $kod = mcpKod(mcpGodkann($person, $props));

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    $token = (string) mcpVaxlaKod($klient, $kod, $redirectUri)->assertOk()->json('access_token');

    mcpAnropa($token, 'tools/list')
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'auth.account_closed');
});

it('en levande medlems agent nekas skriva i den avlidnes container men får läsa', function () {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();

    // MCP krävs på båda kontona, så den avlidnes konto är Pro.
    [$konto, $person] = dodsfallKonto();
    Subscription::factory()
        ->for($konto, 'account')
        ->for(Plan::query()->where('code', 'pro')->firstOrFail(), 'plan')
        ->create(['current_period_end' => now()->addYear()]);

    $container = Container::factory()->for($konto, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create(['name' => 'Motorn']);

    // Den levande medlemmens agent har den högsta skrivnivån, så provet visar
    // att spärren gäller även den — inte bara en nivå som redan var för låg.
    [$agent, $token, $medlem] = mcpAgentMedToken();
    $rad = beviljaAccess($container, $medlem, 'delete', 'member');
    $rad->agent_level = 'delete';
    $rad->save();
    mcpSlaPaI($agent, $container, 'delete');

    mcpResultat(mcpVerktyg($token, 'items_update', ['item' => $item->ulid, 'name' => 'Före']));

    // Före bekräftelsen når agenten containern genom varje läsverktyg, så
    // efter-provet visar att det var åtkomsten som ändrades — inte ett läge
    // som aldrig fanns.
    $lista = mcpResultat(mcpVerktyg($token, 'containers_list'));
    expect(collect($lista['containers'])->pluck('ulid'))->toContain($container->ulid);

    $trad = mcpResultat(mcpVerktyg($token, 'containers_tree', ['container' => $container->ulid]));
    expect(collect($trad['items'])->pluck('ulid'))->toContain($item->ulid);

    $traffar = mcpResultat(mcpVerktyg($token, 'items_search', ['container' => $container->ulid]));
    expect(collect($traffar['items'])->pluck('ulid'))->toContain($item->ulid);

    $arende = dodsfallArende($konto, $person);
    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    // Läsrätten finns kvar i varje verktyg, inte bara items_get: containern
    // syns i listan, trädet svarar och sökningen hittar itemet. Samma grind
    // för alla tre (arkitektsvar på PR #2021, 2026-12-02).
    mcpResultat(mcpVerktyg($token, 'items_get', ['item' => $item->ulid]));

    $lista = mcpResultat(mcpVerktyg($token, 'containers_list'));
    expect(collect($lista['containers'])->pluck('ulid'))->toContain($container->ulid);

    $trad = mcpResultat(mcpVerktyg($token, 'containers_tree', ['container' => $container->ulid]));
    expect(collect($trad['items'])->pluck('ulid'))->toContain($item->ulid);

    $traffar = mcpResultat(mcpVerktyg($token, 'items_search', ['container' => $container->ulid]));
    expect(collect($traffar['items'])->pluck('ulid'))->toContain($item->ulid);

    // Skrivrätten är kapad till read: auth.forbidden, inte agent.forbidden.
    foreach ([
        ['items_create', ['container' => $container->ulid, 'name' => 'Efter']],
        ['items_update', ['item' => $item->ulid, 'name' => 'Efter']],
        ['items_delete', ['item' => $item->ulid]],
    ] as [$namn, $argument]) {
        expect(mcpFel(mcpVerktyg($token, $namn, $argument))['code'])->toBe('auth.forbidden', $namn);
    }

    // Hävningen släpper spärren utan att någon grant-rad har rörts.
    expect(DB::table('agent_container_grant')->where('agent_id', $agent->id)->count())->toBeGreaterThan(0);

    $utgang = Artisan::call('estate:revert', [
        'reference' => $arende->reference,
        '--by' => 'Bo Handläggare',
    ]);
    expect($utgang)->toBe(Command::SUCCESS);

    // Prenumerationen förblir avslutad efter hävningen (Tonys arkitektsvar på
    // PR #2021, 2026-12-02); användaren tecknar om, och då släpps skrivrätten
    // igen.
    $konto->refresh()->subscription?->forceFill([
        'status' => 'active',
        'current_period_end' => now()->addYear(),
    ])->save();

    mcpResultat(mcpVerktyg($token, 'items_update', ['item' => $item->ulid, 'name' => 'Igen']));
});

it('en sedan länge utgången Pro-rad ger ingen MCP-läsrätt efter bekräftelsen', function () {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();

    // Ägarens Pro tog slut långt före dödsfallet. ConfirmDeath flyttar bara
    // slutet på en rad som bar sin plan (isCurrent()), så den här står kvar
    // med sitt gamla slut — och undantaget får inte vila på den.
    [$konto, $person] = dodsfallKonto();
    Subscription::factory()
        ->for($konto, 'account')
        ->for(Plan::query()->where('code', 'pro')->firstOrFail(), 'plan')
        ->create([
            'status' => 'active',
            'current_period_end' => now()->subYear(),
        ]);

    $container = Container::factory()->for($konto, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create(['name' => 'Motorn']);

    [$agent, $token, $medlem] = mcpAgentMedToken();
    $rad = beviljaAccess($container, $medlem, 'delete', 'member');
    $rad->agent_level = 'delete';
    $rad->save();
    mcpSlaPaI($agent, $container, 'delete');

    $arende = dodsfallArende($konto, $person);
    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    // Raden rördes inte: slutet ligger före bekräftelsen.
    $konto->refresh();
    expect($konto->subscription?->current_period_end->isBefore($konto->deceased_confirmed_at))->toBeTrue();

    // Alltså ingen läsväg: containern syns inte och verktygen nekar som för
    // en container agenten inte når.
    $lista = mcpResultat(mcpVerktyg($token, 'containers_list'));
    expect(collect($lista['containers'])->pluck('ulid'))->not->toContain($container->ulid);

    expect(mcpFel(mcpVerktyg($token, 'items_search', ['container' => $container->ulid]))['code'])->toBe('resource.not_found')
        ->and(mcpFel(mcpVerktyg($token, 'items_get', ['item' => $item->ulid]))['code'])->toBe('resource.not_found');
});

it('ett kalenderflöde som fungerade före bekräftelsen nekas efter den', function () {
    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);
    $container = Container::factory()->for($konto, 'account')->create();

    $plainToken = Str::random(64);
    CalendarFeed::factory()->create([
        'container_id' => $container->id,
        'user_id' => $person->id,
        'token_hash' => hash('sha256', $plainToken),
    ]);

    get('/kalender/'.$plainToken.'.ics')->assertOk();

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    get('/kalender/'.$plainToken.'.ics')->assertNotFound();
});

it('ett kalenderflöde som skapas efter bekräftelsen nekas av kontokontrollen', function () {
    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);
    $container = Container::factory()->for($konto, 'account')->create();

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    $plainToken = Str::random(64);
    CalendarFeed::factory()->create([
        'container_id' => $container->id,
        'user_id' => $person->id,
        'token_hash' => hash('sha256', $plainToken),
    ]);

    get('/kalender/'.$plainToken.'.ics')->assertNotFound();
});

// --- Klart när 3: läsning tillåts, skrivning nekas -------------------------

it('ägarkontot och en medlem med write får läsa men inte skriva i containern', function () {
    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);
    $container = Container::factory()->for($konto, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create();

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    beviljaAccess($container, $mottagare, 'write', 'guest');

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    // Ägarkontot självt: läsa ja, skriva nej.
    expect(Gate::forUser($person)->allows('view', $container))->toBeTrue()
        ->and(Gate::forUser($person)->denies('update', $container))->toBeTrue()
        ->and(Gate::forUser($person)->denies('createItem', $container))->toBeTrue()
        ->and(Gate::forUser($person)->denies('delete', $container))->toBeTrue()
        ->and(Gate::forUser($person)->allows('view', $item))->toBeTrue()
        ->and(Gate::forUser($person)->denies('create', $item))->toBeTrue()
        ->and(Gate::forUser($person)->denies('update', $item))->toBeTrue()
        ->and(Gate::forUser($person)->denies('delete', $item))->toBeTrue();

    // Mottagaren med write: samma svar, trots att kontot inte är hens.
    expect(Gate::forUser($mottagare)->allows('view', $container))->toBeTrue()
        ->and(Gate::forUser($mottagare)->denies('update', $container))->toBeTrue()
        ->and(Gate::forUser($mottagare)->denies('createItem', $container))->toBeTrue()
        ->and(Gate::forUser($mottagare)->allows('view', $item))->toBeTrue()
        ->and(Gate::forUser($mottagare)->denies('create', $item))->toBeTrue()
        ->and(Gate::forUser($mottagare)->denies('update', $item))->toBeTrue()
        ->and(Gate::forUser($mottagare)->denies('delete', $item))->toBeTrue();
});

it('ägaren nekas ändra det egna kontot efter bekräftelsen men får fortfarande se lagringen', function () {
    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);

    expect(Gate::forUser($person)->allows('update', $konto->refresh()))->toBeTrue()
        ->and(Gate::forUser($person)->allows('create', [Container::class, $konto]))->toBeTrue();

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    expect(Gate::forUser($person)->denies('update', $konto->refresh()))->toBeTrue()
        ->and(Gate::forUser($person)->denies('create', [Container::class, $konto]))->toBeTrue()
        ->and(Gate::forUser($person)->allows('viewStorage', $konto))->toBeTrue();
});

// --- Klart när 6: estate:revert -------------------------------------------

it('estate:revert återställer kontot och skriver account.deceased_revoked', function () {
    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    $utgang = Artisan::call('estate:revert', [
        'reference' => $arende->reference,
        '--by' => 'Bo Handläggare',
    ]);

    expect($utgang)->toBe(Command::SUCCESS);

    $konto->refresh();
    $arende->refresh();

    expect($konto->deceased_status)->toBeNull()
        ->and($konto->deceased_confirmed_at)->toBeNull()
        ->and($konto->deceased_reported_at)->toBeNull()
        ->and($arende->status)->toBe(EstateCase::STATUS_RECEIVED)
        ->and($arende->death_verified_at)->toBeNull()
        ->and(SecurityLog::query()
            ->where('action', RevertDeceasedConfirmation::SECURITY_ACTION)
            ->where('account_id', $konto->id)
            ->exists())->toBeTrue()
        ->and($arende->events()->where('type', 'reverted')->exists())->toBeTrue();

    // Ingenting har raderats, men sessionerna förblir återkallade: den enda
    // vägen in är en ny inloggning.
    expect($person->tokens()->count())->toBe(0);

    post('/login', ['email' => $person->email, 'password' => 'password'])
        ->assertRedirect();

    expect(auth()->check())->toBeTrue();
});

it('estate:revert på ett obekräftat ärende låser inte upp kontot', function () {
    [$konto, $person] = dodsfallKonto();
    $bekraftat = dodsfallArende($konto, $person);

    // Ett andra ärende kopplat till samma konto medan det är anmält.
    $obekraftat = EstateCase::factory()->create([
        'account_id' => $konto->id,
        'user_id' => $person->id,
    ]);

    [$utgang] = dodsfallBekrafta($bekraftat);
    expect($utgang)->toBe(Command::SUCCESS);

    $utgang = Artisan::call('estate:revert', [
        'reference' => $obekraftat->reference,
        '--by' => 'Bo Handläggare',
    ]);

    expect($utgang)->toBe(Command::FAILURE)
        ->and($konto->refresh()->deceased_status)->toBe(Account::DECEASED_STATUS_CONFIRMED)
        ->and($bekraftat->refresh()->status)->toBe(EstateCase::STATUS_DEATH_VERIFIED)
        ->and($bekraftat->death_verified_at)->not->toBeNull()
        ->and($obekraftat->refresh()->status)->toBe(EstateCase::STATUS_RECEIVED)
        ->and(SecurityLog::query()
            ->where('action', RevertDeceasedConfirmation::SECURITY_ACTION)
            ->exists())->toBeFalse();
});

it('skickar container.locked igen efter en hävning och en ny bekräftelse', function () {
    [$konto, $person] = dodsfallKonto();
    $container = Container::factory()->for($konto, 'account')->create(['name' => 'Båten']);

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    beviljaAccess($container, $mottagare, 'write', 'guest');

    $forsta = dodsfallArende($konto, $person);
    [$utgang] = dodsfallBekrafta($forsta);
    expect($utgang)->toBe(Command::SUCCESS);

    $utgang = Artisan::call('estate:revert', [
        'reference' => $forsta->reference,
        '--by' => 'Bo Handläggare',
    ]);
    expect($utgang)->toBe(Command::SUCCESS)
        ->and($konto->refresh()->deceased_status)->toBeNull();

    $andra = dodsfallArende($konto, $person);
    [$utgang] = dodsfallBekrafta($andra);
    expect($utgang)->toBe(Command::SUCCESS);

    $notiser = Notification::query()
        ->where('type', NotifyContainerLocked::TYPE)
        ->where('user_id', $mottagare->id)
        ->get();

    expect($notiser)->toHaveCount(2)
        ->and($notiser->pluck('dedupe_key')->unique())->toHaveCount(2);
});

// --- Klart när 7: invändningen --------------------------------------------

it('länken i bekräftelsemejlet skriver en objection-händelse och ändrar inget annat', function () {
    withoutVite();

    [$konto, $person] = dodsfallKonto();
    $arende = dodsfallArende($konto, $person);

    [$utgang] = dodsfallBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS);

    /** @var DeceasedConfirmedNotification $notis */
    $notis = NotificationFacade::sent($person, DeceasedConfirmedNotification::class)->sole();
    $url = $notis->url;

    // GET:en ritar bara bekräftelsen. Invändningen skrivs inte.
    get($url)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Estate/Objection'));

    expect($arende->events()->where('type', 'objection')->exists())->toBeFalse();

    // POST:en skriver händelsen.
    post($url)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Estate/ObjectionRecorded'));

    $konto->refresh();
    $arende->refresh();

    $invandningar = $arende->events()->where('type', 'objection')->get();

    expect($invandningar)->toHaveCount(1)
        ->and($invandningar->sole()->by)->toBe('self-service')
        ->and($arende->objection_at)->toBeNull()
        ->and($konto->deceased_status)->toBe(Account::DECEASED_STATUS_CONFIRMED);

    // En upprepad tryckning skriver ingen andra händelse och ändrar inget.
    post($url)->assertOk();

    expect($arende->events()->where('type', 'objection')->count())->toBe(1)
        ->and($konto->refresh()->deceased_status)->toBe(Account::DECEASED_STATUS_CONFIRMED);
});

it('en invändningslänk till ett konto som inte är bekräftat ger 404', function () {
    $arende = EstateCase::factory()->create();

    get('/estate/'.$arende->ulid.'/objection')->assertNotFound();
    post('/estate/'.$arende->ulid.'/objection')->assertNotFound();
});

it('en invändningslänk gäller bara det bekräftade ärendet, inte ett hävt eller obekräftat syskonärende', function () {
    withoutVite();

    [$konto, $person] = dodsfallKonto();
    $havt = dodsfallArende($konto, $person);

    [$utgang] = dodsfallBekrafta($havt);
    expect($utgang)->toBe(Command::SUCCESS);

    $utgang = Artisan::call('estate:revert', [
        'reference' => $havt->reference,
        '--by' => 'Bo Handläggare',
    ]);
    expect($utgang)->toBe(Command::SUCCESS);

    $bekraftat = dodsfallArende($konto, $person);
    $obekraftat = EstateCase::factory()->create([
        'account_id' => $konto->id,
        'user_id' => $person->id,
    ]);

    [$utgang] = dodsfallBekrafta($bekraftat);
    expect($utgang)->toBe(Command::SUCCESS);

    foreach ([$havt, $obekraftat] as $syskon) {
        get('/estate/'.$syskon->ulid.'/objection')->assertNotFound();
        post('/estate/'.$syskon->ulid.'/objection')->assertNotFound();

        expect($syskon->events()->where('type', 'objection')->exists())->toBeFalse();
    }

    post('/estate/'.$bekraftat->ulid.'/objection')->assertOk();

    expect($bekraftat->events()->where('type', 'objection')->count())->toBe(1);
});

// --- Passkey-ceremonin, utan webbläsare -----------------------------------

function dodsfallPasskeyB64(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function dodsfallPasskeyCbor(int $major, int $length): string
{
    return match (true) {
        $length < 24 => chr(($major << 5) | $length),
        $length < 256 => chr(($major << 5) | 24).chr($length),
        default => chr(($major << 5) | 25).pack('n', $length),
    };
}

function dodsfallPasskeyInt(int $value): string
{
    return $value >= 0 ? dodsfallPasskeyCbor(0, $value) : dodsfallPasskeyCbor(1, -1 - $value);
}

function dodsfallPasskeyBytes(string $bytes): string
{
    return dodsfallPasskeyCbor(2, strlen($bytes)).$bytes;
}

/**
 * En enhet: nyckeln och passkeyn som hör till den.
 *
 * @return array{key: OpenSSLAsymmetricKey, credentialId: string, passkey: Passkey}
 */
function dodsfallPasskeyEnhet(User $user): array
{
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $details = openssl_pkey_get_details($key)['ec'];

    $cose = chr(0xA5)
        .dodsfallPasskeyInt(1).dodsfallPasskeyInt(2)
        .dodsfallPasskeyInt(3).dodsfallPasskeyInt(-7)
        .dodsfallPasskeyInt(-1).dodsfallPasskeyInt(1)
        .dodsfallPasskeyInt(-2).dodsfallPasskeyBytes(str_pad($details['x'], 32, "\0", STR_PAD_LEFT))
        .dodsfallPasskeyInt(-3).dodsfallPasskeyBytes(str_pad($details['y'], 32, "\0", STR_PAD_LEFT));

    $credentialId = random_bytes(32);

    $passkey = Passkey::factory()->create([
        'user_id' => $user->id,
        'credential_id' => dodsfallPasskeyB64($credentialId),
        'public_key' => $cose,
        'sign_count' => 0,
    ]);

    return ['key' => $key, 'credentialId' => $credentialId, 'passkey' => $passkey];
}

/** @return array<string, mixed> */
function dodsfallPasskeyAlternativ(): array
{
    return postJson('/login/passkey/options')->assertOk()->json();
}

/**
 * Det enheten svarar med.
 *
 * @param  array{key: OpenSSLAsymmetricKey, credentialId: string, passkey: Passkey}  $enhet
 * @param  array<string, mixed>  $options
 * @return array<string, mixed>
 */
function dodsfallPasskeySvar(array $enhet, array $options): array
{
    $user = User::query()->findOrFail($enhet['passkey']->user_id);

    $authData = hash('sha256', parse_url((string) config('app.url'), PHP_URL_HOST), true)
        .chr(0x01 | 0x04)
        .pack('N', 1);

    $clientData = json_encode([
        'type' => 'webauthn.get',
        'challenge' => $options['challenge'],
        'origin' => rtrim((string) config('app.url'), '/'),
        'crossOrigin' => false,
    ]);

    openssl_sign($authData.hash('sha256', $clientData, true), $signature, $enhet['key'], OPENSSL_ALGO_SHA256);

    $id = $enhet['credentialId'];

    return [
        'id' => dodsfallPasskeyB64($id),
        'rawId' => dodsfallPasskeyB64($id),
        'type' => 'public-key',
        'response' => [
            'clientDataJSON' => dodsfallPasskeyB64($clientData),
            'authenticatorData' => dodsfallPasskeyB64($authData),
            'signature' => dodsfallPasskeyB64($signature),
            'userHandle' => dodsfallPasskeyB64($user->ulid),
        ],
        'clientExtensionResults' => (object) [],
    ];
}
