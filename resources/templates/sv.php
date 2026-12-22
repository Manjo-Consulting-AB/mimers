<?php

/*
 * Mimers egna mallar på svenska, se [[ADR-0101 Mallarna]] och
 * [[ADR-0133 Svenska som andra språk]] § 1.
 *
 * Samma `key`, samma ordning och samma struktur som en.php — det prövar
 * tests/Feature/Mall/MimersMallarTest.php. Orden är förslag som en svensk
 * ägare känner igen, inte översättningar ord för ord.
 */

return [
    [
        'key' => 'sailboat',
        'name' => 'Båt',
        'agent_rules' => null,
        'content' => [
            'categories' => [
                [
                    'name' => 'Motor',
                    'children' => [
                        ['name' => 'Drivlina'],
                        ['name' => 'Kylning'],
                    ],
                ],
                ['name' => 'Rigg och segel'],
                ['name' => 'El'],
                ['name' => 'Försäkring och papper'],
                ['name' => 'Skrov och däck'],
                ['name' => 'Säkerhet ombord'],
                ['name' => 'Pentry och stuvutrymmen'],
                ['name' => 'Vinterförvaring'],
            ],
            'fields' => [
                ['label' => 'Tillverkare', 'type' => 'text'],
                ['label' => 'Modell', 'type' => 'text'],
                ['label' => 'Serienummer', 'type' => 'text'],
                ['label' => 'Garanti till', 'type' => 'date'],
            ],
        ],
    ],
    [
        'key' => 'caravan',
        'name' => 'Husvagn',
        'agent_rules' => null,
        'content' => [
            'categories' => [
                ['name' => 'Chassi och dragkoppling'],
                ['name' => 'El och batteri'],
                ['name' => 'Vatten och avlopp'],
                ['name' => 'Gasol'],
                ['name' => 'Inredning'],
                ['name' => 'Förtält och tillbehör'],
                ['name' => 'Försäkring och papper'],
                ['name' => 'Vinterförvaring'],
            ],
            'fields' => [
                ['label' => 'Tillverkare', 'type' => 'text'],
                ['label' => 'Modell', 'type' => 'text'],
                ['label' => 'Serienummer', 'type' => 'text'],
                ['label' => 'Garanti till', 'type' => 'date'],
            ],
        ],
    ],
    [
        'key' => 'house',
        'name' => 'Hus',
        'agent_rules' => null,
        'content' => [
            'categories' => [
                ['name' => 'Grund och stomme'],
                ['name' => 'Tak och hängrännor'],
                ['name' => 'Fasad och fönster'],
                ['name' => 'Värme och ventilation'],
                ['name' => 'El och belysning'],
                ['name' => 'Vatten och avlopp'],
                ['name' => 'Trädgård'],
                ['name' => 'Dokument och försäkring'],
            ],
            'fields' => [
                ['label' => 'Byggår', 'type' => 'number'],
                ['label' => 'Garanti till', 'type' => 'date'],
            ],
        ],
    ],
    [
        'key' => 'car',
        'name' => 'Bil',
        'agent_rules' => null,
        'content' => [
            'categories' => [
                [
                    'name' => 'Motor och drivlina',
                    'children' => [
                        ['name' => 'Kamrem'],
                        ['name' => 'Olja och filter'],
                    ],
                ],
                ['name' => 'Bromsar'],
                ['name' => 'Däck och hjul'],
                ['name' => 'El och belysning'],
                ['name' => 'Kaross och lack'],
                ['name' => 'Service och besiktning'],
                ['name' => 'Papper och försäkring'],
                ['name' => 'Tillbehör'],
            ],
            'fields' => [
                ['label' => 'Tillverkare', 'type' => 'text'],
                ['label' => 'Modell', 'type' => 'text'],
                ['label' => 'Serienummer', 'type' => 'text'],
                ['label' => 'Registreringsnummer', 'type' => 'text'],
                ['label' => 'Garanti till', 'type' => 'date'],
            ],
        ],
    ],
    [
        'key' => 'other',
        'name' => 'Annat',
        'agent_rules' => null,
        'content' => [
            'categories' => [
                ['name' => 'Dokument'],
                ['name' => 'Förvaring'],
                ['name' => 'Verktyg'],
                ['name' => 'Underhåll'],
                ['name' => 'Kvitton och garantier'],
                ['name' => 'Övrigt'],
            ],
            'fields' => [
            ],
        ],
    ],
];
