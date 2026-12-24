<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2194 · M135 · Sökningens omfång och filter — webbens `/search` med
 * `scope` och `container[]`, antal per container, total och sidindelning.
 * Se [[ADR-0121 Sökningens omfång och filter]] § 1–4, 6 och 8,
 * App\Actions\Item\SearchAccessibleItems och
 * App\Http\Controllers\SearchController.
 *
 * Den bärande regeln är att omfånget och urvalet bara SMALNAR AV: de läggs
 * ovanpå åtkomstvillkoren och ersätter dem aldrig. En ULID från någon annans
 * container har därför inget eget svar — den faller bort och ger samma svar
 * som en ULID som inte finns.
 *
 * API-ytan (`GET /api/items?q=…` och uppslaget) prövas fortfarande av
 * tests/Feature/Item/ItemSokTest.php och tests/Feature/Omfang/SokfilterTest.php;
 * de är gröna utan ändrad förväntan. Här prövas bara webbrutten.
 *
 * Hjälparna har prefixet `sokomfang` — Pest delar global namnrymd mellan
 * testfilerna.
 */

/**
 * Ett ägarkonto med en medlem i.
 *
 * @return array{0: Account, 1: User}
 */
function sokomfangKonto(): array
{
    $konto = Account::factory()->create();
    $anvandare = User::factory()->create();
    $konto->users()->attach($anvandare, ['role' => 'owner']);

    return [$konto, $anvandare];
}

/**
 * En container med ett bestämt namn, under $konto.
 */
function sokomfangParm(Account $konto, string $namn): Container
{
    return Container::factory()->for($konto, 'account')->create(['name' => $namn]);
}

/**
 * Ett item i containern med ett namn som bär söktermen.
 */
function sokomfangItem(Container $container, string $namn, ?User $skapare = null): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => ($skapare ?? User::factory()->create())->id,
        'created_by_account_id' => $container->account_id,
    ]);
}

/**
 * En container-bred läsgrant — eller item-bred när $item ges.
 */
