<?php

use App\Support\GettingStarted\Steps;
use App\Support\Help\HelpLibrary;
use Illuminate\Support\Facades\Lang;

/*
 * M130 · #2123 · texterna i kom igång-centret.
 *
 * Rubrik, inledning och knapptext ligger i `lang/en/ui.php` under
 * `getting_started.*` ([[ADR-0118 Kom igång-centret]] § 7), och tipsens tre
 * budskap har flyttat in i Learn-modulernas artiklar (§ 9). Ingen sida ritar
 * texterna än — det gör #2124 — så provet läser katalogen och
 * hjälpbiblioteket direkt.
 *
 * Nycklarna prövas mot `Steps` i stället för mot en avskrift: ett nytt steg i
 * listan utan sträng faller här, och ett steg som byter nyckel följer med utan
 * att provet skrivs om.
 */

/**
 * `getting_started` som en platt lista punktnycklar → värde.
 *
 * @return array<string, string>
 */
function texternaGettingStarted(): array
{
    /** @var array<string, mixed> $gren */
    $gren = Lang::get('ui.getting_started', [], 'en');

    return texternaLov($gren, 'getting_started');
}

/**
 * @param  array<mixed>  $gren
 * @return array<string, string>
 */
function texternaLov(array $gren, string $prefix = ''): array
{
    $lov = [];

    foreach ($gren as $nyckel => $varde) {
        $nyckel = $prefix === '' ? (string) $nyckel : $prefix.'.'.$nyckel;

        $lov = is_array($varde) ? [...$lov, ...texternaLov($varde, $nyckel)] : [...$lov, $nyckel => (string) $varde];
    }

    return $lov;
}

it('har rubrik och inledning åt varje steg, och knapptext åt varje do-steg', function () {
    $text = texternaGettingStarted();
    $steg = (new Steps)->all();

    expect($steg)->toHaveCount(11);

    foreach ($steg as $ett) {
        $nyckel = 'getting_started.steps.'.$ett['key'];

        expect($text)->toHaveKey($nyckel.'.title')
            ->and($text)->toHaveKey($nyckel.'.intro')
            ->and(trim($text[$nyckel.'.title']))->not->toBe('')
            ->and(trim($text[$nyckel.'.intro']))->not->toBe('');

        if ($ett['type'] === 'do') {
            expect($text)->toHaveKey($nyckel.'.cta')
                ->and(trim($text[$nyckel.'.cta']))->not->toBe('');
        } else {
            // `learn` lär ut och har inget mål; en knapptext på ett sådant
            // steg hade varit en knapp utan ställe att gå till (§ 2).
            expect($text)->not->toHaveKey($nyckel.'.cta');
        }
    }
});

it('har exakt stegen i Steps under getting_started.steps', function () {
    /** @var array<string, mixed> $steg */
    $steg = Lang::get('ui.getting_started.steps', [], 'en');

    expect(array_keys($steg))->toBe(array_column((new Steps)->all(), 'key'))
        ->and(array_filter(
            array_keys(texternaGettingStarted()),
            static fn (string $nyckel): bool => str_ends_with($nyckel, '.cta'),
        ))->toHaveCount(8);
});

it('har en rubrik åt varje avsnitt som stegen använder', function () {
    /** @var array<string, string> $avsnitt */
    $avsnitt = Lang::get('ui.getting_started.sections', [], 'en');

    $iSteps = array_values(array_unique(array_column((new Steps)->all(), 'section')));

    expect(array_keys($avsnitt))->toBe($iSteps);

    foreach ($avsnitt as $rubrik) {
        expect(trim($rubrik))->not->toBe('');
    }
});

it('finns varje artikel som stegen pekar på i hjälpbiblioteket på engelska', function () {
    $katalog = (new HelpLibrary)->catalog('en');

    $saknas = [];

    foreach ((new Steps)->all() as $steg) {
        foreach ($steg['articles'] as $id) {
            if ($katalog->article($id) === null) {
                $saknas[] = "{$steg['key']}: {$id}";
            }
        }
    }

    expect($saknas)->toBe([]);
});

it('bär tipsens tre budskap i Learn-modulernas artiklar', function () {
    $katalog = (new HelpLibrary)->catalog('en');

    // tips.containers: containern håller allt som hör ihop, en per sak man
    // håller isär, och allt som hör dit stannar på ett ställe.
    $containrar = (string) $katalog->article('what-is-a-container')?->markdown;

    expect($containrar)->toContain('holds everything that belongs together')
        ->toContain('each thing you keep apart')
        ->toContain('stays in one place');

    // tips.structure: delarna behåller sina egna uppgifter och sin egen
    // information när de ligger inuti helheten.
    $struktur = (string) $katalog->article('how-do-i-organise-my-items')?->markdown;

    expect($struktur)->toContain('The parts keep their own details and their own tasks.');

    // tips.schedules: uppgiften påminner innan något ska göras och dyker upp
    // under Tasks i tid.
    $scheman = (string) $katalog->article('how-do-i-set-up-recurring-maintenance')?->markdown;

    expect($scheman)->toContain('reminds you before it is')
        ->toContain('turns up under **Tasks**')
        ->toContain('in time for you to act on it');
});

it('nämner varken båt, varv eller segling under getting_started', function () {
    $fel = [];

    foreach (texternaGettingStarted() as $nyckel => $varde) {
        if (preg_match('/\b(?:boat|boatyard|shipyard|sail|sailing|båt|varv|segla|segling)\b/iu', $varde) === 1) {
            $fel[] = "ui.{$nyckel}: {$varde}";
        }
    }

    expect($fel)->toBe([]);
});
