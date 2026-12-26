<?php

// Sidorna under inställningarna: profil, säkerhet och mallar.
return [
    'title' => 'Inställningar',

    'nav_groups' => [
        'you' => 'Du',
        'account' => 'Konto',
        'connections' => 'Kopplingar',
    ],

    'nav' => [
        'profile' => 'Profil',
        'plan' => 'Plan',
        'storage' => 'Lagring',
        'notifications' => 'Notiser',
        'webhooks' => 'Webhooks',
        'agents' => 'Agenter',
        'security' => 'Säkerhet',
        'templates' => 'Mallar',
    ],

    'templates' => [
        'title' => 'Mallar',
        'heading' => 'Mallar',
        'description' => 'Dina mallar för containrar: kategorierna och fälten du har sparat för att använda igen. En mall kopieras in i containern – om du senare ändrar eller tar bort mallen påverkas aldrig containrar som har skapats från den.',

        'empty' => 'Inga mallar ännu. Spara en från inställningarna för en container.',

        'name' => 'Namn',
        'save' => 'Spara',
        'destroy' => 'Ta bort',
        'count' => ':categories kategorier · :fields fält',
        'has_agent_rules' => 'Innehåller regler för agenter',

        'destroy_heading' => 'Ta bort ”:name”?',
        'destroy_body' => 'Mallen tas bort från kontot. Containrar som har skapats från den behåller sina kategorier och fält.',
        'destroy_confirm' => 'Ta bort',
    ],

    'locales' => [
        'sv_SE' => 'Svenska',
        'en_GB' => 'Engelska',
    ],

    'units' => [
        'metric' => 'Metriskt',
        'imperial' => 'Brittiskt',
    ],

    'profile' => [
        'title' => 'Profil',
        'heading' => 'Profil',

        'name' => 'Namn',

        'email' => 'E-post',
        'region_heading' => 'Språk och region',
        'data_heading' => 'Dina data',
        'email_verified' => 'Adressen är verifierad.',
        'email_unverified' => 'Adressen är inte verifierad ännu.',

        'email_change' => [
            'heading' => 'Byt e-postadress',
            'intro' => 'Vi skickar en länk till den nya adressen. Öppna den för att flytta kontot dit – ingenting ändras förrän du gör det. Den gamla adressen får besked om att ett byte har begärts.',

            'new_label' => 'Ny e-postadress',
            'current_label' => 'Nuvarande lösenord',

            'code_note' => 'Tvåfaktorsautentiseringen är på. Bytet kräver en kod från din autentiseringsapp eller en av dina återställningskoder.',

            'submit' => 'Skicka bekräftelselänken',

            'password_first' => 'Du behöver ett lösenord innan du kan byta adress.',
            'password_first_link' => 'Välj ett under Säkerhet',

            'taken' => 'Adressen används redan. Prova en annan.',
        ],

        'account_export' => [
            'heading' => 'Exportera ditt konto',
            'intro' => 'Alla containrar du äger, med deras filer, och den information vi har om dig. Containrar som delas med dig finns med i en lista men ingår inte.',
            'create' => 'Exportera kontot',
            'available_exports' => 'Tillgängliga exporter',
            'retention' => 'Filen tas bort 24 timmar efter att den är klar.',
            'list_heading' => 'Dina kontoexporter',
            'empty' => 'Du har inte exporterat ditt konto ännu.',
        ],

        'avatar' => [
            'heading' => 'Profilbild',
            'upload' => 'Ladda upp',
            'remove' => 'Ta bort',
            'uploading' => 'Laddar upp bilden…',

            'adjust' => 'Justera',
            'crop_heading' => 'Justera bilden',
        ],

        'hero' => [
            'heading' => 'Bild på Start',
            'upload' => 'Ladda upp',
            'remove' => 'Ta bort',
            'uploading' => 'Laddar upp bilden…',
            'adjust' => 'Justera',
            'crop_heading' => 'Justera bilden',
        ],

        'locale' => 'Språk',

        'timezone' => 'Tidszon',

        'unit_system' => 'Enhetssystem',

        'format_locale' => 'Format för tal och datum',
        'format_same_as_browser' => 'Samma som webbläsaren (:locale)',
        'format_option' => ':country — :example',
        'format_example' => ':amount · :date · :time',

        'account' => [
            'heading' => 'Konto',
            'name' => 'Kontots namn',
            'name_hint' => 'Andra kan se det här namnet, till exempel i listan över deltagare.',
            'currency' => 'Valuta',
            'read_only' => 'Du kan se kontouppgifterna men inte ändra dem.',
        ],

        'submit' => 'Spara',
    ],

    'security' => [
        'title' => 'Säkerhet',
        'heading' => 'Säkerhet',

        'password' => [
            'heading' => 'Lösenord',
            'intro' => 'Välj ett nytt lösenord. Vi skickar en länk till din e-postadress – lösenordet byts inte förrän du öppnar den.',
            'intro_set' => 'I dag loggar du in med en länk. Välj ett lösenord här så kan du logga in med det också – länken fortsätter att fungera. Vi skickar en bekräftelselänk till din e-postadress, och lösenordet börjar inte gälla förrän du öppnar den.',

            'new_label' => 'Nytt lösenord',
            'confirm_label' => 'Upprepa det nya lösenordet',

            'code_note' => 'Tvåfaktorsautentiseringen är på. Bytet kräver en kod från din autentiseringsapp eller en av dina återställningskoder.',

            'submit' => 'Byt lösenordet',
            'submit_set' => 'Välj ett lösenord',
        ],

        'totp' => [
            'heading' => 'Tvåfaktorsautentisering',
            'intro' => 'Med tvåfaktorsautentisering krävs en engångskod från en autentiseringsapp varje gång du loggar in.',

            'enable' => 'Slå på tvåfaktor',
            'setup_intro' => 'Skanna QR-koden med din autentiseringsapp eller skriv in den hemliga nyckeln för hand. Bekräfta sedan med koden som appen visar.',
            'qr_label' => 'QR-kod för din autentiseringsapp',
            'uri_label' => 'Länk för autentiseringsappen',
            'secret_label' => 'Hemlig nyckel att skriva in för hand',
            'copy' => 'Kopiera länken',
            'copied' => 'Länken är kopierad',
            'code_label' => 'Engångskod',
            'confirm' => 'Bekräfta och slå på',
            'confirmed_at' => 'Tvåfaktorsautentiseringen har varit på sedan :date.',

            'recovery_heading' => 'Återställningskoder',
            'recovery_remaining' => 'Koder kvar: :count',
            'recovery_warning' => 'Nya koder gör alla tidigare koder oanvändbara direkt.',
            'recovery_generate' => 'Skapa nya koder',
            'recovery_once' => 'Koderna visas bara den här gången. Spara dem där du kommer åt dem utan appen.',

            'disable_heading' => 'Slå av tvåfaktorsautentiseringen',
            'disable_warning' => 'Om du slår av den tas återställningskoderna bort. Slår du på den igen får du nya koder.',
            'disable_submit' => 'Slå av tvåfaktor',
            'locked_by_sharing' => 'Du kan inte slå av tvåfaktor så länge det krävs av dem du delar med (:containers containrar). Ta först bort kravet.',
        ],

        'passkeys' => [
            'heading' => 'Passkeys',
            'intro' => 'Med en passkey bevisar du vem du är med hjälp av din enhet – fingeravtryck, ansikte eller PIN-kod – och den går inte att komma åt med nätfiske.',
            'empty' => 'Inga passkeys ännu.',
            'added' => 'Tillagd :date',
            'last_used' => 'Senast använd :date',
            'never_used' => 'Aldrig använd',
            'name_label' => 'Namn',
            'name_hint' => 'Till exempel ”Jobbdatorn” eller ”Mobilen”.',
            'code_label' => 'Engångskod',
            'add' => 'Lägg till en passkey',
            'rename' => 'Byt namn',
            'save' => 'Spara',
            'cancel' => 'Avbryt',
            'remove' => 'Ta bort',
            'unsupported' => 'Den här webbläsaren stöder inte passkeys.',
            'limit_note' => 'Du kan ha högst :limit passkeys.',
            'error' => [
                'generic' => 'Något gick fel. Försök igen.',
                'cancelled' => 'Passkeyn skapades inte.',
                'limit_reached' => 'Du har redan så många passkeys som det går att ha. Ta bort en först.',
                'challenge_missing' => 'Begäran gäller inte längre. Försök igen.',
                'challenge_expired' => 'Begäran tog för lång tid. Försök igen.',
                'registration_failed' => 'Passkeyn kunde inte verifieras. Försök igen.',
                'totp_required' => 'Ange först en kod från din autentiseringsapp.',
                'totp_invalid' => 'Koden är inte giltig.',
            ],
        ],

        'trusted_contacts' => [
            'heading' => 'Betrodda kontakter',
            'intro' => 'Du kan utse upp till :max betrodda kontakter som kan ta över eller se dina containrar om du inte längre kan sköta dem. Inkorgen ingår aldrig.',
            'empty' => 'Inga betrodda kontakter ännu.',

            'email_label' => 'E-postadress',
            'email_hint' => 'Inbjudan skickas till den här adressen. Personen accepterar den med ett Mimers-konto där adressen är verifierad.',

            'scope_label' => 'Omfång',
            'scope_all' => 'Alla containrar',
            'scope_selected' => 'Valda containrar',
            'containers_label' => 'Containrar',
            'containers_none' => 'Du har inga containrar att välja utöver inkorgen.',

            'permission_label' => 'Vad kontakten får',
            'permission_transfer' => 'Ta över ägandet',
            'permission_read' => 'Läsåtkomst',

            'wait_days_label' => 'Väntetid',
            'wait_days_option' => ':days dagar',

            'add' => 'Lägg till en betrodd kontakt',
            'save' => 'Spara',
            'cancel' => 'Avbryt',
            'edit' => 'Redigera',
            'remove' => 'Ta bort',

            'pending' => 'Inbjudan inte accepterad ännu',
            'accepted_by' => 'Accepterad av :name',
            'limit_note' => 'Du kan ha högst :max betrodda kontakter.',
            'recent_login_required' => 'Logga in igen innan du ändrar betrodda kontakter.',

            'request_heading' => 'Väntar på ditt svar',
            'request_from' => ':contact har begärt åtkomst till containrarna i det här kontot.',
            'request_due' => 'Om du inte gör något börjar begäran gälla :date.',
            'request_awaiting' => 'Du har använt kontot sedan begäran gjordes, så den väntar på ditt svar.',
            'request_blocked' => 'Begäran väntar på att det ska finnas plats på kontaktens konto.',
            'request_approved' => 'Godkänd, väntar på att ett hinder ska undanröjas.',
            'approve' => 'Godkänn',
            'reject' => 'Avslå',
        ],

        'trusted_contact_of' => [
            'heading' => 'Du är betrodd kontakt',
            'intro' => 'De här personerna har utsett dig till sin betrodda kontakt.',
            'row' => ':owner (:account)',
            'permission_transfer' => 'Kan senare ta över ägandet',
            'permission_read' => 'Kan senare få läsåtkomst',
            'wait_days' => 'Väntetid: :days dagar',
            'decline' => 'Tacka nej',

            'request' => 'Begär åtkomst',
            'retry' => 'Försök igen',
            'request_pending' => 'En begäran väntar. Den börjar gälla :date om inte kontot används innan dess.',
            'request_awaiting' => 'Kontot har använts efter din begäran. Ägaren måste godkänna den.',
            'request_blocked' => 'Det finns inte tillräckligt med utrymme på ditt konto. Frigör utrymme och försök igen.',
            'request_approved' => 'Godkänd, väntar på att ett hinder ska undanröjas.',
            'request_cooldown' => 'Du kan begära igen efter :date.',
            'two_factor_required' => 'Slå på tvåfaktorsautentisering, eller logga in med en passkey, innan du begär åtkomst.',
            'request_open' => 'En begäran väntar redan.',
        ],

        'logins' => [
            'heading' => 'Senaste inloggningarna',
            'empty' => 'Inga inloggningar registrerade ännu.',
            // Fyller enhetsnamnets plats, därför liten begynnelsebokstav.
            'unknown_device' => 'okänd enhet',
            'succeeded' => 'Lyckades',
            'failed' => 'Misslyckades',
        ],

        'sessions' => [
            'heading' => 'Aktiva sessioner',
            'this_device' => 'Den här enheten',
            'delete' => 'Ta bort',
            'network' => 'IP-grupp :group ·',
            'agents_note' => 'Anslutna agenter visas inte här. De har en egen sida.',
            'agents_link' => 'Hantera agenter',

            'sign_out_others' => 'Logga ut på alla andra ställen',
            'sign_out_others_note' => 'Webbläsare där Kom ihåg mig är ikryssat loggas också ut. Den här webbläsaren förblir inloggad tills sessionen går ut. Anslutna agenter och API-token fortsätter att fungera. Agenter kopplar du från på deras egen sida.',
        ],

        'deletion' => [
            'heading' => 'Ta bort dig själv',

            'intro' => 'Det här tar bort ditt Mimers-konto och allt som lagras i det. Det du har lagt till i containrar som andra delar med dig finns kvar hos dem. Vi skickar en bekräftelse med e-post – ingenting tas bort förrän du bekräftar.',

            'blocked_heading' => 'Det går inte att ta bort just nu',
            'blocked' => 'Något står i vägen, så det går inte att göra en begäran just nu.',
            'blocked_button' => 'Går inte att ta bort',

            'warnings_heading' => 'Innan du tar bort ditt konto',
            'warning' => [
                'shared_container' => 'Kontot :account har containrar med aktiva medlemmar: :members. Mimers rekommenderar att ägandet av de här containrarna lämnas över innan kontot tas bort. Om du fortsätter tas containrarna bort och medlemmarna förlorar sin åtkomst, tillsammans med allt de har lagt till.',
                'shared_container_invited' => 'Kontot :account har containrar med obesvarade inbjudningar: :containers. Mimers rekommenderar att ägandet av de här containrarna lämnas över innan kontot tas bort. Om du fortsätter tas containrarna bort, och inbjudningarna kan inte längre accepteras.',
            ],
            'warning_confirm' => 'Jag förstår. Ta bort containrarna och medlemmarnas åtkomst.',
            'warning_confirm_required' => 'Bekräfta att du förstår vad som händer med containrarna innan du fortsätter.',
            'delete_anyway' => 'Ta bort ändå',

            'blocker' => [
                'sole_owner' => 'Du är ensam ägare till :account, som har andra medlemmar. Ett konto kan inte bli utan ägare – lämna först över ägandet till en annan medlem.',
                // Får inte avslöja vilket konto det gäller eller varför.
                'legal_hold' => 'Det går inte att ta bort just nu. Kontakta oss om du vill veta mer.',
            ],

            'code_note' => 'Tvåfaktorsautentiseringen är på. Borttagningen kräver en kod från din autentiseringsapp eller en av dina återställningskoder.',

            'submit' => 'Begär borttagning',
        ],

        'deletion_link' => [
            'heading' => 'Bekräfta borttagningen',

            'intro' => 'Det här är sista steget. Knappen nedan tar bort ditt Mimers-konto och allt som lagras i det. Det du har lagt till i containrar som andra delar med dig finns kvar hos dem.',

            'blocked' => 'Något står i vägen, så borttagningen kan inte genomföras just nu. Länken fungerar fortfarande när hindret är borta.',

            'submit' => 'Ta bort mig nu',

            'invalid_heading' => 'Länken fungerar inte längre',
            'invalid' => 'Länken har gått ut, eller så har den redan använts. Du kan begära en ny under Inställningar → Profil.',
        ],

        // Sidan efter en genomförd radering.
        'deleted' => [
            'heading' => 'Ditt konto är raderat',
            'attachments' => 'Bilagor raderade',
            'items' => 'Objekt raderade',
            'containers' => 'Containrar raderade',
            'account' => 'Kontot stängt',
            'subscription' => 'Ditt abonnemang avslutas. Inget mer dras.',
            'left_accounts' => 'Konton du delade med andra finns kvar, utan dig.',
            'shared_content' => 'Det du har lagt till i containrar som andra delat med dig finns kvar hos dem.',
            'thanks' => 'Tack för tiden tillsammans.',
            'home' => 'Till startsidan',
        ],
    ],
];
