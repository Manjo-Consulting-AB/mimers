<?php

/*
 * Vilka som får svenska, se [[ADR-0133 Svenska som andra språk]] § 5.
 *
 * `SWEDISH_TESTERS` i .env är en kommaseparerad lista med e-postadresser.
 * Listan blir här gemener utan blanksteg och tomma poster, så att
 * App\Support\Notification\LocaleResolver bara behöver jämföra. Tom eller
 * saknad variabel ger en tom lista, och då får ingen svenska.
 *
 * Filen är enda stället som läser env(): servern kör `config:cache`.
 */
return [
    'swedish_testers' => array_values(array_filter(
        array_map(
            fn (string $address): string => mb_strtolower(trim($address)),
            explode(',', (string) env('SWEDISH_TESTERS', '')),
        ),
        fn (string $address): bool => $address !== '',
    )),
];
