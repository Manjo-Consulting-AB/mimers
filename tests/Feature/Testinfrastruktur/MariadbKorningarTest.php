<?php

/*
 * Issue 2555 · MariaDB-sviten per natt och per release.
 * Filen läses som text; symfony/yaml finns inte i vendor.
 */

function mariadbKorningarFil(): string
{
    return file_get_contents(dirname(__DIR__, 3).'/.github/workflows/mariadb.yml');
}

/** Blocket under en toppnivånyckel, till nästa toppnivånyckel eller filens slut. */
function mariadbKorningarBlock(string $text, string $nyckel): string
{
    $start = strpos($text, "\n".$nyckel.":\n");
    expect($start)->not->toBeFalse("nyckeln $nyckel saknas");
    $rest = substr($text, $start + strlen("\n".$nyckel.":\n"));
    $slut = preg_match('/^[a-z_-]+:/m', $rest, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : strlen($rest);

    return substr($rest, 0, $slut);
}

it('triggas av schema, versionstagg och workflow_dispatch - inte av push till en gren', function () {
    $on = mariadbKorningarBlock(mariadbKorningarFil(), 'on');

    expect($on)->toContain("  schedule:\n")
        ->toContain("    - cron: '43 2 * * *'\n")
        ->toContain("  push:\n")
        ->toContain("    tags:\n")
        ->toContain("      - 'v*'\n")
        ->toContain("  workflow_dispatch:\n");
    expect($on)->not->toContain('branches:');
    expect($on)->not->toContain('paths:');
});

it('har fortfarande exakt ett jobb', function () {
    $jobb = mariadbKorningarBlock(mariadbKorningarFil(), 'jobs');

    preg_match_all('/^  [a-z_-]+:\s*$/m', $jobb, $m);
    expect($m[0])->toHaveCount(1);
});
