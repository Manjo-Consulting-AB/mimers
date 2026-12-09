<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2198 · M135 · Sökningens omfång och filter — det sparade valet.
 * Se [[ADR-0121 Sökningens omfång och filter]] § 7–8,
 * App\Http\Controllers\SearchController, App\Models\User och
 * database/migrations/2026_12_09_000000_add_search_filter_to_user_table.php.
 *
 * **Avsteget är medvetet**: en GET skriver, men bara det val sidan just
 * visade, och bara när adressen bär `scope` eller `container[]`. Utan dem i
 * adressen läses det sparade värdet i stället. Provet fäster båda halvorna,
 * att ett sparat urval som föll bort inte skrivs tillbaka vid läsning, och
 * att en upprepad sökning inte kostar en UPDATE.
 *
 * Hjälparna har prefixet `sparat` — Pest delar global namnrymd mellan
 * testfilerna.
 */

/**
 * Ett ägarkonto med en medlem i.
 *
 * @return array{0: Account, 1: User}
 */
function sparatKonto(): array
{
    $konto = Account::factory()->create();
    $anvandare = User::factory()->create();
    $konto->users()->attach($anvandare, ['role' => 'owner']);

    return [$konto, $anvandare];
}

/** En container med ett bestämt namn, under $konto. */
function sparatParm(Account $konto, string $namn): Container
{
    return Container::factory()->for($konto, 'account')->create(['name' => $namn]);
}

/** Ett item i containern med ett namn som bär söktermen. */
function sparatItem(Container $container, string $namn): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
    ]);
}

/** En containerbred läsgrant. */
function sparatGrant(Container $container, User $mottagare): ContainerAccess
{
    return ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => null,
        'grantee_type' => 'user',
        'grantee_id' => $mottagare->id,
        'level' => 'read',
        'kind' => 'guest',
        'granted_by_user_id' => User::factory()->create()->id,
    ]);
}

/**
 * Sökningens URL i samma form sidan skickar; `container` blir `container[]`.
 *
 * @param  array<string, mixed>  $parametrar
 */
function sparatUrl(string $q, array $parametrar = []): string
{
    return '/search?'.http_build_query(['q' => $q, ...$parametrar]);
}

/**
 * @return array<string, mixed>
 */
function sparatProps(TestResponse $svar): array
{
    return $svar->inertiaProps();
}

/**
 * Träffarnas namn ur svaret, i serverns ordning.
 *
 * @return list<string>
 */
function sparatNamn(TestResponse $svar): array
{
    /** @var list<array{name: string}> $rader */
    $rader = sparatProps($svar)['results'];

    return array_map(fn (array $rad): string => $rad['name'], $rader);
}

/*
 * Klart när: migreringen går att köra och backa.
 *
 * Kolumnen är JSON och nullbar, och `NULL` betyder "inget sparat val" — inte
 * en tom form. Att migreringen går på MariaDB prövas av CI-jobbet
 * `Migreringar`; sviten kör sqlite.
 */
it('har en nullbar kolumn och en migrering som går fram och tillbaka', function () {
    $kolumn = collect(Schema::getColumns('user'))->firstWhere('name', 'search_filter');

    expect($kolumn)->not->toBeNull()
        ->and($kolumn['nullable'])->toBeTrue();

    $person = User::factory()->create();
    $person->search_filter = ['scope' => 'owned', 'containers' => []];
    $person->save();

    expect($person->fresh()->search_filter)->toBe(['scope' => 'owned', 'containers' => []]);

    $migration = require database_path('migrations/2026_12_09_000000_add_search_filter_to_user_table.php');

    $migration->down();

    expect(Schema::hasColumn('user', 'search_filter'))->toBeFalse();

    $migration->up();

    expect(Schema::hasColumn('user', 'search_filter'))->toBeTrue();
});

/*
 * Klart när: `/search?scope=owned` sparar valet, och `/search?q=x` utan filter
 * använder det sedan (ADR-0121 § 7).
 */
