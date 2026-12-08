<?php

namespace App\Support;

/**
 * Bara länktexten i en itemlänk — [[ADR-0120 Länkar mellan items i fler
 * fält]] § 5.
 *
 * Där ett fält visas utan segment (itemlistan, sökträffar, PDF-pärmen,
 * e-post) blir `[Motorn](item:01J…)` bara `Motorn`, utan länk och utan
 * struken stil. Det kräver ingen uppslagning: texten är det skribenten själv
 * skrev.
 *
 * **Bara itemlänkar rörs.** Ingen annan Markdown tolkas; `**fet**` står kvar
 * som tecken, och texten utanför länkarna ändras inte. Länktexten avkodas:
 * `\[` och `\]` blir `[` och `]`, eftersom `escapeLinkText()` i
 * useItemLinkInput.js skrev dem för länkens egen form och användaren aldrig
 * ska se de omvända snedstrecken. Bara de två tecknen rörs, och bara inuti
 * länktexten (ADR-0120 § 2 och 5).
 */
final class ItemLinkText
{
    /*
     * Länktexten får innehålla escapade tecken (`\x`), så att ett `]` som
     * skribenten skrev i namnet inte avslutar länken i förtid — samma form
     * som `escapeLinkText()` i useItemLinkInput.js skapar.
     *
     * Båda kvantifierarna är possessiva. Utan `++`/`*+` backar PCRE tillbaka
     * genom hela länktexten för varje tecken, och en länktext på några tusen
     * tecken spränger JIT-stacken: `preg_replace_callback()` ger `null` och
     * hela texten blev tom. En possessiv kvantifierare behöver aldrig backa,
     * eftersom `]` ändå avslutar länken.
     */
    private const LINK = <<<'REGEX'
/\[((?:[^\[\]\\]++|\\.)*+)\]\(item:[0-9A-Za-z]{26}\)/
REGEX;

    /**
     * Texten med varje `[text](item:<ULID>)` ersatt av `text`, och inget
     * annat ändrat. `null` förblir `null`, så en tom anteckning går att
     * skilja från en som blev tom efter ersättningen.
     */
    public static function plain(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $plain = preg_replace_callback(
            self::LINK,
            static fn (array $match): string => str_replace(['\\[', '\\]'], ['[', ']'], $match[1]),
            $text,
        );

        // `preg_replace_callback()` ger `null` vid ett regexfel (till exempel
        // slut på stacken). Bättre att visa texten orörd än att visa ingenting.
        return $plain ?? $text;
    }
}
