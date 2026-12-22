<?php

// Ägarbyte: avsändarens sida i containern och mottagarens lista.
return [
    'title' => 'Ägarbyte',
    'heading' => 'Ägarbyte',
    'intro' => 'Hela containern byter konto. Det omfattar samma sak när en verkstad lämnar över till en kund, när en byrå lämnar över till en ny ägare och när något du äger säljs vidare.',

    'plan_link' => 'Läs om planerna',

    'form' => [
        'heading' => 'Lämna över containern',

        'notice' => 'Alla objekt följer med utom de du undantar nedan. Utrymmet som containern använder flyttas till mottagarens konto, och åtkomster och obesvarade inbjudningar återkallas – den nya ägaren bjuder in vem hen vill. En mottagare som inte har något konto ännu får tolv månader med Pro, om du själv betalar för Pro – högst två ägarbyten per år.',

        'recipient_heading' => 'Mottagare',
        'recipient_help' => 'Fyll i ett av fälten: ULID för mottagarens konto, eller adressen som mottagaren har eller skapar ett konto med.',
        'account' => 'Kontots ULID',
        'email' => 'E-postadress',

        'retain' => 'Din åtkomst efteråt',
        'submit' => 'Skicka ägarbytet',
    ],

    'excluded' => [
        'heading' => 'Det du behåller',
        'help' => 'Bocka i det du vill behålla – inköpspriset, försäkringsbrevet. Allt annat följer med till mottagaren.',
        'following' => ':following av :total följer med. Undantagna: :excluded.',
    ],

    // Tredje valet bredvid nivåerna Läsa och Redigera.
    'retain' => [
        'none' => 'Ingen åtkomst',
    ],

    'open' => [
        'heading' => 'Pågående',
        'empty' => 'Inget ägarbyte väntar på svar.',
    ],

    'history' => [
        'heading' => 'Tidigare',
    ],

    'outgoing' => [
        'pro' => 'Mottagaren får tolv månader med Pro.',
    ],

    'row' => [
        'created' => 'Skickat :date',
        'expires' => 'Går ut :date',
        'accepted' => 'Accepterat :date',

        'excluded' => 'Undantagna objekt: :count',
        'excluded_none' => 'Inga undantagna objekt',

        'retain' => 'Avsändaren behåller åtkomst: :level',
        'retain_none' => 'Avsändaren behåller ingen åtkomst',

        'revoke' => 'Dra tillbaka',
    ],

    'status' => [
        'pending' => 'Väntar på svar',
        'expired' => 'Utgånget',
        'accepted' => 'Accepterat',
        'rejected' => 'Tackat nej',
        'revoked' => 'Tillbakadraget',
    ],

    'inbox' => [
        'title' => 'Ägarbyten till dig',
        'heading' => 'Ägarbyten till dig',
        'empty' => 'Inga ägarbyten väntar på dig.',
    ],

    'card' => [
        'container' => 'Containern :container',
        'from' => 'Från kontot :account',
        'items' => ':following av :total följer med. Undantagna: :excluded.',
        'retain' => 'Avsändaren behåller åtkomst: :level.',
        'retain_none' => 'Avsändaren behåller ingen åtkomst.',
        'pro' => 'Tolv månader med Pro ingår.',

        'quota' => 'Utrymmet som containern använder flyttas till ditt konto, och sedan är det din kvot som gäller.',

        'account' => 'Vilket konto tar över?',

        'final' => 'Beslutet går inte att ångra. Ändrar du dig måste avsändaren skicka ett nytt ägarbyte.',
        'accept_confirm' => 'Ta över containern? Beslutet går inte att ångra.',
        'reject_confirm' => 'Tacka nej? Beslutet går inte att ångra.',
    ],

    'accept' => 'Acceptera',
    'reject' => 'Tacka nej',
];
