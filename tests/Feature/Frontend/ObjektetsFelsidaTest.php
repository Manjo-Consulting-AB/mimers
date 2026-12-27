<?php

use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2887 · 404-sidan för ett objekt i webben. Se
 * App\Actions\Item\DescribeMissingItem och bootstrap/app.php:s respond().
 *
 * Sidan får aldrig berätta att ett objekt finns för den som inte får se det:
 * de proven jämför svaren för levande, raderade och aldrig skapade objekt.
 */

beforeEach(function () {
    withoutVite();
    config(['app.debug' => false]);
});

/** Ett konto, dess ägare, en container och ett objekt med kända namn. */
function felsidaKontext(): array
{
    [$konto, $ägare] = kontoMedMedlem();
    $container = Container::factory()->for($konto, 'account')->create(['name' => 'Hemligbaten']);
    $objekt = Item::factory()->for($container, 'container')->create([
        'name' => 'Hemligmotorn',
        'created_by_user_id' => $ägare->id,
        'created_by_account_id' => $konto->id,
    ]);

    return [$ägare, $container, $objekt];
}

/** En mottagare utanför ägarkontot med en grant på just objektet. */
function felsidaMottagare(Container $container, Item $objekt, string $nivå): User
{
    $mottagare = User::factory()->create();

    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $objekt->id,
        'grantee_type' => 'user',
        'grantee_id' => $mottagare->id,
        'level' => $nivå,
        'kind' => 'guest',
        'granted_by_user_id' => User::factory()->create()->id,
    ]);

    return $mottagare;
}

/*
 * Appen återanvänds mellan begäranden i ett prov, och Inertias delade proppar
 * ligger kvar. De töms så att varje begäran får sina egna.
 */
function felsidaHämta(User $användare, string $containerUlid, string $objektUlid): TestResponse
{
    Inertia::flushShared();

    return actingAs($användare)->get("/containers/{$containerUlid}/items/{$objektUlid}");
}

function felsidaVäntar(TestResponse $svar, ?string $containerUlid, ?string $objektUlid): void
{
    $svar->assertNotFound()->assertInertia(function (AssertableInertia $page) use ($containerUlid, $objektUlid) {
        $page->component('Error')->where('status', 404);

        $containerUlid === null
            ? $page->where('missingItem.container', null)
            : $page->where('missingItem.container.ulid', $containerUlid);

        $objektUlid === null
            ? $page->where('missingItem.trashed', null)
            : $page->where('missingItem.trashed.ulid', $objektUlid);
    });
}

it('ger den som får radera objektet namnet och datumet för ett objekt i papperskorgen', function () {
    [$ägare, $container, $objekt] = felsidaKontext();
    $objekt->delete();

    felsidaHämta($ägare, $container->ulid, $objekt->ulid)
        ->assertNotFound()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Error')
            ->where('missingItem.container', ['ulid' => $container->ulid, 'name' => 'Hemligbaten'])
            ->where('missingItem.trashed', [
                'ulid' => $objekt->ulid,
                'name' => 'Hemligmotorn',
                'deleted_at' => $objekt->fresh()->deleted_at->toIso8601String(),
            ])
        );
});

it('ger en mottagare med delete på objektet samma uppgift', function () {
    [, $container, $objekt] = felsidaKontext();
    $mottagare = felsidaMottagare($container, $objekt, 'delete');
    $objekt->delete();

    felsidaVäntar(felsidaHämta($mottagare, $container->ulid, $objekt->ulid), $container->ulid, $objekt->ulid);
});

it('leder återställningen till objektets sida, som sedan svarar 200', function () {
    [$ägare, $container, $objekt] = felsidaKontext();
    $objekt->delete();
    $adress = "/containers/{$container->ulid}/items/{$objekt->ulid}";

    actingAs($ägare);
    from($adress)
        ->post("/containers/{$container->ulid}/trash/restore", ['type' => 'item', 'ulid' => $objekt->ulid])
        ->assertRedirect($adress);

    felsidaHämta($ägare, $container->ulid, $objekt->ulid)->assertOk();
});

it('säger inget om objektet till den som bara får läsa det', function () {
    [, $container, $objekt] = felsidaKontext();
    $läsare = felsidaMottagare($container, $objekt, 'read');
    $objekt->delete();

    $svar = felsidaHämta($läsare, $container->ulid, $objekt->ulid);

    felsidaVäntar($svar, $container->ulid, null);
    expect($svar->getContent())->not->toContain('Hemligmotorn');
});

