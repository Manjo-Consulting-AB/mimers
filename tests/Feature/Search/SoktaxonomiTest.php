<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2195 · M135 · Sökningens omfång och filter — kategori och taggar på
 * namn över containrar. Se [[ADR-0121 Sökningens omfång och filter]] § 5,
 * App\Actions\Item\ResolveTaxonomyByName och
 * App\Http\Controllers\SearchController.
 *
 * **Kollationsglappet, med flit.** Jämförelsen på namn följer databasens
 * kollation och produktionskoden grenar inte på drivrutinen (ADR-0121 § 5).
 * `tag.name` bär `COLLATE NOCASE` även i sqlite (se migrationen), så
 * "garanti" matchar "Garanti" i båda miljöerna. `category.name` saknar den
 * collationen — sqlite jämför skiftlägeskänsligt där MariaDB jämför utan.
 * Proverna använder därför exakt skiftläge för kategorier; skillnaden är
 * känd och avsiktlig, inte något koden ska kompensera för.
 *
 * Hjälparna har prefixet `soktaxonomi` — Pest delar global namnrymd mellan
 * testfilerna.
 */

/**
 * Ett ägarkonto med en medlem i.
 *
 * @return array{0: Account, 1: User}
 */
function soktaxonomiKonto(): array
{
    $konto = Account::factory()->create();
    $anvandare = User::factory()->create();
    $konto->users()->attach($anvandare, ['role' => 'owner']);

    return [$konto, $anvandare];
}

/**
 * En container med ett bestämt namn, under $konto.
 */
function soktaxonomiParm(Account $konto, string $namn): Container
{
    return Container::factory()->for($konto, 'account')->create(['name' => $namn]);
}

/**
 * Ett item i containern, med ett namn som bär söktermen.
 */
function soktaxonomiItem(Container $container, string $namn, ?User $skapare = null, ?int $categoryId = null): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'category_id' => $categoryId,
        'created_by_user_id' => ($skapare ?? User::factory()->create())->id,
        'created_by_account_id' => $container->account_id,
    ]);
}

/**
 * En tagg med ett bestämt namn i containern.
 */
function soktaxonomiTagg(Container $container, string $namn): Tag
{
    return Tag::factory()->for($container, 'container')->create(['name' => $namn]);
}

/**
 * En kategori med ett bestämt namn i containern — rot när $foralder är null.
 */
function soktaxonomiKategori(Container $container, string $namn, ?Category $foralder = null): Category
{
    return Category::factory()->for($container, 'container')->create([
        'name' => $namn,
        'parent_id' => $foralder?->id,
    ]);
}

/**
 * En container-bred läsgrant — eller item-bred när $item ges.
 */
function soktaxonomiGrant(Container $container, User $mottagare, ?Item $item = null): ContainerAccess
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
 * Sökningens URL i samma form sidan skickar; `tags` blir `tags[]`.
 *
 * @param  array<string, mixed>  $parametrar
 */
function soktaxonomiUrl(string $q, array $parametrar = []): string
{
    return '/search?'.http_build_query(['q' => $q, ...$parametrar]);
}

/**
 * @return array<string, mixed>
 */
function soktaxonomiProps(TestResponse $svar): array
{
    return $svar->inertiaProps();
}

/**
 * Träffarnas namn ur svaret, i serverns ordning.
 *
 * @return list<string>
 */
function soktaxonomiNamn(TestResponse $svar): array
{
    /** @var list<array{name: string}> $rader */
    $rader = soktaxonomiProps($svar)['results'];

    return array_map(fn (array $rad): string => $rad['name'], $rader);
}

/**
 * Antalet frågor $anrop ställer, mätt efter ett omätt anrop.
 *
 * `app()->forgetScopedInstances()` först, som i SokomfangTest: ResolveItemScope
 * är `scoped` och memoiserar per request, men memon överlever mellan
 * HTTP-anropen i testsviten.
 */
function soktaxonomiFrågor(string $url): int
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
 * Klart när: `tags[]=Garanti` hittar items taggade *Garanti* i två olika
 * containrar, och två taggar ger bara items med båda. Samma ord i två
 * containrar är två rader — därför matchar namnet i varje container.
 */
