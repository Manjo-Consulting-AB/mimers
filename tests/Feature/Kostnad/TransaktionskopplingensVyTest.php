<?php

use App\Actions\Transaction\SyncTransactionAttachments;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * Issue 573 · M114 Bilagor på transaktioner — kopplingen på ytan. Se
 * [[ADR-0109 Bilagor på transaktioner]] § Riktning 12.
 *
 * Serverns del: raderna på itemets flik *Finances*, containerns sida och
 * `/finances` bär bilagorna, bilagans transaktioner står på itemets
 * bilageflik och containerns *Documents*, papperskorgen faller bort, och
 * antalet frågor växer inte med antalet rader. Det som bara går att avgöra ur
 * källkoden — vilken yta som öppnar visaren, länkarnas adress och texterna —
 * ligger i tests/Feature/Frontend/TransaktionensBilagorTest.php.
 *
 * Hjälparna har prefixet `tkvy` — Pest lägger alla testfiler i samma namnrymd
 * när hela sviten körs.
 */

/**
 * Ett konto, en ägare, en container och ett item.
 *
 * @return array{0: Account, 1: User, 2: Container, 3: Item}
 */
function tkvyMiljo(): array
{
    [$account, $user] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    return [$account, $user, $container, $item];
}

/**
 * En levande itembilaga på $item.
 *
 * @param  array<string, mixed>  $attribut
 */
function tkvyBilaga(Item $item, Account $account, User $user, array $attribut = []): Attachment
{
    return Attachment::factory()->for($item, 'item')->create(array_merge([
        'uploaded_by_user_id' => $user->id,
        'billed_account_id' => $account->id,
    ], $attribut));
}

/**
 * En transaktion på $item med angivna bilagor kopplade genom den riktiga
 * actionen, så provet rör samma väg som skrivningen.
 *
 * @param  list<Attachment>  $bilagor
 * @param  array<string, mixed>  $attribut
 */
function tkvyTransaktion(Container $container, Item $item, array $bilagor = [], array $attribut = []): ItemTransaction
{
    $rad = ItemTransaction::factory()->for($item, 'item')->create(array_merge([
        'container_id' => $container->id,
    ], $attribut));

    if ($bilagor !== []) {
        app(SyncTransactionAttachments::class)->handle($rad, array_map(
            static fn (Attachment $bilaga): string => $bilaga->ulid,
            $bilagor,
        ));
    }

    return $rad;
}

/**
 * Bilagornas form på raden, så jämförelsen blir läsbar.
 *
 * @return list<array{ulid: string, filename: string, kind: string}>
 */
function tkvyBilageform(Attachment ...$bilagor): array
{
    return array_map(static fn (Attachment $bilaga): array => [
        'ulid' => $bilaga->ulid,
        'filename' => $bilaga->filename,
        'kind' => $bilaga->kind,
    ], $bilagor);
}

/**
 * Itemets flik *Finances*.
 */
function tkvyItemUrl(Container $container, Item $item): string
{
    return "/containers/{$container->ulid}/items/{$item->ulid}?tab=costs";
}

/*
 * Klart när: en transaktion med två bilagor visar båda filnamnen på itemets
 * flik, på containerns sida och på `/finances`, och en transaktion utan
 * bilagor bär en tom lista.
 */
it('bär transaktionens bilagor på itemets flik, containerns sida och /finances', function () {
    withoutVite();

    [$account, $user, $container, $item] = tkvyMiljo();

    $zeta = tkvyBilaga($item, $account, $user, ['filename' => 'zeta.pdf', 'kind' => 'document']);
    $alfa = tkvyBilaga($item, $account, $user, ['filename' => 'alfa.png', 'kind' => 'image']);

    $med = tkvyTransaktion($container, $item, [$zeta, $alfa], ['description' => 'Vinterplats']);
    $utan = tkvyTransaktion($container, $item, [], ['description' => 'Service']);

    // Tryckningen är filnamnets ordning, inte kopplingens.
    $förväntat = tkvyBilageform($alfa, $zeta);

    // Containerns sida.
    $kostnader = actingAs($user)->get("/containers/{$container->ulid}/costs")->assertOk()->inertiaProps();
    $rader = collect($kostnader['rows']['data']);

    expect($rader->firstWhere('ulid', $med->ulid)['attachments'])->toBe($förväntat)
        ->and($rader->firstWhere('ulid', $utan->ulid)['attachments'])->toBe([]);

    // Itemets flik.
    $itemets = actingAs($user)->get(tkvyItemUrl($container, $item))->assertOk()->inertiaProps();
    $kostnadsrader = collect($itemets['costs']);

    expect($kostnadsrader->firstWhere('ulid', $med->ulid)['attachments'])->toBe($förväntat)
        ->and($kostnadsrader->firstWhere('ulid', $utan->ulid)['attachments'])->toBe([]);

    // /finances.
    $finanser = actingAs($user)->get('/finances')->assertOk()->inertiaProps();
    $finansrader = collect($finanser['rows']['data']);

    expect($finansrader->firstWhere('ulid', $med->ulid)['attachments'])->toBe($förväntat)
        ->and($finansrader->firstWhere('ulid', $utan->ulid)['attachments'])->toBe([]);
});

