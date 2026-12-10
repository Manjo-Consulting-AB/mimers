<?php

use App\Jobs\BuildContainerExport;
use App\Models\Account;
use App\Models\Container;
use App\Models\Export;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldPoint;
use App\Models\ItemFieldValue;
use App\Models\ItemTransaction;
use App\Models\Loan;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Support\Export\BinderBuilder;
use App\Support\Export\ContainerExportBuilder;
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

function pdfFormatKostnad(Item $item, Container $container, Account $account, User $user, int $belopp, string $datum, string $valuta = 'SEK', string $kind = ItemTransaction::KIND_EXPENSE): ItemTransaction
{
    return ItemTransaction::factory()->create([
        'item_id' => $item->id,
        'container_id' => $container->id,
        'currency' => $valuta,
        'kind' => $kind,
        'amount' => $belopp,
        'incurred_on' => $datum,
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);
}

/** Ett talfält på itemet med $värde som decimalsträng (DECIMAL(20,6)). */
function pdfFormatTal(Item $item, Account $account, string $värde, string $etikett = 'Årsmodell'): ItemField
{
    $fält = ItemField::factory()->forItem($item)->create(['label' => $etikett, 'type' => 'number']);

    ItemFieldValue::factory()->create([
        'item_id' => $item->id,
        'item_field_id' => $fält->id,
        'value_number' => $värde,
        'billed_account_id' => $account->id,
    ]);

    return $fält;
}

/** Ett seriefält på itemet med ett enda värde, $värde som decimalsträng. */
function pdfFormatSerie(Item $item, Account $account, string $värde, string $etikett = 'Drifttimmar'): ItemField
{
    $fält = ItemField::factory()->forItem($item)->create(['label' => $etikett, 'type' => 'series']);

    $punkt = new ItemFieldPoint;
    $punkt->item_id = $item->id;
    $punkt->item_field_id = $fält->id;
    $punkt->recorded_at = Carbon::parse('2026-11-30 08:00:00');
    $punkt->value = $värde;
    $punkt->billed_account_id = $account->id;
    $punkt->save();

    return $fält;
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

/**
 * Pärmens Helvetica är windows-1252. Provet läser den råa strängen före
 * pdfFormatText, så en normalisering inte döljer ett tecken som dompdf
 * skriver som `?`. `iconv` är den stränga kontrollen — `mb_check_encoding`
 * godtar tecken utanför tabellen.
 */
function pdfFormatArWindows1252(string $text): bool
{
    return @iconv('UTF-8', 'Windows-1252', $text) !== false;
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

// --- Tecken som windows-1252 saknar ---------------------------------------

it('negativt netto i sv-SE skrivs med ASCII-minus, inte ICUs U+2212', function () {
    [$account, $user, $container] = pdfFormatKontext('sv-SE');

    $item = pdfFormatItem($container, $account, $user);
    pdfFormatKostnad($item, $container, $account, $user, 125000, '2026-12-02');
    pdfFormatKostnad($item, $container, $account, $user, 1000, '2026-12-02', 'SEK', ItemTransaction::KIND_INCOME);

    $spion = pdfFormatSpion();
    pdfFormatKör(pdfFormatRad($container, $user));

    $netto = pdfFormatDel($spion, 'export.binder.item')['costs']['totals'][0]['net'];

    expect(pdfFormatText($netto))->toBe('-1 240,00 kr')
        ->and($netto)->not->toContain("\u{2212}")
        ->and(pdfFormatArWindows1252($netto))->toBeTrue();
});

it('med format_locale fr-FR är tusentalsavgränsaren hårt mellanslag, inte U+202F', function () {
    [$account, $user, $container] = pdfFormatKontext('fr-FR');

    $item = pdfFormatItem($container, $account, $user);
    pdfFormatKostnad($item, $container, $account, $user, 3310000, '2026-12-02');

    $spion = pdfFormatSpion();
    pdfFormatKör(pdfFormatRad($container, $user));

    $belopp = pdfFormatDel($spion, 'export.binder.item')['costs']['rows'][0]['amount'];

    expect($belopp)->not->toContain("\u{202F}")
        ->toContain("\u{00A0}")
        ->and(pdfFormatArWindows1252($belopp))->toBeTrue()
        ->and(pdfFormatText($belopp))->toBe('33 100,00 SEK');
});

it('en valutasymbol utanför windows-1252 ersätts av valutakoden', function () {
    [$account, $user, $container] = pdfFormatKontext('en-US');

    $item = pdfFormatItem($container, $account, $user);
    pdfFormatKostnad($item, $container, $account, $user, 3310000, '2026-12-02', 'INR');

    $spion = pdfFormatSpion();
    pdfFormatKör(pdfFormatRad($container, $user));

    $belopp = pdfFormatDel($spion, 'export.binder.item')['costs']['rows'][0]['amount'];

    expect($belopp)->toBe('33,100.00 INR')
        ->and(pdfFormatArWindows1252($belopp))->toBeTrue();

    expect($belopp)->not->toContain('₹');
});

it('ett eget datumfält skrivs i beställarens format', function () {
    [$account, $user, $container] = pdfFormatKontext('en-US');

    $item = pdfFormatItem($container, $account, $user);
    $fält = ItemField::factory()->forItem($item)->create(['label' => 'Inköpsdatum', 'type' => 'date']);

    ItemFieldValue::factory()->create([
        'item_id' => $item->id,
        'item_field_id' => $fält->id,
        'value_date' => '2026-12-02',
        'billed_account_id' => $account->id,
    ]);

    $spion = pdfFormatSpion();
    pdfFormatKör(pdfFormatRad($container, $user));

    $data = pdfFormatDel($spion, 'export.binder.item');
    $rad = collect($data['fields'])->firstWhere('label', 'Inköpsdatum');

    expect($rad['value'] ?? null)->toBe('12/2/26')
        ->and(pdfFormatText(view('export.binder.item', $data)->render()))->toContain('12/2/26');
});

// --- Klart när: talfält och serier i beställarens format (issue 2262) ------

it('ett talfält med värdet 12.5 skrivs 12,5 för sv-SE och 12.5 för en-US', function (string $formatLocale, string $väntat) {
    [$account, $user, $container] = pdfFormatKontext($formatLocale);

    $item = pdfFormatItem($container, $account, $user);
    pdfFormatTal($item, $account, '12.5');

    $spion = pdfFormatSpion();
    pdfFormatKör(pdfFormatRad($container, $user));

    $data = pdfFormatDel($spion, 'export.binder.item');
    $rad = collect($data['fields'])->firstWhere('label', 'Årsmodell');

    expect($rad['value'])->toBe($väntat)
        ->and(view('export.binder.item', $data)->render())->toContain($väntat)
        // Modellens sex decimaler läcker aldrig ut i pärmen.
        ->and(view('export.binder.item', $data)->render())->not->toContain('12.500000');
})->with([
    ['sv-SE', '12,5'],
    ['en-US', '12.5'],
]);

it('ett talfält med värdet 5 skrivs 5, utan decimaltecken och nollor', function (?string $formatLocale) {
    [$account, $user, $container] = pdfFormatKontext($formatLocale);

    $item = pdfFormatItem($container, $account, $user);
    pdfFormatTal($item, $account, '5');

    $spion = pdfFormatSpion();
    pdfFormatKör(pdfFormatRad($container, $user));

    $rad = collect(pdfFormatDel($spion, 'export.binder.item')['fields'])->firstWhere('label', 'Årsmodell');

    expect($rad['value'])->toBe('5');
})->with([
    'utan format' => [null],
    'sv-SE' => ['sv-SE'],
]);

it('ett talfält med värdet 1985 skrivs 1985 även för en-US, utan tusentalsavgränsare', function () {
    [$account, $user, $container] = pdfFormatKontext('en-US');

    $item = pdfFormatItem($container, $account, $user);
    pdfFormatTal($item, $account, '1985');

    $spion = pdfFormatSpion();
    pdfFormatKör(pdfFormatRad($container, $user));

    $rad = collect(pdfFormatDel($spion, 'export.binder.item')['fields'])->firstWhere('label', 'Årsmodell');

    expect($rad['value'])->toBe('1985');
});

it('ett seriefält med senaste värdet 1301.25 grupperas med formatets avgränsare', function (string $formatLocale, string $väntat) {
    [$account, $user, $container] = pdfFormatKontext($formatLocale);

    $item = pdfFormatItem($container, $account, $user);
    pdfFormatSerie($item, $account, '1301.25');

    $spion = pdfFormatSpion();
    pdfFormatKör(pdfFormatRad($container, $user));

    $data = pdfFormatDel($spion, 'export.binder.item');
    $rad = collect($data['fields'])->firstWhere('label', 'Drifttimmar');

    expect($rad['value']['value'])->toBe($väntat)
        // Pärmens Helvetica saknar U+202F; avgränsaren är U+00A0.
        ->and($rad['value']['value'])->not->toContain("\u{202F}")
        ->and(pdfFormatArWindows1252($rad['value']['value']))->toBeTrue()
        ->and(view('export.binder.item', $data)->render())->toContain($väntat);
})->with([
    ['en-US', '1,301.25'],
    ['sv-SE', "1\u{00A0}301,25"],
]);

it('med format_locale NULL skrivs talfältet 12.5 och serievärdet 1301.25', function () {
    [$account, $user, $container] = pdfFormatKontext(null);

    $item = pdfFormatItem($container, $account, $user);
    pdfFormatTal($item, $account, '12.5');
    pdfFormatSerie($item, $account, '1301.25');

    $spion = pdfFormatSpion();
    pdfFormatKör(pdfFormatRad($container, $user));

    $fält = collect(pdfFormatDel($spion, 'export.binder.item')['fields']);

    expect($fält->firstWhere('label', 'Årsmodell')['value'])->toBe('12.5')
        // Utan format grupperas serien inte heller.
        ->and($fält->firstWhere('label', 'Drifttimmar')['value']['value'])->toBe('1301.25');
});

it('en transaktion med quantity 10.5 visar antalet 10,5 för sv-SE', function () {
    [$account, $user, $container] = pdfFormatKontext('sv-SE');

    $item = pdfFormatItem($container, $account, $user);

    ItemTransaction::factory()->create([
        'item_id' => $item->id,
        'container_id' => $container->id,
        'currency' => 'SEK',
        'kind' => ItemTransaction::KIND_EXPENSE,
        'amount' => 100000,
        'quantity' => '10.5',
        'incurred_on' => '2026-12-02',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    $spion = pdfFormatSpion();
    pdfFormatKör(pdfFormatRad($container, $user));

    $data = pdfFormatDel($spion, 'export.binder.item');

    expect($data['costs']['rows'][0]['quantity'])->toBe('10,5')
        ->and(view('export.binder.item', $data)->render())->toContain('10,5');
});

it('en transaktion med quantity 1500.5 grupperas som i webben', function (?string $locale, string $förväntat) {
    [$account, $user, $container] = pdfFormatKontext($locale);

    $item = pdfFormatItem($container, $account, $user);

    ItemTransaction::factory()->create([
        'item_id' => $item->id,
        'container_id' => $container->id,
        'currency' => 'SEK',
        'kind' => ItemTransaction::KIND_EXPENSE,
        'amount' => 100000,
        'quantity' => '1500.5',
        'incurred_on' => '2026-12-02',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    $spion = pdfFormatSpion();
    pdfFormatKör(pdfFormatRad($container, $user));

    $data = pdfFormatDel($spion, 'export.binder.item');
    $antal = $data['costs']['rows'][0]['quantity'];

    expect($antal)->toBe($förväntat);

    // Pärmens Helvetica saknar U+202F; formatet ger U+00A0.
    expect($antal)->not->toContain("\u{202F}");

    expect(view('export.binder.item', $data)->render())->toContain($förväntat);
})->with([
    'sv-SE' => ['sv-SE', "1\u{00A0}500,5"],
    // Utan format grupperas antalet inte heller — den landsneutrala formen.
    'utan format' => [null, '1500.5'],
    'en-US' => ['en-US', '1,500.5'],
]);

it('ett värde med 20 värdesiffror skrivs med alla siffror kvar', function () {
    [$account, $user, $container] = pdfFormatKontext('en-US');

    $item = pdfFormatItem($container, $account, $user);

    // Provdatabasen är SQLite, som lagrar DECIMAL som REAL och tappar
    // siffrorna redan på vägen; MariaDB ger strängen orörd. Pärmen matas
    // därför med exakt den sträng den får ur DECIMAL(20,6) i drift.
    app()->instance(ContainerExportBuilder::class, new class extends ContainerExportBuilder
    {
        /**
         * @return list<array{label: string, type: string, value: string|bool|array{at: string, value: string}|null}>
         */
        public function fieldEntries(Item $item, Container $container): array
        {
            return [['label' => 'Stort tal', 'type' => 'number', 'value' => '12345678901234.123456']];
        }
    });

    $spion = pdfFormatSpion();
    pdfFormatKör(pdfFormatRad($container, $user));

    $rad = collect(pdfFormatDel($spion, 'export.binder.item')['fields'])->firstWhere('label', 'Stort tal');

    expect($rad['value'])->toBe('12345678901234.123456');
});
