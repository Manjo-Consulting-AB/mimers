<?php

use App\Models\Account;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldValue;
use App\Models\ItemLink;
use App\Models\ItemTransaction;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use Illuminate\Support\Carbon;

/*
 * M115 · issue 574 — kartans förhandsvisning, se
 * [[ADR-0110 Kartans förhandsvisning]] § 1–6 och
 * App\Actions\Item\ResolveItemPreview.
 *
 * Filen prövar LÄSVÄGEN: att svaret bär de sex delarna, att grinden är
 * itemets `view`, att varje del har sitt eget omfång (itemet eller
 * underträdet), att fälten skärs vid fem och att antalet frågor inte växer
 * med underträdet. Rutan som ritar svaret byggs i issue 576.
 *
 * Hjälparna har prefixet `forhandsvisning` — Pest lägger alla testfiler i
 * samma namnrymd när hela sviten körs. kontoMedMedlem() och summaFrågor() är
 * globala testhjälpare i tests/Support.
 */

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ett konto med en ägare och en container ägd av kontot.
 *
 * @return array{0: Account, 1: User, 2: Container}
 */
function forhandsvisningKontext(): array
{
    [$konto, $agare] = kontoMedMedlem();

    return [$konto, $agare, Container::factory()->for($konto, 'account')->create()];
}

function forhandsvisningItem(Container $container, string $namn): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
    ]);
}

/**
 * En `parent`-kant skriven direkt i tabellen, som i ItemstatusTest.
 */
