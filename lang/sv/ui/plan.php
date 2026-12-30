<?php

// Sidan för plan och förbrukning under inställningarna.
return [
    'title' => 'Plan och förbrukning',
    'heading' => 'Plan och förbrukning',
    'intro' => 'Vad kontot har, hur mycket av varje gräns som används och vad en nedgradering skulle innebära.',

    'account_label' => 'Konto',
    'name_label' => 'Plan',
    'price_label' => 'Pris',
    'current_heading' => 'Nuvarande plan',

    // Köpet genom Paddle (issue 2812, ADR-0139 § Köpet).
    'upgrade' => [
        'heading' => 'Uppgradera',
        'intro' => 'Abonnemang per år. Moms eller annan försäljningsskatt ingår, och du kan säga upp när som helst.',
        'buy' => 'Uppgradera till :plan',
        'replaces' => 'Du har :plan till :date. Om du tecknar ett abonnemang nu börjar det gälla i dag.',
        'processing' => 'Betalningen är mottagen. Vi aktiverar din plan.',
        'done' => ':plan är aktiv.',
        'slow' => 'Det tar längre tid än vanligt. Din plan aktiveras så snart vi får besked från Paddle, och du kan lämna sidan.',
        'unavailable' => 'Vi fick ingen kontakt med Paddle. Inget har dragits. Försök igen om en stund.',
        'discount_unknown' => 'Rabattkoden gäller inte.',
        'discount_size' => ':discount rabatt',
        'discount_first' => 'Första året med koden :code. Därefter :price per år.',
        'discount_years' => 'Per år de första :count åren med koden :code. Därefter :price per år.',
        'discount_always' => 'Per år med koden :code.',
        'conflict' => 'E-postadressen används redan för ett annat kontos betalningar. Kontakta oss så hjälper vi dig.',
    ],

    // Portalen, uppsägningen och bytet Pro till Pro+ (issue 2813, ADR-0139).
    'billing' => [
        'manage' => 'Hantera betalning',
        'manage_hint' => 'Byt kort, hämta kvitton eller säg upp. Öppnas hos Paddle.',
        'renews' => 'Förnyas :date.',
        'ends' => 'Uppsagt. Du har kvar :plan till :date.',
        'past_due' => 'Den senaste betalningen gick inte igenom. Uppdatera ditt kort för att behålla :plan.',
        'change' => 'Uppgradera till Pro+',
        'change_body' => 'Du betalar :amount i dag för resten av perioden. Från :date kostar Pro+ :price per år.',
        'change_failed' => 'Betalningen gick inte igenom, så din plan är oförändrad.',
        'change_unknown' => 'Vi fick inget svar från Paddle och vet därför inte än om bytet gick igenom. Ladda om sidan om en minut innan du försöker igen.',
        'downgrade_hint' => 'För att gå från Pro+ till Pro säger du upp abonnemanget och väljer Pro när perioden är slut.',
        'delete_notice' => 'Ditt abonnemang avslutas när kontot raderas, utan återbetalning. Vill du ha pengarna tillbaka behöver du be om det först.',
    ],

    'active_container' => [
        'heading' => 'Din aktiva container',
        'intro' => 'Din plan har en container. Välj vilken som ska vara aktiv. De andra vilar: du kan läsa, exportera och radera innehållet, men inte ändra det.',
        'once' => 'Du kan bara välja en gång. Alla containrar blir aktiva igen om du uppgraderar.',
        'submit' => 'Behåll den här aktiv',
        'chosen' => ':name är din aktiva container.',
    ],

    // Plannamnen översätts inte.
    'names' => [
        'free' => 'Free',
        'pro' => 'Pro',
        'pro_plus' => 'Pro+',
        'pro_founder' => 'Pro',
        'pro_plus_founder' => 'Pro+',
        'broker' => 'Broker',
        'yard' => 'Yard',
        'charter' => 'Charter',
    ],

    'price_free' => 'Kostnadsfritt',
    'period' => [
        'year' => 'per år',
        'month' => 'per månad',
    ],

    'status' => [
        'payment_failed' => 'Kontot är fryst: en betalning har inte gått igenom.',
        'over_quota' => 'Kontot är fryst: det är över gränsen för sin plan.',
        'inactivity' => 'Kontot är fryst: det har inte använts på länge.',
        // Följs av *1 dag kvar* eller *:days dagar kvar*.
        'grace' => 'Respittiden löper ut:',
    ],

    'usage_heading' => 'Förbrukning och gränser',

    'limits' => [
        'containers' => 'Containrar',
        'storage_bytes' => 'Lagring',
        'max_file_bytes' => 'Största filstorlek',
        'shared_users_per_container' => 'Delade användare per container',
        'versioning_max_versions' => 'Versionshistorik',
        'mcp_rate_factor' => 'Gränser för agentanrop',
        'family_members' => 'Familjedelning',
        'per_item' => ':count per objekt',
        'family_people' => 'Upp till :count personer som delar på lagringen',
        'standard' => 'Standard',
        'times_standard' => ':factor× standard',
    ],

    'of' => ':used av :limit',
    'of_unlimited' => ':used av obegränsat',
    'per_container' => ':limit per container',

    'unlimited' => 'Obegränsat',
    'storage_bar' => ':percent procent av gränsen används',

    'storage_split' => 'Filer :files · Text :text',

    'features_heading' => 'Funktioner',
    'features' => [
        'webhooks' => 'Webhooks',
        'pdf_binder' => 'PDF-pärm',
        'ownership_transfer' => 'Ägarbyte',
        'loan_reminders' => 'Påminnelser om utlåning',
        'cost_reports' => 'Kostnadsrapporter',
        'priority_support' => 'Prioriterad support',
    ],
    'included' => 'Ingår',
    'not_included' => 'Ingår inte',

    // Varje steg visas som rubriken i fetstil följd av brödtexten.
    'downgrade' => [
        'heading' => 'Vad händer om du nedgraderar?',
        'lead' => 'Efter tre månader raderas data för gott, men bara tills ditt konto ryms i planen Free. Containrar raderas aldrig.',
        'intro' => 'Bara i dina egna containrar, och bara så mycket som krävs för att rymmas i planen Free: först bilagor, och bara om det inte räcker objekt. En nedgradering raderar aldrig en container. Containrar utöver dem som ingår i planen vilar.',

        'steps' => [
            'freeze' => [
                'title' => 'Ditt konto blir skrivskyddat.',
                'body' => 'Om en betalning misslyckas eller ditt abonnemang upphör kan du fortfarande se och exportera allt, men du kan inte lägga till eller ändra något. Ingenting tas bort.',
            ],
            'choose' => [
                'title' => 'Du väljer vad som ska tas bort.',
                'body' => 'Det är dina bilagor som tar upp utrymmet. Du ser dem i en lista, störst först, och bestämmer vilka du vill behålla. Det du tar bort tas bort för gott och frigör utrymme direkt.',
            ],
            'grace' => [
                'title' => 'Du har tre månader på dig.',
                'body' => 'Förnya ditt abonnemang eller exportera dina data. Vi påminner dig en månad och en vecka innan något tas bort.',
            ],
            'purge' => [
                'title' => 'Annars raderas data automatiskt,',
                'body' => 'bara tills ditt konto ryms inom planen Free: först bilagor (de i papperskorgen, sedan de nyaste), och bara om det inte räcker objekt (de i papperskorgen, sedan de nyaste). Bara i dina egna containrar. Det raderas för gott och hamnar inte i papperskorgen.',
            ],
            'restore' => [
                'title' => 'Ditt konto går tillbaka till Free.',
            ],
        ],

        'kept' => 'Containrar raderas aldrig av en nedgradering. Bara det som går utöver gränserna i planen Free tas bort, och bara tills kontot ryms.',

        'preview' => [
            'over' => 'Kontot överskrider :free med :over.',
            'remove_one' => 'En bilaga skulle tas bort, nyast först.',
            'remove_many' => ':count bilagor skulle tas bort, nyast först.',
            'fits' => 'Allt du lagrar just nu ryms inom Free.',
            'cleanup_link' => 'Välj själv vad som ska bort',
        ],
    ],
];
