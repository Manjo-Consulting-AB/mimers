<?php

use App\Models\Account;
use App\Models\Attachment;
use App\Models\Container;
use App\Models\Item;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\GettingStarted\Steps;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * M130 · #2124 · sidan `/getting-started`, se
 * App\Http\Controllers\GettingStartedController och [[ADR-0118
 * Kom igång-centret]] § 5, § 8 och § 9.
 *
 * Provet följer *Klart när*-listan i issuen: rekommendationen, framstegen, de
 * fyra avsnitten med texter och artiklar, att ett avsnitt med ett ofärdigt
 * steg är öppet och *Advanced* stängt, teasern för `connect_agent`, och
 * länken från `/help`.
 *
 * Hjälparna har prefixet `sida` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Ett konto med personen som enda medlem, och en plan om den inte är Free.
 *
 * @return array{0: Account, 1: User}
 */
function sidaKonto(string $plan = 'free'): array
{
    $konto = Account::factory()->create();
    $person = User::factory()->create();
    $konto->users()->attach($person, ['role' => 'owner']);

    if ($plan !== 'free') {
        Subscription::factory()
            ->for($konto)
            ->for(Plan::query()->where('code', $plan)->firstOrFail())
            ->create();
    }

    return [$konto, $person];
}

function sidaContainer(Account $konto): Container
{
    return Container::factory()->create(['account_id' => $konto->id]);
}

function sidaItem(Container $container, User $person): Item
{
    return Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $person->id,
        'created_by_account_id' => $container->account_id,
        'billed_account_id' => $container->account_id,
    ]);
}

function sidaBilaga(Item $item): Attachment
{
    return Attachment::factory()->for($item, 'item')->create([
        'kind' => 'document',
        'billed_account_id' => $item->container->account_id,
    ]);
}

/**
 * Sidans proppar.
 *
 * @return array<string, mixed>
 */
function sidaProppar(User $person): array
{
    return actingAs($person)->get('/getting-started')->assertOk()->inertiaProps();
}

/**
 * Steget med nyckeln `$nyckel` ur sidans `steps`-propp.
 *
 * @param  array<string, mixed>  $proppar
 * @return array{key: string, section: string, type: string, state: ?string, articles: list<array{id: string, title: string, html: string}>}
 */
function sidaSteg(array $proppar, string $nyckel): array
{
    foreach ($proppar['steps'] as $steg) {
        if ($steg['key'] === $nyckel) {
            return $steg;
        }
    }

    throw new RuntimeException("Steget {$nyckel} saknas i propparna.");
}

/**
 * Avsnittet med nyckeln `$nyckel` ur sidans `sections`-propp.
 *
 * @param  array<string, mixed>  $proppar
 * @return array{key: string, open: bool}
 */
function sidaAvsnitt(array $proppar, string $nyckel): array
{
    foreach ($proppar['sections'] as $avsnitt) {
        if ($avsnitt['key'] === $nyckel) {
            return $avsnitt;
        }
    }

    throw new RuntimeException("Avsnittet {$nyckel} saknas i propparna.");
}

it('kräver inloggning', function () {
    withoutVite();

    get('/getting-started')->assertRedirect('/login');
});

/*
 * Klart när: sidan visar rekommendationen, framstegen och de fyra avsnitten
 * med stegens texter och artiklar.
 */
it('visar rekommendationen, framstegen och de fyra avsnitten med artiklar', function () {
    withoutVite();

    [, $person] = sidaKonto();

    $proppar = sidaProppar($person);

    // Rekommendationen är det första ofärdiga steget i listans ordning.
    expect($proppar['progress'])->toBe([
        'recommended' => 'create_container',
        'completed' => 0,
        'total' => 7,
    ]);

    // Alla elva stegen, i listans ordning, med avsnitten i visningsordning.
    expect(array_column($proppar['steps'], 'key'))->toBe(array_column((new Steps)->all(), 'key'))
        ->and(array_values(array_unique(array_column($proppar['steps'], 'section'))))
        ->toBe(['basics', 'first_workspace', 'make_it_yours', 'advanced']);

    // Varje steg bär sina artiklar ritade: id, titel och HTML ur
    // hjälpcentrets rendering — inte en tom sträng.
    foreach ($proppar['steps'] as $steg) {
        expect($steg['articles'])->not->toBeEmpty("{$steg['key']} saknar artiklar");

        foreach ($steg['articles'] as $artikel) {
            expect($artikel['id'])->not->toBe('')
                ->and(trim($artikel['title']))->not->toBe('')
                ->and(trim($artikel['html']))->not->toBe('');
        }
    }

    // Ett `learn`-steg prövas inte och har inget läge; ett `do`-steg har ett.
    expect(sidaSteg($proppar, 'containers_and_items')['state'])->toBeNull()
        ->and(sidaSteg($proppar, 'create_container')['state'])->toBe('incomplete');
});

/*
 * Klart när: avsnitt med ett `incomplete`-steg är öppna från början och
 * *Advanced* är stängt.
 *
 * `open` räknas på servern ur lägena, per avsnitt. Ett `learn`-steg har inget
 * läge och är aldrig `incomplete`, så *The basics* — bara `learn`-steg — är
 * stängt. *Advanced* är stängt även när dess steg är ofärdiga (§ 8).
 */