function forhandsvisningKant(Item $foralder, Item $barn): void
{
    ItemLink::query()->insert([
        'from_item_id' => $foralder->id,
        'to_item_id' => $barn->id,
        'relation' => 'parent',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * En öppen förekomst på itemet med ett känt förfallodatum (`Y-m-d`) eller
 * utan datum.
 */
function forhandsvisningUppgift(Item $item, ?string $datum, string $titel): ScheduleOccurrence
{
    $schema = Schedule::factory()->for($item, 'item')->create([
        'title' => $titel,
        'anchor_date' => $datum ?? now()->toDateString(),
        'lead_days' => 0,
        'is_active' => true,
    ]);

    return ScheduleOccurrence::factory()->create([
        'schedule_id' => $schema->id,
        'due_at' => $datum,
        'visible_from' => $datum,
        'status' => 'open',
    ]);
}

/**
 * En mottagare utanför ägarkontot, med en itemgrant (eller en containerbred
 * grant när `$item` är null).
 */
function forhandsvisningGrant(Container $container, User $gast, ?Item $item, string $niva = 'read'): ContainerAccess
{
    return ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $item?->id,
        'grantee_type' => 'user',
        'grantee_id' => $gast->id,
        'level' => $niva,
        'kind' => 'guest',
        'granted_by_user_id' => User::factory()->create()->id,
    ]);
}

function forhandsvisningUrl(Container $container, Item $item): string
{
    return "/containers/{$container->ulid}/items/{$item->ulid}/preview";
}

function forhandsvisningSvar(User $anvandare, Container $container, Item $item)
{
    return somAnvandare($anvandare)->getJson(forhandsvisningUrl($container, $item));
}

/**
 * En loggrad på itemet, med en tid vi väljer.
 */
function forhandsvisningHandelse(
    Container $container,
    ?User $handlande,
    Item $item,
    string $action = AuditLog::ACTION_ITEM_UPDATED,
): AuditLog {
    return AuditLog::factory()->create([
        'container_id' => $container->id,
        'account_id' => $container->account_id,
        'user_id' => $handlande?->id,
        'item_id' => $item->id,
        'action' => $action,
    ]);
}

/*
 * ---------------------------------------------------------------------------
 * Svaret och grinden.
 * ---------------------------------------------------------------------------
 */

it('svarar med de sex delarna för den som får läsa itemet', function () {
    [$konto, $agare, $container] = forhandsvisningKontext();
    $kategori = Category::factory()->for($container, 'container')->create(['name' => 'Motor']);
    $item = Item::factory()->for($container, 'container')->create([
        'name' => 'Motorn',
        'category_id' => $kategori->id,
        'icon' => 'engine',
        'icon_color' => 'blue',
        'created_by_user_id' => User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
    ]);

    $svar = forhandsvisningSvar($agare, $container, $item);

    $svar->assertOk();

    expect(array_keys($svar->json()))->toBe([
        'item', 'tasks', 'fields', 'attachments', 'finances', 'activity', 'item_links',
    ]);

    $svar->assertJsonPath('item.ulid', $item->ulid)
        ->assertJsonPath('item.name', 'Motorn')
        ->assertJsonPath('item.icon', 'engine')
        ->assertJsonPath('item.icon_color', 'blue')
        ->assertJsonPath('item.category', 'Motor')
        ->assertJsonPath('item.status', 'ok');

    expect($svar->json('item.updated_at'))->toBe($item->updated_at->toIso8601String());
});

it('ger auth.forbidden när ItemPolicy::view nekar, som itemets sida', function () {
    [, , $container] = forhandsvisningKontext();
    $item = forhandsvisningItem($container, 'Dold');

    $utomstaende = User::factory()->create();

    $svar = forhandsvisningSvar($utomstaende, $container, $item);

    $svar->assertForbidden();
    expect($svar->json('error.code'))->toBe('auth.forbidden');
});

it('ger 404 för ett item i papperskorgen och för ett item i en annan container', function () {
    [, $agare, $container] = forhandsvisningKontext();
    $slangd = forhandsvisningItem($container, 'Slängd');
    $slangd->delete();

    $svar = forhandsvisningSvar($agare, $container, $slangd);

    $svar->assertNotFound();
    expect($svar->json('error.code'))->toBe('resource.not_found');

    [, , $annan] = forhandsvisningKontext();
    $frammande = forhandsvisningItem($annan, 'Främmande');

    $svar = somAnvandare($agare)->getJson(
        "/containers/{$container->ulid}/items/{$frammande->ulid}/preview",
    );

    $svar->assertNotFound();
    expect($svar->json('error.code'))->toBe('resource.not_found');
});

it('ger en gäst med itemgrant förhandsvisningen för itemet och ett barn, men inte för ett syskon', function () {
    [, , $container] = forhandsvisningKontext();

    $foralder = forhandsvisningItem($container, 'Föräldern');
    $barn = forhandsvisningItem($container, 'Barnet');
    $syskon = forhandsvisningItem($container, 'Syskonet');
    forhandsvisningKant($foralder, $barn);

    $gast = User::factory()->create();
    forhandsvisningGrant($container, $gast, $foralder);

    forhandsvisningSvar($gast, $container, $foralder)->assertOk();
    forhandsvisningSvar($gast, $container, $barn)->assertOk();
    forhandsvisningSvar($gast, $container, $syskon)->assertForbidden();
});

/*
 * ---------------------------------------------------------------------------
 * Status och uppgifter — underträdet.
 * ---------------------------------------------------------------------------
 */

it('räknar statusen ur hela underträdet och overdue i uppgifterna', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');

    [, $agare, $container] = forhandsvisningKontext();
    $foralder = forhandsvisningItem($container, 'Föräldern');
    $barn = forhandsvisningItem($container, 'Barnet');
    $barnbarn = forhandsvisningItem($container, 'Barnbarnet');
    forhandsvisningKant($foralder, $barn);
    forhandsvisningKant($barn, $barnbarn);

    forhandsvisningUppgift($barnbarn, '2026-11-20', 'Byt impeller');

    $svar = forhandsvisningSvar($agare, $container, $foralder);

    $svar->assertOk()
        ->assertJsonPath('item.status', 'overdue')
        ->assertJsonPath('tasks.counts.overdue', 1)
        ->assertJsonPath('tasks.rows.0.title', 'Byt impeller')
        ->assertJsonPath('tasks.rows.0.group', 'overdue')
        ->assertJsonPath('tasks.rows.0.item.ulid', $barnbarn->ulid);
});

it('visar bara de försenade raderna när någon är försenad', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');

    [, $agare, $container] = forhandsvisningKontext();
    $item = forhandsvisningItem($container, 'Motorn');

    forhandsvisningUppgift($item, '2026-11-29', 'Försenad');
    forhandsvisningUppgift($item, '2026-12-01', 'I dag');
    forhandsvisningUppgift($item, '2026-12-03', 'I veckan');
    forhandsvisningUppgift($item, '2026-12-21', 'Senare');

    $svar = forhandsvisningSvar($agare, $container, $item);

    $svar->assertOk();

    expect($svar->json('tasks.rows'))->toHaveCount(1)
        ->and($svar->json('tasks.rows.0.group'))->toBe('overdue')
        ->and($svar->json('tasks.rows.0.title'))->toBe('Försenad');
});

