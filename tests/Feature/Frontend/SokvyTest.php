<?php

// rott-pa-basen: issue 77b — ordbyte i prosa (kommentar och testnamn), ingen kodändring; bas och head delar applikationskod.

use App\Models\Account;
use App\Models\Category;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withoutVite;

/*
 * Issue 59b · Den globala sökningen. Se App\Http\Controllers\SearchController,
 * App\Actions\Item\SearchAccessibleItems, resources/js/pages/Search.vue,
 * resources/js/components/SearchField.vue och routes/web.php.
 *
 * Den viktigaste gränsen i filen är OMFÅNGET (Beslut 2 och 6, issue 73
 * § Beslut 4): frågan går över ALLA containers användaren når och omfånget är
 * olika i varje, så urvalet ÄR behörigheten — det finns ingen grind att
 * glömma. Ett tappat villkor ger inget fel, inget larm och ett svar som ser
 * rätt ut, bara med rader ur andras containers.
 *
 * Den andra är ATT INGEN FRÅGA KÖRS när ingen ställts (Beslut 4): `/search`
 * utan `q` är utgångsläget, inte en tom sökning, och varken 422 eller
 * redirect.
 *
 * Att `/api/items?q=...` svarar exakt som förut prövas av
 * tests/Feature/Item/ItemSokTest.php och tests/Feature/Omfang/SokfilterTest.php,
 * som är gröna utan en enda ändrad förväntan efter utbrytningen i Beslut 2.
 * Här prövas bara att API-resursen inte fick en container-nyckel av utbrytningen.
 *
 * Hjälparna har prefixet `sokvy` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Ett ägarkonto med en medlem i.
 *
 * @return array{0: Account, 1: User}
 */
function sokvyKonto(): array
{
    $konto = Account::factory()->create();
    $anvandare = User::factory()->create();
    $konto->users()->attach($anvandare, ['role' => 'owner']);

    return [$konto, $anvandare];
}

/**
 * En container under $konto.
 */
function sokvyPärm(Account $konto): Container
{
    return Container::factory()->for($konto, 'account')->create();
}

/**
 * Ett item i containern. `created_by_*` sätts sammanhängande — fabrikens egna
 * default-skapare hade annars blivit två ovidkommande rader per item, och
 * ItemResource läser `createdByAccount`.
 *
 * @param  array<string, mixed>  $attribut
 */
function sokvyItem(Container $container, string $namn, ?User $skapare = null, array $attribut = []): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => ($skapare ?? User::factory()->create())->id,
        'created_by_account_id' => $container->account_id,
        ...$attribut,
    ]);
}

/**
 * En grant på containern: item-bred när $item ges, container-bred annars.
 *
 * $mottagare är den som når fram — utelämnad skapas en ny användare utanför
 * ägarkontot, vilket är den vanliga formen. Att kunna peka ut en befintlig
 * behövs när en OCH samma användare ska nå flera containers, eller en container på
 * olika sätt i samma test.
 */
function sokvyMottagare(Container $container, ?Item $item = null, string $nivå = 'read', ?User $mottagare = null): User
{
    $mottagare ??= User::factory()->create();

    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $item?->id,
        'grantee_type' => 'user',
        'grantee_id' => $mottagare->id,
        'level' => $nivå,
        'kind' => 'guest',
        'granted_by_user_id' => User::factory()->create()->id,
    ]);

    return $mottagare;
}

/**
 * Sökningens URL — samma form fältet i AppLayout skickar.
 */
function sokvyUrl(string $q): string
{
    return '/search?q='.urlencode($q);
}

/**
 * Träffarnas namn ur svaret, i serverns ordning.
 *
 * @return list<string>
 */
function sokvyNamn(TestResponse $svar): array
{
    /** @var array{results: list<array{name: string}>} $proppar */
    $proppar = $svar->inertiaProps();

    return array_map(fn (array $rad): string => $rad['name'], $proppar['results']);
}

/**
 * Antalet frågor $anrop ställer, mätt efter ett omätt anrop som värmer
 * guarderna, kontocachen och texten — samma mönster som
 * ItemlistaTest::itemlistaFrågor().
 */
function sokvyFrågor(Closure $värm, Closure $anrop): int
{
    // ResolveItemScope är `scoped` och memoiserar per request i drift, men i
    // testsviten överlever den mellan HTTP-anropen. Glöm den därför inför
    // varje mätning — annars mäter man förra anropets omfång.
    app()->forgetScopedInstances();

    $värm();

    $frågor = 0;
    DB::listen(function () use (&$frågor) {
        $frågor++;
    });

    $anrop();

    return $frågor;
}

/*
 * Beslut 1: rutten ligger bakom `auth`. En utloggad besökare skickas till
 * inloggningen och når aldrig kontrollern.
 */
it('skickar en utloggad besökare till inloggningen', function () {
    withoutVite();

    get('/search')->assertRedirect('/login');
    get(sokvyUrl('Impeller'))->assertRedirect('/login');
});

/*
 * Klart när: `/search?q=impeller` listar träffar över ALLA containers användaren
 * når.
 *
 * Sedan issue 2239 sorteras träffarna på relevans ([[ADR-0122 Relevans i
 * sökningen]] § 3–4): *Impellern* börjar med hela sökordet och får rang 1,
 * medan de andra har ordet efter ett blanksteg och får rang 2. Inom samma
 * rang gäller namnordningen. Träffarna skapas i omvänd bokstavsordning, så en
 * lista som råkade behålla skapelseordningen faller.
 */
