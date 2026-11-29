<?php

/*
 * Issue 1880 · Delade testhjälpare bor i tests/Support/Delade.
 *
 * Under `artisan test --parallel` laddar varje process bara sina egna
 * testfiler. En toppnivåfunktion i en *Test.php som en annan testfil anropar
 * finns då inte i den processen, och anropet ger "Call to undefined function".
 * Seriellt syns felet inte, eftersom alla filer laddas innan något test körs.
 * Provet läser testfilerna med PHP:s tokenizer och fäller varje sådan funktion.
 */

/**
 * Toppnivåfunktioner som filen definierar och funktionsnamn den anropar,
 * båda i gemener.
 *
 * @return array{0: list<string>, 1: list<string>}
 */
function hjalparnaDefinitionerOchAnrop(string $kod): array
{
    $t = token_get_all($kod);
    $definierade = [];
    $anropade = [];
    $djup = 0;
    $nasta = function (int $i) use ($t): int {
        do {
            $i++;
        } while (is_array($t[$i] ?? null) && $t[$i][0] === T_WHITESPACE);

        return $i;
    };

    foreach ($t as $i => $tok) {
        if ($tok === '{' || (is_array($tok) && in_array($tok[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
            $djup++;

            continue;
        }
        if ($tok === '}') {
            $djup--;

            continue;
        }
        if (! is_array($tok)) {
            continue;
        }
        if ($tok[0] === T_FUNCTION && $djup === 0) {
            $j = $nasta($i);
            if (is_array($t[$j]) && $t[$j][0] === T_STRING) {
                $definierade[] = strtolower($t[$j][1]);
            }

            continue;
        }
        if ($tok[0] !== T_STRING || ($t[$nasta($i)] ?? null) !== '(') {
            continue;
        }
        $k = $i - 1;
        while ($k >= 0 && is_array($t[$k]) && $t[$k][0] === T_WHITESPACE) {
            $k--;
        }
        $fore = $t[$k] ?? null;
        if (is_array($fore) && in_array($fore[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST], true)) {
            continue;
        }
        $anropade[] = strtolower($tok[1]);
    }

    return [$definierade, array_values(array_unique($anropade))];
}

/** @return list<string> */
function hjalparnaTestfiler(): array
{
    $filer = [];
    $rot = dirname(__DIR__, 2);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rot, FilesystemIterator::SKIP_DOTS)) as $fil) {
        if (str_ends_with($fil->getPathname(), 'Test.php')) {
            $filer[] = $fil->getPathname();
        }
    }
    sort($filer);

    return $filer;
}

it('har ingen hjälpare i en testfil som en annan testfil anropar', function () {
    $hem = [];
    $anrop = [];
    foreach (hjalparnaTestfiler() as $fil) {
        [$definierade, $anropade] = hjalparnaDefinitionerOchAnrop(file_get_contents($fil));
        foreach ($definierade as $namn) {
            $hem[$namn] = $fil;
        }
        $anrop[$fil] = $anropade;
    }

    $rot = dirname(__DIR__, 3).'/';
    $delade = [];
    foreach ($anrop as $fil => $anropade) {
        foreach ($anropade as $namn) {
            if (isset($hem[$namn]) && $hem[$namn] !== $fil) {
                $delade[] = $namn.'() i '.str_replace($rot, '', $hem[$namn]).' anropas från '.str_replace($rot, '', $fil);
            }
        }
    }

    expect($delade)->toBe([]);
});

// vakt: prövar sökningen själv mot påhittad text, så att en trasig tokenisering inte ser grön ut.
it('hittar en hjälpare som delas mellan två testfiler', function () {
    [$definierade] = hjalparnaDefinitionerOchAnrop("<?php\nfunction delad(): int\n{\n    return 1;\n}\nit('x', fn () => expect(1)->toBe(1));\n");
    [, $anropade] = hjalparnaDefinitionerOchAnrop("<?php\nit('y', function () {\n    expect(delad())->toBe(1);\n    \$x->delad2();\n    Klass::delad3();\n});\n");

    expect($definierade)->toBe(['delad'])
        ->and($anropade)->toContain('delad')
        ->and($anropade)->not->toContain('delad2')
        ->and($anropade)->not->toContain('delad3');
});

it('läser in varje fil i tests/Support/Delade från Pest.php', function () {
    $pest = file_get_contents(dirname(__DIR__, 2).'/Pest.php');

    expect($pest)->toContain("glob(__DIR__.'/Support/Delade/*.php')")
        ->and(glob(dirname(__DIR__, 2).'/Support/Delade/*.php'))->not->toBeEmpty()
        ->and(function_exists('todovyKontext'))->toBeTrue();
});
