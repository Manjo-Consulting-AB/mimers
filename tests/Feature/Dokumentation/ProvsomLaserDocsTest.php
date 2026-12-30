<?php

// rott-pa-basen: issue 2974, vakten är grön på basen eftersom ingen fil bryter mot regeln i dag.

use Illuminate\Support\Facades\File;

/*
 * Issue #2974 · Ett prov som läser docs/ får inte starta node.
 *
 * Rör en PR bara docs/ hoppar ci.yml över `npm ci` och kör hela varje
 * provfil som nämner docs/ som sträng. Startar en sådan fil också node blir
 * den röd, men först i nästa rena dokumentations-PR (#2967, rättat i #2970).
 * Vakten fäller filen redan i den PR som inför kombinationen.
 *
 * Källan delas upp i PHP-tokens, så att ett anrop som bara står i en
 * kommentar eller i en sträng, som exemplen nedan, inte räknas.
 */

/** Samma mönster som steget Tester i ci.yml väljer provfiler med. */
const PROV_SOM_LASER_DOCS_MONSTER = '[\'"]docs[/\'"]';

/** Nämner källan docs/ så att ci.yml skulle köra filen i en ren docs-PR? */
function provSomLaserDocsNamnerDocs(string $kalla): bool
{
    return preg_match('~'.PROV_SOM_LASER_DOCS_MONSTER.'~', $kalla) === 1;
}

/** Har källan ett `exec(`-anrop med `node ` bland argumenten? */
function provSomLaserDocsStartarNode(string $kalla): bool
{
    $djup = 0;
    $efterExec = false;

    foreach (PhpToken::tokenize($kalla) as $token) {
        if ($token->isIgnorable()) {
            continue;
        }

        if ($djup === 0) {
            if ($efterExec && $token->text === '(') {
                $djup = 1;
            }

            $efterExec = ltrim($token->text, '\\') === 'exec';

            continue;
        }

        if ($token->text === '(') {
            $djup++;
        } elseif ($token->text === ')') {
            $djup--;
        } elseif ($token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE]) && str_contains($token->text, 'node ')) {
            return true;
        }
    }

    return false;
}

function provSomLaserDocsBryter(string $kalla): bool
{
    return provSomLaserDocsNamnerDocs($kalla) && provSomLaserDocsStartarNode($kalla);
}

it('låter inget prov som läser docs/ starta node', function () {
    $prov = collect(File::allFiles(base_path('tests')))
        ->filter(fn (SplFileInfo $fil): bool => str_ends_with($fil->getFilename(), 'Test.php'));

    // En tom lista hade sett grön ut utan att något prövats.
    expect($prov->filter(fn (SplFileInfo $fil): bool => provSomLaserDocsNamnerDocs(File::get($fil->getPathname()))))
        ->not->toBeEmpty();

    $brytande = $prov
        ->filter(fn (SplFileInfo $fil): bool => provSomLaserDocsBryter(File::get($fil->getPathname())))
        ->map(fn (SplFileInfo $fil): string => str_replace(base_path().'/', '', $fil->getPathname()))
        ->sort()
        ->values()
        ->all();

    expect($brytande)->toBe([], implode(', ', $brytande).': Flytta provet som läser docs/ till en egen fil. ci.yml kör den utan node_modules.');
});

it('slår till på en text som både läser docs/ och startar node', function () {
    $docs = "<?php file_get_contents(base_path('docs/Översikt.md'));\n";
    $node = "exec('node --input-type=module -e '.escapeshellarg(\$kod).' 2>&1', \$rader, \$status);\n";

    expect(provSomLaserDocsBryter($docs.$node))->toBeTrue()
        ->and(provSomLaserDocsBryter($docs."\\exec(\"TZ=UTC node {\$skript}\");\n"))->toBeTrue()
        ->and(provSomLaserDocsBryter($docs))->toBeFalse()
        ->and(provSomLaserDocsBryter('<?php '.$node))->toBeFalse()
        ->and(provSomLaserDocsBryter($docs.'// '.$node))->toBeFalse()
        ->and(provSomLaserDocsBryter($docs."exec('bash -n skript.sh'); \$text = 'node ';\n"))->toBeFalse();
});

it('fäller inte sig själv', function () {
    $kalla = File::get(__FILE__);

    expect(provSomLaserDocsNamnerDocs($kalla))->toBeTrue()
        ->and(provSomLaserDocsStartarNode($kalla))->toBeFalse();
});

it('använder samma mönster som ci.yml väljer prov med', function () {
    $ci = File::get(base_path('.github/workflows/ci.yml'));

    expect(preg_match('~grep -rlE "((?:\\\\.|[^"\\\\])*)" tests~', $ci, $traff))->toBe(1)
        ->and(str_replace('\\"', '"', $traff[1]))->toBe(PROV_SOM_LASER_DOCS_MONSTER);
});
