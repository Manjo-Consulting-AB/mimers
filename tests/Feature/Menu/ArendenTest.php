<?php

use App\Console\Menu\CommandRunner;
use App\Console\Menu\EstateSection;
use App\Console\Menu\PrivacySection;
use App\Models\Account;
use App\Models\Container;
use App\Models\EstateCase;
use App\Models\PrivacyRequest;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Tests\Feature\Menu\CommandRecorder;

use function Pest\Laravel\artisan;

/*
 * Issue 2963 · Integritet och Dödsbon i menyn, se [[ADR-0142 Menyn i
 * terminalen]]. Kommandona byts ut mot en inspelare; de har egna prov.
 */

const ARENDEN_START = 'Vad vill du göra?';

const ARENDEN_NAMN = 'Kim Handläggare';

function arendenInspelare(): CommandRecorder
{
    $inspelare = new CommandRecorder;
    app()->instance(CommandRunner::class, $inspelare);

    return $inspelare;
}

/**
 * @param  list<array{0: string, 1: mixed}>  $svar
 */
function arendenKor(string $avdelning, array $svar): PendingCommand
{
    $titel = $avdelning === 'integritet' ? 'Integritet' : 'Dödsbon';
    $kommando = artisan('mimers', ['--by' => ARENDEN_NAMN]);

    foreach ([[ARENDEN_START, $avdelning], ...$svar, [$titel, 'tillbaka'], [ARENDEN_START, 'avsluta']] as [$fraga, $varde]) {
        $kommando->expectsQuestion($fraga, $varde);
    }

    return $kommando->assertExitCode(0);
}

/**
 * Väljer ärendet, gör en sak med det och går tillbaka. Svarar med anropen
 * efter det första, som visar ärendet.
 *
 * @param  list<array{0: string, 1: mixed}>  $svar
 * @return list<array{0: string, 1: array<string, mixed>}>
 */
function arendenGor(PrivacyRequest|EstateCase $arende, string $kommando, array $svar): array
{
    $integritet = $arende instanceof PrivacyRequest;
    $inspelare = arendenInspelare();

    arendenKor($integritet ? 'integritet' : 'dodsbon', [
        [$integritet ? 'Integritet' : 'Dödsbon', 'oppna'],
        ['Vilket ärende?', $arende->reference],
        ["Ärende {$arende->reference}", $kommando],
        ...$svar,
        ["Ärende {$arende->reference}", 'tillbaka'],
    ])->run();

    expect($inspelare->calls[0])->toBe([
        $integritet ? 'privacy:show' : 'estate:show',
        ['reference' => $arende->reference, '--by' => ARENDEN_NAMN],
    ]);

    return array_slice($inspelare->calls, 1);
}

function arendenBilaga(PrivacyRequest $arende): string
{
    $ulid = (string) Str::ulid();
    $arende->attachments()->make()->forceFill([
        'ulid' => $ulid,
        'original_name' => 'svar.pdf',
        'size_bytes' => 10,
        'sha256' => str_repeat('a', 64),
        'added_by' => 'Kim',
    ])->save();

    return $ulid;
}

/**
 * Frågorna och det som ska skickas, per kommando. `arendenTacker` nedan
 * kräver att varje kommando i menyn finns här.
 *
 * @return array<string, array{0: list<array{0: string, 1: mixed}>, 1: array<string, mixed>}>
 */