it('filtrerar på taggnamn i två containrar och kombinerar flera taggar med OCH', function () {
    withoutVite();

    [$konto, $anvandare] = soktaxonomiKonto();
    viloGePro($konto);

    $alfa = soktaxonomiParm($konto, 'Alfa');
    $beta = soktaxonomiParm($konto, 'Beta');

    $garantiAlfa = soktaxonomiTagg($alfa, 'Garanti');
    $garantiBeta = soktaxonomiTagg($beta, 'Garanti');
    $kvittoAlfa = soktaxonomiTagg($alfa, 'Kvitto');
    $kvittoBeta = soktaxonomiTagg($beta, 'Kvitto');

    $badaAlfa = soktaxonomiItem($alfa, 'Impeller Alfa båda', $anvandare);
    $badaAlfa->tags()->attach([$garantiAlfa->id, $kvittoAlfa->id]);

    $baraGarantiAlfa = soktaxonomiItem($alfa, 'Impeller Alfa garanti', $anvandare);
    $baraGarantiAlfa->tags()->attach([$garantiAlfa->id]);

    $badaBeta = soktaxonomiItem($beta, 'Impeller Beta båda', $anvandare);
    $badaBeta->tags()->attach([$garantiBeta->id, $kvittoBeta->id]);

    $baraGarantiBeta = soktaxonomiItem($beta, 'Impeller Beta garanti', $anvandare);
    $baraGarantiBeta->tags()->attach([$garantiBeta->id]);

    $namn = fn (array $parametrar): array => soktaxonomiNamn(
        actingAs($anvandare)->get(soktaxonomiUrl('Impeller', $parametrar))->assertOk(),
    );

    expect($namn(['tags' => ['Garanti']]))->toBe([
        'Impeller Alfa båda',
        'Impeller Alfa garanti',
        'Impeller Beta båda',
        'Impeller Beta garanti',
    ]);

    expect($namn(['tags' => ['Garanti', 'Kvitto']]))->toBe([
        'Impeller Alfa båda',
        'Impeller Beta båda',
    ]);

    // Skiftläget följer databasens kollation: `tag.name` bär COLLATE NOCASE
    // även i sqlite, så "garanti" matchar "Garanti" i båda miljöerna.
    // Kategoriernas glapp står i filhuvudet.
    expect($namn(['tags' => ['garanti']]))->toBe($namn(['tags' => ['Garanti']]));
});

/*
 * Klart när: `category=Motor` hittar items i kategorin *Motor* och i dess
 * underkategorier, i varje container som har en *Motor*.
 */
it('filtrerar på kategorinamn med underkategorier i varje container', function () {
    withoutVite();

    [$konto, $anvandare] = soktaxonomiKonto();
    viloGePro($konto);

    $alfa = soktaxonomiParm($konto, 'Alfa');
    $motorAlfa = soktaxonomiKategori($alfa, 'Motor');
    $elAlfa = soktaxonomiKategori($alfa, 'El', $motorAlfa);
    $batteriAlfa = soktaxonomiKategori($alfa, 'Batteri', $elAlfa);

    soktaxonomiItem($alfa, 'Impeller Alfa batteri', $anvandare, $batteriAlfa->id);
    soktaxonomiItem($alfa, 'Impeller Alfa el', $anvandare, $elAlfa->id);
    soktaxonomiItem($alfa, 'Impeller Alfa motor', $anvandare, $motorAlfa->id);
    soktaxonomiItem($alfa, 'Impeller Alfa utan', $anvandare);

    $beta = soktaxonomiParm($konto, 'Beta');
    $motorBeta = soktaxonomiKategori($beta, 'Motor');
    $elBeta = soktaxonomiKategori($beta, 'El', $motorBeta);

    soktaxonomiItem($beta, 'Impeller Beta el', $anvandare, $elBeta->id);
    soktaxonomiItem($beta, 'Impeller Beta motor', $anvandare, $motorBeta->id);

    // En container som saknar en *Motor* bidrar med varken träff eller namn.
    $gamma = soktaxonomiParm($konto, 'Gamma');
    $segelGamma = soktaxonomiKategori($gamma, 'Segel');
    soktaxonomiItem($gamma, 'Impeller Gamma segel', $anvandare, $segelGamma->id);

    $namn = fn (array $parametrar): array => soktaxonomiNamn(
        actingAs($anvandare)->get(soktaxonomiUrl('Impeller', $parametrar))->assertOk(),
    );

    expect($namn(['category' => 'Motor']))->toBe([
        'Impeller Alfa batteri',
        'Impeller Alfa el',
        'Impeller Alfa motor',
        'Impeller Beta el',
        'Impeller Beta motor',
    ]);
});

/*
 * Klart när: `taxonomy` innehåller inga namn från en container användaren
 * inte når, och följer omfånget och urvalet. Mjukraderade taggar och
 * kategorier räknas inte.
 */