it('öppnar avsnitt med incomplete-steg och stänger övriga', function () {
    withoutVite();

    [, $person] = sidaKonto();

    $proppar = sidaProppar($person);

    expect(sidaAvsnitt($proppar, 'basics')['open'])->toBeFalse()
        ->and(sidaAvsnitt($proppar, 'first_workspace')['open'])->toBeTrue()
        ->and(sidaAvsnitt($proppar, 'make_it_yours')['open'])->toBeTrue()
        ->and(sidaAvsnitt($proppar, 'advanced')['open'])->toBeFalse();
});

/*
 * Klart när: avsnittet stänger när dess `do`-steg är klara.
 *
 * `first_workspace` har tre `do`-steg och inget `learn`-steg; när alla tre är
 * klara finns inget `incomplete` kvar och avsnittet är stängt.
 */
it('stänger avsnittet när dess do-steg är klara', function () {
    withoutVite();

    [$konto, $person] = sidaKonto();
    $container = sidaContainer($konto);
    $item = sidaItem($container, $person);
    sidaBilaga($item);

    $proppar = sidaProppar($person);

    expect(sidaSteg($proppar, 'create_container')['state'])->toBe('complete')
        ->and(sidaSteg($proppar, 'add_item')['state'])->toBe('complete')
        ->and(sidaSteg($proppar, 'upload_document')['state'])->toBe('complete')
        ->and(sidaAvsnitt($proppar, 'first_workspace')['open'])->toBeFalse();
});

/*
 * Klart när: `connect_agent` visas som teaser med knapp till `/settings/plan`
 * på Free och som vanligt steg på Pro+.
 *
 * Läget kommer ur EvaluateProgress (§ 5): Free saknar MCP och steget är
 * `not_applicable`; Pro+ prövar det som alla andra `do`-steg.
 */
it('visar connect_agent som teaser på Free och som vanligt steg på Pro+', function () {
    withoutVite();

    [, $free] = sidaKonto();
    [, $pro] = sidaKonto('pro');

    $freeSteg = sidaSteg(sidaProppar($free), 'connect_agent');
    $proSteg = sidaSteg(sidaProppar($pro), 'connect_agent');

    expect($freeSteg['type'])->toBe('do')
        ->and($freeSteg['state'])->toBe('not_applicable')
        ->and($proSteg['state'])->toBe('incomplete');

    // Vyn ritar teasern med raden om Pro och knappen till planen.
    $vy = File::get(resource_path('js/pages/GettingStarted.vue'));

    expect($vy)->toContain("t('getting_started.requires_pro')")
        ->toContain("t('getting_started.upgrade')")
        ->toContain('href="/settings/plan"')
        ->toContain("step.state === 'not_applicable'");
});

/*
 * Klart när: *Show on dashboard* visar kortet igen.
 *
 * Beslut 4:s andra halva (§ 9): sidan bär kortets läge i `dashboardCard`, och
 * de två knapparna byter läget. `hidden` speglar raden i `dismissed_tip`, och
 * vyn knyter *Show on the dashboard* till det dolda läget (`DELETE`, raden
 * bort) och *Hide* till det synliga (`POST`, raden till).
 */
it('visar och döljer kortet från sidan', function () {
    withoutVite();

    [, $person] = sidaKonto();

    expect(sidaProppar($person)['dashboardCard'])->toBe(['hidden' => false]);

    actingAs($person)->post('/tips/getting_started/dismiss')->assertRedirect();

    expect(sidaProppar($person)['dashboardCard'])->toBe(['hidden' => true]);

    actingAs($person)->delete('/tips/getting_started/dismiss')->assertRedirect();

    expect(sidaProppar($person)['dashboardCard'])->toBe(['hidden' => false]);

    $vy = File::get(resource_path('js/pages/GettingStarted.vue'));

    expect($vy)
        ->toMatch('/v-if="props\.dashboardCard\.hidden"[^>]*@click="showCard"\s*>\s*\{\{ t\(\'getting_started\.show_on_dashboard\'\) \}\}/s')
        ->toMatch('/v-else[^>]*@click="hideCard"\s*>\s*\{\{ t\(\'getting_started\.hide\'\) \}\}/s')
        ->toMatch('/function showCard\(\)\s*\{\s*router\.delete\(\'\/tips\/getting_started\/dismiss\'/s')
        ->toMatch('/function hideCard\(\)\s*\{\s*router\.post\(/s');
});

/*
 * Klart när: sidan ritar artiklarna som hjälpcentret gör.
 *
 * Servern skickar HTML; vyn skriver den med `v-html`, samma undantag som
 * hjälpsidorna. En tom artikel renderas inte alls.
 */
it('ritar artiklarnas HTML med v-html', function () {
    $vy = File::get(resource_path('js/pages/GettingStarted.vue'));

    expect($vy)->toContain('v-if="article.html"')
        ->toContain('v-html="article.html"')
        // Avsnitten fälls ut med serverns startläge; stegen fälls ut för sig
        // och är stängda från början.
        ->toContain('<details')
        ->toContain(':open="section.open"')
        // Flexraden tar bort webbläsarens markör, så pilen ritas själv i båda
        // nivåerna och roterar när raden är öppen.
        ->toContain('group-open/section:rotate-180')
        ->toContain('group-open/step:rotate-180');
});

/*
 * Klart när: `/help` länkar till `/getting-started`.
 *
 * Länken står överst och döljs aldrig (ADR-0118 § 8). Den bär centrets egen
 * rubrik och undertitel.
 */
it('länkar från /help till /getting-started', function () {
    $vy = File::get(resource_path('js/pages/Help.vue'));

    expect($vy)->toContain('href="/getting-started"')
        ->toContain("t('getting_started.title')")
        ->toContain("t('getting_started.subtitle')");
});