it('sparar omfånget när adressen bär det och läser det när den inte gör det', function () {
    withoutVite();

    [$konto, $anvandare] = sparatKonto();

    $egen = sparatParm($konto, 'Egen');
    sparatItem($egen, 'Impeller egen');

    $delad = sparatParm(Account::factory()->create(), 'Delad');
    sparatItem($delad, 'Impeller delad');
    sparatGrant($delad, $anvandare);

    actingAs($anvandare)->get(sparatUrl('Impeller', ['scope' => 'owned']))->assertOk();

    expect($anvandare->fresh()->search_filter)->toBe(['scope' => 'owned', 'containers' => []]);

    // Utan `scope` i adressen läses det sparade omfånget.
    expect(sparatNamn(actingAs($anvandare)->get(sparatUrl('Impeller'))->assertOk()))
        ->toBe(['Impeller egen']);

    // Ett okänt värde normaliseras till `all`, och `scope=all` utan urval
    // sparar NULL i stället för en tom form.
    actingAs($anvandare)->get(sparatUrl('Impeller', ['scope' => 'okand']))->assertOk();

    expect($anvandare->fresh()->search_filter)->toBeNull();
    expect(sparatNamn(actingAs($anvandare)->get(sparatUrl('Impeller'))->assertOk()))
        ->toBe(['Impeller delad', 'Impeller egen']);
});

/*
 * Klart när: `/search?scope=owned&container[]=<ULID>` sparar valet, och
 * `/search?q=x` utan filter använder det sedan (ADR-0121 § 7).
 */
it('sparar omfång och urval tillsammans och läser dem tillsammans', function () {
    withoutVite();

    [$konto, $anvandare] = sparatKonto();

    $vald = sparatParm($konto, 'Vald');
    sparatItem($vald, 'Impeller vald');
    $annan = sparatParm($konto, 'Annan');
    sparatItem($annan, 'Impeller annan');

    actingAs($anvandare)->get(sparatUrl('Impeller', [
        'scope' => 'owned',
        'container' => [$vald->ulid],
    ]))->assertOk();

    expect($anvandare->fresh()->search_filter)->toBe([
        'scope' => 'owned',
        'containers' => [$vald->ulid],
    ]);

    $svar = actingAs($anvandare)->get(sparatUrl('Impeller'))->assertOk();

    expect(sparatNamn($svar))->toBe(['Impeller vald']);
    expect(sparatProps($svar)['filter'])->toBe([
        'scope' => 'owned',
        'containers' => [$vald->ulid],
    ]);
});

/*
 * Klart när: containerurvalet sparas, och det som sparas är det som gällde —
 * en ULID som föll bort ligger inte i värdet (ADR-0121 § 7).
 */
it('sparar containerurvalet utan de ULID:er som föll bort', function () {
    withoutVite();

    [$konto, $anvandare] = sparatKonto();

    $alfa = sparatParm($konto, 'Alfa');
    sparatItem($alfa, 'Impeller alfa');
    $beta = sparatParm($konto, 'Beta');
    sparatItem($beta, 'Impeller beta');

    $frammande = sparatParm(Account::factory()->create(), 'Frammande');
    sparatItem($frammande, 'Impeller frammande');

    actingAs($anvandare)->get(sparatUrl('Impeller', [
        'container' => [$alfa->ulid, $frammande->ulid],
    ]))->assertOk();

    expect($anvandare->fresh()->search_filter)->toBe([
        'scope' => 'all',
        'containers' => [$alfa->ulid],
    ]);

    expect(sparatNamn(actingAs($anvandare)->get(sparatUrl('Impeller'))->assertOk()))
        ->toBe(['Impeller alfa']);
});

/*
 * Klart när: en sparad container som användaren förlorat åtkomst till faller
 * bort utan fel och syns inte som chip.
 *
 * Chipset ritas ur `filter.containers`, alltså samma lista servern snittade
 * frågan med — en ULID som föll bort finns inte där. Läsningen SKRIVER inte
 * tillbaka det rensade värdet: skrivning sker bara när adressen bär valet.
 */
