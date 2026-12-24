<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * Issue 655 · Filterkolumnen och sidorna i webben, M135 ·
 * [[ADR-0121 Sökningens omfång och filter]] § 1–4.
 *
 * Servern äger frågan (issue 653) och den här issuen ändrar ingen PHP. Det
 * som prövas är därför två saker: att svaret bär de proppar vyn ritar
 * (`filter`, `containers` med `count`, `total`, `nextCursor`), och formen på
 * källkoden i resources/js/pages/Search.vue och
 * resources/js/components/SearchFilterColumn.vue. Den senare är ett
 * källkodsprov av samma skäl som GenomgangTest: det som kräver en webbläsare
 * — att ett klick verkligen filtrerar, att panelen fälls upp — går inte att
 * avgöra på serversidan. Handprovet står i PR-kroppen.
 *
 * Hjälparna har prefixet `sokfilter` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Ett ägarkonto med en medlem i.
 *
 * @return array{0: Account, 1: User}
 */
function sokfilterKonto(): array
{
    $konto = Account::factory()->create();
    $anvandare = User::factory()->create();
    $konto->users()->attach($anvandare, ['role' => 'owner']);

    // Free rymmer en aktiv container; utan Pro vilar den andra och är med i
    // ingen sökning ([[ADR-0138 Vilande containrar]] § 5).
    viloGePro($konto);

    return [$konto, $anvandare];
}

/**
 * En container under $konto.
 */
function sokfilterParm(Account $konto): Container
{
    return Container::factory()->for($konto, 'account')->create();
}

/**
 * Ett item i containern, med skaparen satt så att ItemResource inte skapar
 * ovidkommande rader.
 */
function sokfilterItem(Container $container, string $namn): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
    ]);
}

/**
 * En container-bred grant på $container åt $mottagare.
 */
function sokfilterDelad(Container $container, User $mottagare): void
{
    ContainerAccess::factory()->create([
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
 * En Vue-fil med kommentarer borta — samma tre slag som GenomgangTest rensar,
 * så att en mening i ett docblock inte kan nöja en kontroll.
 */
function sokfilterKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));

    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/*
 * Klart när: kolumnen visar omfånget och containrarna; ett val skickar
 * `scope` eller `container[]` med `q` kvar, och sidan visar det servern
 * svarar.
 *
 * Källkoden prövas för formen: adressen stavas ut, `q` sätts först, och
 * `scope`/`container[]` läggs på samma GET. Svaret prövas strax nedanför.
 */
it('skickar omfånget och urvalet med sökordet kvar', function () {
    $kolumn = sokfilterKod('components/SearchFilterColumn.vue');

    expect($kolumn)->toContain('router.get')
        ->toContain("params.set('q', props.q)")
        ->toContain("params.set('scope', scope.value)")
        ->toContain("params.append('container[]', value)")
        ->toContain('/search?');

    // Inget Apply-steg: ett val är ett anrop (ADR-0121 § 1–2).
    expect($kolumn)->not->toContain("t('search.filter.apply')");
});

/*
 * Klart när: ett val av omfång svarar med det omfånget, och `q` följer med
 * — sidans proppar är det servern svarar, inte det vyn räknar själv.
 */
it('levererar omfång och urval ur serverns svar', function () {
    withoutVite();

    [$konto, $anvandare] = sokfilterKonto();

    $egen = sokfilterParm($konto);
    $delad = sokfilterParm(Account::factory()->create());
    sokfilterDelad($delad, $anvandare);

    sokfilterItem($egen, 'Impellern egen');
    sokfilterItem($delad, 'Impellern delad');

    $egenSvar = actingAs($anvandare)->get('/search?q=Impeller&scope=owned');

    $egenSvar->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Search')
        ->where('q', 'Impeller')
        ->where('filter.scope', 'owned')
        ->where('filter.containers', [])
        ->has('results', 1)
        ->where('results.0.name', 'Impellern egen')
    );

    $deladSvar = actingAs($anvandare)->get('/search?q=Impeller&scope=shared');

    $deladSvar->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('filter.scope', 'shared')
        ->has('results', 1)
        ->where('results.0.name', 'Impellern delad')
    );

    // Urvalet smalnar av och ekar tillbaka i `filter.containers`, så vyn kan
    // visa det servern tillämpade.
    $urval = actingAs($anvandare)->get("/search?q=Impeller&container[]={$egen->ulid}");

    $urval->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('filter.containers', [$egen->ulid])
        ->has('results', 1)
        ->where('results.0.name', 'Impellern egen')
    );
});