it('listar träffar ur alla containers användaren når, sorterade på relevans', function () {
    withoutVite();

    [$konto, $anvandare] = sokvyKonto();
    viloGePro($konto);

    $första = sokvyPärm($konto);
    $andra = sokvyPärm($konto);

    // En container under ett FRÄMMANDE konto som användaren når genom en
    // container-bred grant — "alla containers användaren når" är inte "sina egna".
    $delad = sokvyPärm(Account::factory()->create());
    sokvyMottagare($delad, null, 'read', $anvandare);

    foreach (['Storseglet Impeller', 'Motorn Impeller', 'Impellern'] as $namn) {
        sokvyItem($första, $namn, $anvandare);
    }

    sokvyItem($andra, 'Ankaret Impeller', $anvandare);
    sokvyItem($delad, 'Backen Impeller');
    sokvyItem($första, 'Kontrollen', $anvandare);

    $svar = actingAs($anvandare)->get(sokvyUrl('Impeller'));

    $svar->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Search')
        ->where('q', 'Impeller')
    );

    expect(sokvyNamn($svar))->toBe([
        'Impellern',
        'Ankaret Impeller',
        'Backen Impeller',
        'Motorn Impeller',
        'Storseglet Impeller',
    ]);
});

/*
 * Klart när: en sökning på en delsträng MITT i ett ord ger träff via
 * webbrutten.
 *
 * Det är samma `LIKE '%ord%'` som /api svarar med — tests/Feature/Item/
 * ItemSokTest.php äger den sidan — men frågan går här genom SearchController
 * och svaret ritas av Search.vue. Att webben och API:t svarar lika är hela
 * skälet att urvalet bröts ut till SearchAccessibleItems (Beslut 2).
 *
 * "ladd" står inuti "Batteriladdare", från och med den sjunde bokstaven: en
 * fråga som krävde hela ord hade gett noll träffar, och det är precis vad
 * utgångslägets gamla mening lovade (issue 78 § Beslut 5).
 */
it('ger träff på en delsträng mitt i ett ord', function () {
    withoutVite();

    [$konto, $anvandare] = sokvyKonto();
    sokvyItem(sokvyPärm($konto), 'Batteriladdare', $anvandare);

    $svar = actingAs($anvandare)->get(sokvyUrl('ladd'));

    expect(sokvyNamn($svar->assertOk()))->toBe(['Batteriladdare']);
});

/*
 * Klart när: en sökning på ett helt ord ger träff via webbrutten.
 *
 * Andra halvan av samma regel: delsträngen träffar, och det gör hela ordet
 * också. Motsatsen — att bara hela ord gav träff — var påståendet som stod i
 * utgångsläget före issue 78, och den som sökte på ett ord hon mindes fel
 * fick då veta att sökningen var trasig.
 */
it('ger träff på ett helt ord', function () {
    withoutVite();

    [$konto, $anvandare] = sokvyKonto();
    sokvyItem(sokvyPärm($konto), 'Batteriladdare Victron', $anvandare);

    $svar = actingAs($anvandare)->get(sokvyUrl('Victron'));

    expect(sokvyNamn($svar->assertOk()))->toBe(['Batteriladdare Victron']);
});

/*
 * Klart när: varje träff visar vilken container den ligger i.
 *
 * `ItemResource` bär ingen container med flit, så containern läggs BREDVID resursen
 * (Beslut 3) — ULID, namn och `kind`, för vyn ritar en länk och en etikett.
 */
it('bär varje träffs container bredvid resursen', function () {
    withoutVite();

    [$konto, $anvandare] = sokvyKonto();
    $pärm = sokvyPärm($konto);
    sokvyItem($pärm, 'Impellern', $anvandare);

    $svar = actingAs($anvandare)->get(sokvyUrl('Impeller'));

    $svar->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('results', 1)
        ->where('results.0.name', 'Impellern')
        ->where('results.0.container.ulid', $pärm->ulid)
        ->where('results.0.container.name', $pärm->name)
        ->where('results.0.container.kind', $pärm->kind)
    );

    // Ingen fråga per rad: containern kom med actionens eager load, och
    // fältet ligger utanpå resursen. `/api` har inte bett om det och ska
    // fortfarande inte få det.
    $token = $anvandare->createToken('api');

    getJson('/api/items?q=Impeller', ['Authorization' => "Bearer {$token->plainTextToken}"])
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonMissingPath('data.0.container');
});

/*
 * Klart när: samma sak i sökträffen — en egenskriven art visas ORDAGRANT och
 * aldrig som en översättningsnyckel (issue 84 · [[ADR-0036 Containerns art]]).
 *
 * Före issue 84 stod `t('container.kind.' + värdet)` här, och `t()` returnerar
 * nyckeln själv när uppslaget misslyckas: första gången någon skrev en egen
 * art hade träffen läst `container.kind.Segelbåt`. Fältet är fritt nu, så
 * värdet går oförändrat genom API-lagret och vyn bygger ingen nyckel alls.
 */
