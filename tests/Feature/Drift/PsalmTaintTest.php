<?php

/**
 * Issue 1846: Psalm taint-analys i ci.yml, bara för dataflöde.
 */
function psalmCi(): string
{
    return file_get_contents(base_path('.github/workflows/ci.yml'));
}

it('har psalm och laravel-pluginet i require-dev och ett taint-skript med en tråd', function () {
    $composer = json_decode(file_get_contents(base_path('composer.json')), true);

    expect($composer['require-dev'])->toHaveKeys(['vimeo/psalm', 'psalm/plugin-laravel']);
    expect($composer['scripts']['taint'][0])->toContain('psalm --taint-analysis')->toContain('--threads=1');
});

it('analyserar app, routes och config med laravel-pluginet', function () {
    $xml = file_get_contents(base_path('psalm.xml'));

    expect($xml)->toContain('Psalm\LaravelPlugin\Plugin')
        ->toContain('<directory name="app" />')
        ->toContain('<directory name="routes" />')
        ->toContain('<directory name="config" />');

    expect($xml)->not->toContain('name="tests"');
    expect($xml)->not->toContain('name="database"');
    expect($xml)->not->toContain('name="vendor"');
});

it('kör Psalm efter Semgrep utan att fälla bygget och laddar upp SARIF', function () {
    $ci = psalmCi();

    expect(strpos($ci, '- name: Psalm taint-analys'))->toBeGreaterThan(strpos($ci, '- name: Semgrep'));

    $steg = substr($ci, strpos($ci, '- name: Psalm taint-analys'));
    $steg = substr($steg, 0, strpos($steg, '- name: Ladda upp Psalm-rapport'));
    expect($steg)->toContain('continue-on-error: true')
        ->toContain("steps.omfang.outputs.docs_only != 'true'")
        ->toContain('--taint-analysis')
        ->toContain('--report=psalm-taint.sarif');

    expect($ci)->toContain('github/codeql-action/upload-sarif@')
        ->toContain('category: psalm')
        ->toContain('security-events: write');
});
