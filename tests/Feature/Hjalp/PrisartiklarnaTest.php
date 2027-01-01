<?php

/*
 * Issue #2946 (M195), [[ADR-0141 Priser i kronor och dollar]]: hjälpen skriver
 * prisbeloppen i alla tre valutorna och säger att landet avgör.
 */

it('skriver beloppen i alla tre valutorna i de fyra artiklarna', function (string $sprak, string $artikel, array $belopp, string $rad) {
    // Grundarprisartikeln fick ny första mening 2027-01-01 (#3006).
    $datum = $artikel === 'whats-the-founder-price' ? '2027-01-01' : '2026-12-30';

    $text = (string) file_get_contents(lang_path("{$sprak}/help/articles/{$artikel}.md"));

    foreach ($belopp as $ett) {
        expect($text)->toContain($ett);
    }

    expect($text)->toContain($rad)
        ->and($text)->toContain("updated: \"{$datum}\"");
})->with(function () {
    $en = 'The currency follows the country you pay from: kronor in Sweden, dollars in the United States and euros everywhere else.';
    $sv = 'Valutan följer landet du betalar från: kronor i Sverige, dollar i USA och euro i övriga länder.';

    return [
        'en kostnad' => ['en', 'what-does-mimers-cost', ['€0 / SEK 0 / $0', '€39 / SEK 399 / $39', '€69 / SEK 699 / $69', '€29 / SEK 299 / $29', '€49 / SEK 499 / $49'], $en],
        'en grundarpris' => ['en', 'whats-the-founder-price', ['€29 / SEK 299 / $29', '€49 / SEK 499 / $49'], $en],
        'sv kostnad' => ['sv', 'what-does-mimers-cost', ['0 € / 0 kr / 0 USD', '39 € / 399 kr / 39 USD', '69 € / 699 kr / 69 USD', '29 € / 299 kr / 29 USD', '49 € / 499 kr / 49 USD'], $sv],
        'sv grundarpris' => ['sv', 'whats-the-founder-price', ['29 € / 299 kr / 29 USD', '49 € / 499 kr / 49 USD'], $sv],
    ];
});