it('visar containerns art ordagrant i träffen', function () {
    withoutVite();

    [$konto, $anvandare] = sokvyKonto();
    $pärm = sokvyPärm($konto);
    $pärm->update(['kind' => 'Segelbåt']);
    sokvyItem($pärm, 'Impellern', $anvandare);

    $svar = actingAs($anvandare)->get(sokvyUrl('Impeller'));

    $svar->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('results.0.container.kind', 'Segelbåt')
    );

    expect(str_contains($svar->getContent(), 'container.kind.'))->toBeFalse();

    $vy = File::get(resource_path('js/pages/Search.vue'));

    expect($vy)->toContain('{{ result.container.kind }}');
    expect(str_contains($vy, 't(`container.kind'))->toBeFalse();

    // En träff i en container utan art visar ingen art alls: elementet döljs i
    // stället för att ritas tomt. Närvarokontrollen frågar om fältet är SATT
    // och aldrig VILKET värde det bär — den grenar inte på arten.
    expect($vy)->toContain('v-if="result.container.kind"');
});

/*
 * Klart när: träffens namn länkar till itemets detaljvy och containernamnet till
 * containerns ITEMLISTA.
 *
 * Containernamnet länkade till containerns egen URL redan före issue 89, och
 * menade listan hela tiden; sedan flytten ligger listan på `…/items` och
 * containerns egen URL är en översikt ([[ADR-0039 Containerns översikt]]
 * § Konsekvenser). `containers.show` står därför kvar oförändrat i raden ovan,
 * medan vyns href får `/items`.
 *
 * Länkarna prövas mot de href ruttnamnen faktiskt ger — en vy som länkar till
 * en påhittad adress hade annars sett rätt ut i en strukturell kontroll.
 */
it('länkar träffen till detaljvyn och containern till förstasidan', function () {
    [$konto, $anvandare] = sokvyKonto();
    $pärm = sokvyPärm($konto);
    $item = sokvyItem($pärm, 'Impellern', $anvandare);

    expect(route('containers.items.show', [$pärm, $item], false))
        ->toBe("/containers/{$pärm->ulid}/items/{$item->ulid}")
        ->and(route('containers.show', $pärm, false))
        ->toBe("/containers/{$pärm->ulid}");

    $vy = File::get(resource_path('js/pages/Search.vue'));

    expect($vy)->toContain(':href="`/containers/${result.container.ulid}/items/${result.ulid}`"')
        ->toContain(':href="`/containers/${result.container.ulid}/items`"')
        ->toContain('{{ result.name }}')
        ->toContain('{{ result.container.name }}');
});

/*
 * Klart när: ett item i en container användaren inte når finns aldrig i
 * resultatet.
 *
 * Det är hela läckagetestet ([[ADR-0012 Sök]] § Konsekvenser: "en allvarlig
 * incident"). Både ULID:n och namnet prövas i svarskroppen — ett svar som ser
 * rätt ut men bär en rad för mycket är precis felet.
 */
it('visar aldrig ett item ur en container användaren inte når', function () {
    withoutVite();

    [$konto, $anvandare] = sokvyKonto();
    $egen = sokvyPärm($konto);
    $främmande = sokvyPärm(Account::factory()->create());

    sokvyItem($egen, 'Impellern', $anvandare);
    $dolt = sokvyItem($främmande, 'Impeller hemlig');

    $svar = actingAs($anvandare)->get(sokvyUrl('Impeller'));

    expect(sokvyNamn($svar->assertOk()))->toBe(['Impellern'])
        ->and($svar->getContent())->not->toContain($dolt->ulid)
        ->and($svar->getContent())->not->toContain('Impeller hemlig');
});

/*
 * Klart när: en omfångsbegränsad mottagare får bara träffar inom sitt omfång
 * — i den container hon har en itemgrant, och inget mer ur samma container.
 *
 * Mottagaren når containern genom granten men bara det itemet: den som når
 * containern når inte nödvändigtvis allt i den (issue 73 § Beslut 4).
 */
it('ger en omfångsbegränsad mottagare bara det hon har en grant på', function () {
    withoutVite();

    $pärm = sokvyPärm(Account::factory()->create());

    $mitt = sokvyItem($pärm, 'Impellern');
    $dolt = sokvyItem($pärm, 'Impeller hemlig');

    $mottagare = sokvyMottagare($pärm, $mitt);

    $svar = actingAs($mottagare)->get(sokvyUrl('Impeller'));

    expect(sokvyNamn($svar->assertOk()))->toBe(['Impellern'])
        ->and($svar->getContent())->not->toContain($dolt->ulid);
});

/*
 * Klart när: en användare som når en container helt och en annan bara genom en
 * itemgrant får rätt urval ur BÅDA i samma sökning.
 *
 * Det är den svåra halvan av OR-villkoret (issue 73 § Beslut 4): den
 * obegränsade delen ger allt i sin container, den begränsade ger exakt sina
 * itemnummer — i samma svar, utan att den ena smittar den andra.
 */
it('blandar ett obegränsat och ett begränsat omfång i samma svar', function () {
    withoutVite();

    $ägarkonto = Account::factory()->create();
    viloGePro($ägarkonto);

    $obegränsad = sokvyPärm($ägarkonto);
    $begränsad = sokvyPärm($ägarkonto);

    $a1 = sokvyItem($obegränsad, 'Impeller ett');
    $a2 = sokvyItem($obegränsad, 'Impeller två');
    sokvyItem($begränsad, 'Impeller dold ett');
    sokvyItem($begränsad, 'Impeller dold två');

    $mottagare = sokvyMottagare($obegränsad, null, 'read');

    $b1 = sokvyItem($begränsad, 'Impeller tre');
    sokvyMottagare($begränsad, $b1, 'read', $mottagare);

    $svar = actingAs($mottagare)->get(sokvyUrl('Impeller'));

    expect(collect(sokvyNamn($svar->assertOk()))->sort()->values()->all())
        ->toBe(collect([$a1->name, $a2->name, $b1->name])->sort()->values()->all())
        ->and($svar->getContent())->not->toContain('Impeller dold')
        ->and($svar->getContent())->not->toContain('Impeller dold två');
});

