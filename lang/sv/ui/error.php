<?php

return [
    'title' => 'Fel :status',
    '403' => 'Du har inte åtkomst till den här sidan.',
    '429' => 'För många försök. Vänta en stund och försök igen.',
    '500' => 'Något gick fel hos oss. Försök igen om en stund.',
    '503' => 'Mimers är överbelastat just nu. Försök igen om en minut.',
    '503_saved' => 'Inget du har sparat har försvunnit.',
    '503_retry' => 'Försök igen',

    'not_found' => [
        'heading' => 'Den här sidan finns inte i inventariet.',
        'guest_body' => 'Vi har letat i garaget, på vinden och i båten. Mimers håller reda på det du äger. Den här sidan hörde aldrig dit.',
        'body' => 'Den kan ha tagits bort, eller så är länken fel.',
        'cta' => 'Kom igång gratis',
        'home' => 'Startsidan',
        'pricing' => 'Priser',
        'help' => 'Hjälp',
    ],

    'missing_item' => [
        'heading' => 'Vi hittar inte det här objektet.',
        'body' => 'Det finns inte längre, eller så har du inte åtkomst till det.',
        'trashed_heading' => ':name ligger i papperskorgen.',
        'trashed_body' => 'Det togs bort :date. Återställ det, så är allt tillbaka där det var.',
        'restore' => 'Återställ',
        'to_container' => 'Gå till :name',
        'to_dashboard' => 'Gå till Start',
    ],

    'missing_container' => [
        'heading' => 'Vi hittar inte den här containern.',
        'body' => 'Den finns inte längre, eller så har du inte åtkomst till den.',
        'trashed_heading' => ':name ligger i papperskorgen.',
        'trashed_body' => 'Den togs bort :date. Återställ den, så kommer objekten i den också tillbaka.',
        'restore' => 'Återställ',
    ],

    'generic' => 'Något gick fel. Försök igen om en stund.',

    'item' => [
        'inbox_not_allowed' => 'Det går inte att lägga till objekt i inkorgen.',
    ],

    'trusted_contact' => [
        'limit_reached' => 'Du har redan så många betrodda kontakter som det går att ha. Ta bort en först.',
        'inbox_not_allowed' => 'Inkorgen kan inte ingå i det en betrodd kontakt får åtkomst till.',
        'invalid_container' => 'En av de valda containrarna är inte längre tillgänglig. Välj igen.',
        'transfer_conflict' => 'En annan betrodd kontakt har redan rätt att ta över en av de här containrarna. Ta bort den rätten först eller välj andra containrar.',
        'email_unverified' => 'Verifiera din e-postadress innan du accepterar inbjudan.',
        'email_mismatch' => 'Inbjudan skickades till en annan e-postadress. Logga in med det kontot för att svara.',
        'two_factor_required' => 'Slå på tvåfaktorsautentisering, eller logga in med en passkey, innan du begär åtkomst.',
        'request_open' => 'En begäran från den här kontakten väntar redan.',
        'two_factor_totp_required' => 'En av de här containrarna kräver en autentiseringsapp. Slå på tvåfaktorsautentisering med en autentiseringsapp innan du begär åtkomst. En passkey räcker inte här.',
        'request_cooldown' => 'Den senaste begäran avslogs. Du kan begära igen efter :available_at.',
        'request_not_open' => 'Begäran är redan besvarad eller inte längre öppen.',
    ],

    'plan' => [
        'active_container_already_chosen' => 'Du har redan valt din aktiva container.',
        'active_container_not_needed' => 'Din plan rymmer alla dina containrar, så det finns inget att välja.',
    ],

    'family' => [
        'limit_reached' => 'Familjen har redan så många medlemmar och väntande inbjudningar som det går att ha (:used av :limit). Ta bort en medlem eller dra tillbaka en inbjudan först.',
        'not_payer' => 'Bara kontot som betalar för Pro+ kan ha en familj. En medlem kan inte bjuda in någon.',
        'invitation_invalid' => 'Inbjudan gäller inte längre.',
        'already_member' => 'Kontot ingår redan i en familj eller har egna familjemedlemmar.',
        'email_unverified' => 'Verifiera din e-postadress innan du accepterar inbjudan.',
        'cap_exceeded' => 'Lagringsgränsen får vara högst :limit_bytes.',
    ],

    'rate_limit' => [
        'writes_exceeded' => 'Du gör ändringar snabbare än vi tillåter. Försök igen om :seconds sekunder.',
    ],

    'quota' => [
        'containers_exceeded' => 'Kontot har nått gränsen för antalet containrar (:used av :limit).',
        'shared_users_exceeded' => 'Delningen har nått kontots gräns (:used av :limit).',
        'pending_invitations_exceeded' => 'Kontot har nått gränsen för obesvarade inbjudningar (:used av :limit).',

        'max_file_size_exceeded' => 'Filen är för stor. Gränsen är :limit_bytes och filen är :file_bytes.',
        'storage_exceeded' => 'Lagringen är full. Kontot har :used_bytes av :limit_bytes, och filen är :file_bytes.',
        'storage_exceeded_text' => 'Lagringen är full. Kontot har :used_bytes av :limit_bytes, och ändringen lägger till :added_bytes.',
        'family_cap_exceeded' => 'Den som betalar för familjen har satt en lagringsgräns för det här kontot. Kontot har :used_bytes av :limit_bytes, och filen är :file_bytes.',
        'family_cap_exceeded_text' => 'Den som betalar för familjen har satt en lagringsgräns för det här kontot. Kontot har :used_bytes av :limit_bytes, och ändringen lägger till :added_bytes.',
    ],

    'container_access' => [
        'revoked' => 'Åtkomsten är återkallad eller har gått ut och kan inte ändras.',
        'agent_level_too_high' => 'Agentens åtkomst kan inte vara högre än nivån på själva åtkomsten.',
    ],

    'attachment' => [
        'not_image' => 'Filen är ingen bild. Containerns bild måste vara en bildfil.',
        'same_item' => 'Filen finns redan på det objektet.',
        'already_in_inbox' => 'Filen ligger redan i inkorgen.',
        'not_in_inbox' => 'Bara filer i din egen inkorg kan bearbetas.',
    ],

    'avatar' => [
        'no_personal_account' => 'En profilbild kräver ett personligt konto, och du har inget.',
    ],

    'trash' => [
        'parent_deleted' => 'Det går inte att återställa: det som innehållet hör till ligger kvar i papperskorgen. Återställ det först.',
        'legal_hold' => 'Papperskorgen kan inte tömmas just nu.',
        'deceased_paused' => 'Papperskorgen kan inte tömmas just nu.',
    ],

    'storage' => [
        'legal_hold' => 'Bilagor kan inte tas bort just nu.',
    ],

    'invitation' => [
        'agent_level_too_high' => 'Agentens åtkomst kan inte vara högre än den nivå inbjudan ger.',
        'already_pending' => 'Adressen har redan en inbjudan som väntar på svar.',
        'not_pending' => 'Inbjudan är redan besvarad och kan inte dras tillbaka.',
        'expired' => 'Inbjudan har gått ut.',
        'email_mismatch' => 'Inbjudan gäller en annan e-postadress än den du är inloggad med.',
        'email_not_verified' => 'Verifiera din e-postadress först och försök sedan igen.',
    ],

    'field' => [
        'limit_reached' => 'Det går inte att lägga till fler fält: gränsen är :limit.',
        'label_taken' => 'Det finns redan ett fält som heter ”:label”.',
        'type_locked' => 'Typen kan inte ändras eftersom fältet redan har värden.',
        'series_points_only' => 'En serie fylls i med sina egna värden, inte i det här formuläret.',
        'point_time_taken' => 'Det finns redan ett värde för den tidpunkten.',
    ],

    'category' => [
        'max_depth_exceeded' => 'En kategori kan ha högst :max_depth nivåer.',
        'cycle' => 'En kategori kan inte flyttas in i sig själv eller i någon av sina underkategorier.',
        'parent_not_in_container' => 'Kategorin du vill lägga den under finns inte i den här containern.',
    ],

    'template' => [
        'limit_reached' => 'Kontot har nått gränsen på :limit mallar.',
        'max_categories_exceeded' => 'Mallen har fler kategorier än gränsen på :limit.',
    ],

    // `relation_word` sätts in som :relation i `pair_exists`, och säger var
    // det andra objektet ligger.
    'item_link' => [
        'self' => 'Ett objekt kan inte kopplas till sig självt.',
        'cross_container' => 'Relationer går bara mellan objekt i samma container.',
        'pair_exists' => 'De två är redan kopplade: det andra objektet :relation.',
        'relation_word' => [
            'parent' => 'ligger över',
            'child' => 'ligger under',
            'related' => 'är relaterat',
        ],
        'cycle' => 'Den riktningen skulle skapa en cirkel: det här objektet ligger redan över det andra, direkt eller via andra objekt.',
    ],

    'item_move' => [
        'from_parent_required' => 'Objektet ligger under flera objekt. Välj vilken placering du vill flytta.',
        'not_a_parent' => 'Objektet ligger inte under den valda placeringen.',
        'same_parent' => 'Objektet ligger redan där.',
        'cycle' => 'Ett objekt kan inte flyttas in i sig självt eller under något av objekten under det.',
        'already_child' => 'Objektet ligger redan under det objektet, som en annan placering. Ta i stället bort placeringen på fliken Relationer.',
        'pair_exists' => 'Objektet har redan en annan relation till det objekt du vill lägga det under. Ta bort den först.',
    ],

    'loan' => [
        'already_open' => 'Objektet är redan utlånat. Registrera återlämningen först.',
    ],

    'cost' => [
        'amount_invalid' => 'Beloppet är inget tal. Skriv det som 1200.50 eller 1200,50.',
        'amount_format_invalid' => 'Beloppet stämmer inte med ditt talformat. Skriv det som :example.',
        'amount_decimals' => 'Beloppet har för många decimaler för :currency, som har högst :max_decimals.',
    ],

    'currency' => [
        'not_allowed' => 'Den här containern använder inte :currency. Välj en av: :allowed.',
    ],

    'export' => [
        'already_running' => 'En export packas redan. Den finns i listan nedan. Vänta tills den är klar.',
        'still_running' => 'Exporten packas fortfarande. Vänta tills den är klar och ta sedan bort den.',
    ],

    'account_export' => [
        'in_progress' => 'En kontoexport packas redan. Den finns i listan nedan. Vänta tills den är klar.',
        'no_account' => 'Du har inget personligt konto att exportera.',
        'too_many_requests' => 'Du kan beställa tre kontoexporter per dag. Försök igen i morgon.',
    ],

    'two_factor' => [
        'owner_not_enrolled' => 'Slå på tvåfaktorsautentisering själv innan du kräver det av andra.',
        'required_by_sharing' => 'Tvåfaktorsautentisering krävs av dem du delar med, så du kan inte stänga av den. Ta bort kravet först.',
        'last_strong_method' => 'Du kräver tvåfaktorsautentisering eller en passkey av dem du delar med, så du kan inte ta bort din sista. Ta bort kravet först.',
    ],

    'transfer' => [
        'already_pending' => 'Containern har redan ett ägarbyte som väntar på svar. Dra tillbaka det först om du vill byta mottagare.',
        'not_pending' => 'Ägarbytet är redan besvarat eller tillbakadraget och kan inte ändras.',
        'expired' => 'Ägarbytet har gått ut. Avsändaren måste skicka ett nytt.',
        'account_frozen' => 'Ditt konto är fryst och kan inte ta emot en container just nu.',
        'legal_hold' => 'Containern kan inte byta ägare just nu.',
        'recipient_two_factor_required' => 'Den här containern kräver tvåfaktorsautentisering. Den nya ägaren måste slå på det innan containern kan byta ägare.',
    ],

    // `blocked` följs av en `blocked_row` per uppgift som står i vägen.
    'occurrence' => [
        'blocked' => 'Uppgiften kan inte bockas av ännu, eftersom de här inte är klara:',
        'blocked_row' => '• :title – förfaller :date',
        'not_open' => 'Tillfället är redan avslutat och kan inte bockas av igen.',
        'not_completed' => 'Bara en avbockad uppgift kan öppnas igen.',
        'next_started' => 'Nästa tillfälle för uppgiften är redan påbörjat eller avslutat. Öppna det igen först.',
        'in_inbox' => 'Uppgiften ligger i inkorgen. Bearbeta den för att lägga den i en lista.',
        'dependency_self' => 'Ett tillfälle kan inte vänta på sig självt.',
        'dependency_cycle' => 'Den riktningen skulle skapa en cirkel: ”:schedule” väntar redan på ”:depends_on”, direkt eller via andra tillfällen.',
        'dependency_not_in_container' => 'Beroenden kan bara finnas mellan tillfällen i samma container.',
    ],

    'schedule' => [
        'inactive' => 'Uppgiften är pausad och ska inte få nya tillfällen. Återuppta den innan du bockar av den.',
        'dependency_self' => 'En uppgift kan inte vänta på sig själv.',
        'dependency_cycle' => 'Den riktningen skulle skapa en cirkel: ”:schedule” väntar redan på ”:depends_on”, direkt eller via andra uppgifter.',
        'dependency_not_in_container' => 'Beroenden kan bara finnas mellan uppgifter i samma container.',
        'has_dependencies' => 'Ta bort uppgiftens beroenden innan du gör det här.',
        'same_item' => 'Uppgiften finns redan på det objektet.',
        'not_in_inbox' => 'Bara en uppgift i din egen inkorg kan bearbetas.',
        'already_in_inbox' => 'Uppgiften ligger redan i inkorgen.',
        'not_a_valid_target' => 'Välj ett objekt utanför inkorgen.',
        'assignee_not_eligible' => 'Den personen kan inte bli ansvarig. Hen behöver få redigera objektet.',
    ],

    // `feature_name` sätts in som :feature i `feature_unavailable`.
    'plan' => [
        'feature_unavailable' => ':feature kräver planen Pro.',
        'feature_name' => [
            'webhooks' => 'Webhooks',
            'ownership_transfer' => 'Ägarbyte',
            'pdf_binder' => 'PDF-pärm',
        ],
    ],

    // `unsafe_reason` sätts in som :reason i `unsafe_url`.
    'webhook' => [
        'unsafe_url' => 'Adressen kan inte användas: :reason.',

        'unsafe_reason' => [
            'unparseable_url' => 'den går inte att tolka som en adress',
            'invalid_scheme' => 'den måste börja med https://',
            'userinfo' => 'den får inte innehålla användarnamn eller lösenord',
            'invalid_port' => 'porten är inte tillåten',
            'reserved_hostname' => 'den pekar på själva servern',
            'dns_lookup_failed' => 'adressen går inte att slå upp',
            'reserved_ip' => 'den pekar på ett privat nätverk',
        ],
    ],
];