/*
 * Klart när: antalet står efter containrar med träffar, och inte efter de
 * utan.
 *
 * Servern skickar `count` som `0` för en container utan träffar och som
 * `null` i utgångsläget; vyn ritar talet bara när det är satt och större än
 * noll.
 */
it('bär antalet per container och ritar det bara när det finns träffar', function () {
    withoutVite();

    [$konto, $anvandare] = sokfilterKonto();

    $med = sokfilterParm($konto);
    $utan = sokfilterParm($konto);

    sokfilterItem($med, 'Impellern ett');
    sokfilterItem($med, 'Impellern två');
    sokfilterItem($utan, 'Ankaret');

    $svar = actingAs($anvandare)->get('/search?q=Impeller');

    $svar->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('total', 2)
        ->where('containers', function ($containers) use ($med, $utan): bool {
            $antal = collect($containers)->pluck('count', 'ulid');

            return $antal[$med->ulid] === 2 && $antal[$utan->ulid] === 0;
        })
    );

    $kolumn = sokfilterKod('components/SearchFilterColumn.vue');

    expect($kolumn)->toContain('option.count !== null && option.count > 0');
});

/*
 * Klart när: med fler än 8 containrar finns *Filter containers*, som sållar
 * utan anrop och låter valda containrar stå kvar.
 */
it('sållar containerlistan i webbläsaren när den är längre än åtta', function () {
    $kolumn = sokfilterKod('components/SearchFilterColumn.vue');

    expect($kolumn)->toContain('const FILTER_THRESHOLD = 8')
        ->toContain('showContainerFilter')
        ->toContain('v-model="containerQuery"')
        // En vald container står kvar även när namnet inte matchar fältet.
        ->toContain('container.value.includes(option.ulid)');

    // Sållningen är ett `computed` och ställer ingen fråga: kroppen mellan
    // beräkningen och nästa deklaration bär inget router-anrop.
    $start = (int) strpos($kolumn, 'const visibleContainers');
    $slut = (int) strpos($kolumn, 'const showContainerFilter');
    $sallningen = substr($kolumn, $start, $slut - $start);

    expect($start)->toBeGreaterThan(0)
        ->and($slut)->toBeGreaterThan($start)
        ->and($sallningen)->not->toContain('router.');
});

/*
 * Klart när: rubriken visar totalen; tomlägets text är oförändrad.
 */
it('visar totalen i rubriken och lämnar tomläget orört', function () {
    $vy = sokfilterKod('pages/Search.vue');

    expect($vy)->toContain("t('search.results', { total })")
        ->toContain("t('search.empty', { q })")
        ->toContain("t('search.empty_hint')")
        ->toContain("t('search.clear')");

    // Rubriken ritas bara när det finns träffar, så tomläget behåller sin
    // egen rubrik utan tal.
    expect($vy)->toContain('v-if="rows.length > 0"');

    $en = require lang_path('en/ui.php');

    expect($en['search']['results'])->toContain(':total');
});

/*
 * Klart när: Show more lägger till nästa 50 och försvinner på sista sidan.
 *
 * Källkoden prövas för formen — markören, `only` och påbyggnaden under de
 * träffar som står — och servern för att markören faktiskt ger nästa sida.
 */
it('hämtar nästa sida med markören och lägger den under de som står', function () {
    $vy = sokfilterKod('pages/Search.vue');

    expect($vy)->toContain("only: ['results', 'nextCursor']")
        ->toContain('[...rows.value, ...response.props.results]')
        ->toContain('v-if="cursor !== null"')
        ->toContain("t('search.show_more')");

    withoutVite();

    [$konto, $anvandare] = sokfilterKonto();
    $parm = sokfilterParm($konto);

    foreach (range(1, 51) as $nummer) {
        sokfilterItem($parm, sprintf('Impeller %02d', $nummer));
    }

    $forsta = actingAs($anvandare)->get('/search?q=Impeller');

    $forsta->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('total', 51)
        ->has('results', 50)
        ->whereNot('nextCursor', null)
    );

    /** @var array{nextCursor: string|null} $proppar */
    $proppar = $forsta->inertiaProps();

    $andra = actingAs($anvandare)->get('/search?q=Impeller&cursor='.urlencode((string) $proppar['nextCursor']));

    $andra->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('results', 1)
        ->where('nextCursor', null)
    );
});