it('låter en sparad container som användaren förlorat åtkomsten falla bort utan fel', function () {
    withoutVite();

    [, $anvandare] = sparatKonto();

    $kvar = sparatParm(Account::factory()->create(), 'Kvar');
    sparatItem($kvar, 'Impeller kvar');
    sparatGrant($kvar, $anvandare);

    $borta = sparatParm(Account::factory()->create(), 'Borta');
    sparatItem($borta, 'Impeller borta');
    $grant = sparatGrant($borta, $anvandare);

    $sparat = [
        'scope' => 'shared',
        'containers' => [$kvar->ulid, $borta->ulid],
    ];

    $anvandare->search_filter = $sparat;
    $anvandare->save();

    $grant->forceFill(['revoked_at' => now()])->save();

    $svar = actingAs($anvandare)->get(sparatUrl('Impeller'))->assertOk();
    $props = sparatProps($svar);

    expect($props['filter'])->toBe([
        'scope' => 'shared',
        'containers' => [$kvar->ulid],
    ]);

    expect(sparatNamn($svar))->toBe(['Impeller kvar']);

    // Läsningen rör inte det sparade värdet; nästa skrivning sker först när
    // adressen bär ett val.
    expect($anvandare->fresh()->search_filter)->toBe($sparat);
});

/*
 * Antagandet i den läsvägen: föll ALLA sparade containers bort finns inget
 * urval kvar, och då gäller hela omfånget — ett minne är ingen begäran, och
 * ett tomt svar för all framtid vore ett fel ingen bett om.
 */
it('söker i hela omfånget när ingen sparad container finns kvar', function () {
    withoutVite();

    [$konto, $anvandare] = sparatKonto();

    $egen = sparatParm($konto, 'Egen');
    sparatItem($egen, 'Impeller egen');

    $borta = sparatParm(Account::factory()->create(), 'Borta');
    sparatItem($borta, 'Impeller borta');
    $grant = sparatGrant($borta, $anvandare);

    $anvandare->search_filter = ['scope' => 'all', 'containers' => [$borta->ulid]];
    $anvandare->save();

    $grant->forceFill(['revoked_at' => now()])->save();

    $svar = actingAs($anvandare)->get(sparatUrl('Impeller'))->assertOk();

    expect(sparatNamn($svar))->toBe(['Impeller egen']);
    expect(sparatProps($svar)['filter']['containers'])->toBe([]);
});

/*
 * ADR-0121 § 7: ingen skrivning när värdet redan är detsamma — en sökning
 * som upprepas ska inte kosta en UPDATE.
 *
 * Räknat på UPDATE-satser mot `user`, med `last_active_at` satt i förväg så
 * att aktivitetsmellanvaran inte bidrar med en egen skrivning.
 */
it('skriver inte när värdet redan är detsamma', function () {
    withoutVite();

    [$konto, $anvandare] = sparatKonto();
    sparatParm($konto, 'Egen');

    $anvandare->forceFill(['last_active_at' => now()])->save();

    // Frys tiden runt mätningen så aktivitetsmellanvaran skriver
    // deterministiskt (issue 80, 477).
    Carbon::setTestNow(now());

    $uppdateringar = 0;

    DB::listen(function ($query) use (&$uppdateringar): void {
        if (preg_match('/^\s*update\s+["`]?user["`]?\s/i', $query->sql) === 1) {
            $uppdateringar++;
        }
    });

    actingAs($anvandare)->get(sparatUrl('Impeller', ['scope' => 'owned']))->assertOk();
    $efterForsta = $uppdateringar;

    expect($efterForsta)->toBe(1);

    // Samma val en gång till: ingen ny UPDATE.
    actingAs($anvandare)->get(sparatUrl('Impeller', ['scope' => 'owned']))->assertOk();

    expect($uppdateringar)->toBe($efterForsta);

    // Ett annat val skrivs.
    actingAs($anvandare)->get(sparatUrl('Impeller', ['scope' => 'shared']))->assertOk();

    expect($uppdateringar)->toBe($efterForsta + 1);

    Carbon::setTestNow();
});

/*
 * Kolumnen ligger utanför `#[Fillable]` — bara SearchController skriver den
 * (ADR-0121 § 7). Massiv tilldelning får inte sätta den, och den ska inte
 * läcka ut i modellens serialisering.
 */
it('låter inte massiv tilldelning sätta det sparade valet', function () {
    $person = User::factory()->create();

    $person->fill(['search_filter' => ['scope' => 'owned', 'containers' => []]]);

    expect($person->search_filter)->toBeNull();
});