function sokomfangGrant(Container $container, User $mottagare, ?Item $item = null): ContainerAccess
{
    return ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $item?->id,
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
function sokomfangUrl(string $q, array $parametrar = []): string
{
    return '/search?'.http_build_query(['q' => $q, ...$parametrar]);
}

/**
 * @return array<string, mixed>
 */
function sokomfangProps(TestResponse $svar): array
{
    return $svar->inertiaProps();
}

/**
 * Träffarnas namn ur svaret, i serverns ordning.
 *
 * @return list<string>
 */
function sokomfangNamn(TestResponse $svar): array
{
    /** @var list<array{name: string}> $rader */
    $rader = sokomfangProps($svar)['results'];

    return array_map(fn (array $rad): string => $rad['name'], $rader);
}

/**
 * Antalet frågor $anrop ställer, mätt efter ett omätt anrop.
 *
 * `app()->forgetScopedInstances()` först: ResolveItemScope är `scoped` och
 * memoiserar per request, men i testsviten överlever memon mellan
 * HTTP-anropen. Utan det mäter man förra anropets omfång.
 */
function sokomfangFrågor(string $url): int
{
    app()->forgetScopedInstances();

    get($url)->assertOk();

    $frågor = 0;
    DB::listen(function () use (&$frågor) {
        $frågor++;
    });

    get($url)->assertOk();

    return $frågor;
}

/*
 * ADR-0121 § 1: `owned` är ägarkontots containrar, `shared` de som nås genom
 * en grant men inte ägs, `all` är båda — och ett okänt värde är `all` utan fel.
 */
it('skiljer egna containrar från delade med scope', function () {
    withoutVite();

    [$konto, $anvandare] = sokomfangKonto();

    $egen = sokomfangParm($konto, 'Egen');
    sokomfangItem($egen, 'Impeller egen', $anvandare);

    $delad = sokomfangParm(Account::factory()->create(), 'Delad');
    sokomfangItem($delad, 'Impeller delad');
    sokomfangGrant($delad, $anvandare);

    $props = fn (string $url): array => sokomfangProps(actingAs($anvandare)->get($url)->assertOk());

    expect(sokomfangNamn(actingAs($anvandare)->get(sokomfangUrl('Impeller', ['scope' => 'owned']))->assertOk()))
        ->toBe(['Impeller egen']);
    expect(sokomfangNamn(actingAs($anvandare)->get(sokomfangUrl('Impeller', ['scope' => 'shared']))->assertOk()))
        ->toBe(['Impeller delad']);
    expect(sokomfangNamn(actingAs($anvandare)->get(sokomfangUrl('Impeller', ['scope' => 'all']))->assertOk()))
        ->toBe(['Impeller delad', 'Impeller egen']);
    expect(sokomfangNamn(actingAs($anvandare)->get(sokomfangUrl('Impeller', ['scope' => 'okand']))->assertOk()))
        ->toBe(['Impeller delad', 'Impeller egen']);

    // Kolumnen är också omfånget: en `owned`-sökning visar inte den delade
    // containern och tvärtom. Ett okänt värde normaliseras till `all` i
    // `filter`, så att vyn visar det läge servern faktiskt tillämpade.
    expect(array_column($props(sokomfangUrl('Impeller', ['scope' => 'owned']))['containers'], 'name'))
        ->toBe(['Egen']);
    expect(array_column($props(sokomfangUrl('Impeller', ['scope' => 'shared']))['containers'], 'name'))
        ->toBe(['Delad']);
    expect($props(sokomfangUrl('Impeller', ['scope' => 'okand']))['filter']['scope'])->toBe('all');
});

/*
 * ADR-0121 § 2: urvalet tas i snitt med omfånget. En ULID som användaren
 * inte når, eller som ligger utanför omfånget, faller bort utan fel — och
 * svaret är detsamma som för en ULID som inte finns.
 */
it('smalnar av till de valda containrarna och låter okända ULID:er falla bort', function () {
    withoutVite();

    [$konto, $anvandare] = sokomfangKonto();
    viloGePro($konto);

    $alfa = sokomfangParm($konto, 'Alfa');
    sokomfangItem($alfa, 'Impeller alfa');
    $beta = sokomfangParm($konto, 'Beta');
    sokomfangItem($beta, 'Impeller beta');

    $delad = sokomfangParm(Account::factory()->create(), 'Delta');
    sokomfangItem($delad, 'Impeller delad');
    sokomfangGrant($delad, $anvandare);

    // En container under ett FRÄMMANDE konto som användaren inte når alls.
    $frammande = sokomfangParm(Account::factory()->create(), 'Frammande');
    sokomfangItem($frammande, 'Impeller frammande');

    $svar = fn (array $parametrar): TestResponse => actingAs($anvandare)
        ->get(sokomfangUrl('Impeller', $parametrar))
        ->assertOk();

    expect(sokomfangNamn($svar(['container' => [$alfa->ulid]])))->toBe(['Impeller alfa']);
    expect(sokomfangNamn($svar(['container' => [$alfa->ulid, $beta->ulid]])))
        ->toBe(['Impeller alfa', 'Impeller beta']);
    expect(sokomfangNamn($svar(['container' => [$delad->ulid]])))->toBe(['Impeller delad']);

    // `filter.containers` är det som faktiskt gällde — bara de som överlevde.
    expect($svar(['container' => [$alfa->ulid, $frammande->ulid]])->inertiaProps()['filter']['containers'])
        ->toBe([$alfa->ulid]);

    // Frammande container och en ULID som inte finns ger EXAKT samma svar:
    // inget fel, inga träffar och samma kolumn. Ingen av ULID:erna avslöjas.
    $motFrammande = $svar(['container' => [$frammande->ulid]]);
    $motPahittad = $svar(['container' => [(string) Str::ulid()]]);

    expect($motFrammande->inertiaProps()['total'])->toBe(0);
    expect($motFrammande->inertiaProps()['filter']['containers'])->toBe([]);
    expect($motPahittad->inertiaProps()['total'])->toBe(0);
    expect($motPahittad->inertiaProps()['filter']['containers'])->toBe([]);
    expect($motPahittad->inertiaProps()['results'])->toBe($motFrammande->inertiaProps()['results']);
    expect($motPahittad->inertiaProps()['containers'])->toBe($motFrammande->inertiaProps()['containers']);

    // Utanför omfånget: den delade containern är inte `owned`, så en
    // owned-sökning på den faller bort på samma sätt.
    $utanforOmfanget = $svar(['scope' => 'owned', 'container' => [$delad->ulid]]);

    expect($utanforOmfanget->inertiaProps()['total'])->toBe(0);
    expect($utanforOmfanget->inertiaProps()['filter']['containers'])->toBe([]);
});

/*
 * Klart när: en item-begränsad grant ger fortfarande bara sina items, med
 * och utan `scope` och `container[]`. Urvalet vidgar aldrig åtkomsten.
 */
it('låter en item-begränsad grant bara ge sina items, med och utan omfång och urval', function () {
    withoutVite();

    [, $mottagare] = sokomfangKonto();
    $annansKonto = Account::factory()->create();
    $container = sokomfangParm($annansKonto, 'Delad');

    $sedd = sokomfangItem($container, 'Impeller sedd');
    sokomfangItem($container, 'Impeller dold');
    sokomfangGrant($container, $mottagare, $sedd);

    $namn = fn (array $parametrar): array => sokomfangNamn(
        actingAs($mottagare)->get(sokomfangUrl('Impeller', $parametrar))->assertOk(),
    );

    expect($namn([]))->toBe(['Impeller sedd']);
    expect($namn(['scope' => 'shared']))->toBe(['Impeller sedd']);
    expect($namn(['scope' => 'all', 'container' => [$container->ulid]]))->toBe(['Impeller sedd']);
    expect($namn(['scope' => 'shared', 'container' => [$container->ulid]]))->toBe(['Impeller sedd']);

    $props = sokomfangProps(actingAs($mottagare)->get(sokomfangUrl('Impeller'))->assertOk());

    expect($props['total'])->toBe(1);
    expect(array_column($props['containers'], 'count'))->toBe([1]);
});

/*
 * ADR-0121 § 3 och 6: antalet per container räknas med alla filter UTOM
 * containerurvalet, i en grupperad fråga. `total` räknas över urvalet.
 */
it('räknar träffarna per container utan containerurvalet och totalen över urvalet', function () {
    withoutVite();

    [$konto, $anvandare] = sokomfangKonto();
    viloGePro($konto);

    $alfa = sokomfangParm($konto, 'Alfa');
    sokomfangItem($alfa, 'Impeller alfa ett', $anvandare);
    sokomfangItem($alfa, 'Impeller alfa två', $anvandare);

    $beta = sokomfangParm($konto, 'Beta');
    sokomfangItem($beta, 'Impeller beta', $anvandare);

    // En nådd container utan träffar står kvar i kolumnen med 0 — aldrig
    // utelämnad, för då hade man inte kunnat vidga urvalet till den.
    sokomfangParm($konto, 'Gamma');

    $props = sokomfangProps(actingAs($anvandare)
        ->get(sokomfangUrl('Impeller', ['container' => [$alfa->ulid]]))
        ->assertOk());

    expect($props['total'])->toBe(2);
    expect(sokomfangNamn(actingAs($anvandare)->get(sokomfangUrl('Impeller', ['container' => [$alfa->ulid]]))->assertOk()))
        ->toBe(['Impeller alfa ett', 'Impeller alfa två']);

    $kolumn = [];

    foreach ($props['containers'] as $rad) {
        $kolumn[$rad['name']] = $rad['count'];
    }

    // Alfas tal räknas UTAN urvalet, men urvalet är Alfa — så det syns inte
    // att det uteslutits förrän man tittar på Beta, som fortfarande bär sitt.
    expect($kolumn)->toBe(['Alfa' => 2, 'Beta' => 1, 'Gamma' => 0]);

    // Utan urval räknas totalen över allt i omfånget — och är då summan av
    // kolumnens tal. `scope=all` står i adressen med flit (ADR-0121 § 7):
    // annars hade det sparade containerurvalet ovan lästs tillbaka.
    $utanUrval = sokomfangProps(actingAs($anvandare)
        ->get(sokomfangUrl('Impeller', ['scope' => 'all']))
        ->assertOk());

    expect($utanUrval['total'])->toBe(3);
    expect($utanUrval['total'])->toBe(array_sum(array_column($utanUrval['containers'], 'count')));
});

/*
 * ADR-0121 § 4: 50 träffar åt gången, ordning `name` och sedan `id`, och en
 * markör i samma form som papperskorgen.
 */
it('ger 50 träffar och en markör till nästa sida', function () {
    withoutVite();

    [$konto, $anvandare] = sokomfangKonto();
    $container = sokomfangParm($konto, 'Pärmen');

    foreach (range(1, 51) as $nummer) {
        sokomfangItem($container, sprintf('Träff %02d', $nummer), $anvandare);
    }

    $första = sokomfangProps(actingAs($anvandare)->get(sokomfangUrl('Träff'))->assertOk());

    expect($första['results'])->toHaveCount(50);
    expect($första['total'])->toBe(51);
    expect($första['nextCursor'])->toBeString();
    expect($första['nextCursor'] === '')->toBeFalse();
    expect(array_column($första['results'], 'name')[0])->toBe('Träff 01');
    expect(array_column($första['results'], 'name')[49])->toBe('Träff 50');

    $andra = sokomfangProps(actingAs($anvandare)
        ->get(sokomfangUrl('Träff').'&cursor='.$första['nextCursor'])
        ->assertOk());

    expect($andra['results'])->toHaveCount(1);
    expect(array_column($andra['results'], 'name'))->toBe(['Träff 51']);
    expect($andra['nextCursor'])->toBeNull();
    expect($andra['total'])->toBe(51);
});

/*
 * Klart när: frågeantalet är detsamma för 3 och 60 träffar, och för 2 och 20
 * containrar. Antalet per container räknas i EN grupperad fråga, och sidan
 * hämtar aldrig mer än 51 rader.
 */
it('kostar samma antal frågor för 3 som för 60 träffar och för 2 som för 20 containrar', function () {
    withoutVite();

    [$konto, $anvandare] = sokomfangKonto();
    viloGePro($konto);

    sokomfangParm($konto, 'Ett');
    sokomfangParm($konto, 'Två');

    $första = Container::query()->where('account_id', $konto->id)->orderBy('name')->firstOrFail();

    foreach (['Träff ett', 'Träff två', 'Träff tre'] as $namn) {
        sokomfangItem($första, $namn, $anvandare);
    }

    // Frys tiden så UpdateLastActiveAt skriver deterministiskt (issue 80).
    Carbon::setTestNow(now());

    actingAs($anvandare);

    $url = sokomfangUrl('Träff');

    expect(sokomfangProps(get($url))['total'])->toBe(3);
    $medFåTräffar = sokomfangFrågor($url);

    // Fler containrar och fler träffar — 20 containrar och 60 träffar
    // totalt. Varken kolumnen eller sidan får kosta en fråga mer.
    foreach (range(1, 18) as $i) {
        $extra = sokomfangParm($konto, sprintf('Extra %02d', $i));

        foreach (range(1, 3) as $j) {
            sokomfangItem($extra, "Träff extra $i-$j", $anvandare);
        }
    }

    foreach (['Träff fyra', 'Träff fem', 'Träff sex'] as $namn) {
        sokomfangItem($första, $namn, $anvandare);
    }

    expect(sokomfangProps(get($url))['total'])->toBe(60);
    $medMånga = sokomfangFrågor($url);

    expect($medMånga)->toBe($medFåTräffar);

    Carbon::setTestNow();
});

/*
 * ADR-0121 § 7: utgångsläget kör ingen sökfråga men skickar `containers`
 * (count null) och `filter`, så att kolumnen kan ritas.
 */
it('skickar containrar och filter i utgångsläget utan att köra en sökfråga', function () {
    withoutVite();

    [$konto, $anvandare] = sokomfangKonto();
    viloGePro($konto);
    sokomfangParm($konto, 'Beta');
    sokomfangParm($konto, 'Alfa');
    sokomfangItem(sokomfangParm($konto, 'Gamma'), 'Impeller', $anvandare);

    $props = sokomfangProps(actingAs($anvandare)->get('/search')->assertOk());

    expect($props['q'])->toBeNull();
    expect($props['results'])->toBe([]);
    expect($props['total'])->toBeNull();
    expect($props['nextCursor'])->toBeNull();
    expect($props['filter'])->toBe(['scope' => 'all', 'containers' => []]);

    // Sorterade på namn, alla med `count: null` — ingen fråga har körts.
    expect(array_column($props['containers'], 'name'))->toBe(['Alfa', 'Beta', 'Gamma']);
    expect(array_column($props['containers'], 'count'))->toBe([null, null, null]);
});

/*
 * ADR-0121 § 8: en container som kräver tvåfaktor (ADR-0092) står varken i
 * kolumnen eller i träffarna för den som bara når den genom en grant.
 */
it('låter en låst container stå utanför kolumnen och träffarna', function () {
    withoutVite();

    [, $mottagare] = sokomfangKonto();
    $annansKonto = Account::factory()->create();
    $container = Container::factory()->for($annansKonto, 'account')->create([
        'name' => 'Låst',
        'require_two_factor' => true,
    ]);
    sokomfangItem($container, 'Impeller låst');
    sokomfangGrant($container, $mottagare);

    $props = sokomfangProps(actingAs($mottagare)->get(sokomfangUrl('Impeller'))->assertOk());

    expect($props['results'])->toBe([]);
    expect($props['containers'])->toBe([]);
    expect($props['filter']['containers'])->toBe([]);
});
