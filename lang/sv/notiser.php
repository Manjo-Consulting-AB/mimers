<?php

// Mejlen, kalenderflödet och avregistreringssidan.
return [
    'task_due' => [
        'subject' => ':title förfaller :date',
        'greeting' => 'Hej!',
        'line' => 'Uppgiften ”:title” på ”:item” i containern ”:container” förfaller :date.',
        'action' => 'Öppna uppgiften',
    ],

    'task_overdue' => [
        'subject' => ':title förföll :date',
        'greeting' => 'Hej!',
        'line' => 'Uppgiften ”:title” på ”:item” i containern ”:container” förföll :date och är nu försenad.',
        'action' => 'Öppna uppgiften',
    ],

    'task_assigned' => [
        'subject' => ':assigned_by har gett dig ansvaret för ”:title”',
        'greeting' => 'Hej!',
        'line' => ':assigned_by har gett dig ansvaret för uppgiften ”:title” på ”:item” i containern ”:container”. Nu får du påminnelserna om den.',
        'action' => 'Öppna uppgiften',
    ],

    'loan_due' => [
        'subject' => ':item ska vara tillbaka :date',
        'greeting' => 'Hej!',
        'line' => '”:item”, som du har lånat ut till :borrower, ska vara tillbaka :date.',
        'action' => 'Öppna utlåningen',
    ],

    'quota_warning' => [
        'subject' => 'Din lagring är :percent % full',
        'greeting' => 'Hej!',
        'line' => 'Du har använt :percent % av ditt lagringsutrymme. När kvoten är full kan du inte ladda upp fler filer.',
        'action' => 'Visa förbrukningen',
    ],

    'account_inactive' => [
        'subject' => 'Ditt konto stängs om :months månader',
        'greeting' => 'Hej!',
        'line' => 'Ditt konto har inte använts på :months månader. Om du inte loggar in före :close_at stängs kontot och dess data tas bort.',
        'action' => 'Logga in',
    ],

    'transfer_requested' => [
        'subject' => 'Du har blivit erbjuden containern ”:container”',
        'greeting' => 'Hej!',
        'line' => 'En begäran om ägarbyte väntar för containern ”:container”. Logga in så ser du den under Ägarbyten.',
        'action' => 'Visa ägarbytet',
    ],

    'account_export_ready' => [
        'subject' => 'Din kontoexport är klar',
        'greeting' => 'Hej!',
        'line' => 'Exporten av ditt konto är klar att ladda ner. Filen tas bort efter 24 timmar.',
        'action' => 'Öppna Mimers',
    ],

    'estate_export_ready' => [
        'subject' => 'Exporten till dödsboet är klar',
        'greeting' => 'Hej!',
        'line' => 'Exporten av kontot är klar att ladda ner.',
        'action' => 'Ladda ner exporten',
        'expires' => 'Filen tas bort 24 timmar efter att den skapades.',
    ],

    'container_deletion_ahead' => [
        'subject' => 'Containern ”:container” kommer att tas bort',
        'greeting' => 'Hej!',
        'line' => 'Containern ”:container” tas bort om tre månader, eftersom ägaren inte längre kan sköta kontot. Vill du behålla den kan du be kontots företrädare att lämna över den till dig innan dess.',
        'action' => 'Gå till Mimers',
    ],

    'container_deleted' => [
        'subject' => 'Containern ”:container” har tagits bort',
        'greeting' => 'Hej!',
        'line_owner_deleted' => 'Containern ”:container” har tagits bort av sin ägare, som har tagit bort sitt konto. Du har inte längre åtkomst till den, eller till något som du har lagt till i den.',
        'line_account_inactive' => 'Containern ”:container” har tagits bort eftersom kontot som ägde den inte hade använts på 18 månader. Du har inte längre åtkomst till den, eller till något som du har lagt till i den.',
        'line_owner_unavailable' => 'Containern ”:container” har tagits bort eftersom ägaren inte längre kan sköta kontot. Du har inte längre åtkomst till den, eller till något som du har lagt till i den.',
        'action' => 'Gå till Mimers',
    ],

    'container_content_moving' => [
        'subject' => 'Innehåll i ”:container” flyttas snart till ditt utrymme',
        'greeting' => 'Hej!',
        'line' => 'Kontot ”:account” nedgraderas. Den :moves_on flyttas filerna och posterna som kontot har lagt till i ”:container” (:bytes) till ditt utrymme. Innan dess kan du ta bort det du inte vill ha.',
        'line_no_date' => 'Kontot ”:account” nedgraderas. Filerna och posterna som kontot har lagt till i ”:container” (:bytes) kommer att flyttas till ditt utrymme. Innan dess kan du ta bort det du inte vill ha.',
        'action' => 'Gå till Mimers',
    ],

    'agent_connected' => [
        'subject' => ':client har anslutit till ditt Mimers-konto',
        'greeting' => 'Hej!',
        'line' => ':client anslöt till ditt Mimers-konto som agent :connected_at. En ny agent har ingen åtkomst från början. Under Agenter i inställningarna bestämmer du vad den får göra, och i vilka containrar.',
        'action' => 'Hantera agenter',
        'disconnect' => 'Om det inte var du som anslöt agenten kan du koppla från den här:',
        'disconnect_link' => 'Koppla från agenten',
    ],

    'agent_deleted' => [
        'subject' => 'En agent har tagit bort :total sak|En agent har tagit bort :total saker',
        'greeting' => 'Hej!',
        'line' => 'Agenten ”:agent” har tagit bort :total sak. Det som hamnade i papperskorgen kan återställas.|Agenten ”:agent” har tagit bort :total saker. Det som hamnade i papperskorgen kan återställas.',
        'line_containers' => 'Agenten ”:agent” har tagit bort :total sak. Det som hamnade i papperskorgen kan återställas. De borttagna containrarna innehöll totalt :container_items objekt.|Agenten ”:agent” har tagit bort :total saker. Det som hamnade i papperskorgen kan återställas. De borttagna containrarna innehöll totalt :container_items objekt.',
        'action' => 'Öppna papperskorgen',
    ],

    'agent_access_lost' => [
        'subject' => 'Dina agenter når inte längre containrarna som ägs av :owner',
        'greeting' => 'Hej!',
        'line' => 'Dina agenter når inte längre containrarna som ägs av :owner, eftersom MCP inte längre ingår i ägarens plan. Ingenting har tagits bort, och åtkomsten kommer tillbaka om MCP ingår i planen igen.',
        'action' => 'Hantera agenter',
    ],

    'account_downgrade_warning' => [
        'subject' => 'Ditt konto är skrivskyddat',
        'greeting' => 'Hej!',
        'line' => 'Ditt konto är skrivskyddat. Om ingenting ändras raderas data i dina egna containrar för gott den :grace_until, men bara tills kontot ryms i planen Free: först filer (de i papperskorgen, sedan de nyaste), och bara om det inte räcker objekt. Containrar raderas aldrig. Betala för att behålla din plan, eller exportera det du vill behålla innan dess.',
        'line_no_date' => 'Ditt konto är skrivskyddat. Betala för att behålla din plan, eller exportera det du vill spara.',
        'mcp' => 'Åtkomsten via MCP upphör när planen gör det. Dina anslutna agenter kan inte längre läsa eller ändra något förrän du uppgraderar igen.',
        'action' => 'Visa din plan',
    ],

    // M191 · Vilande containrar (issue 882 · ADR-0138 § 7).
    'account_containers_paused' => [
        'subject' => 'Några av dina containrar vilar',
        'greeting' => 'Hej!',
        'line' => 'Din plan har en container, och :active är den aktiva. De här vilar: :containers. Inget har raderats, men påminnelserna från dem har upphört.',
        'tasks' => 'På gång i de vilande containrarna:',
        'action' => 'Visa din plan',
        'action_choose' => 'Välj aktiv container',
    ],
    'account_containers_pausing' => [
        'subject' => 'Din tid med Pro slutar :date',
        'greeting' => 'Hej!',
        'line' => 'Därefter har din plan en container. De andra vilar, och deras påminnelser upphör. Inget raderas.',
        'action' => 'Visa din plan',
        'action_choose' => 'Välj aktiv container',
    ],
    // Issue 2815 · ADR-0139.
    'subscription_renewing' => [
        'subject' => 'Ditt abonnemang på :plan förnyas :date',
        'greeting' => 'Hej!',
        'line' => 'Vi drar :amount, inklusive skatt, för ett år till. Du behöver inte göra något. Vill du inte förnya säger du upp före dess under Inställningar → Plan.',
        'action' => 'Visa din plan',
    ],
    'subscription_payment_failed' => [
        'subject' => 'Din betalning gick inte igenom',
        'greeting' => 'Hej!',
        'line' => 'Vi kunde inte dra betalningen för :plan. Paddle försöker igen under de kommande 30 dagarna, och du har kvar :plan under tiden. Uppdatera ditt kort för säkerhets skull.',
        'action' => 'Uppdatera ditt kort',
    ],
    'container_paused' => [
        'subject' => ':container vilar',
        'greeting' => 'Hej!',
        'line' => 'Du kan fortfarande läsa det som finns där, men inte ändra det, och den ger inga påminnelser.',
        'action' => 'Öppna containern',
    ],

    'digest' => [
        'subject' => 'Din vecka i Mimers: :count påminnelser',
        'greeting' => 'Hej!',
        'intro' => 'Det här är på gång.',
        'more' => 'Och :count till.',
    ],

    'unsubscribe' => [
        'footer' => 'Vill du inte få den här typen av notiser? :link',
        'link' => 'Avregistrera dig',
        'confirm_heading' => 'Sluta få :type?',
        'confirm_button' => 'Ja, stäng av',
        'done' => 'Du får inte längre den här typen av notiser. Du kan slå på dem igen i notisinställningarna.',
        'types' => [
            'task_due' => 'påminnelser om uppgifter',
            'task_overdue' => 'varningar om försenade uppgifter',
            'task_assigned' => 'besked om att du har fått ansvar för en uppgift',
            'loan_due' => 'påminnelser om utlåningar',
            'quota_warning' => 'varningar om lagringskvoten',
            'transfer_requested' => 'begäranden om ägarbyte',
            'account_inactive' => 'varningar om inaktiva konton',
            'container_deleted' => 'besked om borttagna containrar',
            'container_content_moving' => 'besked om innehåll som flyttas till ditt utrymme',
            'agent_deleted' => 'besked om vad agenter har tagit bort',
            'account_export_ready' => 'besked om kontoexporter',
            'family_membership_ended' => 'besked om medlemskap i familjeplanen',
            'container_paused' => 'besked om delade containrar som vilar',
        ],
    ],

    'language' => [
        'link' => 'Läs mejlet på svenska',
        'unavailable_title' => 'Mejlet går inte att visa',
        'unavailable' => 'Det här mejlet går inte längre att visa.',
    ],

    'mail' => [
        'greeting' => 'Hej!',
        'salutation' => 'Hälsningar,',
        'subcopy' => "Om det inte går att klicka på knappen ”:actionText”, kopiera adressen nedan och klistra in den\ni webbläsaren:",
    ],

    'verify_email' => [
        'subject' => 'Verifiera din e-postadress',
        'line' => 'Klicka på knappen nedan för att verifiera din e-postadress.',
        'action' => 'Verifiera e-postadressen',
        'not_you' => 'Om du inte har skapat något konto behöver du inte göra något.',
    ],

    'magic_link' => [
        'subject' => 'Din inloggningslänk',
        'line' => 'Klicka på länken nedan för att logga in.',
        'action' => 'Logga in',
        'expires' => 'Länken slutar fungera om :minutes minuter och kan bara användas en gång.',
    ],

    'password_changed' => [
        'subject' => 'Ditt lösenord har bytts',
        'line' => 'Lösenordet till ditt konto har bytts. Alla andra webbläsare som var inloggade och alla API-token har loggats ut.',
        'not_you' => 'Om det inte var du har någon annan åtkomst till ditt konto. Logga in igen, byt lösenordet och gå igenom de senaste inloggningarna under Inställningar → Säkerhet.',
    ],

    'passkey_added' => [
        'subject' => 'En passkey har lagts till på ditt konto',
        'line' => 'Passkeyn ”:name” har lagts till på ditt konto. Den kan nu användas för att logga in.',
        'not_you' => 'Om det inte var du har någon annan åtkomst till ditt konto. Logga in igen, ta bort passkeyn under Inställningar → Säkerhet och byt lösenord.',
    ],

    'confirm_registration' => [
        'subject' => 'Bekräfta din mejl',
        'line' => 'Klicka på knappen för att öppna ditt konto i Mimers.',
        'action' => 'Bekräfta och fortsätt',
        'code' => 'Eller skriv den här koden där du registrerade dig: :code',
        'not_you' => 'Det gäller i en timme. Var det inte du kan du bortse från mejlet. Inget konto skapas.',
    ],

    'registration_attempt' => [
        'subject' => 'Någon försökte registrera sig med din e-postadress',
        'line' => 'Någon försökte skapa ett Mimers-konto med den här adressen, men du har redan ett. Ingenting har ändrats.',
        'not_you' => 'Om det var du kan du logga in i stället – har du glömt lösenordet kan du be om en inloggningslänk. Om det inte var du behöver du inte göra något.',
    ],

    'recovery_codes_regenerated' => [
        'subject' => 'Dina återställningskoder har bytts ut',
        'line' => 'Nya återställningskoder har skapats för ditt konto. De gamla koderna fungerar inte längre.',
        'not_you' => 'Om det inte var du har någon annan åtkomst till ditt konto. Logga in, byt lösenordet och gå igenom de senaste inloggningarna under Inställningar → Säkerhet.',
    ],

    // Supportens avstängning av tvåfaktorn, se [[ADR-0140 Supportens kommandon]] § 3.
    'two_factor_reset' => [
        'subject' => 'Supporten har stängt av din tvåfaktorsinloggning',
        'line' => 'På din begäran har Mimers support stängt av tvåfaktorsinloggningen för ditt konto. Du är utloggad överallt. Logga in och slå på den igen under Inställningar → Säkerhet.',
        'not_you' => 'Om du inte har bett om detta, skriv till :address direkt och byt lösenord.',
    ],

    'password_change' => [
        'confirm' => [
            'subject' => 'Bekräfta ditt nya lösenord',
            'line' => 'Klicka på länken nedan för att börja använda det nya lösenordet till ditt Mimers-konto. Ingenting ändras förrän du gör det.',
            'action' => 'Bekräfta det nya lösenordet',
            'expires' => 'Länken slutar fungera om :minutes minuter och kan bara användas en gång.',
            'not_you' => 'Om du inte har begärt det här kan du bortse från mejlet. Länken fungerar bara för kontot som gjorde begäran, och lösenordet ändras inte förrän länken öppnas.',
        ],
    ],

    'user_deletion' => [
        'confirm' => [
            'subject' => 'Bekräfta att du vill bli borttagen',
            'line' => 'Klicka på länken nedan för att ta bort ditt Mimers-konto och allt som lagras i det. Det du har lagt till i containrar som andra delar med dig finns kvar hos dem. Ingenting tas bort förrän du öppnar länken.',
            'action' => 'Ta bort mig',
            'expires' => 'Länken slutar fungera om :minutes minuter och kan bara användas en gång.',
            'not_you' => 'Om du inte har begärt det här ska du inte öppna länken – och byt ditt lösenord, eftersom någon annan har åtkomst till ditt konto. Gå igenom de senaste inloggningarna under Inställningar → Säkerhet.',
        ],
    ],

    'email_change' => [
        'confirm' => [
            'subject' => 'Bekräfta din nya e-postadress',
            'line' => 'Klicka på länken nedan för att börja använda den här adressen till ditt Mimers-konto. Ingenting ändras förrän du gör det.',
            'action' => 'Bekräfta adressen',
            'expires' => 'Länken slutar fungera om :minutes minuter och kan bara användas en gång.',
            'not_you' => 'Om du inte har begärt det här kan du bortse från mejlet. Länken fungerar bara för kontot som gjorde begäran.',
        ],
        'requested' => [
            'subject' => 'Byte av e-postadress har begärts',
            'line' => 'Någon har begärt att byta e-postadress för ditt Mimers-konto. En länk har skickats till den nya adressen, och bytet görs bara om den länken öppnas.',
            'not_you' => 'Om det inte var du har någon annan åtkomst till ditt konto. Logga in, byt lösenordet och gå igenom de senaste inloggningarna under Inställningar → Säkerhet.',
        ],
    ],

    'invitation' => [
        'subject' => 'Du har blivit inbjuden till :container',
        'line' => 'Du har blivit inbjuden att dela ”:container”.',
        'line_verify' => 'För att få åtkomst behöver du skapa ett konto med den här e-postadressen och verifiera den – alla som läser något i systemet måste vara identifierade.',
        'action' => 'Öppna inbjudan',
        'expires' => 'Inbjudan slutar gälla om :days dagar.',
    ],

    'ownership_transfer' => [
        'subject' => 'Du har blivit erbjuden containern ”:container”',
        'line' => 'Någon vill lämna över containern ”:container” till dig.',
        'line_verify' => 'Skapa ett konto med den här e-postadressen och verifiera den – alla som läser något i systemet måste vara identifierade. Logga sedan in och öppna fliken Ägarbyten för att se begäran.',
        'action' => 'Visa ägarbytet',
    ],

    'calendar' => [
        'name' => 'Mimers · :container',
        'description' => 'Kommande underhåll för containern ”:container”.',
        'overdue_prefix' => 'Försenad: ',
    ],

    'deceased_reported' => [
        'subject' => 'Ett dödsfall har anmälts för ditt Mimers-konto',
        'line' => 'Någon har anmält att ägaren till det här kontot har avlidit. Ditt konto fungerar som vanligt, och ingenting har tagits bort.',
        'action' => 'Avbryt anmälan',
        'not_you' => 'Avbryt anmälan med knappen ovan om du lever – även om du inte väntade dig det här mejlet. Tills du avbryter den ligger anmälan kvar, och borttagningen av kontot är pausad.',
    ],

    'deceased_confirmed' => [
        'subject' => 'Ditt Mimers-konto har stängts',
        'line' => 'Vi har tagit emot och kontrollerat handlingar som bekräftar att ägaren till det här kontot har avlidit. Kontot är nu låst, och ingenting har tagits bort.',
        'action' => 'Jag lever – meddela det',
        'not_you' => 'Använd knappen ovan om du lever. Vår personal kommer att granska ditt meddelande. Länken öppnar inte kontot igen av sig själv.',
    ],

    'family_invitation' => [
        'subject' => ':inviter har bjudit in dig till en familjeplan',
        'line' => ':inviter har bjudit in dig till familjeplanen för kontot ”:account” i Mimers.',
        'line_own_account' => 'Du behåller ditt eget konto. Allt i det är fortfarande ditt, och ingenting delas med familjen.',
        'line_shared' => 'En familj delar på abonnemanget, inte på ett konto: inga containrar, objekt eller inkorgar delas.',
        'line_storage' => 'Familjen delar på lagringsutrymmet, och den som betalar kan se hur mycket utrymme ditt konto använder.',
        'line_subscription' => 'Om du redan har ett eget abonnemang fortsätter det att gälla oförändrat.',
        'line_verify' => 'Du accepterar med ett Mimers-konto med verifierad e-postadress.',
        'action' => 'Öppna inbjudan',
        'not_you' => 'Om du inte känner den här personen kan du tacka nej till inbjudan på sidan som länken öppnar.',
    ],

    'trusted_contact_invitation' => [
        'subject' => ':owner har utsett dig till betrodd kontakt',
        'line' => ':owner har utsett dig till betrodd kontakt för kontot ”:account” i Mimers. Om du accepterar kan du senare få läsa eller ta över kontots containrar.',
        'line_verify' => 'För att acceptera behöver du ett Mimers-konto med den här e-postadressen, och adressen måste vara verifierad. Sidan visar vems kontakt du blir innan du svarar ja.',
        'action' => 'Öppna inbjudan',
        'not_you' => 'Om du inte känner den här personen kan du tacka nej till inbjudan på sidan som länken öppnar.',
    ],

    'trusted_contact_added' => [
        'subject' => 'En betrodd kontakt har lagts till för :account',
        'line' => ':contact har lagts till som betrodd kontakt för kontot ”:account”. Personen har blivit inbjuden och kan inte göra något förrän inbjudan har accepterats.',
        'line_no_name' => 'En betrodd kontakt har lagts till för kontot ”:account”. Personen har blivit inbjuden och kan inte göra något förrän inbjudan har accepterats.',
        'not_you' => 'Om det inte var du har någon annan åtkomst till ditt konto. Logga in igen, ta bort kontakten under Inställningar → Säkerhet och byt lösenord.',
    ],

    'trusted_contact_changed' => [
        'subject' => 'En betrodd kontakt har ändrats för :account',
        'line' => 'Villkoren för den betrodda kontakten :contact på kontot ”:account” har ändrats. Personen har inte fått veta det. Ändringen finns i din säkerhetslogg.',
        'line_no_name' => 'Villkoren för en betrodd kontakt på kontot ”:account” har ändrats. Ändringen finns i din säkerhetslogg.',
        'not_you' => 'Om det inte var du har någon annan åtkomst till ditt konto. Logga in igen, gå igenom de betrodda kontakterna under Inställningar → Säkerhet och byt lösenord.',
    ],

    'trusted_contact_removed' => [
        'subject' => 'En betrodd kontakt har tagits bort för :account',
        'line' => ':contact är inte längre betrodd kontakt för kontot ”:account”. Eventuella väntande begäranden om åtkomst har avbrutits.',
        'line_no_name' => 'En betrodd kontakt har tagits bort från kontot ”:account”. Eventuella väntande begäranden om åtkomst har avbrutits.',
        'not_you' => 'Om det inte var du har någon annan åtkomst till ditt konto. Logga in igen, gå igenom de betrodda kontakterna under Inställningar → Säkerhet och byt lösenord.',
    ],

    'trusted_contact_requested' => [
        'subject' => 'En betrodd kontakt har begärt åtkomst till :account',
        'greeting' => 'Hej!',
        'line' => ':contact har begärt åtkomst till de containrar i :account som du har angett för kontakten. Om du inte gör något börjar begäran gälla när väntetiden har gått ut – såvida du inte använder kontot innan dess. Du kan godkänna eller avslå redan nu.',
        'line_reminder' => 'En påminnelse: :contact väntar fortfarande på svar om :account. Begäran börjar gälla när väntetiden har gått ut, såvida du inte använder kontot innan dess.',
        'line_final' => 'Sista chansen: begäran från :contact om :account börjar gälla inom ett dygn om du inte godkänner eller avslår den nu.',
        'action' => 'Granska begäran',
    ],

    'family_membership_ended' => [
        'subject' => 'Du ingår inte längre i familjeplanen för :account',
        'greeting' => 'Hej!',
        'line' => 'Du är inte längre medlem i familjeplanen för kontot ”:account”.',
        'line_left' => 'Du har lämnat familjeplanen för kontot ”:account”. Nu gäller din egen plan igen.',
        'line_removed' => 'Du har tagits bort ur familjeplanen för kontot ”:account”. Nu gäller din egen plan igen.',
        'line_plan_ended' => 'Familjeplanen för kontot ”:account” har upphört. Nu gäller din egen plan igen.',
        'action' => 'Visa din plan',
    ],

    'trusted_contact_request_declined' => [
        'subject' => 'Din begäran om åtkomst till :account avslogs',
        'line' => 'Ägaren till :account har avslagit din begäran om åtkomst. Du kan begära åtkomst igen om 30 dagar, om inte kontakten tas bort innan dess.',
    ],

    'trusted_contact_request_executed' => [
        'subject' => 'Din begäran om åtkomst till :account har genomförts',
        'line' => 'Din begäran om åtkomst till :account har genomförts. Logga in i Mimers för att se vad du nu kommer åt.',
        'line_read' => 'Läsåtkomsten gäller bara så länge kontot finns. Om kontot tas bort försvinner åtkomsten tillsammans med containrarna.',
    ],
];