function arendenIntegritet(): array
{
    return [
        'privacy:show' => [[], []],
        'privacy:verify' => [
            [['Vad prövades?', 'identity'], ['Metod', 'account_email'], ['Resultat', 'verified'], ['Anteckning', '']],
            ['subject' => 'identity', '--method' => 'account_email', '--result' => 'verified'],
        ],
        'privacy:link' => [
            [['Kontots ULID', 'A1'], ['Personens ULID', '']],
            ['--account' => 'A1'],
        ],
        'privacy:assign' => [
            [['Vem ska sköta ärendet?', ''], ['Prioritet', 'high']],
            ['assignee' => '', '--priority' => 'high'],
        ],
        'privacy:assess' => [
            [
                ['Mimers roll', 'controller'], ['Vilken behandling gäller bedömningen?', 'Konto'], ['Rättslig grund', 'contract'],
                ['Beslut', 'grant'], ['Motivering', 'Rätt'], ['Datamängd', ''],
            ],
            ['--role' => 'controller', '--activity' => 'Konto', '--basis' => 'contract', '--decision' => 'grant', '--rationale' => 'Rätt'],
        ],
        'privacy:action' => [
            [
                ['System', 'database'], ['Vad gjordes?', 'retained'], ['Datakategori', 'profile'], ['Lägga till en kategori till?', true],
                ['Datakategori', 'account'], ['Lägga till en kategori till?', false], ['Skäl att behålla', 'legal_claims'], ['Anteckning', ''],
            ],
            ['--system' => 'database', '--operation' => 'retained', '--category' => ['profile', 'account'], '--retention-reason' => 'legal_claims'],
        ],
        'privacy:collect' => [[], []],
        'privacy:communicate' => [
            [['Vad gällde det?', 'acknowledgement'], ['Riktning', 'out'], ['Kanal', 'email'], ['Anteckning', 'Skickat']],
            ['kind' => 'acknowledgement', '--direction' => 'out', '--channel' => 'email', '--note' => 'Skickat'],
        ],
        'privacy:note' => [[['Anteckning', 'Ringde']], ['text' => 'Ringde']],
        'privacy:status' => [
            [['Ny status', 'in_progress'], ['Skäl', '']],
            ['status' => 'in_progress'],
        ],
        'privacy:extend' => [
            [['Antal månader', '2'], ['Skäl', 'Omfattande']],
            ['months' => '2', '--reason' => 'Omfattande'],
        ],
        'privacy:deadline' => [
            [['Räkna fristen från (ÅÅÅÅ-MM-DD)', '2027-01-10'], ['Skäl', 'Komplettering']],
            ['--from' => '2027-01-10', '--reason' => 'Komplettering'],
        ],
        'privacy:restrict' => [
            [['Vilka uppgifter och ändamål gäller begränsningen?', 'Allt']],
            ['--scope' => 'Allt'],
        ],
        'privacy:unrestrict' => [[['Skäl', 'Klart']], ['--reason' => 'Klart']],
        'privacy:attach' => [[['Sökväg till filen på servern', '/tmp/svar.pdf']], ['path' => '/tmp/svar.pdf']],
    ];
}

/**
 * @return array<string, array{0: list<array{0: string, 1: mixed}>, 1: array<string, mixed>}>
 */
function arendenDodsbon(): array
{
    return [
        'estate:show' => [[], []],
        'estate:link' => [[['Kontots ULID', 'A1']], ['--account' => 'A1']],
        'estate:confirm-death' => [
            [['Handlingens typ, utfärdare och datum', 'Dödsfallsintyg'], ['Bekräfta dödsfallet? Kontot låses.', true]],
            ['--document' => 'Dödsfallsintyg'],
        ],
        'estate:verify-authority' => [
            [['Handlingens typ, utfärdare och datum', 'Bouppteckning'], ['Land, två bokstäver', 'SE']],
            ['--document' => 'Bouppteckning', '--jurisdiction' => 'SE'],
        ],
        'estate:export' => [[], []],
        'estate:object' => [[['Varför invänder företrädaren?', '']], []],
        'estate:lift-objection' => [[], []],
        'estate:note' => [[['Anteckning', 'Ringde']], ['text' => 'Ringde']],
        'estate:revert' => [[['Häva det bekräftade dödsfallet?', true]], []],
        'estate:close' => [[['Stänga ärendet?', true]], []],
        'estate:delete' => [[], []],
    ];
}

it('kör rätt integritetskommando', function (string $kommando) {
    [$svar, $vantat] = arendenIntegritet()[$kommando];
    $arende = PrivacyRequest::factory()->create();

    expect(arendenGor($arende, $kommando, $svar))->toBe([
        [$kommando, ['reference' => $arende->reference, ...$vantat, '--by' => ARENDEN_NAMN]],
    ]);
})->with(array_keys(arendenIntegritet()));