/*
 * Klart när: en användare som inte når någonting alls får ett tomt resultat,
 * ordagrant identiskt med ett resultat utan träffar.
 *
 * Samma URL, två användare, samma svar: meningen vet ingenting om omfånget,
 * och ingen rad i svaret röjer att det fanns träffar att dölja (Beslut 6,
 * issue 73 § Beslut 6).
 */
it('ger en användare utan åtkomst samma tomma svar som ett resultat utan träffar', function () {
    withoutVite();

    // Träffen ligger hos en TREDJE part: varken ägaren eller främlingen når
    // den, och båda söker på samma ord. Då är de två svaren jämförbara
    // stycke för stycke — främlingen får inte ett annat svar än den som
    // sökte på något som inte finns.
    $främmande = sokvyPärm(Account::factory()->create());
    sokvyItem($främmande, 'Impeller hemlig');

    [, $ägare] = sokvyKonto();
    $främling = User::factory()->create();

    $url = sokvyUrl('Impeller');

    $ägarens = actingAs($ägare)->get($url)->assertOk();
    $främlings = actingAs($främling)->get($url)->assertOk();

    expect($ägarens->inertiaProps()['q'])->toBe('Impeller')
        ->and($främlings->inertiaProps()['q'])->toBe('Impeller')
        ->and($ägarens->inertiaProps()['results'])->toBe([])
        ->and($främlings->inertiaProps()['results'])->toBe([])
        ->and($främlings->getContent())->not->toContain('Impeller hemlig');
});

/*
 * Klart när: en mjukraderad container och ett mjukraderat item ger aldrig en
 * träff.
 *
 * SoftDeletes' globala scope gäller i underfrågan (whereHas, issue 15b
 * § Att se upp med) och på items-frågan själv — en mjukraderad rad ska aldrig
 * gå att söka fram, varken för ägaren eller för en mottagare med grant.
 */
it('ger aldrig träff på en mjukraderad container eller ett mjukraderat item', function () {
    withoutVite();

    [$konto, $anvandare] = sokvyKonto();

    $raderadPärm = sokvyPärm($konto);
    sokvyItem($raderadPärm, 'Impeller i raderad pärm', $anvandare);
    $raderadPärm->delete();

    $pärm = sokvyPärm($konto);
    $raderatItem = sokvyItem($pärm, 'Impeller som är raderad', $anvandare);
    $raderatItem->delete();

    sokvyItem($pärm, 'Impellern', $anvandare);

    $svar = actingAs($anvandare)->get(sokvyUrl('Impeller'));

    expect(sokvyNamn($svar->assertOk()))->toBe(['Impellern'])
        ->and($svar->getContent())->not->toContain($raderatItem->ulid);
});

/*
 * Klart när: `/search` utan `q` renderar utgångsläget utan att köra en fråga,
 * och ger varken 422 eller redirect.
 *
 * Beviset är bindningarna: kördes en sökning hade sökordet stått i någon
 * frågas bindningar. Träffen finns där, så en fråga som kördes hade svarat.
 */
it('renderar utgångsläget utan att köra en sökfråga', function () {
    withoutVite();

    [$konto, $anvandare] = sokvyKonto();
    sokvyItem(sokvyPärm($konto), 'Impellern', $anvandare);

    // Frys tiden runt mätningarna så UpdateLastActiveAt skriver deterministiskt
    // (issue 80, 477).
    Carbon::setTestNow(now());

    actingAs($anvandare);

    $sedda = [];
    DB::listen(function ($query) use (&$sedda) {
        $sedda[] = $query->sql.' '.implode(' ', $query->bindings);
    });

    $svar = get('/search');

    $svar->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Search')
        ->where('q', null)
        ->has('results', 0)
    );

    expect(implode(' ', $sedda))->not->toContain('Impellern');

    // Utgångsläget säger vad man kan söka på och vad frågan matchar — och vyn
    // ritar de två raderna ur lang/, inte ur en sträng (Beslut 7 och 8).
    // Ingen "menade du"-rad finns. Nyckeln hette `whole_words` fram till
    // issue 78 § Beslut 5: påståendet den bar var falskt.
    $vy = File::get(resource_path('js/pages/Search.vue'));

    expect($vy)->toContain("t('search.intro')")
        ->toContain("t('search.match_rule')")
        ->toContain("t('search.empty', { q })");

    Carbon::setTestNow();
});

/*
 * Klart när: en `q` på bara blanksteg behandlas som ingen `q`.
 *
 * Samma normalisering som `IndexItemRequest::prepareForValidation()` gör för
 * `/api` (Beslut 4): trimning, och blankt är samma sak som tomt.
 */
it('behandlar en blank q som ingen q', function () {
    withoutVite();

    [$konto, $anvandare] = sokvyKonto();
    sokvyItem(sokvyPärm($konto), 'Impellern', $anvandare);

    $svar = actingAs($anvandare)->get('/search?q=%20%20');

    $svar->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('q', null)
        ->has('results', 0)
    );
});

/*
 * Klart när: en `q` över 255 tecken ger ett valideringsfel vid fältet.
 *
 * Ingen tyst trunkering (Beslut 4): regeln är `IndexItemRequest`s, och felet
 * är ett vanligt webbformulärs — servern svarar med felpåsen, fältet i
 * AppLayout ritar det.
 */
