<?php

// Inloggning, registrering, inloggningslänk och verifiering av adressen.
return [
    'login' => [
        'title' => 'Logga in',
        'heading' => 'Välkommen tillbaka',
        'subheading' => 'Logga in på ditt konto för att fortsätta.',
        'forgot' => 'Glömt lösenordet?',
        'no_account' => 'Har du inget konto?',
        'submit' => 'Logga in',
        'passkey' => 'Logga in med passkey',
        'passkey_failed' => 'Den passkeyn kunde inte användas.',
        'remember' => 'Kom ihåg mig',
        'beta_heading' => 'Privat beta · Endast med inbjudan',
    ],

    // Vänsterhalvan och raden överst på /login och /register (M190).
    'shell' => [
        'back' => 'Till startsidan',
        'back_short' => 'Tillbaka',
        'login_heading' => 'Välkommen tillbaka.',
        'login_subheading' => 'Allt ligger där du lämnade det.',
        'register_heading' => 'Börja med en sak.',
        'register_subheading' => 'Resten kommer efter hand.',
    ],

    // M190 · Vägen in, ADR-0137 § 2.
    'steps' => [
        'label' => 'Steg',
        'account' => 'Konto',
        'email' => 'Mejl',
        'first' => 'Första saken',
    ],

    'confirm' => [
        'shell_heading' => 'Din plats är klar.',
        'shell_subheading' => 'Ett klick så är du inne.',
        'heading' => 'Titta i din mejl',
        'body' => 'Vi har skickat ett mejl till :email. Klicka på knappen i det så är du inne.',
        'code' => 'Läser du det på en annan enhet? Skriv koden från mejlet.',
        'submit' => 'Bekräfta',
        'code_wrong' => 'Koden stämmer inte.',
        'code_locked' => 'För många försök. Skicka ett nytt mejl och använd koden i det.',
        'missing_heading' => 'Kom det inget?',
        'missing_body' => 'Kontrollera att adressen ovan stämmer och titta i skräpposten.',
        'change' => 'Ändra adress',
        'resend' => 'Skicka igen',
        'resent' => 'Skickat. Använd det senaste mejlet.',
        'wait' => 'Vänta en minut innan du skickar igen.',
        'no_more' => 'Det går inte att skicka fler mejl. Börja om med Ändra adress.',
        'link_heading' => 'Bekräfta din mejl',
        'link_submit' => 'Bekräfta och fortsätt',
        'invalid_heading' => 'Länken fungerar inte längre',
        'invalid_body' => 'Den kan vara mer än en timme gammal eller redan använd.',
        'again' => 'Börja om',
    ],

    'landing' => [
        'links' => [
            'about' => 'Om Mimers',
            'privacy' => 'Integritetspolicy',
            'terms' => 'Användarvillkor',
            'security' => 'Säkerhet',
            'refund_policy' => 'Återbetalningspolicy',
            'contact' => 'Kontakt',
            'help' => 'Hjälp',
            'changelog' => 'Nyheter',
        ],
    ],

    'code' => [
        'label' => 'Engångskod eller återställningskod',
    ],

    'register' => [
        'title' => 'Skapa ett konto',
        'heading' => 'Skapa ditt gratiskonto',
        'intro' => 'Plats för din första container, med påminnelser och export. Inget kort behövs.',
        'voucher_toggle' => 'Jag har en inbjudningskod',
        'submit' => 'Fortsätt',
        'link' => 'Skapa ett konto',
        'password_hint' => 'Minst åtta tecken.',
        'login' => 'Har du redan ett konto? Logga in',

        // Länkarna skrivs [text](url).
        'terms' => 'Jag har fyllt 18 år och godkänner [användarvillkoren](/terms). Jag har läst [integritetspolicyn](/privacy).',
        'terms_required' => 'Bekräfta att du har fyllt 18 år och godkänner villkoren.',

        'voucher_code' => 'Inbjudningskod',
        'voucher_code_optional' => 'Inbjudningskod (valfri)',
        'voucher_help' => 'Du behöver en inbjudningskod under den privata betan.',
        'via_invitation' => 'Du går med via en inbjudan – ingen kod behövs.',
    ],

    'magic_link' => [
        'title' => 'Logga in med en länk',
        'heading' => 'Logga in med en länk',
        'link' => 'Logga in med en länk',
        'intro' => 'Vi skickar en inloggningslänk till din e-postadress. Länken kan användas en gång och gäller i femton minuter.',
        'submit' => 'Skicka länken',
        'login' => 'Tillbaka till inloggningen',

        'code' => [
            'title' => 'Ange din kod',
            'heading' => 'Ange din kod',
            'intro' => 'Länken är nu använd. Logga in genom att ange koden från din autentiseringsapp eller en återställningskod.',
            'submit' => 'Logga in',
        ],
        'request_again' => 'Be om en ny länk',
        'confirm_heading' => 'Logga in på Mimers',
        'confirm_body' => 'Du är på väg att logga in som :email.',
        'confirm_submit' => 'Logga in',
    ],

    'verify' => [
        'title' => 'Verifiera din e-postadress',
        'heading' => 'Verifiera din e-postadress',
        'banner' => 'Din e-postadress är inte verifierad ännu.',
        'body' => 'Vi har skickat ett mejl med en verifieringslänk till din adress. Klicka på länken i mejlet för att bekräfta adressen. Hittar du inte mejlet? Titta i skräpposten eller skicka det igen.',
        'send' => 'Skicka verifieringsmejlet igen',
        'send_again' => 'Skicka igen',
    ],

    'logout' => 'Logga ut',
];