it('kör rätt dödsbokommando', function (string $kommando) {
    [$svar, $vantat] = arendenDodsbon()[$kommando];
    $arende = EstateCase::factory()->create();

    expect(arendenGor($arende, $kommando, $svar))->toBe([
        [$kommando, ['reference' => $arende->reference, ...$vantat, '--by' => ARENDEN_NAMN]],
    ]);
})->with(array_keys(arendenDodsbon()));

it('når varje privacy- och estate-kommando', function () {
    $finns = collect(array_keys(Artisan::all()))
        ->filter(fn (string $namn): bool => Str::startsWith($namn, ['privacy:', 'estate:']))
        ->sort()->values()->all();

    // Listorna och de nya ärendena har egna val i avdelningen.
    $iMenyn = collect([
        ...array_keys(PrivacySection::ACTIONS), 'privacy:list', 'privacy:open',
        ...array_keys(EstateSection::ACTIONS), 'estate:list', 'estate:open',
    ])->sort()->values()->all();

    // Bilagan och överföringen har egna prov nedan.
    $provade = [...array_keys(arendenIntegritet()), 'privacy:detach', ...array_keys(arendenDodsbon()), 'estate:transfer'];

    expect($iMenyn)->toBe($finns)
        ->and(array_diff([...array_keys(PrivacySection::ACTIONS), ...array_keys(EstateSection::ACTIONS)], $provade))->toBe([]);
});

it('frågar efter funktionen vid självbetjäning', function () {
    $arende = PrivacyRequest::factory()->create();

    [[, $argument]] = arendenGor($arende, 'privacy:action', [
        ['System', 'database'], ['Vad gjordes?', 'self_service'], ['Datakategori', 'profile'],
        ['Lägga till en kategori till?', false], ['Funktion', 'container_export'], ['Anteckning', ''],
    ]);

    expect($argument['--feature'])->toBe('container_export')
        ->and($argument)->not->toHaveKey('--retention-reason');
});

it('tar bara bort en bilaga som valts och bekräftats', function (bool $svar) {
    $arende = PrivacyRequest::factory()->create();
    $ulid = arendenBilaga($arende);

    $anrop = arendenGor($arende, 'privacy:detach', [
        ['Vilken bilaga?', $ulid], ['Skäl', 'Fel fil'], ['Ta bort bilagan?', $svar],
    ]);

    expect($anrop)->toBe($svar ? [['privacy:detach', [
        'reference' => $arende->reference, 'attachment_ulid' => $ulid, '--reason' => 'Fel fil', '--by' => ARENDEN_NAMN,
    ]]] : []);
})->with([true, false]);

it('för bara över en container som valts och bekräftats', function (bool $svar) {
    $konto = Account::factory()->create();
    $container = Container::factory()->for($konto, 'account')->create(['name' => 'Båten']);
    $arende = EstateCase::factory()->create(['account_id' => $konto->id]);

    $anrop = arendenGor($arende, 'estate:transfer', [
        ['Vilken container?', $container->ulid], ['Mottagarens e-postadress', 'ny@example.com'], ['Föra över containern?', $svar],
    ]);

    expect($anrop)->toBe($svar ? [['estate:transfer', [
        'reference' => $arende->reference, '--container' => $container->ulid, '--to' => 'ny@example.com', '--by' => ARENDEN_NAMN,
    ]]] : []);
})->with([true, false]);

it('visar inte inboxen bland containrarna', function () {
    $konto = Account::factory()->create();
    Container::factory()->for($konto, 'account')->create()
        ->forceFill(['inbox_user_id' => User::factory()->create()->id])->save();
    $arende = EstateCase::factory()->create(['account_id' => $konto->id]);

    // Ingen fråga om container ställs, för det finns ingen att välja.
    expect(arendenGor($arende, 'estate:transfer', []))->toBe([]);
});

