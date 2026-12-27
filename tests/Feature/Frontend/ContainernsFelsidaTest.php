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
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2889 · 404-sidan för en container i webben. Se
 * App\Actions\Container\DescribeMissingContainer och bootstrap/app.php:s
 * respond().
 */

beforeEach(function () {
    withoutVite();
    config(['app.debug' => false]);
});

/** Ett konto, dess ägare, en container och ett objekt med kända namn. */
function containerfelsidaKontext(): array
{
    [$konto, $ägare] = kontoMedMedlem();
    $container = Container::factory()->for($konto, 'account')->create(['name' => 'Hemligbaten']);
    $objekt = Item::factory()->for($container, 'container')->create([
        'name' => 'Hemligmotorn',
        'created_by_user_id' => $ägare->id,
        'created_by_account_id' => $konto->id,
    ]);

    return [$ägare, $container, $objekt, $konto];
}

/** En mottagare utanför ägarkontot med en grant på hela containern. */
function containerfelsidaMottagare(Container $container): User
{
    $mottagare = User::factory()->create();

    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'grantee_type' => 'user',
        'grantee_id' => $mottagare->id,
        'level' => 'delete',
        'kind' => 'guest',
        'granted_by_user_id' => User::factory()->create()->id,
    ]);

    return $mottagare;
}

/* Inertias delade proppar töms så att varje begäran får sina egna. */
function containerfelsidaHämta(User $användare, string $adress): TestResponse
{
    Inertia::flushShared();

    return actingAs($användare)->get($adress);
}

/** Båda adresserna sidan gäller: containern och ett objekt i den. */
function containerfelsidaAdresser(string $containerUlid, string $objektUlid): array
{
    return ["/containers/{$containerUlid}", "/containers/{$containerUlid}/items/{$objektUlid}"];
}

function containerfelsidaUtanUppgift(TestResponse $svar): void
{
    $svar->assertNotFound()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Error')
        ->where('status', 404)
        ->where('missingContainer.trashed', null));

    expect($svar->getContent())
        ->not->toContain('Hemligbaten')
        ->not->toContain('Hemligmotorn');
}

it('ger ägarkontots medlem namn och datum för en container i papperskorgen', function () {
    [$ägare, $container, $objekt] = containerfelsidaKontext();
    $container->delete();
    $raderad = Container::withTrashed()->findOrFail($container->id);

    foreach (containerfelsidaAdresser($container->ulid, $objekt->ulid) as $adress) {
        containerfelsidaHämta($ägare, $adress)
            ->assertNotFound()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Error')
                ->where('missingContainer.trashed', [
                    'ulid' => $container->ulid,
                    'name' => 'Hemligbaten',
                    'deleted_at' => $raderad->deleted_at->toIso8601String(),
                ]));
    }
});

it('öppnar den återställda containern när open är satt', function () {
    [$ägare, $container] = containerfelsidaKontext();
    $container->delete();

    actingAs($ägare)
        ->post('/trash/restore', ['type' => 'container', 'ulid' => $container->ulid, 'open' => true])
        ->assertRedirect(route('containers.show', $container->ulid))
        ->assertSessionHas('status', 'container-restored');

    containerfelsidaHämta($ägare, "/containers/{$container->ulid}")->assertOk();
});

it('leder till papperskorgen med filtret kvar utan open', function (array $extra) {
    [$ägare, $container] = containerfelsidaKontext();
    $container->delete();

    actingAs($ägare)
        ->post('/trash/restore?type=container', ['type' => 'container', 'ulid' => $container->ulid] + $extra)
        ->assertRedirect('/trash?type=container');
})->with([
    'utelämnat' => [[]],
    'falskt' => [['open' => false]],
]);

it('bryr sig inte om open för annat än en container', function () {
    [$ägare, , $objekt] = containerfelsidaKontext();
    $objekt->delete();

    actingAs($ägare)
        ->post('/trash/restore', ['type' => 'item', 'ulid' => $objekt->ulid, 'open' => true])
        ->assertRedirect('/trash');
});

