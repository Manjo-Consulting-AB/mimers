<?php

/*
 * Issue 1117: Semgrep och Dependabot i ci.yml.
 * Texten läses som sträng; symfony/yaml finns inte i vendor.
 */

function ciText(): string
{
    return file_get_contents(base_path('.github/workflows/ci.yml'));
}

/** Stegets block: från dess `- name:`-rad till nästa steg eller filens slut. */
function ciStegBlock(string $namn): string
{
    $ok = preg_match('/^      - name: '.preg_quote($namn, '/').'\n((?:(?!      - ).*\n?)*)/m', ciText(), $m);
    expect($ok)->toBe(1, "steget $namn saknas i ci.yml");

    return $m[0];
}

it('har ett Semgrep-steg med tre regelsamlingar som inte fäller bygget', function () {
    $steg = ciStegBlock('Semgrep');

    expect($steg)->toContain('continue-on-error: true')
        ->toContain('pip install semgrep')
        ->toContain('--config p/php')
        ->toContain('--config p/javascript')
        ->toContain('--config p/secrets')
        ->toContain('app/ routes/ config/ resources/js/')
        ->toContain('--sarif-output=semgrep.sarif');
    expect(substr_count(ciText(), 'semgrep scan'))->toBe(1);
});

it('laddar upp Semgreps SARIF även när steget misslyckats', function () {
    $steg = ciStegBlock('Ladda upp Semgrep-rapport');

    expect($steg)->toContain('github/codeql-action/upload-sarif@')
        ->toContain('sarif_file: semgrep.sarif')
        ->toContain('category: semgrep')
        ->toContain('always()')
        ->toContain("hashFiles('semgrep.sarif') != ''")
        ->toContain("steps.omfang.outputs.docs_only != 'true'");
});

// vakt: negativt krav (inget nytt jobb, ingen .semgrepignore) som med flit är grönt på basen
it('lägger inget nytt jobb i ci.yml och ingen semgrepignore', function () {
    preg_match_all('/^  [a-z_-]+:\s*$/m', substr(ciText(), strpos(ciText(), "\njobs:\n")), $jobb);

    expect($jobb[0])->toHaveCount(1)
        ->and(trim($jobb[0][0]))->toBe('test:');
    expect(file_exists(base_path('.semgrepignore')))->toBeFalse();
});

it('bevakar composer, npm och github-actions dagligen med fem PR:er och en grupp för minor och patch', function () {
    $fil = file_get_contents(base_path('.github/dependabot.yml'));

    expect($fil)->toMatch('/^version: 2$/m');
    foreach (['composer', 'npm', 'github-actions'] as $ekosystem) {
        expect($fil)->toMatch('/- package-ecosystem: '.$ekosystem.'\n    directory: \/\n    schedule:\n      interval: daily\n    open-pull-requests-limit: 5\n    groups:\n      [\w-]+:\n        applies-to: version-updates\n        update-types:\n          - minor\n          - patch\n/');
    }
    expect(substr_count($fil, 'package-ecosystem:'))->toBe(3);
    expect(str_contains($fil, 'weekly'))->toBeFalse();
    expect(str_contains($fil, "applies-to: security-updates\n"))->toBeFalse();
    expect($fil)->toContain('ADR-0104');
});
