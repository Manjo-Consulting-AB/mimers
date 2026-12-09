<?php

use App\Jobs\BuildContainerExport;
use App\Models\Account;
use App\Models\Container;
use App\Models\Export;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\Loan;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Export\BinderBuilder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

/*
 * M134 · issue 651 — PDF-pärmen visar bara länktexten i lånets anteckning och
 * i transaktionens beskrivning, se
 * resources/views/export/binder/item.blade.php,
 * app/Support/Export/BinderBuilder.php och
 * [[ADR-0120 Länkar mellan items i fler fält]] § 5.
 *
 * Pärmen är serverrenderad och behöver ingen webbläsare: provet renderar
 * vyn direkt med de data BinderBuilder skickar, och läser HTML:en. Ingen
 * uppslagning behövs — länktexten är det skribenten själv skrev.
 *
 * Hjälparna har prefixet `transaktionslankParm` — Pest lägger alla testfiler
 * i samma namnrymd när hela sviten körs.
 */

beforeEach(function () {
    Storage::fake('files');
    config(['files.internal_redirect' => false]);
});

/**
 * @return array{0: Account, 1: User, 2: Container}
 */
function transaktionslankParmKontext(): array
{
    [$konto, $ägare] = kontoMedMedlem();

    Subscription::factory()->for($konto)->for(Plan::where('code', 'pro')->firstOrFail())->create();

    return [$konto, $ägare, Container::factory()->for($konto, 'account')->create(['name' => 'Båten'])];
}

function transaktionslankParmSpion(): object
{
    $builder = new class extends BinderBuilder
    {
        /** @var array<int, array{0: string, 1: array<string, mixed>}> */
        public array $rendered = [];

        protected function renderPart(FilesystemAdapter $disk, string $path, string $view, array $data): string
        {
            $this->rendered[] = [$view, $data];

            return parent::renderPart($disk, $path, $view, $data);
        }
    };

    app()->instance(BinderBuilder::class, $builder);

    return $builder;
}

it('visar bara länktexten i lånets anteckning', function () {
    [$konto, $ägare, $container] = transaktionslankParmKontext();

    $item = Item::factory()->for($container, 'container')->create([
        'name' => 'Båten',
        'created_by_account_id' => $konto->id,
    ]);
    $motorn = Item::factory()->for($container, 'container')->create([
        'name' => 'Motorn',
        'created_by_account_id' => $konto->id,
    ]);

    Loan::factory()->for($item, 'item')->create([
        'borrower_name' => 'Grannen',
        'lent_at' => '2026-09-01',
        'note' => "Lånade ut med [Motorn](item:{$motorn->ulid}) i höstas.",
    ]);

    $item->load('loans');

    $html = view('export.binder.item', [
        'item' => $item,
        'level' => 2,
        'sections' => ['items'],
        'notesHtml' => null,
        'fields' => [],
        'relations' => [],
        'history' => [],
        'costs' => null,
        'attachments' => [],
    ])->render();

    expect($html)->toContain('Lånade ut med Motorn i höstas.')
        ->and($html)->not->toContain('item:'.$motorn->ulid)
        ->and($html)->not->toContain('](');
});

it('visar bara länktexten i transaktionens beskrivning', function () {
    [$konto, $ägare, $container] = transaktionslankParmKontext();

    $item = Item::factory()->for($container, 'container')->create([
        'name' => 'Båten',
        'created_by_user_id' => $ägare->id,
        'created_by_account_id' => $konto->id,
    ]);
    $motorn = Item::factory()->for($container, 'container')->create([
        'name' => 'Motorn',
        'created_by_account_id' => $konto->id,
    ]);

    ItemTransaction::factory()->for($item, 'item')->create([
        'container_id' => $container->id,
        'description' => "Se [Motorn](item:{$motorn->ulid}) nu.",
        'created_by_user_id' => $ägare->id,
        'created_by_account_id' => $konto->id,
    ]);

    $spion = transaktionslankParmSpion();

    $export = Export::factory()->create([
        'container_id' => $container->id,
        'requested_by_user_id' => $ägare->id,
        'kind' => Export::KIND_BINDER,
        'item_id' => $item->id,
        'options' => ['sections' => ['items', 'costs'], 'costs' => true],
    ]);

    (new BuildContainerExport($export))->handle();
    $export->refresh();

    expect($export->status)->toBe(Export::STATUS_READY);

    $delar = array_values(array_filter(
        $spion->rendered,
        static fn (array $del): bool => $del[0] === 'export.binder.item',
    ));

    expect($delar)->not->toBeEmpty();

    $rad = collect($delar[0][1]['costs']['rows'])->firstWhere('description', 'Se Motorn nu.');

    expect($rad)->not->toBeNull()
        ->and($rad['description'])->not->toContain('item:')
        ->and($rad['description'])->not->toContain('](');
});
