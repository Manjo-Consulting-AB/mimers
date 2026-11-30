<?php

// rott-pa-basen: ett nytt prov på valvet; docs/Backlog följer redan regeln och fixturerna bär sina egna hjälpfunktioner, så provet är grönt på basen.

/*
 * Issue 554 (M105, ADR-0106 Riktning 4). Varje issue i valvet från 552 och
 * framåt bär exakt en rad `**Användartext:**`, så att releaseritualen har
 * något att samla ihop. Raden är antingen ett streck (inget användaren
 * märker) eller ett slag inom backticks följt av en mening. Issuer under 552
 * är skrivna före regeln och kontrolleras inte.
 */

/** Första issuenumret som måste bära raden. */
function användartextFrån(): int
{
    return 552;
}

/**
 * Felen i en backlogfils text, ett meddelande per avsnitt som bryter regeln.
 * Ett avsnitt är en rubrik `### N. …` eller `### Na. …` fram till nästa
 * rubrik på nivå två eller tre.
 *
 * @return list<string>
 */
function användartextFel(string $fil, string $text): array
{
    $avsnitt = [];
    $nummer = null;

    foreach (explode("\n", $text) as $rad) {
        if (preg_match('/^###\s+(\d+)[a-z]?\.\s/', $rad, $träff) === 1) {
            $nummer = (int) $träff[1];
            $avsnitt[] = ['nummer' => $nummer, 'rader' => []];

            continue;
        }

        if (preg_match('/^#{2,3}\s/', $rad) === 1) {
            $nummer = null;

            continue;
        }

        if ($nummer !== null && str_starts_with($rad, '**Användartext:**')) {
            $avsnitt[array_key_last($avsnitt)]['rader'][] = rtrim($rad);
        }
    }

    $fel = [];

    foreach ($avsnitt as $a) {
        if ($a['nummer'] < användartextFrån()) {
            continue;
        }

        $n = $a['nummer'];

        if (count($a['rader']) !== 1) {
            $fel[] = "{$fil}: issue {$n} har ".count($a['rader']).' rader med **Användartext:**, kravet är exakt en.';

            continue;
        }

        $giltig = preg_match('/^\*\*Användartext:\*\* (—|`(new|improved|fixed|mcp)` \S.*)$/u', $a['rader'][0]) === 1;

        if (! $giltig) {
            $fel[] = "{$fil}: issue {$n} har en ogiltig **Användartext:**-rad: {$a['rader'][0]}";
        }
    }

    return $fel;
}

function användartextAvsnitt(string $nummer, string ...$rader): string
{
    return "## Milstolpe\n\n### {$nummer}. Rubrik\n\nBrödtext.\n\n".implode("\n", $rader)."\n\n## Slut\n";
}

it('är grönt mot docs/Backlog som den står', function () {
    $fel = [];

    foreach (glob(base_path('docs/Backlog').'/*.md') ?: [] as $fil) {
        $text = file_get_contents($fil);
        expect($text)->not->toBeFalse();
        $fel = array_merge($fel, användartextFel(basename($fil), (string) $text));
    }

    expect($fel)->toBe([], implode("\n", $fel));
});

it('fäller ett avsnitt från 552 som bryter regeln', function (string $text) {
    $fel = användartextFel('M999 Fixtur.md', $text);

    expect($fel)->toHaveCount(1);
    expect($fel[0])->toContain('M999 Fixtur.md')->toContain('552');
})->with([
    'saknar raden' => [fn () => användartextAvsnitt('552')],
    'två rader' => [fn () => användartextAvsnitt('552', '**Användartext:** —', '**Användartext:** —')],
    'okänt slag' => [fn () => användartextAvsnitt('552', '**Användartext:** `broken` Something changed.')],
    'slag utan mening' => [fn () => användartextAvsnitt('552', '**Användartext:** `new`')],
    'slag utan backticks' => [fn () => användartextAvsnitt('552', '**Användartext:** new Something changed.')],
    'streck med text' => [fn () => användartextAvsnitt('552', '**Användartext:** — och mer')],
    'delad issue' => [fn () => användartextAvsnitt('552a')],
]);

it('släpper ett giltigt avsnitt', function (string $rad) {
    expect(användartextFel('M999 Fixtur.md', användartextAvsnitt('552', $rad)))->toBe([]);
})->with([
    'streck' => ['**Användartext:** —'],
    'new' => ['**Användartext:** `new` A page shows what changed.'],
    'improved' => ['**Användartext:** `improved` Search is faster.'],
    'fixed' => ['**Användartext:** `fixed` Saving no longer fails.'],
    'mcp' => ['**Användartext:** `mcp` Agents can list loans.'],
]);

it('kontrollerar inte avsnitt under 552', function () {
    expect(användartextFel('M999 Fixtur.md', användartextAvsnitt('551')))->toBe([]);
    expect(användartextFel('M999 Fixtur.md', användartextAvsnitt('12a')))->toBe([]);
});

it('låter en rad i ett annat avsnitt inte räknas', function () {
    $text = användartextAvsnitt('552', '**Användartext:** —')."\n### 553. Nästa\n\nIngen rad här.\n";

    $fel = användartextFel('M999 Fixtur.md', $text);

    expect($fel)->toHaveCount(1);
    expect($fel[0])->toContain('553');
});
