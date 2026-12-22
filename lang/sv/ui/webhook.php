<?php

// Inställningssidan för webhooks. Läses av utvecklare.
return [
    'title' => 'Webhooks',
    'heading' => 'Webhooks',
    'intro' => 'Skicka händelser till dina egna system. Varje leverans signeras, så att mottagaren kan kontrollera att den kommer från oss.',

    'account_label' => 'Konto',

    'secret_label' => 'Hemligheten',
    'secret_description' => 'Verifiera signaturen med den: HMAC-SHA256 över anropets body, med hemligheten som nyckel. Utan den går våra leveranser inte att skilja från någon annans.',
    'secret_once' => 'Det här är enda gången hemligheten visas. Om du tappar bort den får du ta bort webhooken och skapa en ny.',

    'copy' => 'Kopiera hemligheten',
    'copied' => 'Hemligheten är kopierad',

    'create_heading' => 'Ny webhook',

    'url_label' => 'Adress',
    'url_hint' => 'En publik https-adress. Adresser i privata nätverk, på själva servern eller utan https avvisas.',

    'event_types_label' => 'Händelser',

    'event_type' => [
        'task' => [
            'due' => [
                'label' => 'Uppgift förfaller',
                'description' => 'När en återkommande uppgift blir synlig eller förfaller.',
            ],
            'overdue' => [
                'label' => 'Uppgift är försenad',
                'description' => 'När en uppgift har passerat sitt datum utan att ha bockats av.',
            ],
        ],
        'loan' => [
            'due' => [
                'label' => 'Utlånat ska lämnas tillbaka',
                'description' => 'När ett utlånat objekt närmar sig sitt återlämningsdatum.',
            ],
        ],
        'quota' => [
            'warning' => [
                'label' => 'Lagringen börjar ta slut',
                'description' => 'När en kvot i planen passerar 80 eller 100 procent.',
            ],
        ],
        'invitation' => [
            'received' => [
                'label' => 'Inbjudan till en container',
                'description' => 'När någon bjuder in en medlem till kontot.',
            ],
        ],
        'transfer' => [
            'requested' => [
                'label' => 'Ägarbyte begärt',
                'description' => 'När någon vill ta över ett konto.',
            ],
        ],
        'account' => [
            'inactive' => [
                'label' => 'Kontot stängs på grund av inaktivitet',
                'description' => 'Innan ett konto stängs för att det inte har använts.',
            ],
        ],
    ],

    'create' => 'Skapa webhook',

    'edit' => 'Redigera',
    'save' => 'Spara',
    'cancel' => 'Avbryt',

    'list_heading' => 'Kontots webhooks',
    'empty' => 'Kontot har inga webhooks ännu.',

    'inactive_badge' => 'Avstängd',

    'disabled_by_system' => 'Systemet stängde av den efter upprepade misslyckade leveranser. Slå på den igen när adressen fungerar – då börjar räkningen om från noll.',
    'disabled_by_user' => 'Du stängde av den. Slå på den igen när du vill få leveranserna igen.',

    'deactivate' => 'Stäng av',
    'activate' => 'Slå på',

    'destroy' => 'Ta bort',
    'destroy_confirm' => 'Ta bort webhooken? Hemligheten försvinner med den, och en ny webhook får en ny hemlighet.',
];
