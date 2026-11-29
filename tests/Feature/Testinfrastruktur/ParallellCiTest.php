<?php

use Illuminate\Support\Facades\ParallelTesting;

/*
 * Issue 1870 · CI kör testsviten parallellt (ADR-0107 Riktning 1, 2 och 5).
 *
 * Steget `Tester` i ci.yml kör `artisan test --parallel` för en vanlig PR;
 * `composer test` och den lokala körningen är oförändrade, eftersom
 * agentmaskinen inte klarar parallellkörning. Filen läser ci.yml och
 * composer.json som text, samma grepp som TestsvitensTidsgransTest.
 */

function parallellCiYml(): string
{
    return file_get_contents(dirname(__DIR__, 3).'/.github/workflows/ci.yml');
}

/** @return array<string, mixed> */
function parallellCiKomposer(): array
{
    return json_decode(
        file_get_contents(dirname(__DIR__, 3).'/composer.json'),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );
}

/** Stegets `run`-block, från `- name: Tester` till nästa steg. */
function parallellCiTesterSteg(): string
{
    preg_match('/^      - name: Tester\n(.*?)(?=^      - name: |\z)/ms', parallellCiYml(), $traff);

    return $traff[1] ?? '';
}

it('kör artisan test --parallel för en vanlig PR, efter förutsättningarna och config:clear', function () {
    $steg = parallellCiTesterSteg();
    $vanlig = explode('exit 0', $steg)[0];

    expect($steg)->not->toBe('')
        ->and($vanlig)->toContain('php .github/scripts/testforutsattningar.php')
        ->and($vanlig)->toContain('php artisan config:clear --ansi')
        ->and($vanlig)->toContain('php artisan test --parallel')
        ->and($vanlig)->not->toContain('composer test')
        ->and($vanlig)->not->toContain('--processes')
        ->and(strpos($vanlig, 'testforutsattningar.php'))->toBeLessThan(strpos($vanlig, 'config:clear'))
        ->and(strpos($vanlig, 'config:clear'))->toBeLessThan(strpos($vanlig, 'test --parallel'));
});

it('behåller stegets namn Tester', function () {
    expect(parallellCiYml())->toContain("      - name: Tester\n");
});

it('kör grenen för en ren docs-PR seriellt med --filter', function () {
    $docs = explode('exit 0', parallellCiTesterSteg())[1] ?? '';

    expect($docs)->toContain('php artisan test --filter=')
        ->and($docs)->not->toContain('--parallel');
});

it('lägger inte --parallel i composer.json:s test-skript', function () {
    $skript = parallellCiKomposer()['scripts']['test'];

    expect(implode("\n", $skript))->not->toContain('--parallel');
});

it('har brianium/paratest under require-dev och inte under require', function () {
    $komposer = parallellCiKomposer();

    expect($komposer['require-dev'])->toHaveKey('brianium/paratest')
        ->and($komposer['require'])->not->toHaveKey('brianium/paratest');
});

it('ger samma sökväg som i dag när ingen token finns', function () {
    $tidigare = $_SERVER['TEST_TOKEN'] ?? null;
    unset($_SERVER['TEST_TOKEN']);

    try {
        expect(ParallelTesting::token())->toBeFalse()
            ->and(testSokvag('/tmp/x/nycklar'))->toBe('/tmp/x/nycklar');
    } finally {
        if ($tidigare !== null) {
            $_SERVER['TEST_TOKEN'] = $tidigare;
        }
    }
});

it('lägger token som suffix när token är satt', function () {
    $tidigare = $_SERVER['TEST_TOKEN'] ?? null;
    $_SERVER['TEST_TOKEN'] = '7';

    try {
        expect(testSokvag('/tmp/x/nycklar'))->toBe('/tmp/x/nycklar_test_7');
    } finally {
        if ($tidigare !== null) {
            $_SERVER['TEST_TOKEN'] = $tidigare;
        } else {
            unset($_SERVER['TEST_TOKEN']);
        }
    }
});