it('ger ett valideringsfel för en q över 255 tecken', function () {
    withoutVite();

    [, $anvandare] = sokvyKonto();

    actingAs($anvandare)->get(sokvyUrl(str_repeat('a', 256)))->assertSessionHasErrors('q');

    expect(session('errors')->get('q')[0])->toContain('255');

    // Fältet ritar serverns fel och sätter aria-describedby till det — ingen
    // egen regel i JavaScript (Beslut 4 och 5).
    $fält = File::get(resource_path('js/components/SearchField.vue'));

    expect($fält)->toContain('page.props.errors?.q')
        ->toContain(':error="error"')
        ->toContain('method="get"')
        ->toContain('action="/search"')
        ->toContain('name="q"');
});

/*
 * Klart när: sökfältet finns i layouten på varje inloggad sida och saknas
 * utloggad.
 *
 * Fältet ritas ur AppLayout, som varje sida under resources/js/pages/ wrappar
 * sitt innehåll i (Beslut 5), och villkoret är den inloggade användaren —
 * rutten ligger bakom `auth`, så en gäst har inget att söka i.
 */
it('ritar sökfältet i layouten för en inloggad användare och inte för en gäst', function () {
    withoutVite();

    [, $anvandare] = sokvyKonto();

    $layout = File::get(resource_path('js/layouts/AppLayout.vue'));

    expect($layout)->toContain("import SearchField from '../components/SearchField.vue'")
        ->toContain('<SearchField v-if="user" />')
        // Villkoret är den inloggade användaren ur den delade propen — inte
        // en egen fråga och inte en egen flagga.
        ->toContain('const user = computed(() => page.props.auth.user)');

    // Gästen har ingen användare, alltså ritas fältet inte.
    get('/about')->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->where('auth.user', null)
    );

    // Varje inloggad sida renderar layouten — översikten och söksidan är två
    // av dem, och båda bär nycklarna som fältet läser.
    actingAs($anvandare)->get('/dashboard')->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->where('translations.search.field.label', 'Search all containers')
    );

    actingAs($anvandare)->get('/search')->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Search')
    );
});

/*
 * Klart när: navigeringen har en väg till sökningen för en inloggad användare,
 * också i det hopfällda mobilläget, och ingen för en utloggad besökare (issue
 * 78 § Beslut 2).
 *
 * Fältet i headern är en väg in, men bara för den som redan vet att sökningen
 * finns. Raden ligger därför innanför `#huvudmenyn` — samma div som de andra
 * länkarna (issue 68a § Beslut 2) — och en länk utanför den vore en länk som
 * försvinner på en telefon. Sedan issue 151 ritas raden ur skalets sektionslista
 * (resources/js/components/ShellSections.vue), som sidomenyn och flikraden
 * också läser: sökningen ligger ett tryck bort på båda skärmstorlekarna.
 */
it('har en väg till sökningen i navigeringen för en inloggad och ingen för en gäst', function () {
    withoutVite();

    [, $anvandare] = sokvyKonto();

    // Gästen prövas FÖRST: actingAs() sätter guardens användare för resten av
    // testet, och därefter är varje anrop inloggat.
    get('/about')->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->where('auth.user', null)
    );

    $layout = File::get(resource_path('js/layouts/AppLayout.vue'));
    $sektioner = File::get(resource_path('js/components/ShellSections.vue'));

    // Raden bor i skalets sektionslista (issue 151), innanför samma
    // `v-if="user"` som de andra raderna.
    expect($sektioner)->toContain("{ key: 'search', href: '/search', icon: 'search' }")
        ->and($sektioner)->toContain('v-if="user"')
        ->and($sektioner)->toContain('t(`nav.${section.key}`)');

    $start = (int) strpos($layout, 'id="huvudmenyn"');
    $menyn = substr($layout, $start, (int) strpos($layout, '</nav>', $start) - $start);

    expect($menyn)->toContain('<ShellSections');

    // Nyckeln finns, med ordet ur katalogen (Beslut 8).
    expect(trans('ui.nav.search', [], 'en'))->toBe('Search');

    // Villkoret är den inloggade användaren ur den delade propen — inte en
    // egen fråga och inte en egen flagga. En gäst har ingen användare, och
    // får därför ingen rad.
    actingAs($anvandare)->get('/dashboard')->assertInertia(
        fn (AssertableInertia $page) => $page->where('translations.nav.search', 'Search')
    );
});

/*
 * Klart när: sökningen kostar ett konstant antal frågor oavsett antal containers
 * och träffar, mätt med DB::listen.
 *
 * Omfångsupplösningen sker i ETT anrop över alla containers (issue 70
 * § Beslut 2), containern eager-laddas (Beslut 3) och sökfrågan är en enda —
 * fler containers och fler träffar får inte lägga en fråga till.
 */
