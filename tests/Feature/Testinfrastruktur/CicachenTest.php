<?php

/*
 * Issue 1871 · PHPStans cache och Pint mot diffen (ADR-0107 Riktning 3, 4 och 5).
 * Filerna läses som text; symfony/yaml finns inte i vendor.
 */

function cicachenFil(string $sokvag): string
{
    return file_get_contents(dirname(__DIR__, 3).'/'.$sokvag);
}

/** Stegets block: från dess rad till nästa steg eller filens slut. */
function cicachenSteg(string $text, string $startRad): string
{
    $start = strpos($text, $startRad);
    expect($start)->not->toBeFalse("raden $startRad saknas");
    $rest = substr($text, $start + strlen($startRad));
    $slut = preg_match('/^      - /m', $rest, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : strlen($rest);

    return $startRad.substr($rest, 0, $slut);
}

const CICACHEN_ACTION = '/- uses: actions\/cache@[0-9a-f]{40} # v\d+\.\d+\.\d+/';
const CICACHEN_NYCKEL = "key: phpstan-\${{ hashFiles('composer.lock', 'phpstan.neon') }}-\${{ github.sha }}";
const CICACHEN_RESTORE = "restore-keys: |\n            phpstan-\${{ hashFiles('composer.lock', 'phpstan.neon') }}-\n";

it('har ett cachesteg före Statisk analys i ci.yml med samma villkor som analysen', function () {
    $ci = cicachenFil('.github/workflows/ci.yml');
    $cache = cicachenSteg($ci, '      - uses: actions/cache@');

    expect($cache)->toMatch(CICACHEN_ACTION)
        ->toContain("if: steps.omfang.outputs.docs_only != 'true'")
        ->toContain('path: /tmp/phpstan')
        ->toContain(CICACHEN_NYCKEL)
        ->toContain(CICACHEN_RESTORE);
    expect(strpos($ci, 'actions/cache@'))->toBeLessThan(strpos($ci, '- name: Statisk analys'));

    $analys = cicachenSteg($ci, '      - name: Statisk analys');
    expect($analys)->toContain("if: steps.omfang.outputs.docs_only != 'true'")
        ->toContain('run: composer analyse');
    expect(file_exists(dirname(__DIR__, 3).'/phpstan.neon'))->toBeTrue();
    expect(cicachenFil('phpstan.neon'))->not->toContain('tmpDir');
});

it('har samma cachesteg och composer analyse i mariadb.yml, i ett enda jobb', function () {
    $m = cicachenFil('.github/workflows/mariadb.yml');
    $cache = cicachenSteg($m, '      - uses: actions/cache@');

    expect($cache)->toMatch(CICACHEN_ACTION)
        ->toContain('path: /tmp/phpstan')
        ->toContain(CICACHEN_NYCKEL)
        ->toContain(CICACHEN_RESTORE);
    expect(cicachenSteg($m, '      - name: Värm PHPStans cache'))->toContain('run: composer analyse');
    expect(strpos($m, 'actions/cache@'))->toBeGreaterThan(strpos($m, 'Installera beroenden'));

    preg_match_all('/^  [a-z_-]+:\s*$/m', substr($m, strpos($m, "\njobs:\n")), $jobb);
    expect($jobb[0])->toHaveCount(1);
});

it('låser att cache-actionen är densamma i båda filerna', function () {
    preg_match(CICACHEN_ACTION, cicachenFil('.github/workflows/ci.yml'), $a);
    preg_match(CICACHEN_ACTION, cicachenFil('.github/workflows/mariadb.yml'), $b);

    expect($a)->not->toBeEmpty()->and($a[0])->toBe($b[0]);
});

it('kör Pint mot diffen i Kodstandard och hela lint när pint.json eller composer.lock ändras', function () {
    $steg = cicachenSteg(cicachenFil('.github/workflows/ci.yml'), '      - name: Kodstandard');

    expect($steg)->toContain("if: steps.omfang.outputs.docs_only != 'true'")
        ->toContain('BASE_SHA: ${{ github.event.pull_request.base.sha }}')
        ->toContain('git diff --name-only "$BASE_SHA" HEAD')
        ->toContain('pint\.json|composer\.lock')
        ->toContain('composer lint')
        ->toContain('vendor/bin/pint --test --diff="$BASE_SHA"');
    expect(strpos($steg, 'composer lint'))->toBeLessThan(strpos($steg, '--diff='));
});

// vakt: skripten ska vara oförändrade, så provet är med flit grönt på basen.
it('lämnar skripten lint, analyse och phpstan i composer.json oförändrade', function () {
    $skript = json_decode(cicachenFil('composer.json'), true, 512, JSON_THROW_ON_ERROR)['scripts'];

    expect($skript['lint'])->toBe(['@php vendor/bin/pint --test'])
        ->and($skript['analyse'])->toBe(['@php vendor/bin/phpstan analyse --no-progress'])
        ->and($skript['phpstan'])->toBe(['@php vendor/bin/phpstan analyse --memory-limit=1G']);
});