it('kör inte dödsbokommandot när svaret är nej', function (string $kommando, array $svar) {
    expect(arendenGor(EstateCase::factory()->create(), $kommando, $svar))->toBe([]);
})->with([
    ['estate:confirm-death', [['Handlingens typ, utfärdare och datum', 'Intyg'], ['Bekräfta dödsfallet? Kontot låses.', false]]],
    ['estate:revert', [['Häva det bekräftade dödsfallet?', false]]],
    ['estate:close', [['Stänga ärendet?', false]]],
]);

it('öppnar nya ärenden och visar listorna', function () {
    $inspelare = arendenInspelare();

    arendenKor('integritet', [
        ['Integritet', 'lista'],
        ['Integritet', 'begransade'],
        ['Integritet', 'ny'],
        ['Vad gäller begäran?', 'access'],
        ['Personens namn', 'Ada'],
        ['Personens e-postadress', 'ada@example.com'],
        ['Vad begär personen?', 'Sina uppgifter'],
        ['Mottagen (ÅÅÅÅ-MM-DD), tomt för i dag', ''],
        ['Huvudman, om ett ombud skriver', ''],
    ])->run();

    arendenKor('dodsbon', [
        ['Dödsbon', 'lista'],
        ['Dödsbon', 'ny'],
        ['Namn på den som skriver till oss', 'Bo'],
        ['E-postadress dit svaret går', 'bo@example.com'],
        ['Land, två bokstäver', 'SE'],
    ])->run();

    expect($inspelare->calls)->toBe([
        ['privacy:list', []],
        ['privacy:list', ['--restricted' => true]],
        ['privacy:open', [
            'type' => 'access', '--name' => 'Ada', '--email' => 'ada@example.com',
            '--description' => 'Sina uppgifter', '--by' => ARENDEN_NAMN,
        ]],
        ['estate:list', ['--by' => ARENDEN_NAMN]],
        ['estate:open', ['name' => 'Bo', 'email' => 'bo@example.com', '--jurisdiction' => 'SE', '--by' => ARENDEN_NAMN]],
    ]);
});

it('visar öppna ärenden med närmaste fristen först och utan namn och adress', function () {
    $sen = PrivacyRequest::factory()->create(['deadline_at' => today()->addDays(20)]);
    $tidig = PrivacyRequest::factory()->create(['deadline_at' => today()->addDays(6)]);
    PrivacyRequest::factory()->create(['status' => 'completed', 'closed_at' => now(), 'deadline_at' => today()->addDay()]);
    arendenInspelare();

    // expectsChoice jämför hela listan, så ett namn i den hade fällt provet.
    artisan('mimers', ['--by' => ARENDEN_NAMN])
        ->expectsChoice(ARENDEN_START, 'integritet', [
            'kund' => 'Kund',
            'integritet' => 'Integritet · 2 öppna, 6 d kvar',
            'dodsbon' => 'Dödsbon · inga öppna',
            'koder' => 'Inbjudningskoder',
            'drift' => 'Drift',
            'avsluta' => 'Avsluta',
        ])
        ->expectsQuestion('Integritet', 'oppna')
        ->expectsChoice('Vilket ärende?', 'tillbaka', [
            $tidig->reference => "{$tidig->reference} · access · received · 6 d kvar",
            $sen->reference => "{$sen->reference} · access · received · 20 d kvar",
            'tillbaka' => 'Tillbaka',
        ], true)
        ->expectsQuestion('Integritet', 'tillbaka')
        ->expectsQuestion(ARENDEN_START, 'avsluta')
        ->assertExitCode(0);
});

it('sammanfattar ärendena i huvudmenyn', function () {
    expect(PrivacySection::summary())->toBe('Integritet · inga öppna')
        ->and(EstateSection::summary())->toBe('Dödsbon · inga öppna');

    PrivacyRequest::factory()->create(['deadline_at' => today()->subDays(3)]);
    EstateCase::factory()->create();
    EstateCase::factory()->create(['closed_at' => now(), 'status' => EstateCase::STATUS_CLOSED]);

    expect(PrivacySection::summary())->toBe('Integritet · 1 öppet, försenat 3 d')
        ->and(EstateSection::summary())->toBe('Dödsbon · 1 öppet');
});