/*
 * Klart när: en bilaga i papperskorgen syns inte under transaktionen.
 */
it('visar inte en bilaga i papperskorgen under transaktionen', function () {
    withoutVite();

    [$account, $user, $container, $item] = tkvyMiljo();

    $levande = tkvyBilaga($item, $account, $user, ['filename' => 'levande.pdf']);
    $borta = tkvyBilaga($item, $account, $user, ['filename' => 'borta.pdf']);

    $rad = tkvyTransaktion($container, $item, [$levande, $borta]);

    $borta->delete();

    $förväntat = tkvyBilageform($levande);

    $kostnader = actingAs($user)->get("/containers/{$container->ulid}/costs")->assertOk()->inertiaProps();

    expect(collect($kostnader['rows']['data'])->firstWhere('ulid', $rad->ulid)['attachments'])->toBe($förväntat);

    $itemets = actingAs($user)->get(tkvyItemUrl($container, $item))->assertOk()->inertiaProps();

    expect(collect($itemets['costs'])->firstWhere('ulid', $rad->ulid)['attachments'])->toBe($förväntat);

    $finanser = actingAs($user)->get('/finances')->assertOk()->inertiaProps();

    expect(collect($finanser['rows']['data'])->firstWhere('ulid', $rad->ulid)['attachments'])->toBe($förväntat);
});

/*
 * Klart när: bilagefliken och containerns *Documents* bär bilagans
 * transaktioner med beskrivning, datum och belopp.
 */
it('bär bilagans transaktioner på itemets bilageflik och containerns Documents', function () {
    withoutVite();

    [$account, $user, $container, $item] = tkvyMiljo();

    $bilaga = tkvyBilaga($item, $account, $user, ['filename' => 'kvitto.pdf']);

    $senare = tkvyTransaktion($container, $item, [$bilaga], [
        'description' => 'Januari',
        'incurred_on' => '2026-01-20',
        'amount' => 25000,
        'currency' => 'EUR',
        'kind' => 'expense',
    ]);
    $tidigare = tkvyTransaktion($container, $item, [$bilaga], [
        'description' => 'December',
        'incurred_on' => '2025-12-03',
        'amount' => 12050,
        'currency' => 'EUR',
        'kind' => 'expense',
    ]);

    $förväntat = [
        [
            'ulid' => $tidigare->ulid,
            'kind' => 'expense',
            'incurred_on' => '2025-12-03',
            'amount' => 12050,
            'currency' => 'EUR',
            'description' => 'December',
            // Kartan över beskrivningens itemlänkar (M134 · issue 651 ·
            // ADR-0120 § 4): tom när raden inte länkar.
            'item_links' => [],
        ],
        [
            'ulid' => $senare->ulid,
            'kind' => 'expense',
            'incurred_on' => '2026-01-20',
            'amount' => 25000,
            'currency' => 'EUR',
            'description' => 'Januari',
            'item_links' => [],
        ],
    ];

    // Itemets bilageflik får bilagorna ur detaljvyns propp.
    $itemets = actingAs($user)->get("/containers/{$container->ulid}/items/{$item->ulid}")->assertOk()->inertiaProps();
    $bilagerad = collect($itemets['attachments'])->firstWhere('ulid', $bilaga->ulid);

    expect($bilagerad['transactions'])->toBe($förväntat);

    // Containerns *Documents* bygger sina rader ur samma resurs.
    $dokument = actingAs($user)->get("/containers/{$container->ulid}/documents")->assertOk()->inertiaProps();
    $rad = collect($dokument['attachments']['data'])->firstWhere('ulid', $bilaga->ulid);

    expect($rad['transactions'])->toBe($förväntat);
});

/*
 * Klart när: containerns sida, `/finances`, itemets flik och containerns
 * *Documents* ställer lika många frågor med tio rader som med en.
 *
 * Formen är BilagevisningTests: jämförelsepunkten är EN rad och inte noll,
 * tiden är fryst så `last_active_at` skrivs deterministiskt, och den första
 * besökningen värmer sessionen.
 */