it('kostar ett konstant antal frågor oavsett antal containers och träffar', function () {
    withoutVite();

    $ägarkonto = Account::factory()->create();
    viloGePro($ägarkonto);
    $mottagare = User::factory()->create();

    $första = sokvyPärm($ägarkonto);
    sokvyItem($första, 'Impeller ett');

    sokvyMottagare($första, null, 'read', $mottagare);

    // Frys tiden runt mätningarna så UpdateLastActiveAt skriver deterministiskt
    // (issue 80, 477).
    Carbon::setTestNow(now());

    actingAs($mottagare);

    $url = sokvyUrl('Impeller');

    $värm = fn () => get($url)->assertOk();

    $medEnPärm = sokvyFrågor($värm, function () use ($url) {
        get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('results', 1));
    });

    // Fyra containers till, alla nådda, alla med träffar.
    foreach (range(2, 5) as $i) {
        $extra = sokvyPärm($ägarkonto);
        sokvyItem($extra, "Impeller $i");
        sokvyMottagare($extra, null, 'read', $mottagare);
    }

    $medFemPärmar = sokvyFrågor($värm, function () use ($url) {
        get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('results', 5));
    });

    expect($medFemPärmar)->toBe($medEnPärm);

    Carbon::setTestNow();
});

/*
 * Klart när: ingen svensk sträng står kvar i en `.vue`-fil; varje ny nyckel
 * finns och är inte tom.
 *
 * Den första halvan vaktas av SprakTest (som läser varje fil under
 * resources/js). Här prövas den andra: nycklarna under `search`, nyckel för
 * nyckel — och att tomlägets tre meningar inte bär ett tal (Beslut 6 och 8).
 *
 * Filen läses EN gång. Före issue 563 läste både `$sv` och `$en`
 * `lang/en/ui.php`, så jämförelsen prövade ingenting: den svenska katalogen
 * avskaffades i [[ADR-0034 Engelska vid lansering]].
 */
it('har varje sök-nyckel och ingen svensk sträng i vyn', function () {
    $en = require lang_path('en/ui.php');

    // Varje nyckel finns och är inte tom. `field` är en undergrupp och prövas
    // nyckel för nyckel på samma sätt.
    foreach ($en['search'] as $nyckel => $varde) {
        if (is_array($varde)) {
            foreach ($varde as $under => $text) {
                expect(trim($text))->not->toBe('', "search.{$nyckel}.{$under} är tom");
            }

            continue;
        }

        expect(trim($varde))->not->toBe('', "search.{$nyckel} är tom");
    }

    // Rubriken nämner sökordet och slutar där — inget tal om dolda rader.
    expect($en['search']['empty'])->toContain(':q');

    // Ingen av tomlägets tre meningar bär ett tal (Beslut 6): rubriken,
    // vägledningen och länken vet ingenting om omfånget.
    foreach (['empty', 'empty_hint', 'clear'] as $nyckel) {
        expect($en['search'][$nyckel])->not->toMatch('/\d/', "search.{$nyckel} bär en siffra");
    }

    // Ingen svensk sträng utanför kommentar i den nya sidan och fältet.
    foreach (['pages/Search.vue', 'components/SearchField.vue'] as $fil) {
        $kod = File::get(resource_path("js/{$fil}"));
        $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
        $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

        expect($kod)->not->toMatch('/[åäöÅÄÖ]/u', "svensk text utanför kommentar i {$fil}");
    }
});

/*
 * Klart när: den synliga etiketten i toppraden döljs visuellt men finns kvar
 * för skärmläsaren (issue 630 § Beslut 1 och 2).
 *
 * Testarfynd 2026-10-02: etiketten *Search all containers* tryckte ned input
 * och knapp medan plusknappen, klockan och avataren centrerades mot hela
 * höjden. `labelHidden` gör `<label>` `sr-only` — den finns kvar i trädet och
 * `for`/`id` är oförändrade, så fältet läses som förut — och sökfältet sätter
 * den i `header`-varianten, som är förvalet. Förvalet `false` i FormField
 * ändrar ingenting för någon annan anropare.
 */
it('döljer etiketten visuellt i toppraden men inte för skärmläsaren', function () {
    $fält = File::get(resource_path('js/components/FormField.vue'));

    expect($fält)->toContain('labelHidden: { type: Boolean, default: false }')
        // `sr-only` är den dolda grenen av klassbindningen, alltså det som
        // håller etiketten kvar för skärmläsaren men borta från ögat.
        ->toContain("labelHidden ? 'sr-only'");

    $sök = File::get(resource_path('js/components/SearchField.vue'));

    expect($sök)->toContain('label-hidden')
        ->toContain("default: 'header'");
});

/*
 * Klart när: sökvyn ritar ett eget fält i page-varianten, direkt under de två
 * meningarna (issue 630 § Beslut 3).
 *
 * Det enda fältet stod uppe i hörnet (toppradens), och testaren ville ha
 * formuläret under förklaringen. Fältet står MELLAN grenarna: under
 * förklaringen i utgångsläget, under rubriken med sökordet ifyllt efter en
 * sökning — alltså `v-if="q !== null"` i stället för `v-else`, och exakt ett
 * `<SearchField variant="page"`.
 */
it('ritar ett eget sökfält på sökvyn under förklaringen', function () {
    $vy = File::get(resource_path('js/pages/Search.vue'));

    expect(substr_count($vy, '<SearchField variant="page"'))->toBe(1)
        ->and($vy)->toContain("import SearchField from '../components/SearchField.vue'");

    // Positionen: efter förklaringens andra mening, före träffgrenen. Fältet
    // står utanför båda grenarna och ritas därför i båda lägena.
    $regel = strpos($vy, "t('search.match_rule')");
    $fält = strpos($vy, '<SearchField variant="page"');
    $träffar = strpos($vy, "t('search.empty', { q })");

    expect($regel)->not->toBeFalse()
        ->and($fält)->not->toBeFalse()
        ->and($fält)->toBeGreaterThan($regel)
        ->and($fält)->toBeLessThan($träffar);
});