it('skickar alternativen ur omfånget och urvalet utan namn ur containrar man inte når', function () {
    withoutVite();

    [$konto, $anvandare] = soktaxonomiKonto();

    $egen = soktaxonomiParm($konto, 'Egen');
    soktaxonomiItem($egen, 'Impeller egen', $anvandare);
    soktaxonomiTagg($egen, 'Garanti');
    soktaxonomiTagg($egen, 'Motor');
    soktaxonomiKategori($egen, 'Motor');
    soktaxonomiKategori($egen, 'El');

    $borttagenTagg = soktaxonomiTagg($egen, 'Borttagen');
    $borttagenTagg->delete();
    $borttagenKategori = soktaxonomiKategori($egen, 'Borttagen');
    $borttagenKategori->delete();

    $delad = soktaxonomiParm(Account::factory()->create(), 'Delad');
    soktaxonomiGrant($delad, $anvandare);
    soktaxonomiTagg($delad, 'Garanti');
    soktaxonomiTagg($delad, 'Selar');
    soktaxonomiKategori($delad, 'Motor');
    soktaxonomiKategori($delad, 'Rigg');

    // En container under ett främmande konto som användaren inte når alls.
    $frammande = soktaxonomiParm(Account::factory()->create(), 'Frammande');
    soktaxonomiTagg($frammande, 'Hemlig');
    soktaxonomiKategori($frammande, 'Hemlig');

    $taxonomi = fn (array $parametrar): array => soktaxonomiProps(
        actingAs($anvandare)->get(soktaxonomiUrl('Impeller', $parametrar))->assertOk(),
    )['taxonomy'];

    // Sorterade och utan dubbletter — Garanti och Motor finns i två
    // containrar men blir ett alternativ var.
    expect($taxonomi([]))->toBe([
        'tags' => ['Garanti', 'Motor', 'Selar'],
        'categories' => ['El', 'Motor', 'Rigg'],
    ]);

    expect($taxonomi(['scope' => 'owned']))->toBe([
        'tags' => ['Garanti', 'Motor'],
        'categories' => ['El', 'Motor'],
    ]);

    expect($taxonomi(['scope' => 'shared']))->toBe([
        'tags' => ['Garanti', 'Selar'],
        'categories' => ['Motor', 'Rigg'],
    ]);

    expect($taxonomi(['container' => [$egen->ulid]]))->toBe([
        'tags' => ['Garanti', 'Motor'],
        'categories' => ['El', 'Motor'],
    ]);

    // Utgångsläget skickar samma alternativ: kolumnen och filtren ritas
    // innan någon fråga körts. Det sparade valet nollställs först — utan
    // filter i adressen läses det annars tillbaka (ADR-0121 § 7).
    $anvandare->search_filter = null;
    $anvandare->save();

    $utgangslage = soktaxonomiProps(actingAs($anvandare)->get('/search')->assertOk());

    expect($utgangslage['taxonomy'])->toBe([
        'tags' => ['Garanti', 'Motor', 'Selar'],
        'categories' => ['El', 'Motor', 'Rigg'],
    ]);
});

/*
 * Klart när: ett okänt namn ger inget fel och ingen träff från det filtret.
 */
it('ger inget fel och inga träffar för ett okänt namn', function () {
    withoutVite();

    [$konto, $anvandare] = soktaxonomiKonto();
    $container = soktaxonomiParm($konto, 'Pärmen');

    $tagg = soktaxonomiTagg($container, 'Garanti');
    $kategori = soktaxonomiKategori($container, 'Motor');
    $item = soktaxonomiItem($container, 'Impeller', $anvandare);
    $item->tags()->attach([$tagg->id]);

    $svaret = fn (array $parametrar): TestResponse => actingAs($anvandare)
        ->get(soktaxonomiUrl('Impeller', $parametrar))
        ->assertOk();

    expect(soktaxonomiNamn($svaret(['tags' => ['FinnsInte']])))->toBe([]);
    expect(soktaxonomiProps($svaret(['tags' => ['FinnsInte']]))['total'])->toBe(0);

    expect(soktaxonomiNamn($svaret(['category' => 'FinnsInte'])))->toBe([]);
    expect(soktaxonomiProps($svaret(['category' => 'FinnsInte']))['total'])->toBe(0);

    // Ett känt och ett okänt namn kombineras med OCH: det okända filtret
    // kan aldrig matcha, alltså blir svaret tomt — men utan fel.
    expect(soktaxonomiNamn($svaret(['tags' => ['Garanti', 'FinnsInte']])))->toBe([]);

    // Det kända namnet ger fortfarande sin träff.
    expect(soktaxonomiNamn($svaret(['tags' => ['Garanti']])))->toBe(['Impeller']);
});

/*
 * Klart när: antalet per container och totalen följer kategori- och
 * taggfiltret. Antalet räknas med alla filter UTOM containerurvalet
 * (ADR-0121 § 3), och aldrig ur en container användaren inte når.
 */
