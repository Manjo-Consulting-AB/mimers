<?php

namespace App\Support\Field;

/**
 * Ett tals decimalsträng som den ska läsas, utan de sex decimaler servern
 * lagrar (DECIMAL(20,6)) och utan inledande nollor.
 *
 * Regeln är densamma som i `resources/js/components/fields/fieldPresentation.js`
 * (`formatDecimal()` och `formatSeriesNumber()`), och bor här så att pärmen
 * och HTML-exporten skriver talet på ett ställe. `12.500000` blir `12.5`,
 * `5.000000` blir `5` och `007.10` blir `7.1`.
 *
 * **Standardsvaret är landsneutralt:** punkt som decimaltecken och ingen
 * tusentalsavgränsare, samma form som exportens datum (`Y-m-d`) och belopp
 * (`MinorUnits::format()`). HTML-exporten följer därför inte
 * `format_locale` ([[ADR-0114 Format för tal och datum]] § 9 gäller bara
 * pärmen). Pärmen skickar formatets tecken i stället.
 *
 * **Siffrorna läses aldrig som `float`.** 14 heltalssiffror och 6 decimaler
 * är 20 värdesiffror, och en double räcker bara till 15–16; strängen delas
 * därför vid punkten och heltalsdelen grupperas som sträng.
 */
final class DecimalText
{
    /**
     * Decimalsträngen i läsbar form.
     *
     * Avslutande nollor i decimaldelen och inledande nollor i heltalsdelen
     * tas bort; blir decimalerna tomma skrivs inget decimaltecken. Med
     * `$groupSeparator` grupperas heltalsdelen tre och tre, utan den
     * grupperas den inte. Ett värde som inte är en decimalsträng returneras
     * som det kom — servern har redan prövat formatet
     * (App\Actions\Field\ItemFieldInput och FieldPointRules).
     */
    public static function format(string $value, string $decimalSeparator = '.', ?string $groupSeparator = null): string
    {
        $text = trim($value);

        if (preg_match('/^([+-]?)(\d+)(?:\.(\d+))?$/', $text, $match) !== 1) {
            return $text;
        }

        $sign = $match[1];
        $whole = ltrim($match[2], '0');
        $decimals = rtrim($match[3] ?? '', '0');

        // `"0"` och `"000"` har ett heltal kvar; inledande nollor bort.
        if ($whole === '') {
            $whole = '0';
        }

        if ($groupSeparator !== null && $groupSeparator !== '') {
            $whole = (string) preg_replace_callback(
                '/\B(?=(\d{3})+$)/',
                fn (): string => $groupSeparator,
                $whole,
            );
        }

        return $decimals === ''
            ? $sign.$whole
            : $sign.$whole.$decimalSeparator.$decimals;
    }
}