/*
 * Klart när: sökvyns fält bär ett eget id, och toppradens id står kvar
 * (issue 630 § Beslut 2).
 *
 * Båda fälten finns samtidigt på `/search`, och två `<input>` med samma `id`
 * är en dubblerad identifierare. `header` behåller `search-q`; `page` får
 * `search-page-q`. Felets id byggs ur fältets (`${id}-error`), så även
 * felmeddelandena hålls isär.
 */
it('ger sökvyns fält ett eget id', function () {
    $sök = File::get(resource_path('js/components/SearchField.vue'));

    // Båda id:na finns, och `header` är det som bär det gamla.
    expect($sök)->toContain("'search-q'")
        ->toContain("'search-page-q'")
        ->toContain("default: 'header'");

    // FormField får samma id som input, och input binder det ur `fieldId` —
    // annars pekar `for` på ett annat fält än det som ritades.
    expect(substr_count($sök, ':id="fieldId"'))->toBe(2);
});

/*
 * Klart när: sökvyn ritar tomläget med `UiEmptyState`, `mode="filtered"` och
 * `:heading-level="2"`, med `search.empty` som rubrik, `search.empty_hint`
 * som vägledning och en vanlig `<a href="/search">` med `search.clear`
 * (issue 563).
 *
 * Rubriken är en `<h2>` och ingen `<p>`: tomläget ERSÄTTER sidans
 * huvudinnehåll, och då är titeln en rubrik direkt under `AppHero`s `<h1>`.
 * Länken är en ankarlänk och ingen `Link` — att rensa sökningen är en vanlig
 * sidvisning, och den ska fungera utan JavaScript.
 */
it('ritar tomläget som en rubrik med vägledning och en vanlig länk', function () {
    $vy = File::get(resource_path('js/pages/Search.vue'));

    expect($vy)->toContain("import UiEmptyState from '../components/UiEmptyState.vue'")
        ->toContain('mode="filtered"')
        ->toContain(':heading-level="2"')
        ->toContain("t('search.empty', { q })")
        ->toContain("t('search.empty_hint')")
        ->toContain("t('search.clear')");

    // Tomlägets gren ritas när listan är tom; listan ritas annars.
    $tomt = strpos($vy, '<UiEmptyState');

    expect($tomt)->not->toBeFalse()
        ->and($tomt)->toBeLessThan((int) strpos($vy, '<ul v-else'));

    // Åtgärden är en `<a href="/search">` och inte Inertias `Link`: slotten
    // läses för sig, så träfflistans länkar inte kan nöja kontrollen.
    $start = (int) strpos($vy, '<template #action>');
    $slut = (int) strpos($vy, '</template>', $start);

    expect($start)->toBeGreaterThan(0)
        ->and($slut)->toBeGreaterThan($start);

    $åtgärd = substr($vy, $start, $slut - $start);

    expect($åtgärd)->toContain('<a href="/search"')
        ->toContain('inline-flex min-h-11 items-center text-blue-700 hover:underline');
    expect($åtgärd)->not->toContain('<Link');
});

/*
 * Klart när (issue 2004): fältet binds med `v-model` mot en lokal `ref` och
 * har ingen `:value="query"`.
 *
 * `pending = true` i submit ritar om komponenten innan webbläsaren läser
 * formuläret, och Vue skriver alltid tillbaka en bunden `value` vid
 * omritningen. Med `:value` ur serverns `q` — tom utanför söksidan — blev
 * det skrivna ordet `''`, och varje sökning skickades som `q=`. Provet läser
 * koden utan kommentarer, eftersom docblocken beskriver just det mönstret.
 */
it('behåller det skrivna sökordet när formuläret skickas', function () {
    $sök = File::get(resource_path('js/components/SearchField.vue'));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $sök);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    expect($kod)->toContain("const query = ref(page.props.q ?? '')")
        ->toContain('v-model="query"')
        ->toContain('@submit="onSubmit"');

    expect($kod)->not->toContain(':value=');
});

/*
 * Klart när (issue 656 · ADR-0121 § 6 · ADR-0062 § 7): sidans fält söker
 * 300 ms efter sista tangenten, Enter söker direkt, flera tangenter inom
 * fönstret ger ett anrop, och en ny sökning avbryter den förra.
 *
 * Källkoden prövas för formen; det som kräver en webbläsare — att markören
 * står kvar — går inte att avgöra på serversidan. Fältet är aldrig
 * `disabled`; bara knappen säger att den väntar.
 */
it('söker 300 ms efter sista tangenten och direkt vid Enter', function () {
    $sök = File::get(resource_path('js/components/SearchField.vue'));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $sök);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    expect($kod)->toContain('const SEARCH_DELAY_MS = 300')
        ->toContain('setTimeout')
        ->toContain('clearTimeout')
        // En ny sökning avbryter den förra, så ett äldre svar aldrig skriver
        // över ett nyare.
        ->toContain('router.get')
        ->toContain('onCancelToken')
        ->toContain('cancelToken.cancel()')
        ->toContain('preserveState: true')
        ->toContain('preserveScroll: true')
        // Bakåtknappen går inte tillbaka en bokstav i taget.
        ->toContain('replace: true');

    // Ett ord servern redan tillämpat skickas inte; tomt räknas som null.
    expect($kod)->toContain('String(page.props.q ?? \'\').trim()')
        ->toContain('next === current');

    // Fältet självt stängs aldrig: ingen `:disabled` på input, bara på knappen.
    expect($kod)->toContain(':disabled="pending"');
});

