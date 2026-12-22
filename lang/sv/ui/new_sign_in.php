<?php

// Mejlet om en inloggning från en ny webbläsare.
return [
    'subject' => 'Ny inloggning på Mimers',
    'line' => 'Någon har loggat in på ditt Mimers-konto från en webbläsare som vi inte har sett de senaste 12 månaderna.',
    'time' => 'Tid (UTC): :time',
    'device' => 'Enhet: :device',
    'group' => 'IP-grupp: :group',
    'method' => 'Inloggningssätt: :method',
    'methods' => [
        'password' => 'Lösenord',
        'magic_link' => 'Inloggningslänk',
        'api_token' => 'API-token',
        'passkey' => 'Passkey',
    ],
    'unknown_device' => 'Okänd enhet',
    'unknown_group' => 'Okänd',
    'not_you' => 'Om det inte var du: logga in, avsluta sessionen och byt lösenord under Säkerhet.',
    'action' => 'Öppna säkerhetsinställningarna',
];
