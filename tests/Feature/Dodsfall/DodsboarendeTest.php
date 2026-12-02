<?php

use App\Actions\Estate\RecordEstateCaseNote;
use App\Models\Account;
use App\Models\Container;
use App\Models\EstateCase;
use App\Models\EstateCaseEvent;
use App\Models\SecurityLog;
use App\Models\User;
use App\Notifications\DeceasedReportedNotification;
use Illuminate\Console\Command;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withoutVite;

/*
 * M119 · Dödsboärendet och pausen (issue 585). Se App\Models\EstateCase,
 * App\Console\Commands\Estate\*, App\Actions\Estate\*,
 * [[ADR-0112 Konto efter dödsfall]] § 6, § 7 och § 9 samt
 * [[Konton och åtkomst]] § Konto efter dödsfall.
 *
 * Varje "Klart när"-punkt i issuen motsvarar ett namngivet test här; jobben
 * som får pausfrågan prövas i tests/Feature/Dodsfall/DodsfallsPausenTest.php.
 *
 * **Kommandona prövas genom Artisan och utdata som text**, som
 * tests/Feature/Integritet/ArendetTest.php: utdatan är kontraktet. Länken i
 * mejlet prövas genom den URL notifikationen bär, så att hela vägen från
 * `estate:link` till 404 räknas.
 *
 * Hjälparna har prefixet `dodsbo` — Pests funktioner är globala och hela
 * sviten körs i en process.
 */

/**
 * Ett konto med sin enda person.
 *
 * @return array{0: Account, 1: User}
 */
function dodsboKonto(string $epost = 'person@example.com'): array
{
    $konto = Account::factory()->create();
    $person = User::factory()->create(['email' => $epost]);
    $konto->users()->attach($person, ['role' => 'owner']);

    return [$konto, $person];
}

/**
 * Kör `estate:open` med intagets obligatoriska värden och de överstyrningar
 * testet vill ha. Returnerar [utgångskod, utdata].
 *
 * @param  array<string, mixed>  $overstyr
 * @return array{0: int, 1: string}
 */
function dodsboOppna(array $overstyr = []): array
{
    $utgång = Artisan::call('estate:open', array_merge([
        'name' => 'Kim Nilsson',
        'email' => 'dodsbo@example.com',
        '--by' => 'Anna Handläggare',
    ], $overstyr));

    return [$utgång, Artisan::output()];
}

/**
 * Ett ärende som redan finns, utan konto och utan händelser.
 */
function dodsboArende(array $attribut = []): EstateCase
{
    return EstateCase::factory()->create($attribut);
}

it('estate:open skapar ärendet med förvalen och skriver ut referensen', function () {
    [$utgång, $utdata] = dodsboOppna(['--jurisdiction' => 'se']);

    expect($utgång)->toBe(Command::SUCCESS);

    $ärende = EstateCase::query()->sole();

    expect($ärende->reference)->toMatch('/^EC-[0-9A-HJKMNP-TV-Z]{8}$/')
        ->and($ärende->status)->toBe(EstateCase::STATUS_RECEIVED)
        ->and($ärende->requester_name)->toBe('Kim Nilsson')
        ->and($ärende->requester_email)->toBe('dodsbo@example.com')
        ->and($ärende->jurisdiction)->toBe('SE')
        ->and($ärende->received_at)->not->toBeNull()
        ->and($ärende->account_id)->toBeNull()
        ->and($ärende->closed_at)->toBeNull();

    $händelse = EstateCaseEvent::query()->sole();

    expect($händelse->type)->toBe(EstateCaseEvent::TYPE_OPENED)
        ->and($händelse->by)->toBe('Anna Handläggare')
        ->and($händelse->estate_case_id)->toBe($ärende->id);

    expect($utdata)->toContain($ärende->reference);
});

it('estate:show visar ärendet och skriver en viewed-händelse', function () {
    [$utgång, $utdata] = dodsboOppna();
    expect($utgång)->toBe(Command::SUCCESS);

    $ärende = EstateCase::query()->sole();

    $utgång = Artisan::call('estate:show', [
        'reference' => $ärende->reference,
        '--by' => 'Bo Handläggare',
    ]);

    $utdata = Artisan::output();

    expect($utgång)->toBe(Command::SUCCESS)
        ->and($utdata)->toContain('Kim Nilsson')
        ->and($utdata)->toContain('dodsbo@example.com')
        ->and(EstateCaseEvent::query()
            ->where('estate_case_id', $ärende->id)
            ->where('type', EstateCaseEvent::TYPE_VIEWED)
            ->where('by', 'Bo Handläggare')
            ->exists())->toBeTrue();
});