/*
 * Klart när (ADR-0121 § 6): filtren följer med varje sökning från fältet —
 * `scope`, `container[]`, `tags[]` och `category` — och ett tomt fält går
 * till utgångsläget med filtren kvar.
 */
it('bär filtren med varje sökning och lämnar q tomt när fältet töms', function () {
    $sök = File::get(resource_path('js/components/SearchField.vue'));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $sök);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    expect($kod)->toContain("params.set('scope', filter.scope)")
        ->toContain("params.append('container[]', ulid)")
        ->toContain("params.append('tags[]', name)")
        ->toContain("params.set('category', filter.category)");

    // Ett tomt fält skickar ingen `q` — utgångsläget — men behåller filtren.
    expect($kod)->toContain("if (next !== '')")
        ->toContain("params.set('q', next)");
});

/*
 * Klart när (ADR-0121 § 5–6): sidan läser kategori och taggar ur adressen och
 * ger samma filter till fältet och båda kolumninstanserna.
 */
it('ger fältet och kolumnerna samma filter ur adressen', function () {
    $vy = File::get(resource_path('js/pages/Search.vue'));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $vy);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    expect($kod)->toContain("params.getAll('tags[]')")
        ->toContain("params.get('category')")
        ->toContain(':filter="activeFilter"')
        ->toContain(':taxonomy="taxonomy"');

    // Fältet och de två kolumnerna får alla samma filter.
    expect(substr_count($kod, ':filter="activeFilter"'))->toBe(3);
});

/*
 * Klart när (ADR-0121 § 5–6): ett tomt fält på sidan går till utgångsläget,
 * och filtren står kvar i serverns svar.
 */
it('behåller filtren när sidans fält töms', function () {
    withoutVite();

    [$konto, $anvandare] = sokvyKonto();
    $parm = sokvyPärm($konto);

    $tagg = Tag::factory()->for($parm, 'container')->create(['name' => 'Garanti']);
    $kategori = Category::factory()->for($parm, 'container')->create(['name' => 'Motor']);

    $item = sokvyItem($parm, 'Impellern', $anvandare, ['category_id' => $kategori->id]);
    $item->tags()->attach([$tagg->id]);

    // Ingen `q`: utgångsläget. Filtren ligger kvar i adressen och följer med.
    $svar = actingAs($anvandare)->get('/search?scope=owned&tags[]=Garanti&category=Motor');

    $svar->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Search')
        ->where('q', null)
        ->where('total', null)
        ->where('filter.scope', 'owned')
        ->where('filter.containers', [])
        ->where('taxonomy.tags', ['Garanti'])
        ->where('taxonomy.categories', ['Motor'])
    );
});

/*
 * Klart när (ADR-0121 § 5–6): sökordet och filtren kombineras — adressen
 * sidans fält bygger ger samma svar som varje del för sig.
 */
it('kombinerar sökordet med kategori, taggar, omfång och urval', function () {
    withoutVite();

    [$konto, $anvandare] = sokvyKonto();
    $parm = sokvyPärm($konto);
    $annan = sokvyPärm($konto);

    $tagg = Tag::factory()->for($parm, 'container')->create(['name' => 'Garanti']);
    $kategori = Category::factory()->for($parm, 'container')->create(['name' => 'Motor']);

    $traff = sokvyItem($parm, 'Impellern motor', $anvandare, ['category_id' => $kategori->id]);
    $traff->tags()->attach([$tagg->id]);

    // Rätt ord men fel tagg, och rätt tagg men fel container: båda faller.
    sokvyItem($parm, 'Impellern utan tagg', $anvandare, ['category_id' => $kategori->id]);

    $utanTagg = sokvyItem($annan, 'Impellern annan', $anvandare, ['category_id' => $kategori->id]);
    $utanTagg->tags()->attach([$tagg->id]);

    $url = '/search?'.http_build_query([
        'q' => 'Impellern',
        'scope' => 'owned',
        'tags' => ['Garanti'],
        'category' => 'Motor',
    ]).'&container[]='.$parm->ulid;

    $svar = actingAs($anvandare)->get($url);

    expect(sokvyNamn($svar))->toBe(['Impellern motor']);
});

/*
 * Issue 2488 · Utdraget under en träff (ADR-0127 § 7). Servern är oförändrad:
 * utdraget bygger på att träffarna redan bär `description` och `notes`.
 */
it('bär beskrivning och anteckning på varje träff så att utdraget har sitt underlag', function () {
    withoutVite();

    [$konto, $anvandare] = sokvyKonto();
    $pärm = sokvyPärm($konto);
    sokvyItem($pärm, 'Pumpen', $anvandare, [
        'description' => 'Sitter under durken',
        'notes' => 'Byt impellern varje år',
    ]);

    actingAs($anvandare)->get(sokvyUrl('impellern'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('results', 1)
            ->where('results.0.description', 'Sitter under durken')
            ->where('results.0.notes', 'Byt impellern varje år')
        );
});

it('ritar utdraget med mark och utan v-html', function () {
    $vy = File::get(resource_path('js/pages/Search.vue'));

    expect($vy)->toContain("from '../support/searchExcerpt.js'")
        ->and($vy)->toContain('<mark')
        ->and(str_contains($vy, 'v-html'))->toBeFalse()
        ->and(File::exists(resource_path('js/support/searchExcerpt.js')))->toBeTrue();
});