it('säger inget till den som bara hade containern delad med sig', function () {
    [, $container, $objekt] = containerfelsidaKontext();
    $mottagare = containerfelsidaMottagare($container);
    $container->delete();

    foreach (containerfelsidaAdresser($container->ulid, $objekt->ulid) as $adress) {
        containerfelsidaUtanUppgift(containerfelsidaHämta($mottagare, $adress));
    }
});

it('ger den utan åtkomst samma svar för levande, raderad och aldrig skapad container', function () {
    [, $container, $objekt, $konto] = containerfelsidaKontext();
    $raderad = Container::factory()->for($konto, 'account')->create(['name' => 'Hemligbaten']);
    $raderad->delete();
    [, $främling] = kontoMedMedlem();

    foreach ([$container->ulid, $raderad->ulid, (string) Str::ulid()] as $ulid) {
        foreach (containerfelsidaAdresser($ulid, $objekt->ulid) as $adress) {
            containerfelsidaUtanUppgift(containerfelsidaHämta($främling, $adress));
        }
    }
});

it('säger inget när tiden i papperskorgen har gått ut', function () {
    [$ägare, $container] = containerfelsidaKontext();
    $container->delete();
    Container::withTrashed()->whereKey($container->id)->update([
        'deleted_at' => now()->subDays((int) config('files.trash_retention_days') + 1),
    ]);

    containerfelsidaUtanUppgift(containerfelsidaHämta($ägare, "/containers/{$container->ulid}"));
});

it('säger inget när ägarkontot är fryst', function () {
    [$ägare, $container, , $konto] = containerfelsidaKontext();
    $container->delete();
    $konto->forceFill(['status' => 'read_only'])->save();

    containerfelsidaUtanUppgift(containerfelsidaHämta($ägare, "/containers/{$container->ulid}"));
});

it('leder en gäst till inloggningen', function () {
    [, $container] = containerfelsidaKontext();
    $container->delete();

    get("/containers/{$container->ulid}")->assertRedirect('/login');
});

it('har containersidans texter ordagrant på båda språken', function (string $språk, array $texter) {
    expect(trans('ui.error.missing_container', [], $språk))->toBe($texter);
})->with([
    'engelska' => ['en', [
        'heading' => "We can't find this container.",
        'body' => "It no longer exists, or you don't have access to it.",
        'trashed_heading' => ':name is in the trash.',
        'trashed_body' => 'It was deleted on :date. Restore it and the items in it come back too.',
        'restore' => 'Restore',
    ]],
    'svenska' => ['sv', [
        'heading' => 'Vi hittar inte den här containern.',
        'body' => 'Den finns inte längre, eller så har du inte åtkomst till den.',
        'trashed_heading' => ':name ligger i papperskorgen.',
        'trashed_body' => 'Den togs bort :date. Återställ den, så kommer objekten i den också tillbaka.',
        'restore' => 'Återställ',
    ]],
]);

/* Källkodsprov: sidan ritas i klienten. */
it('ritar återställningsknappen bara när containern ligger i papperskorgen', function () {
    $kod = File::get(resource_path('js/pages/Error.vue'));
    $mall = substr($kod, (int) strpos($kod, '<template>'));
    $start = (int) strpos($mall, 'v-else-if="notFound && trashedContainer"');
    $slut = (int) strpos($mall, 'v-else-if="notFound && missingItem"');
    $gren = substr($mall, $start, $slut - $start);

    expect($start)->toBeGreaterThan(0);
    expect($gren)->toContain("t('error.missing_container.restore')")
        ->toContain(':pending="restoring"')
        ->toContain('page.props.errors.trash');
    expect(substr_count($mall, 'error.missing_container.restore'))->toBe(1);
    expect($kod)->toContain("{ type: 'container', ulid: trashedContainer.value.ulid, open: true }");
});