it('ger den utan åtkomst till containern samma svar för levande, raderat och aldrig skapat objekt', function () {
    [, $container, $objekt] = felsidaKontext();
    $raderat = Item::factory()->for($container, 'container')->create(['name' => 'Hemligankaret']);
    $raderat->delete();
    [, $främling] = kontoMedMedlem();

    foreach ([$objekt->ulid, $raderat->ulid, (string) Str::ulid()] as $ulid) {
        $svar = felsidaHämta($främling, $container->ulid, $ulid);

        felsidaVäntar($svar, null, null);
        expect($svar->getContent())
            ->not->toContain('Hemligbaten')
            ->not->toContain('Hemligmotorn')
            ->not->toContain('Hemligankaret');
    }
});

it('ger en mottagare med begränsat omfång samma svar utanför det som för ett objekt som aldrig funnits', function () {
    [, $container, $objekt] = felsidaKontext();
    $mottagare = felsidaMottagare($container, $objekt, 'delete');
    $utanför = Item::factory()->for($container, 'container')->create(['name' => 'Hemligmasten']);
    $raderatUtanför = Item::factory()->for($container, 'container')->create(['name' => 'Hemligankaret']);
    $raderatUtanför->delete();

    foreach ([$utanför->ulid, $raderatUtanför->ulid, (string) Str::ulid()] as $ulid) {
        $svar = felsidaHämta($mottagare, $container->ulid, $ulid);

        felsidaVäntar($svar, $container->ulid, null);
        expect($svar->getContent())
            ->not->toContain('Hemligmasten')
            ->not->toContain('Hemligankaret');
    }
});

it('visar inte ett objekt vars tid i papperskorgen har gått ut', function () {
    [$ägare, $container, $objekt] = felsidaKontext();
    $objekt->delete();
    $objekt->forceFill(['deleted_at' => now()->subDays((int) config('files.trash_retention_days') + 1)])->saveQuietly();

    felsidaVäntar(felsidaHämta($ägare, $container->ulid, $objekt->ulid), $container->ulid, null);
});

it('ger båda fälten null när containern är raderad', function () {
    [$ägare, $container, $objekt] = felsidaKontext();
    $objekt->delete();
    $container->delete();

    felsidaVäntar(felsidaHämta($ägare, $container->ulid, $objekt->ulid), null, null);
});

it('leder en gäst till inloggningen', function () {
    [, $container, $objekt] = felsidaKontext();
    $objekt->delete();

    get("/containers/{$container->ulid}/items/{$objekt->ulid}")->assertRedirect('/login');
});

it('lämnar missingItem null på andra rutter', function () {
    [$ägare] = felsidaKontext();

    actingAs($ägare)->get('/containers/'.Str::ulid())
        ->assertNotFound()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('missingItem', null));
});

it('har objektsidans texter ordagrant på båda språken', function (string $språk, array $texter) {
    expect(trans('ui.error.missing_item', [], $språk))->toBe($texter);
})->with([
    'engelska' => ['en', [
        'heading' => "We can't find this item.",
        'body' => "It no longer exists, or you don't have access to it.",
        'trashed_heading' => ':name is in the trash.',
        'trashed_body' => 'It was deleted on :date. Restore it and everything is back where it was.',
        'restore' => 'Restore',
        'to_container' => 'Go to :name',
        'to_dashboard' => 'Go to the dashboard',
    ]],
    'svenska' => ['sv', [
        'heading' => 'Vi hittar inte det här objektet.',
        'body' => 'Det finns inte längre, eller så har du inte åtkomst till det.',
        'trashed_heading' => ':name ligger i papperskorgen.',
        'trashed_body' => 'Det togs bort :date. Återställ det, så är allt tillbaka där det var.',
        'restore' => 'Återställ',
        'to_container' => 'Gå till :name',
        'to_dashboard' => 'Gå till Start',
    ]],
]);

/* Källkodsprov: sidan ritas i klienten. */
it('ritar återställningsknappen bara när objektet ligger i papperskorgen', function () {
    $kod = File::get(resource_path('js/pages/Error.vue'));
    $mall = substr($kod, (int) strpos($kod, '<template>'));
    $start = (int) strpos($mall, '<template v-if="trashed">');
    $slut = (int) strpos($mall, '</template>', $start);
    $gren = substr($mall, $start, $slut - $start);

    expect($start)->toBeGreaterThan(0);
    expect($gren)->toContain("t('error.missing_item.restore')")
        ->toContain(':pending="restoring"')
        ->toContain('page.props.errors?.trash');
    expect(substr_count($mall, 'error.missing_item.restore'))->toBe(1);
    expect($kod)->toContain("{ type: 'item', ulid: trashed.value.ulid }")
        ->toContain('/trash/restore');
});