it('visar de två närmaste kommande när ingen är försenad', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');

    [, $agare, $container] = forhandsvisningKontext();
    $item = forhandsvisningItem($container, 'Motorn');
    $barn = forhandsvisningItem($container, 'Barnet');
    forhandsvisningKant($item, $barn);

    forhandsvisningUppgift($item, '2026-12-01', 'I dag');
    forhandsvisningUppgift($barn, '2026-12-03', 'I veckan');
    forhandsvisningUppgift($item, '2026-12-21', 'Senare');

    $svar = forhandsvisningSvar($agare, $container, $item);

    $svar->assertOk();

    expect($svar->json('tasks.rows'))->toHaveCount(2)
        ->and(array_column($svar->json('tasks.rows'), 'title'))->toBe(['I dag', 'I veckan'])
        ->and(array_column($svar->json('tasks.rows'), 'group'))->toBe(['today', 'this_week'])
        // En rad på itemet självt bär item: null; en på ättlingen bär den.
        ->and($svar->json('tasks.rows.0.item'))->toBeNull()
        ->and($svar->json('tasks.rows.1.item'))->toBe(['ulid' => $barn->ulid, 'name' => 'Barnet']);
});

it('svarar med nollor och tomma rader för ett item utan uppgifter', function () {
    [, $agare, $container] = forhandsvisningKontext();
    $item = forhandsvisningItem($container, 'Motorn');

    $svar = forhandsvisningSvar($agare, $container, $item);

    $svar->assertOk();

    expect($svar->json('tasks.counts'))->toBe([
        'overdue' => 0,
        'today' => 0,
        'this_week' => 0,
        'upcoming' => 0,
        'no_date' => 0,
    ])->and($svar->json('tasks.rows'))->toBe([]);
});

/*
 * ---------------------------------------------------------------------------
 * Fälten — itemet.
 * ---------------------------------------------------------------------------
 */

it('tar de fem första fälten med värde, hoppar över tomma och nej, och tar med ja', function () {
    [, $agare, $container] = forhandsvisningKontext();
    $item = forhandsvisningItem($container, 'Motorn');

    $ett = ItemField::factory()->for($container, 'container')->create(['label' => 'A', 'type' => 'text', 'position' => 1]);
    ItemField::factory()->for($container, 'container')->create(['label' => 'B', 'type' => 'text', 'position' => 2]);
    $nej = ItemField::factory()->for($container, 'container')->create(['label' => 'C', 'type' => 'boolean', 'position' => 3]);
    $ja = ItemField::factory()->for($container, 'container')->create(['label' => 'D', 'type' => 'boolean', 'position' => 4]);
    $fyra = ItemField::factory()->for($container, 'container')->create(['label' => 'E', 'type' => 'text', 'position' => 5]);
    $fem = ItemField::factory()->for($container, 'container')->create(['label' => 'F', 'type' => 'text', 'position' => 6]);
    $egen = ItemField::factory()->forItem($item)->create(['label' => 'G', 'type' => 'text', 'position' => 1]);

    $varde = fn (ItemField $falt, array $attribut) => ItemFieldValue::factory()->create(array_merge([
        'item_id' => $item->id,
        'item_field_id' => $falt->id,
        'billed_account_id' => $container->account_id,
        'value_text' => null,
        'value_number' => null,
        'value_date' => null,
        'value_boolean' => null,
    ], $attribut));

    $varde($ett, ['value_text' => 'ett']);
    $varde($nej, ['value_boolean' => false]);
    $varde($ja, ['value_boolean' => true]);
    $varde($fyra, ['value_text' => 'fem']);
    $varde($fem, ['value_text' => 'sex']);
    $varde($egen, ['value_text' => 'sju']);

    $svar = forhandsvisningSvar($agare, $container, $item);

    $svar->assertOk();

    expect($svar->json('fields'))->toBe([
        ['label' => 'A', 'type' => 'text', 'value' => 'ett'],
        ['label' => 'D', 'type' => 'boolean', 'value' => true],
        ['label' => 'E', 'type' => 'text', 'value' => 'fem'],
        ['label' => 'F', 'type' => 'text', 'value' => 'sex'],
        ['label' => 'G', 'type' => 'text', 'value' => 'sju'],
    ]);
});