it('estate:link kopplar ärendet, sätter reported, loggar och mejlar personen', function () {
    Notification::fake();

    [$konto, $person] = dodsboKonto();
    $ärende = dodsboArende();

    $utgång = Artisan::call('estate:link', [
        'reference' => $ärende->reference,
        '--account' => $konto->ulid,
        '--by' => 'Anna Handläggare',
    ]);

    expect($utgång)->toBe(Command::SUCCESS);

    $ärende->refresh();
    $konto->refresh();

    expect($ärende->account_id)->toBe($konto->id)
        ->and($ärende->user_id)->toBe($person->id)
        ->and($konto->deceased_status)->toBe(Account::DECEASED_STATUS_REPORTED)
        ->and($konto->deceased_reported_at)->not->toBeNull();

    expect(SecurityLog::query()
        ->where('action', 'account.deceased_reported')
        ->where('account_id', $konto->id)
        ->where('user_id', $person->id)
        ->exists())->toBeTrue();

    Notification::assertSentTo($person, DeceasedReportedNotification::class, function (DeceasedReportedNotification $notis) use ($ärende): bool {
        return str_contains($notis->url, $ärende->ulid)
            && str_contains($notis->url, '/estate/');
    });
});

it('länken i mejlet bekräftar först, avbryter sedan och ger 404 när den använts', function () {
    withoutVite();
    Notification::fake();

    [$konto, $person] = dodsboKonto();
    $ärende = dodsboArende();

    Artisan::call('estate:link', [
        'reference' => $ärende->reference,
        '--account' => $konto->ulid,
        '--by' => 'Anna Handläggare',
    ]);

    /** @var DeceasedReportedNotification $notis */
    $notis = Notification::sent($person, DeceasedReportedNotification::class)->sole();
    $url = $notis->url;

    // GET:en ritar bara bekräftelsen. Anmälan står kvar.
    get($url)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Estate/CancelReport'));

    expect($konto->refresh()->deceased_status)->toBe(Account::DECEASED_STATUS_REPORTED);

    // POST:en avbryter och skriver händelsen.
    post($url)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Estate/ReportCancelled'));

    $konto->refresh();

    expect($konto->deceased_status)->toBeNull()
        ->and($konto->deceased_reported_at)->toBeNull()
        ->and(EstateCaseEvent::query()
            ->where('estate_case_id', $ärende->id)
            ->where('type', EstateCaseEvent::TYPE_REVERTED)
            ->exists())->toBeTrue();

    // En använd länk gäller inte längre — 404 på båda metoderna.
    get($url)->assertNotFound();
    post($url)->assertNotFound();
});

it('en okänd länk ger 404', function () {
    get('/estate/'.Str::ulid().'/cancel')->assertNotFound();
});

/*
 * Klart när 4: "En använd eller okänd länk ger 404." En länk är förbrukad när
 * dess ärende har en `reverted`-händelse — inte bara när kontot råkar vara
 * `reported` igen. Proven nedan är de två vägarna tillbaka till 200 som
 * fanns innan prövningen: samma ärende länkas om, och ett nytt ärende länkas
 * till samma konto.
 */

it('en förbrukad länk gäller inte när samma ärende kopplas om till kontot', function () {
    withoutVite();
    Notification::fake();

    [$konto, $person] = dodsboKonto();
    $ärende = dodsboArende();

    Artisan::call('estate:link', [
        'reference' => $ärende->reference,
        '--account' => $konto->ulid,
        '--by' => 'Anna Handläggare',
    ]);

    /** @var DeceasedReportedNotification $notis */
    $notis = Notification::sent($person, DeceasedReportedNotification::class)->sole();
    $url = $notis->url;

    post($url)->assertOk();

    // Ärendet har avbrutits och kan inte länkas om; ett nytt ärende öppnas.
    expect(Artisan::call('estate:link', [
        'reference' => $ärende->reference,
        '--account' => $konto->ulid,
        '--by' => 'Anna Handläggare',
    ]))->toBe(Command::FAILURE);

    expect($konto->refresh()->deceased_status)->toBeNull();

    get($url)->assertNotFound();
    post($url)->assertNotFound();
});

it('en förbrukad länk gäller inte när ett nytt ärende kopplas till kontot', function () {
    withoutVite();
    Notification::fake();

    [$konto, $person] = dodsboKonto();
    $första = dodsboArende();

    Artisan::call('estate:link', [
        'reference' => $första->reference,
        '--account' => $konto->ulid,
        '--by' => 'Anna Handläggare',
    ]);

    /** @var DeceasedReportedNotification $notis */
    $notis = Notification::sent($person, DeceasedReportedNotification::class)->sole();
    $url = $notis->url;

    post($url)->assertOk();

    $andra = dodsboArende();

    expect(Artisan::call('estate:link', [
        'reference' => $andra->reference,
        '--account' => $konto->ulid,
        '--by' => 'Anna Handläggare',
    ]))->toBe(Command::SUCCESS);

    expect($konto->refresh()->deceased_status)->toBe(Account::DECEASED_STATUS_REPORTED);

    // Den förbrukade länken till det första ärendet gäller inte, och den
    // avbryter inte det nya ärendets anmälan.
    get($url)->assertNotFound();
    post($url)->assertNotFound();

    expect($konto->refresh()->deceased_status)->toBe(Account::DECEASED_STATUS_REPORTED)
        ->and(EstateCaseEvent::query()
            ->where('estate_case_id', $andra->id)
            ->where('type', EstateCaseEvent::TYPE_REVERTED)
            ->exists())->toBeFalse();
});

