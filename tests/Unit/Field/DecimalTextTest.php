<?php

use App\Support\Field\DecimalText;

/*
 * Issue 2263 · HTML-exporten visar talfält utan serverns sex decimaler
 * ([[ADR-0089 Egna fält på items]] § Riktning 9).
 *
 * Regeln är densamma som `formatDecimal()` och `formatSeriesNumber()` i
 * resources/js/components/fields/fieldPresentation.js, och proven håller
 * dem i takt. Varje "Klart när"-punkt om formateringen har ett prov här;
 * exportproven bor i tests/Feature/Export/TalIHtmlExportenTest.php.
 */

it('tar bort avslutande nollor och inledande nollor men behåller tecknet', function (string $värde, string $väntat) {
    expect(DecimalText::format($värde))->toBe($väntat);
})->with([
    'decimalerna bort' => ['12.500000', '12.5'],
    'heltalet kvar' => ['5.000000', '5'],
    'negativt tal' => ['-0.250000', '-0.25'],
    'inledande nollor' => ['007.10', '7.1'],
    'noll decimaler' => ['0.000000', '0'],
    'plus och nollor' => ['+3.000000', '+3'],
]);

it('grupperar heltalsdelen tre och tre med formatets avgränsare', function () {
    expect(DecimalText::format('1301.250000', ',', "\u{00A0}"))->toBe("1\u{00A0}301,25");
});

it('grupperar inte utan avgränsare', function () {
    expect(DecimalText::format('1301.250000'))->toBe('1301.25');
});

it('skriver 20 värdesiffror med alla siffror kvar, utan att läsa dem som float', function () {
    // DECIMAL(20,6) ryms inte i en double; en float hade tappat de sista
    // decimalerna. Provet läser strängen oförändrad.
    expect(DecimalText::format('12345678901234.123456'))->toBe('12345678901234.123456')
        ->and(DecimalText::format('12345678901234.123456', ',', ' '))->toBe('12 345 678 901 234,123456');
});

it('returnerar ett värde som inte är en decimalsträng som det kom', function (string $värde, string $väntat) {
    expect(DecimalText::format($värde))->toBe($väntat);
})->with([
    'bokstäver' => ['abc', 'abc'],
    'tomt' => ['', ''],
    'redan formaterat' => ['1,5', '1,5'],
]);
