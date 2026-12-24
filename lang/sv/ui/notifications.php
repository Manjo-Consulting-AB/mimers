<?php

// Notisinställningarna och notislistan i appen (`list`).
return [
    'title' => 'Notiser',
    'heading' => 'Notiser',
    'intro' => 'Välj vad du vill få mejl om och när du inte vill bli störd.',

    'types_heading' => 'Det du vill ha mejl om',

    'digest_default' => 'Veckosammanfattningen är förvald för påminnelser om uppgifter.',

    // Märket på en typ som användaren aldrig har ändrat.
    'default_badge' => 'Förval',

    'type' => [
        'task' => [
            'due' => [
                'label' => 'Uppgift förfaller',
                'description' => 'Dagen då en återkommande uppgift ska göras.',
            ],
            'overdue' => [
                'label' => 'Uppgift är försenad',
                'description' => 'När en uppgift har passerat sitt datum utan att ha bockats av.',
            ],
            'assigned' => [
                'label' => 'Du blir ansvarig för en uppgift',
                'description' => 'När någon gör dig ansvarig för en uppgift.',
            ],
        ],
        'loan' => [
            'due' => [
                'label' => 'Utlånat ska lämnas tillbaka',
                'description' => 'När ett objekt som du har lånat ut närmar sig sitt återlämningsdatum.',
            ],
        ],
        'quota' => [
            'warning' => [
                'label' => 'Lagringen börjar ta slut',
                'description' => 'När en kvot i din plan närmar sig sin gräns.',
            ],
        ],
        'invitation' => [
            'received' => [
                'label' => 'Inbjudan till en container',
                'description' => 'När någon bjuder in dig till en container.',
            ],
        ],
        'transfer' => [
            'requested' => [
                'label' => 'Någon vill ta över ett konto',
                'description' => 'När en begäran om ägarbyte väntar på dig.',
            ],
        ],
        'account' => [
            'inactive' => [
                'label' => 'Konto stängs på grund av inaktivitet',
                'description' => 'Innan ett konto som du är medlem i stängs för att det inte har använts.',
            ],
        ],
        'container' => [
            'paused' => [
                'label' => 'En container som delas med dig vilar',
                'description' => 'När en container som någon har delat med dig börjar vila. Du kan fortfarande läsa den, men inte ändra den.',
            ],
            'deleted' => [
                'label' => 'Container tas bort',
                'description' => 'När en container som du hade åtkomst till tas bort tillsammans med kontot som ägde den.',
            ],
        ],
        'agent' => [
            'deleted' => [
                'label' => 'En agent har tagit bort innehåll',
                'description' => 'När en agent som är ansluten till ditt konto tar bort något. Notisen i appen kan inte stängas av, eftersom agentens gräns för borttagningar hävs när du läser den.',
            ],
        ],
        'release' => [
            'published' => [
                'label' => 'En ny version släpps',
                'description' => 'När en ny version av Mimers är ute och finns beskriven under Nyheter. Visas bara i appen.',
            ],
        ],
        'versioning' => [
            'skipped' => [
                'label' => 'Lagringen är full',
                'description' => 'När en tidigare version av ett objekt inte kunde sparas för att lagringen är full. Själva ändringen går ändå igenom.',
            ],
        ],
        'trusted_contact' => [
            'requested' => [
                'label' => 'En betrodd kontakt begär åtkomst',
                'description' => 'När en betrodd kontakt som du har utsett begär åtkomst till dina containrar, med påminnelser fram tills begäran börjar gälla.',
            ],
        ],
        'family' => [
            'membership_ended' => [
                'label' => 'Familjemedlemskapet har upphört',
                'description' => 'När du inte längre ingår i en familjeplan, till exempel för att du har lämnat den eller för att den som betalar har tagit bort dig.',
            ],
        ],
    ],

    'mode' => [
        'direct' => [
            'label' => 'Direkt',
            'description' => 'Ett mejl när det händer.',
        ],
        'digest' => [
            'label' => 'I veckosammanfattningen',
            'description' => 'Samlat i ett mejl i veckan.',
        ],
        'never' => [
            'label' => 'Aldrig',
            'description' => 'Inga mejl av den här typen.',
        ],
    ],

    // Kolumnen bredvid mejlvalet.
    'in_app' => [
        'intro' => 'Vissa typer kan också visas i notislistan i appen. Slå på eller av det för varje typ under I appen.',
        'label' => 'I appen',
    ],

    'submit' => 'Spara',

    'quiet_hours' => [
        'heading' => 'Tysta timmar',
        'intro' => 'Inga mejl skickas under de här timmarna.',

        'start' => 'Från',
        'end' => 'Till',

        'empty_note' => 'Tomma fält betyder att du inte har några tysta timmar. Fyll i båda om du vill ha en tyst period.',
        'midnight_note' => 'Perioden kan gå över midnatt: 22:00 till 07:00 betyder från kväll till morgon.',

        'delays_note' => 'En notis som kommer under de tysta timmarna levereras efteråt i stället – den går inte förlorad.',

        'timezone' => 'Tiderna gäller i tidszonen :timezone.',
        'timezone_follows_account' => 'Tiderna gäller i kontots tidszon.',
        'timezone_link' => 'Byt tidszon i din profil.',

        'submit' => 'Spara tysta timmar',
    ],

    'list' => [
        'title' => 'Notiser',
        'heading' => 'Notiser',

        // Klockans namn för skärmläsare.
        'bell' => 'Notiser',
        'bell_unread' => 'Notiser, olästa: :count',

        'see_all' => 'Visa alla',
        'mark_all_read' => 'Markera alla som lästa',
        'load_more' => 'Visa fler',
        'empty' => 'Du har inga notiser.',
        'fallback' => 'Du har en ny notis.',

        'type' => [
            'task' => [
                'due' => ':title på :item — :date',
                'overdue' => ':title på :item — :date',
                'assigned' => ':assigned_by gjorde dig ansvarig för :title på :item',
            ],
            'release' => ['published' => 'Mimers :version är ute. Se vad som är nytt.'],
            'container' => [
                'paused' => 'Containern ”:container” vilar. Du kan fortfarande läsa det som finns där, men inte ändra det.',
                'deleted' => [
                    'owner_deleted' => 'Containern ”:container” har tagits bort av sin ägare, som har tagit bort sitt konto. Du har inte längre åtkomst till den, eller till något som du har lagt till i den.',
                    'account_inactive' => 'Containern ”:container” har tagits bort eftersom kontot som ägde den inte hade använts på 18 månader. Du har inte längre åtkomst till den, eller till något som du har lagt till i den.',
                    'owner_unavailable' => 'Containern ”:container” har tagits bort eftersom ägaren inte längre kan sköta kontot. Du har inte längre åtkomst till den, eller till något som du har lagt till i den.',
                ],
                // Ingen orsak får anges, varken här eller i `deletion_ahead`.
                'locked' => 'Containern ”:container” kan inte längre ändras. Du kan fortfarande läsa det som finns där.',
                'deletion_ahead' => 'Containern ”:container” tas bort om tre månader, eftersom ägaren inte längre kan sköta kontot. Be kontots företrädare att lämna över den till dig om du vill behålla den.',
            ],
            'transfer' => [
                'requested' => 'En begäran om ägarbyte väntar för containern ”:container”.',
            ],
            'quota' => [
                'warning' => 'Du har använt :percent % av ditt lagringsutrymme.',
            ],
            'agent' => [
                'deleted' => ':agent har tagit bort :total saker. Det som ligger i papperskorgen kan återställas.',
                'deleted_one' => ':agent har tagit bort 1 sak. Det som ligger i papperskorgen kan återställas.',
                // Fogas efter meningen ovan, en per borttagen container.
                'container' => 'I containern ”:container” fanns :items objekt.',
                'access_lost' => 'Dina agenter når inte längre containrarna som ägs av :owner, eftersom MCP inte längre ingår i ägarens plan. Ingenting har tagits bort, och åtkomsten kommer tillbaka om MCP ingår i planen igen.',
            ],
            'versioning' => [
                'skipped' => 'Din lagring är full, så tidigare versioner av objekt i ”:container” sparas inte. Frigör utrymme under Lagring.',
            ],
            'access' => [
                'left' => ':person har lämnat containern ”:container”.',
            ],
            'binder' => [
                'ready' => 'Din PDF-pärm för :container är klar.',
                'ready_item' => 'Din PDF-pärm för :item är klar.',
            ],
            'account_export' => [
                'ready' => 'Din kontoexport är klar. Filen tas bort efter 24 timmar.',
            ],
            'subscription' => [
                'renewing' => 'Ditt abonnemang på :plan förnyas :date',
                'payment_failed' => 'Din betalning gick inte igenom',
            ],
            'account' => [
                'containers_paused' => 'Din plan har en container, och :active är den aktiva. De här vilar: :containers. Inget har raderats, men påminnelserna från dem har upphört.',
                'containers_pausing' => 'Din tid med Pro slutar :date. Därefter har din plan en container. De andra vilar, och deras påminnelser upphör. Inget raderas.',
                'downgrade_warning' => 'Ditt konto är skrivskyddat. Om ingenting ändras raderas data i dina egna containrar för gott, men bara tills kontot ryms i planen Free: först filer (de i papperskorgen, sedan de nyaste), och bara om det inte räcker objekt. Containrar raderas aldrig. Betala för att behålla din plan, eller exportera det du vill spara. Tidsfrist: :date.',
                'downgrade_no_date' => 'Ditt konto är skrivskyddat. Betala för att behålla din plan, eller exportera det du vill spara.',
                // Läggs efter någon av de två ovan.
                'downgrade_mcp' => 'Åtkomsten via MCP upphör när planen gör det. Dina anslutna agenter kan inte längre läsa eller ändra något förrän du uppgraderar igen.',
            ],
            'trusted_contact' => [
                'requested' => ':contact har begärt åtkomst till dina containrar i :account. Du kan godkänna eller avslå på säkerhetssidan.',
            ],
            'family' => [
                'membership_ended' => 'Du ingår inte längre i familjeplanen för :account.',
            ],
        ],
    ],
];