it('mejlet köas så att ett misslyckat utskick kan göras om', function () {
    Queue::fake();

    [$konto] = dodsboKonto();
    $ärende = dodsboArende();

    $utgång = Artisan::call('estate:link', [
        'reference' => $ärende->reference,
        '--account' => $konto->ulid,
        '--by' => 'Anna Handläggare',
    ]);

    expect($utgång)->toBe(Command::SUCCESS);

    // Utskicket ligger på kön och kan köras om; hade det skickats synkront
    // efter commit hade ett SMTP-fel lämnat kontot `reported` utan att
    // användaren någonsin fick länken.
    Queue::assertPushed(SendQueuedNotifications::class);
});

it('estate:list visar varken namn, e-postadress eller anteckning', function () {
    $ärende = dodsboArende([
        'requester_name' => 'Hemligt Namn',
        'requester_email' => 'hemligt@example.com',
    ]);

    app(RecordEstateCaseNote::class)->handle($ärende, 'Hemlig anteckning', 'Anna Handläggare');

    $före = EstateCaseEvent::query()->count();

    $utgång = Artisan::call('estate:list', ['--by' => 'Anna Handläggare']);
    $utdata = Artisan::output();

    expect($utgång)->toBe(Command::SUCCESS)
        ->and($utdata)->toContain($ärende->reference)
        ->and($utdata)->not->toContain('Hemligt Namn')
        ->and($utdata)->not->toContain('hemligt@example.com')
        ->and($utdata)->not->toContain('Hemlig anteckning')
        ->and(EstateCaseEvent::query()->count())->toBe($före);
});

it('estate:note skriver en note-händelse med handläggarens namn', function () {
    $ärende = dodsboArende();

    $utgång = Artisan::call('estate:note', [
        'reference' => $ärende->reference,
        'text' => 'Handlingen är beställd.',
        '--by' => 'Anna Handläggare',
    ]);

    expect($utgång)->toBe(Command::SUCCESS);

    $händelse = EstateCaseEvent::query()
        ->where('estate_case_id', $ärende->id)
        ->where('type', EstateCaseEvent::TYPE_NOTE)
        ->sole();

    expect($händelse->note)->toBe('Handlingen är beställd.')
        ->and($händelse->by)->toBe('Anna Handläggare');
});

it('avbryter varje kommando utan --by och skriver ingenting', function () {
    [$konto] = dodsboKonto();
    $ärende = dodsboArende();
    app(RecordEstateCaseNote::class)->handle($ärende, 'Befintlig anteckning', 'Anna');
    $händelserFöre = EstateCaseEvent::query()->count();
    $arendeFöre = EstateCase::query()->count();

    $kommandon = [
        'estate:open' => ['name' => 'Utan By', 'email' => 'utan@example.com'],
        'estate:show' => ['reference' => $ärende->reference],
        'estate:list' => [],
        'estate:link' => ['reference' => $ärende->reference, '--account' => $konto->ulid],
        'estate:note' => ['reference' => $ärende->reference, 'text' => 'Utan avsändare'],
    ];

    foreach ($kommandon as $namn => $argument) {
        expect(Artisan::call($namn, $argument))->toBe(Command::FAILURE, "{$namn} kördes utan --by");
    }

    expect(EstateCase::query()->count())->toBe($arendeFöre)
        ->and(EstateCaseEvent::query()->count())->toBe($händelserFöre)
        ->and($ärende->refresh()->account_id)->toBeNull()
        ->and($konto->refresh()->deceased_status)->toBeNull();
});

it('ett konto med anmält dödsfall kan logga in och skriva som vanligt', function () {
    [$konto, $person] = dodsboKonto();

    $konto->deceased_status = Account::DECEASED_STATUS_REPORTED;
    $konto->deceased_reported_at = now();
    $konto->save();

    post('/login', [
        'email' => $person->email,
        'password' => 'password',
    ])->assertRedirect();

    expect(auth()->check())->toBeTrue();

    post('/containers', [
        'name' => 'Båten',
        'account' => $konto->ulid,
    ])->assertSessionHasNoErrors();

    expect(Container::query()->where('name', 'Båten')->exists())->toBeTrue();
});