/*
 * Klart när: under `lg:` är kolumnen en stängd panel; 375 px bred skärm har
 * ingen horisontell rullning.
 *
 * Panelen är webbläsarens `<details>` utan `open`, och den bär en rad som
 * säger vad som är valt. Den globala regeln mot `overflow-x` prövas av
 * GenomgangTest; här prövas att layouten ställer kolumnen till vänster över
 * `lg:` och fäller ihop den under.
 */
it('står till vänster på skrivbordet och i en stängd panel under lg', function () {
    $vy = sokfilterKod('pages/Search.vue');

    expect($vy)->toContain('lg:grid-cols-[16rem_1fr]')
        ->toContain('lg:block')
        ->toContain('lg:hidden')
        ->toContain('<details')
        ->toContain('filterSummary');

    // Panelen är stängd som förval: öppningstaggen bär inget `open`.
    preg_match('/<details\b[^>]*>/', $vy, $tagg);

    expect($tagg[0] ?? '')->not->toBe('')
        ->and($tagg[0])->not->toMatch('/\bopen\b/')
        ->and($tagg[0])->toMatch('/\blg:hidden\b/');

    // 44 px träffytor på rad och val.
    $kolumn = sokfilterKod('components/SearchFilterColumn.vue');
    $vyRad = substr($vy, (int) strpos($vy, '<summary'), 200);

    expect($vyRad)->toContain('min-h-11')
        ->and(substr_count($kolumn, 'min-h-11'))->toBeGreaterThanOrEqual(2);

    // Kolumnen ritas i alla tre lägena: båda instanserna står före
    // träffgrenen, som är den enda som är villkorad av `q`.
    $gren = (int) strpos($vy, '<template v-if="q !== null">');

    expect(substr_count($vy, '<SearchFilterColumn'))->toBe(2)
        ->and((int) strpos($vy, '<SearchFilterColumn'))->toBeLessThan($gren);
});

/*
 * Klart när: inga nya strängar står i JavaScript — nycklarna finns under
 * `search.*` i lang/en/ui.php och är inte tomma.
 */
it('har de nya nycklarna under search.filter i ui.php', function () {
    $en = require lang_path('en/ui.php');

    $nycklar = [
        'heading',
        'scope',
        'scope_all',
        'scope_owned',
        'scope_shared',
        'containers',
        'filter_containers',
        'filter_containers_placeholder',
        'summary_all',
        'summary_owned',
        'summary_shared',
        'summary_selected',
    ];

    foreach ($nycklar as $nyckel) {
        expect($en['search']['filter'][$nyckel] ?? null)->not->toBeNull("search.filter.{$nyckel} saknas")
            ->and(trim((string) $en['search']['filter'][$nyckel]))->not->toBe('', "search.filter.{$nyckel} är tom");
    }

    expect($en['search']['show_more'] ?? null)->not->toBeNull();
});

/*
 * Issue 656 · Klart när: kolumnen visar kategorier och taggar ur `taxonomy`
 * under containrarna, och ett val skickar `category` eller `tags[]` med
 * övriga filter och `q` kvar (ADR-0121 § 5).
 *
 * Ett val skickar direkt: ingen Apply-knapp, och grupperna ritas inte när
 * listan är tom.
 */
it('visar kategori och taggar ur taxonomy och skickar dem med filtren', function () {
    $kolumn = sokfilterKod('components/SearchFilterColumn.vue');

    expect($kolumn)->toContain("t('search.filter.category')")
        ->toContain("t('search.filter.category_all')")
        ->toContain("t('search.filter.tags')")
        // Grupperna ritas bara när alternativen finns.
        ->toContain('v-if="taxonomy.categories.length > 0"')
        ->toContain('v-if="taxonomy.tags.length > 0"')
        // Taggarna i väljaren orörd, kategorin i en vanlig väljare.
        ->toContain('<TaxonomyPicker')
        ->toContain('mode="multiple"')
        // Valet skickar direkt, med q, omfång, urval och det andra filtret.
        ->toContain("params.append('tags[]', name)")
        ->toContain("params.set('category', category.value)")
        ->toContain("params.set('q', props.q)")
        ->toContain("params.set('scope', scope.value)")
        ->toContain("params.append('container[]', value)");

    // Ingen Apply-knapp, och ett val lägger till en historikpost: `replace`
    // hör bara sidans fält.
    expect($kolumn)->not->toContain("t('search.filter.apply')");
    expect($kolumn)->not->toContain('replace: true');
});

