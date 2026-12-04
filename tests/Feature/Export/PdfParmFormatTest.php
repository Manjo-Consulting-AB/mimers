<?php

use App\Jobs\BuildContainerExport;
use App\Models\Account;
use App\Models\Container;
use App\Models\Export;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\Loan;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Support\Export\BinderBuilder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/*
 * Issue 2039 · PDF-pärmen följer beställarens format för tal och datum
 * ([[ADR-0114 Format för tal och datum]] § 9). Varje "Klart när"-punkt har ett
 * namngivet prov här.
 *
 * Pärmen är serverrenderad och ser aldrig webbläsaren; formatet kommer ur
 * beställarens `user.format_locale`. Är det NULL står pärmen kvar på de
 * landsneutrala former den hade före issue 2039.
 *
 * Hjälparna heter pdfFormat* för att inte krocka med parm* i PdfParmTest.php,
 * som de är härmade efter.
 */

beforeEach(function () {
    Storage::fake('files');
    Carbon::setTestNow('2026-12-02 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/** Ett konto med en medlem som har $formatLocale som valt format. */
function pdfFormatKontext(?string $formatLocale): array
{
    [$account, $user] = kontoMedMedlem();
    $user->format_locale = $formatLocale;
    $user->save();

    return [$account, $user, Container::factory()->for($account, 'account')->create([
        'name' => 'Båten',
        'currency' => 'SEK',
    ])];
}

function pdfFormatItem(Container $container, Account $account, User $user): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => 'Prylen',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);
}

function pdfFormatKostnad(Item $item, Container $container, Account $account, User $user, int $belopp, string $datum): ItemTransaction
{
    return ItemTransaction::factory()->create([
        'item_id' => $item->id,
        'container_id' => $container->id,
        'currency' => 'SEK',
        'amount' => $belopp,
        'incurred_on' => $datum,
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);
}

function pdfFormatRad(Container $container, User $user): Export
{
    return Export::factory()->create([
        'container_id' => $container->id,
        'requested_by_user_id' => $user->id,
        'kind' => Export::KIND_BINDER,
        'options' => ['costs' => true],
    ]);
}

function pdfFormatKör(Export $export): Export
{
    (new BuildContainerExport($export))->handle();

    $export->refresh();

    return $export;
}

/**
 * Byggaren med en spion på renderPart(), som i PdfParmTest: varje del lämnar
 * sin vy och sina data i `$rendered` och renderas sedan på riktigt.
 *
 * @return object{rendered: array<int, array{0: string, 1: array<string, mixed>}>}
 */
function pdfFormatSpion(): object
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

/**
 * Datan till första delen som renderades med vyn.
 *
 * @return array<string, mixed>
 */
function pdfFormatDel(object $spion, string $vy): array
{
    foreach ($spion->rendered as [$namn, $data]) {
        if ($namn === $vy) {
            return $data;
        }
    }

    throw new RuntimeException("Ingen del renderades med {$vy}.");
}

/**
 * ICU skriver hårt mellanslag (U+00A0) som gruppering och före valutasymbolen.
 * Provet jämför det en människa ser, så de blir vanliga mellanslag. Den smala
 * varianten (U+202F) tas med för att nyare ICU-versioner använder den.
 */
function pdfFormatText(string $text): string
{
    return str_replace(["\u{00A0}", "\u{202F}"], ' ', $text);
}

// --- Klart när: sv-SE ------------------------------------------------------

it('med format_locale sv-SE står 3 310 000 öre som 33 100,00 kr och datumet som 2026-12-02', function () {
    [$account, $user, $container] = pdfFormatKontext('sv-SE');

    $item = pdfFormatItem($container, $account, $user);
    pdfFormatKostnad($item, $container, $account, $user, 3310000, '2026-12-02');

    $spion = pdfFormatSpion();
    $export = pdfFormatKör(pdfFormatRad($container, $user));

    expect($export->status)->toBe(Export::STATUS_READY);

    $data = pdfFormatDel($spion, 'export.binder.item');
    $rad = $data['costs']['rows'][0];

    expect(pdfFormatText($rad['amount']))->toBe('33 100,00 kr')
        ->and($rad['date'])->toBe('2026-12-02')
        // Summan per valuta formateras likadant som raden.
        ->and(pdfFormatText($data['costs']['totals'][0]['amount']))->toBe('33 100,00 kr');

    $html = pdfFormatText(view('export.binder.item', $data)->render());

    expect($html)->toContain('33 100,00 kr')
        ->toContain('2026-12-02');
});

// --- Klart när: en-US ------------------------------------------------------

it('med format_locale en-US står samma rad som SEK 33,100.00 och 12/2/26', function () {
    [$account, $user, $container] = pdfFormatKontext('en-US');

    $item = pdfFormatItem($container, $account, $user);
    pdfFormatKostnad($item, $container, $account, $user, 3310000, '2026-12-02');

    $spion = pdfFormatSpion();
    pdfFormatKör(pdfFormatRad($container, $user));

    $data = pdfFormatDel($spion, 'export.binder.item');
    $rad = $data['costs']['rows'][0];

    expect(pdfFormatText($rad['amount']))->toBe('SEK 33,100.00')
        // IntlDateFormatter::SHORT utan tid för en-US.
        ->and($rad['date'])->toBe('12/2/26')
        ->and(pdfFormatText($data['costs']['totals'][0]['amount']))->toBe('SEK 33,100.00');

    $html = pdfFormatText(view('export.binder.item', $data)->render());

    expect($html)->toContain('SEK 33,100.00')
        ->toContain('12/2/26');
});

// --- Klart när: NULL -------------------------------------------------------

it('med format_locale NULL är pärmen oförändrad: 33100.00 SEK och 2026-12-02', function () {
    [$account, $user, $container] = pdfFormatKontext(null);

    $item = pdfFormatItem($container, $account, $user);
    pdfFormatKostnad($item, $container, $account, $user, 3310000, '2026-12-02');

    $spion = pdfFormatSpion();
    pdfFormatKör(pdfFormatRad($container, $user));

    $data = pdfFormatDel($spion, 'export.binder.item');
    $rad = $data['costs']['rows'][0];

    expect($rad['amount'])->toBe('33100.00 SEK')
        ->and($rad['date'])->toBe('2026-12-02')
        ->and($data['costs']['totals'][0]['amount'])->toBe('33100.00 SEK')
        // Försättsbladet är också oförändrat.
        ->and(pdfFormatDel($spion, 'export.binder.cover')['date'])->toBe('2026-12-02');

    $html = pdfFormatText(view('export.binder.item', $data)->render());

    expect($html)->toContain('33100.00 SEK')
        ->toContain('2026-12-02');
});

// --- Formatet gäller pärmens alla datum ------------------------------------

it('försättsbladet, schemats förekomster och lånen skriver datum i det valda formatet', function () {
    [$account, $user, $container] = pdfFormatKontext('en-US');

    $item = pdfFormatItem($container, $account, $user);

    $schema = Schedule::factory()->create(['item_id' => $item->id, 'title' => 'Oljebyte']);
    ScheduleOccurrence::factory()->completed()->create([
        'schedule_id' => $schema->id,
        'completed_at' => '2026-12-02 09:00:00',
        'completed_by_user_id' => $user->id,
        'completed_by_account_id' => $account->id,
        'completion_note' => 'Klart',
    ]);

    Loan::factory()->create([
        'item_id' => $item->id,
        'borrower_name' => 'Grannen',
        'lent_at' => '2026-12-03',
        'returned_at' => '2026-12-04',
    ]);

    $spion = pdfFormatSpion();
    pdfFormatKör(pdfFormatRad($container, $user));

    expect(pdfFormatDel($spion, 'export.binder.cover')['date'])->toBe('12/2/26');

    $data = pdfFormatDel($spion, 'export.binder.item');
    $html = pdfFormatText(view('export.binder.item', $data)->render());

    expect($html)->toContain('12/3/26')
        ->toContain('12/4/26');
});