/*
 * M134 · issue 648 — kartan `item_links` följer med fälten
 * ([[ADR-0120 Länkar mellan items i fler fält]] § 4). Bara de items läsaren
 * får öppna finns med; ett raderat item och ett item i en annan container
 * saknas. Fältets värde är orörd text.
 */
it('bär item_links för textfältet, bara för de items läsaren får öppna', function () {
    [, $agare, $container] = forhandsvisningKontext();

    $item = forhandsvisningItem($container, 'Båten');
    $motorn = forhandsvisningItem($container, 'Motorn');
    $slangd = forhandsvisningItem($container, 'Slängd');
    $slangd->delete();

    [, , $annan] = forhandsvisningKontext();
    $hemlig = forhandsvisningItem($annan, 'Hemlig');

    $falt = ItemField::factory()->for($container, 'container')->create([
        'label' => 'Länk',
        'type' => 'text',
        'position' => 1,
    ]);

    $text = "Se [Motorn](item:{$motorn->ulid}), [Slängd](item:{$slangd->ulid}) och [Hemlig](item:{$hemlig->ulid}).";

    ItemFieldValue::factory()->create([
        'item_id' => $item->id,
        'item_field_id' => $falt->id,
        'billed_account_id' => $container->account_id,
        'value_text' => $text,
    ]);

    $svar = forhandsvisningSvar($agare, $container, $item);

    $svar->assertOk();

    expect($svar->json('fields.0.value'))->toBe($text)
        ->and($svar->json('item_links'))->toBe([
            $motorn->ulid => "/containers/{$container->ulid}/items/{$motorn->ulid}",
        ]);
});

/*
 * ---------------------------------------------------------------------------
 * Bilagorna — itemet självt.
 * ---------------------------------------------------------------------------
 */

it('räknar itemets levande bilagor men inte ättlingarnas och inte papperskorgen', function () {
    [, $agare, $container] = forhandsvisningKontext();
    $item = forhandsvisningItem($container, 'Motorn');
    $barn = forhandsvisningItem($container, 'Barnet');
    forhandsvisningKant($item, $barn);

    Attachment::factory()->for($item, 'item')->create();
    $slangd = Attachment::factory()->for($item, 'item')->create();
    $slangd->delete();
    Attachment::factory()->for($barn, 'item')->create();

    $svar = forhandsvisningSvar($agare, $container, $item);

    $svar->assertOk()->assertJsonPath('attachments.count', 1);
});

/*
 * ---------------------------------------------------------------------------
 * Kostnaderna — underträdet.
 * ---------------------------------------------------------------------------
 */

it('summerar per valuta med utgifter och intäkter var för sig, och räknar båda riktningarna', function () {
    [, $agare, $container] = forhandsvisningKontext();
    $item = forhandsvisningItem($container, 'Motorn');
    $barn = forhandsvisningItem($container, 'Barnet');
    forhandsvisningKant($item, $barn);

    $kostnad = fn (Item $pa, int $belopp, string $valuta, string $kind) => ItemTransaction::factory()
        ->for($pa, 'item')
        ->create([
            'amount' => $belopp,
            'currency' => $valuta,
            'kind' => $kind,
            'created_by_account_id' => $container->account_id,
            'billed_account_id' => $container->account_id,
        ]);

    $kostnad($item, 1000, 'SEK', ItemTransaction::KIND_EXPENSE);
    $kostnad($barn, 500, 'SEK', ItemTransaction::KIND_EXPENSE);
    $kostnad($item, 300, 'SEK', ItemTransaction::KIND_INCOME);
    $kostnad($barn, 200, 'EUR', ItemTransaction::KIND_INCOME);

    $svar = forhandsvisningSvar($agare, $container, $item);

    $svar->assertOk();

    expect($svar->json('finances.count'))->toBe(4)
        ->and($svar->json('finances.totals'))->toBe([
            ['currency' => 'EUR', 'expenses' => 0, 'income' => 200],
            ['currency' => 'SEK', 'expenses' => 1500, 'income' => 300],
        ]);
});

