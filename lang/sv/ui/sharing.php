<?php

// Containerns sida för delning.
return [
    'title' => 'Delning',
    'heading' => 'Delning',

    'expand_all' => 'Fäll ut alla',
    'collapse_all' => 'Fäll ihop alla',

    'role' => [
        'owner' => 'Ägare',
        'member' => 'Medlem',
        'managed' => 'Organisation',
        'guest' => 'Gäst',
    ],

    'accesses' => [
        'people_heading' => 'Personer med åtkomst',

        'limits' => 'Ingen åtkomst ger rätt att ta bort containern, hantera åtkomster eller starta ett ägarbyte. Det kan alltid bara ägarkontot.',

        // Rubrik över valet av nivå.
        'level' => 'Vad ska den här personen kunna göra?',

        'grantee_unknown' => 'Borttagen mottagare',
        'granted_by_unknown' => 'Borttagen användare',

        'expires_at' => 'Åtkomsten upphör',
        'expires_fixed' => 'Slutdatumet kan flyttas fram men inte tas bort. Om en gäst ska få åtkomst tills vidare återkallas åtkomsten och personen bjuds in igen som medlem.',

        'expires_help' => 'Lämna tomt för att behålla åtkomsten tills du återkallar den.',
        'expires_clear' => 'Ta bort slutdatum',

        'updated' => 'Åtkomsten är uppdaterad',
        'remove' => 'Ta bort åtkomst',
        'remove_heading' => 'Ta bort den här åtkomsten?',
        'remove_body' => 'Personen förlorar åtkomsten direkt. Bara en ny inbjudan kan ge åtkomst igen.',
    ],

    'invitations' => [
        'heading' => 'Inbjudningar',
        'description' => 'Adresser som har bjudits in men inte svarat ännu. En inbjudan ger ingen åtkomst förrän den har accepterats.',

        'email' => 'E-post',
        'item' => 'Vad ska den här personen få åtkomst till?',
        'item_container' => 'Hela containern',
        'item_container_hint' => 'Alla objekt och all information i den här containern.',
        'item_hint' => 'Objektet och allt under det.',

        'submit' => 'Bjud in',
        'revoke' => 'Dra tillbaka',
        'edit' => 'Redigera',
        'save' => 'Spara',
        'cancel' => 'Avbryt',
        'expires' => 'Går ut :date',
        'invited_by' => 'Inbjuden av',
        'empty' => 'Inga inbjudningar ännu.',

        // Slutdatum för åtkomsten, inte för inbjudan.
        'access_expires_at' => 'Åtkomsten upphör (valfritt)',
        'access_expires_help' => 'Lämna tomt för att dela tills du återkallar åtkomsten.',
        'access_ends' => 'Åtkomsten upphör :date',

        'status' => [
            'pending' => 'Väntar på svar',
            'expired' => 'Utgången',
            'accepted' => 'Accepterad',
            'rejected' => 'Tackat nej',
            'revoked' => 'Tillbakadragen',
        ],
    ],

    'history' => [
        'heading' => 'Återkallad och utgången åtkomst',
        'revoked' => 'Återkallad :date',
        'expired' => 'Gick ut :date',
    ],

    // `:reach` är antalet objekt som åtkomsten omfattar.
    'scope' => [
        'container' => 'Hela containern',
        'item' => ':item, totalt :reach objekt',
    ],

    'kind' => [
        'member' => 'En person – en partner eller delägare.',
        'managed' => 'En organisation som utför tjänster – en verkstad, en entreprenör eller ett ombud. Den äger inte containern, och det den skapar står på organisationen.',
        'guest' => 'Tillfällig åtkomst med ett slutdatum.',
    ],

    'level' => [
        'read' => [
            'label' => 'Läsa',
            'description' => 'Kan se allt som delas. Kan inte ändra något.',
        ],
        'create' => [
            'label' => 'Lägga till',
            'description' => 'Kan lägga till nya objekt, bilagor, uppgifter och kostnader. Kan inte ändra eller ta bort det som redan finns.',
        ],
        'write' => [
            'label' => 'Redigera',
            'description' => 'Kan lägga till nytt och redigera det som finns. Kan inte ta bort något.',
        ],
        'delete' => [
            'label' => 'Ta bort',
            'description' => 'Kan dessutom ta bort det som finns och återställa borttaget innehåll.',
        ],
        'recommended' => 'Rekommenderas',
    ],

    'two_factor' => [
        'account_label' => 'Kräv tvåfaktorsautentisering eller en passkey av alla jag delar med',
        'account_needs_own' => 'Slå först på tvåfaktorsautentisering eller lägg till en passkey för dig själv. Sedan kan du kräva det av dem du delar med.',
        'container_label' => 'Kräv tvåfaktorsautentisering eller en passkey för att öppna den här containern',
        'container_needs_own' => 'Slå först på tvåfaktorsautentisering eller lägg till en passkey för dig själv (Inställningar → Säkerhet). En passkey räknas bara i en session där du har loggat in med en passkey.',
        'required_for_all' => 'Krävs för alla dina containrar',
        'confirm_heading' => 'Kräva tvåfaktorsautentisering?',
        'confirm_body' => 'De här personerna har inte tvåfaktorsautentisering och förlorar åtkomsten direkt:',
        'confirm_action' => 'Kräv tvåfaktor',
        'lacking' => 'Saknar tvåfaktor eller passkey – kan inte öppna',
        'invite_note' => 'Den du bjuder in behöver tvåfaktorsautentisering eller en passkey för att kunna öppna containern.',
    ],

    'frozen' => 'Kontot är fryst och kan inte ändra nivåer. Det går fortfarande att återkalla en åtkomst.',

    'leave' => [
        'button' => 'Lämna containern',
        'heading' => 'Lämna den här containern?',
        'body' => 'Du förlorar åtkomsten till ”:container”. Bara ägaren kan ge dig den igen.',
        'error' => 'Det gick inte att lämna containern. Försök igen.',
    ],
];