it('låter antalet per container och totalen följa kategori- och taggfiltret', function () {
    withoutVite();

    [$konto, $anvandare] = soktaxonomiKonto();
    viloGePro($konto);

    $alfa = soktaxonomiParm($konto, 'Alfa');
    $garantiAlfa = soktaxonomiTagg($alfa, 'Garanti');
    $motorAlfa = soktaxonomiKategori($alfa, 'Motor');

    foreach (['Impeller Alfa ett', 'Impeller Alfa två'] as $namn) {
        $item = soktaxonomiItem($alfa, $namn, $anvandare, $motorAlfa->id);
        $item->tags()->attach([$garantiAlfa->id]);
    }

    soktaxonomiItem($alfa, 'Impeller Alfa utan', $anvandare);

    $beta = soktaxonomiParm($konto, 'Beta');
    $garantiBeta = soktaxonomiTagg($beta, 'Garanti');
    $motorBeta = soktaxonomiKategori($beta, 'Motor');

    $betaEtt = soktaxonomiItem($beta, 'Impeller Beta ett', $anvandare, $motorBeta->id);
    $betaEtt->tags()->attach([$garantiBeta->id]);

    soktaxonomiItem($beta, 'Impeller Beta två', $anvandare);

    // En nådd container utan träff står kvar med 0.
    soktaxonomiParm($konto, 'Gamma');

    $kolumn = function (array $parametrar) use ($anvandare): array {
        $props = soktaxonomiProps(actingAs($anvandare)->get(soktaxonomiUrl('Impeller', $parametrar))->assertOk());

        $rader = [];

        foreach ($props['containers'] as $rad) {
            $rader[$rad['name']] = $rad['count'];
        }

        return ['total' => $props['total'], 'kolumn' => $rader];
    };

    expect($kolumn(['tags' => ['Garanti']]))->toBe([
        'total' => 3,
        'kolumn' => ['Alfa' => 2, 'Beta' => 1, 'Gamma' => 0],
    ]);

    expect($kolumn(['category' => 'Motor']))->toBe([
        'total' => 3,
        'kolumn' => ['Alfa' => 2, 'Beta' => 1, 'Gamma' => 0],
    ]);

    // Containerurvalet smalnar totalen men lämnar kolumnens tal orörda:
    // talet säger var träffarna finns innan man kryssar i (§ 3).
    expect($kolumn(['tags' => ['Garanti'], 'container' => [$alfa->ulid]]))->toBe([
        'total' => 2,
        'kolumn' => ['Alfa' => 2, 'Beta' => 1, 'Gamma' => 0],
    ]);

    // Samma sak för kategorinamnet: urvalet gäller sidan och totalen, men
    // kolumnen räknar över hela omfånget. Kategorin *Motor* måste alltså
    // lösas i BETA också — annars blir Beta 0 trots sin träff, eftersom
    // urvalet bara löste *Motor* i Alfa.
    expect($kolumn(['category' => 'Motor', 'container' => [$alfa->ulid]]))->toBe([
        'total' => 2,
        'kolumn' => ['Alfa' => 2, 'Beta' => 1, 'Gamma' => 0],
    ]);
});

/*
 * Klart när: frågeantalet växer inte med antalet containrar — även med
 * kategori- och taggfilter. Uppslagen på namn är två frågor (alternativen)
 * plus en batchad trädvandring, aldrig en fråga per container.
 */
it('kostar samma antal frågor för 2 som för 20 containrar med taxonomifilter', function () {
    withoutVite();

    [$konto, $anvandare] = soktaxonomiKonto();
    viloGePro($konto);

    $bygg = function (string $prefix) use ($konto, $anvandare): void {
        $container = soktaxonomiParm($konto, $prefix);
        $tagg = soktaxonomiTagg($container, 'Garanti');
        $kategori = soktaxonomiKategori($container, 'Motor');

        $item = soktaxonomiItem($container, "Impeller {$prefix}", $anvandare, $kategori->id);
        $item->tags()->attach([$tagg->id]);
    };

    $bygg('Ett');
    $bygg('Två');

    // Frys tiden så UpdateLastActiveAt skriver deterministiskt (issue 80).
    Carbon::setTestNow(now());

    actingAs($anvandare);

    $url = soktaxonomiUrl('Impeller', ['tags' => ['Garanti'], 'category' => 'Motor']);

    expect(soktaxonomiProps(get($url))['total'])->toBe(2);
    $medFåContainrar = soktaxonomiFrågor($url);

    foreach (range(1, 18) as $i) {
        $bygg(sprintf('Extra %02d', $i));
    }

    expect(soktaxonomiProps(get($url))['total'])->toBe(20);
    $medMångaContainrar = soktaxonomiFrågor($url);

    expect($medMångaContainrar)->toBe($medFåContainrar);

    Carbon::setTestNow();
});