it('ställer lika många frågor med tio rader som med en på containerns sida', function () {
    withoutVite();

    [$account, $user, $container, $item] = tkvyMiljo();

    $första = tkvyBilaga($item, $account, $user, ['filename' => 'forsta.pdf']);
    tkvyTransaktion($container, $item, [$första]);

    Carbon::setTestNow(now());

    $url = "/containers/{$container->ulid}/costs";

    actingAs($user)->get($url)->assertOk();

    $antal = 0;

    DB::listen(function ($query) use (&$antal) {
        if (! str_contains($query->sql, 'last_active_at')) {
            $antal++;
        }
    });

    $antal = 0;
    actingAs($user)->get($url)->assertOk();
    $medEn = $antal;

    foreach (range(2, 10) as $nummer) {
        $bilaga = tkvyBilaga($item, $account, $user, ['filename' => "fil-{$nummer}.pdf"]);
        tkvyTransaktion($container, $item, [$bilaga]);
    }

    $antal = 0;
    actingAs($user)->get($url)->assertOk();
    $medTio = $antal;

    expect($medTio)->toBe($medEn);

    Carbon::setTestNow();
});

it('ställer lika många frågor med tio rader som med en på /finances', function () {
    withoutVite();

    [$account, $user, $container, $item] = tkvyMiljo();

    $första = tkvyBilaga($item, $account, $user, ['filename' => 'forsta.pdf']);
    tkvyTransaktion($container, $item, [$första]);

    Carbon::setTestNow(now());

    actingAs($user)->get('/finances')->assertOk();

    $antal = 0;

    DB::listen(function ($query) use (&$antal) {
        if (! str_contains($query->sql, 'last_active_at')) {
            $antal++;
        }
    });

    $antal = 0;
    actingAs($user)->get('/finances')->assertOk();
    $medEn = $antal;

    foreach (range(2, 10) as $nummer) {
        $bilaga = tkvyBilaga($item, $account, $user, ['filename' => "fil-{$nummer}.pdf"]);
        tkvyTransaktion($container, $item, [$bilaga]);
    }

    $antal = 0;
    actingAs($user)->get('/finances')->assertOk();
    $medTio = $antal;

    expect($medTio)->toBe($medEn);

    Carbon::setTestNow();
});

it('ställer lika många frågor med tio rader som med en på itemets flik', function () {
    withoutVite();

    [$account, $user, $container, $item] = tkvyMiljo();

    $första = tkvyBilaga($item, $account, $user, ['filename' => 'forsta.pdf']);
    tkvyTransaktion($container, $item, [$första]);

    Carbon::setTestNow(now());

    $url = tkvyItemUrl($container, $item);

    actingAs($user)->get($url)->assertOk();

    $antal = 0;

    DB::listen(function ($query) use (&$antal) {
        if (! str_contains($query->sql, 'last_active_at')) {
            $antal++;
        }
    });

    $antal = 0;
    actingAs($user)->get($url)->assertOk();
    $medEn = $antal;

    foreach (range(2, 10) as $nummer) {
        $bilaga = tkvyBilaga($item, $account, $user, ['filename' => "fil-{$nummer}.pdf"]);
        tkvyTransaktion($container, $item, [$bilaga]);
    }

    $antal = 0;
    actingAs($user)->get($url)->assertOk();
    $medTio = $antal;

    expect($medTio)->toBe($medEn);

    Carbon::setTestNow();
});

it('ställer lika många frågor med tio dokument som med ett på containerns Documents', function () {
    withoutVite();

    [$account, $user, $container, $item] = tkvyMiljo();

    $första = tkvyBilaga($item, $account, $user, ['filename' => 'forsta.pdf']);
    tkvyTransaktion($container, $item, [$första]);

    Carbon::setTestNow(now());

    $url = "/containers/{$container->ulid}/documents";

    actingAs($user)->get($url)->assertOk();

    $antal = 0;

    DB::listen(function ($query) use (&$antal) {
        if (! str_contains($query->sql, 'last_active_at')) {
            $antal++;
        }
    });

    $antal = 0;
    actingAs($user)->get($url)->assertOk();
    $medEn = $antal;

    foreach (range(2, 10) as $nummer) {
        $bilaga = tkvyBilaga($item, $account, $user, ['filename' => "fil-{$nummer}.pdf"]);
        tkvyTransaktion($container, $item, [$bilaga]);
    }

    $antal = 0;
    actingAs($user)->get($url)->assertOk();
    $medTio = $antal;

    expect($medTio)->toBe($medEn);

    Carbon::setTestNow();
});
