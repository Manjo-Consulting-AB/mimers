<?php

use App\Models\Account;
use App\Models\DismissedTip;
use App\Models\User;
use App\Support\Tips;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\flushSession;
use function Pest\Laravel\post;
use function Pest\Laravel\withoutVite;

/*
 * Kom igång-kortets kryss och vägen tillbaka — M130 · issue #2124,
 * [[ADR-0118 Kom igång-centret]] § 8 och § 9. Filen hette
 * InformationsytaTest och prövade tipsytan från issue 128; ytan är borta och
 * proven som bara gällde den är det också. Kvar står det som fortfarande är
 * kontraktet: `dismissed_tip`, `App\Support\Tips` och de två skrivningarna
 * `POST` och `DELETE /tips/{key}/dismiss`.
 *
 * **Kortet är personens, inte kontots.** Raden hör till `user_id` och följer
 * henne mellan webbläsare; en kollega på samma konto är opåverkad. Provet
 * slänger sessionen mellan anropen, så en lösning som mindes krysset i
 * sessionen eller i `localStorage` faller.
 *
 * **En nyckel per skrivning, ingen "stäng ytan"-rad.** Den som dolt kortet
 * har dolt `getting_started` och ingenting mer. `POST /tips/dismiss` finns
 * inte längre — krysset stänger ett kort, inte en lista — och en okänd nyckel
 * ger 404 i båda riktningarna.
 *
 * Hjälparna har prefixet `informationsyta` — Pest lägger alla testfiler i
 * samma namnrymd när hela sviten körs.
 */

/**
 * Ett konto med personen som enda medlem, i ordningen [$konto, $ägare].
 *
 * @return array{0: Account, 1: User}
 */
function informationsytaKontext(): array
{
    $konto = Account::factory()->create();
    $ägare = User::factory()->create();
    $konto->users()->attach($ägare, ['role' => 'owner']);

    return [$konto, $ägare];
}

/**
 * Kryssar bort kortet genom rutten, som krysset gör — inte genom att skriva
 * raden förbi kontrollern. Ett prov som seedade `dismissed_tip` för hand hade
 * kunnat bevisa ytan mot ett tillstånd krysset aldrig kan producera.
 */
function informationsytaDolj(User $anvandare, string $nyckel = 'getting_started', string $fran = '/dashboard'): TestResponse
{
    return actingAs($anvandare)->from($fran)->post("/tips/{$nyckel}/dismiss");
}

/**
 * Visar kortet igen genom rutten — `DELETE` samma adress.
 */
function informationsytaVisa(User $anvandare, string $nyckel = 'getting_started', string $fran = '/getting-started'): TestResponse
{
    return actingAs($anvandare)->from($fran)->delete("/tips/{$nyckel}/dismiss");
}

it('har getting_started som enda nyckel', function () {
    expect(Tips::KEYS)->toBe(['getting_started']);
});

/*
 * Klart när: krysset döljer kortet, och raden är personens.
 */
it('döljer kortet med ett kryss och skriver en rad', function () {
    withoutVite();

    [$konto, $ägare] = informationsytaKontext();

    informationsytaDolj($ägare)->assertRedirect('/dashboard');

    expect(DismissedTip::query()->where('user_id', $ägare->id)->pluck('tip_key')->all())
        ->toBe(['getting_started'])
        ->and(app(Tips::class)->visibleFor($ägare))->toBe([]);

    // En kollega på samma konto är opåverkad: raden är personens.
    $kollega = User::factory()->create();
    $konto->users()->attach($kollega, ['role' => 'member']);

    expect(app(Tips::class)->visibleFor($kollega))->toBe(['getting_started']);
});

/*
 * Klart när: *Show on the dashboard* tar bort raden och kortet kommer tillbaka.
 */
it('visar kortet igen när raden tas bort', function () {
    withoutVite();

    [, $ägare] = informationsytaKontext();

    informationsytaDolj($ägare);

    informationsytaVisa($ägare)->assertRedirect('/getting-started');

    expect(DismissedTip::query()->where('user_id', $ägare->id)->count())->toBe(0)
        ->and(app(Tips::class)->visibleFor($ägare))->toBe(['getting_started']);
});

/*
 * Klart när: ett dolt kort är dolt även i en ny session.
 *
 * Tillståndet bor i `dismissed_tip` och inte i webbläsaren. Provet slänger
 * sessionen mellan de två anropen.
 */
it('håller kortet dolt i en ny session', function () {
    withoutVite();

    [, $ägare] = informationsytaKontext();

    informationsytaDolj($ägare);

    flushSession();

    expect(app(Tips::class)->visibleFor($ägare))->toBe([]);
});

/*
 * Klart när: att dölja samma kort två gånger ger ingen andra rad och inget
 * fel — det unika paret `(user_id, tip_key)` är garanten.
 */