/*
 * ---------------------------------------------------------------------------
 * Aktiviteten — den senaste läsbara händelsen.
 * ---------------------------------------------------------------------------
 */

it('visar den senaste läsbara händelsen, och ägaren ser hela loggen', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');

    [, $agare, $container] = forhandsvisningKontext();
    $item = forhandsvisningItem($container, 'Motorn');

    forhandsvisningHandelse($container, $agare, $item, AuditLog::ACTION_ITEM_UPDATED);
    Carbon::setTestNow('2026-12-01 09:05:00');
    forhandsvisningHandelse($container, $agare, $item, AuditLog::ACTION_ITEM_TAGS_CHANGED);

    $svar = forhandsvisningSvar($agare, $container, $item);

    $svar->assertOk()->assertJsonPath('activity.action', AuditLog::ACTION_ITEM_TAGS_CHANGED);
});

it('låter en gäst se sin egen senaste händelse i stället för ägarens, eller null', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');

    [, $agare, $container] = forhandsvisningKontext();
    $item = forhandsvisningItem($container, 'Motorn');

    $gast = User::factory()->create(['name' => 'Gästen']);
    forhandsvisningGrant($container, $gast, $item);

    // Gästen har ingen egen händelse: ägarens rad syns inte.
    forhandsvisningHandelse($container, $agare, $item);
    forhandsvisningSvar($gast, $container, $item)
        ->assertOk()
        ->assertJsonPath('activity', null);

    Carbon::setTestNow('2026-12-01 09:10:00');
    forhandsvisningHandelse($container, $gast, $item, AuditLog::ACTION_ITEM_TAGS_CHANGED);

    forhandsvisningSvar($gast, $container, $item)
        ->assertOk()
        ->assertJsonPath('activity.action', AuditLog::ACTION_ITEM_TAGS_CHANGED)
        ->assertJsonPath('activity.user', 'Gästen');
});

/*
 * ---------------------------------------------------------------------------
 * Frågorna — fasta oavsett underträd.
 * ---------------------------------------------------------------------------
 */

it('ställer samma antal frågor för ett litet och ett stort underträd', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');

    // Båda träden bär samma SLAGS data — ett barn, en uppgift och en
    // transaktion respektive femtio, tjugo och tjugo. Det är antalet som
    // skiljer, och det är antalet frågor ska vara oberoende av.
    [, $litenAgare, $litenContainer] = forhandsvisningKontext();
    $litet = forhandsvisningItem($litenContainer, 'Litet');
    $litetBarn = forhandsvisningItem($litenContainer, 'Barnet');
    forhandsvisningKant($litet, $litetBarn);
    forhandsvisningUppgift($litet, '2026-12-02', 'Uppgift');
    ItemTransaction::factory()->for($litet, 'item')->create([
        'amount' => 100,
        'currency' => 'SEK',
        'kind' => ItemTransaction::KIND_EXPENSE,
        'created_by_account_id' => $litenContainer->account_id,
        'billed_account_id' => $litenContainer->account_id,
    ]);

    [, $storAgare, $storContainer] = forhandsvisningKontext();
    $stort = forhandsvisningItem($storContainer, 'Stort');

    for ($i = 0; $i < 50; $i++) {
        $attling = forhandsvisningItem($storContainer, "Ättling {$i}");
        forhandsvisningKant($stort, $attling);
    }

    for ($i = 0; $i < 20; $i++) {
        forhandsvisningUppgift($stort, '2026-12-'.str_pad((string) ($i + 2), 2, '0', STR_PAD_LEFT), "Uppgift {$i}");
        ItemTransaction::factory()->for($stort, 'item')->create([
            'amount' => 100 + $i,
            'currency' => 'SEK',
            'kind' => ItemTransaction::KIND_EXPENSE,
            'created_by_account_id' => $storContainer->account_id,
            'billed_account_id' => $storContainer->account_id,
        ]);
    }

    $liten = summaFrågor(fn () => forhandsvisningSvar($litenAgare, $litenContainer, $litet)->assertOk());
    $stor = summaFrågor(fn () => forhandsvisningSvar($storAgare, $storContainer, $stort)->assertOk());

    expect($liten)->toBe($stor);
});