/*
 * Klart när: servern skickar namnen kolumnen ritar, och ett val av kategori
 * eller tagg smalnar av träffarna med `q` kvar. Applikationen ändras inte av
 * den här issuen; provet låser kontraktet vyn bygger på.
 */
it('bär taxonomy-namnen och filtrerar på dem med q kvar', function () {
    withoutVite();

    [$konto, $anvandare] = sokfilterKonto();
    $parm = sokfilterParm($konto);
    $annan = sokfilterParm($konto);

    $tagg = Tag::factory()->for($parm, 'container')->create(['name' => 'Garanti']);
    $kategori = Category::factory()->for($parm, 'container')->create(['name' => 'Motor']);

    $traff = sokfilterItem($parm, 'Impellern motor');
    $traff->category_id = $kategori->id;
    $traff->save();
    $traff->tags()->attach([$tagg->id]);

    sokfilterItem($parm, 'Impellern utan tagg');
    sokfilterItem($annan, 'Impellern annan');

    // Utgångsläget bär alternativen redan: kolumnen ritas innan någon fråga
    // körts.
    actingAs($anvandare)->get('/search')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('taxonomy.tags', ['Garanti'])
        ->where('taxonomy.categories', ['Motor'])
    );

    $svar = actingAs($anvandare)->get('/search?'.http_build_query([
        'q' => 'Impellern',
        'tags' => ['Garanti'],
        'category' => 'Motor',
    ]));

    $svar->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('q', 'Impellern')
        ->has('results', 1)
        ->where('results.0.name', 'Impellern motor')
    );
});

/*
 * Klart när: chipsen visar omfånget och de valda containrarna, och *Clear
 * filters* tömmer både sidan och det sparade (issue 2198 · ADR-0121 § 7).
 *
 * Chipset ritas ur `filter.containers`, som är serverns eko av det som
 * faktiskt gällde — en sparad container som föll bort syns därför inte.
 * *Clear filters* bär `scope=all` i adressen, och då skriver servern `NULL`;
 * `q` följer med, så sökordet står kvar.
 */
it('visar chips för omfång och urval med Clear filters som tömmer det sparade', function () {
    $vy = sokfilterKod('pages/Search.vue');

    expect($vy)->toContain('v-if="filtersActive"')
        ->toContain("t('search.filter.clear_filters')")
        ->toContain(':href="clearFiltersHref"')
        ->toContain("'/search?scope=all'")
        ->toContain('encodeURIComponent(props.q)')
        // Omfångschipen använder samma ord som radioknapparna, och
        // containerchipsen bär containerns namn ur `containers`.
        ->toContain('t(`search.filter.scope_${filter.scope}`)')
        ->toContain('props.filter.containers.map((ulid) =>');

    $en = require lang_path('en/ui.php');

    expect($en['search']['filter']['clear_filters'] ?? null)->not->toBeNull()
        ->and(trim((string) $en['search']['filter']['clear_filters']))->not->toBe('');
});

/*
 * Klart när: sidans fält får fokus när sidan öppnas med ett urval men utan
 * sökord (ADR-0121 § 8).
 *
 * Fältet ritas av SearchField, som ligger utanför issuen. Sidan fokuserar
 * det genom fältets id (`search-page-q`) i stället för att ändra
 * komponenten, och bara i det läge kravet gäller.
 */
it('fokuserar sidans fält när ett urval öppnas utan sökord', function () {
    $vy = sokfilterKod('pages/Search.vue');

    expect($vy)->toContain('onMounted')
        ->toContain("document.getElementById('search-page-q')")
        ->toContain('?.focus()')
        ->toContain('props.q === null && props.filter.containers.length > 0');
});