it('ger ingen andra rad och inget fel när kortet döljs två gånger', function () {
    withoutVite();

    [, $ägare] = informationsytaKontext();

    informationsytaDolj($ägare)->assertRedirect('/dashboard');
    informationsytaDolj($ägare)->assertRedirect('/dashboard');

    expect(DismissedTip::query()->where('user_id', $ägare->id)->count())->toBe(1);
});

/*
 * Klart när: att visa kortet igen när det redan syns är inget fel.
 */
it('ger inget fel när kortet visas igen utan rad', function () {
    withoutVite();

    [, $ägare] = informationsytaKontext();

    informationsytaVisa($ägare)->assertRedirect('/getting-started');

    expect(DismissedTip::query()->count())->toBe(0);
});

/*
 * Klart när: en okänd nyckel ger 404 i båda riktningarna och skriver ingen rad.
 *
 * Grinden är `Tips::knows()`, och en nyckel utanför listan ska varken bli en
 * rad eller ett 500.
 */
it('svarar 404 för en okänd nyckel och skriver ingen rad', function () {
    withoutVite();

    [, $ägare] = informationsytaKontext();

    informationsytaDolj($ägare, 'okand-nyckel')->assertNotFound();
    informationsytaVisa($ägare, 'okand-nyckel')->assertNotFound();

    expect(DismissedTip::query()->count())->toBe(0);
});

/*
 * Rutterna ligger bakom `auth`, som resten av webben.
 */
it('skickar en utloggad besökare till inloggningen', function () {
    withoutVite();

    post('/tips/getting_started/dismiss')->assertRedirect('/login');
    delete('/tips/getting_started/dismiss')->assertRedirect('/login');

    expect(DismissedTip::query()->count())->toBe(0);
});

/*
 * Klart när: en ny nyckel som läggs till senare kan döljas för sig.
 *
 * Klassen får listan en senare release hade haft — det är hela skillnaden
 * mellan en ny nyckel och en gammal.
 */
it('visar en ny nyckel som lagts till senare', function () {
    [, $ägare] = informationsytaKontext();

    informationsytaDolj($ägare);

    $senare = new Tips([...Tips::KEYS, 'later']);

    expect($senare->visibleFor($ägare))->toBe(['later']);
});

/*
 * Klart när: migreringen följer konventionerna och går på MariaDB.
 *
 * Konventionerna är AGENTS.md § Databaskonventioner: `BIGINT UNSIGNED`
 * autoincrement, tidsstämplar, deklarerade främmande nycklar med RESTRICT,
 * och ingen `ulid` i en tabell som aldrig syns i API:et. Att den GÅR på
 * MariaDB prövas av CI-jobbet `Migreringar`, som kör `up()` mot
 * mariadb:10.6 — testsviten kör sqlite och kan inte svara på det.
 */
it('följer databaskonventionerna', function () {
    expect(Schema::hasTable('dismissed_tip'))->toBeTrue();

    foreach (['id', 'user_id', 'tip_key', 'created_at', 'updated_at'] as $kolumn) {
        expect(Schema::hasColumn('dismissed_tip', $kolumn))->toBeTrue("dismissed_tip.{$kolumn} saknas");
    }

    // Ingen `ulid`: raderna syns aldrig i API:et, och ingen rutt identifierar
    // en enskild rad.
    expect(Schema::hasColumn('dismissed_tip', 'ulid'))->toBeFalse();

    // Ingen `deleted_at`: ett dolt kort är inget innehåll att återställa.
    expect(Schema::hasColumn('dismissed_tip', 'deleted_at'))->toBeFalse();

    // Det unika paret är garanten för "en rad per person och nyckel".
    $unikt = collect(Schema::getIndexes('dismissed_tip'))
        ->firstWhere('columns', ['user_id', 'tip_key']);

    expect($unikt)->not->toBeNull()
        ->and($unikt['unique'])->toBeTrue();

    // Främmande nyckel mot `user`, och RESTRICT.
    $nyckel = collect(Schema::getForeignKeys('dismissed_tip'))->firstWhere('columns', ['user_id']);

    expect($nyckel)->not->toBeNull()
        ->and($nyckel['foreign_table'])->toBe('user')
        ->and($nyckel['on_delete'])->toBe('restrict');

    // Och varje nyckel i listan ryms i kolumnen den bor i.
    expect(max(array_map('strlen', Tips::KEYS)))->toBeLessThanOrEqual(60);
});

/*
 * Klart när: [[Konton och åtkomst]] har ett avsnitt `dismissed_tip`, och
 * [[Registerförteckning]] har en rad för tabellen.
 */
it('står i datamodellen och i registerförteckningen', function () {
    $konton = File::get(base_path('docs/Datamodell/Konton och åtkomst.md'));

    expect($konton)->toContain('## dismissed_tip')
        ->toContain('(user_id, tip_key)')
        ->toContain('App\Support\Tips::KEYS');

    $register = File::get(base_path('docs/Registerförteckning.md'));

    expect($register)->toContain('| Dolt tips | `dismissed_tip` |');
});
