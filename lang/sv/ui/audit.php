<?php

// Historiken: fliken, filtren och raderna.
return [
    'history' => [
        'title' => 'Historik',
        'heading' => 'Historik',
        'empty' => 'Inget har hänt här ännu.',
        'empty_filtered' => 'Inga händelser matchar filtret.',
        'day_count' => 'Händelser: :count',
        'activity_over_time' => 'Aktivitet över tid',
        'activity_types' => 'Typer av aktivitet',
        'recent_items' => 'Nyligen aktiva objekt',
        'chart_date' => 'Dag',
        'chart_events' => 'Händelser',
        'type_other' => 'Övrigt',
        'filter_aria' => 'Filtrera historiken',
        'filter_container' => 'Container',
        'filter_container_all' => 'Alla containrar',
        'filter_account' => 'Kontoaktivitet',
        'filter_type' => 'Typ',
        'filter_user' => 'Användare',
        'filter_agent' => 'Agent',
        'filter_agent_option' => ':agent (:owner)',
        'filter_item' => 'Objekt',
        'filter_from' => 'Från',
        'filter_to' => 'Till',
        'filter_all' => 'Alla',
        'filter_submit' => 'Filtrera',
        'filter_clear' => 'Rensa filter',
        // Platsen på en rad som hör till kontot och inte till någon container.
        'account_place' => 'Konto',
    ],

    // Val i filtret på typ, och delarna i diagrammet.
    'subject' => [
        'account' => 'Konto',
        'attachment' => 'Filer',
        'calendar_feed' => 'Kalenderlänkar',
        'category' => 'Kategorier',
        'container' => 'Containern',
        'container_access' => 'Åtkomst',
        'cost_entry' => 'Kostnader',
        'field' => 'Fält',
        'invitation' => 'Inbjudningar',
        'item' => 'Objekt',
        'loan' => 'Utlåningar',
        'ownership_transfer' => 'Ägarbyten',
        'schedule' => 'Uppgifter',
        'schedule_occurrence' => 'Tillfällen',
        'tag' => 'Taggar',
    ],

    // Står i stället för `:user`, `:item` eller containerns namn. Gemener, för
    // de hamnar oftast mitt i en mening.
    'fallback' => [
        'user' => 'en tidigare användare',
        'item' => 'ett borttaget objekt',
        'container' => 'en borttagen container',
    ],

    // En mening per handling. `:user` är ett namn (ibland ”Anna via Claude”),
    // `:item` är objektets namn och `:fields` en uppräkning ur `field`.
    'action' => [
        'account' => [
            'deleted' => 'Kontot och dess innehåll togs bort för gott',
            'two_factor_required' => ':user började kräva tvåfaktorsautentisering av alla som kontot delar med',
            'two_factor_released' => ':user slutade kräva tvåfaktorsautentisering för kontot',
        ],

        'access' => [
            'granted' => ':user gav någon åtkomst',
            'updated' => ':user ändrade :fields för en åtkomst',
            'revoked' => ':user återkallade en åtkomst',
            'agent_level_changed' => ':user ändrade vad en medlems agenter får göra i containern',
        ],

        'agent' => [
            'enabled_in_container' => ':user slog på en agent i containern',
            'disabled_in_container' => ':user slog av en agent i containern',
        ],

        'attachment' => [
            'created' => ':user lade till en fil på :item',
            'deleted' => ':user flyttade en fil på :item till papperskorgen',
            'restored' => ':user återställde en fil på :item',
            'moved' => ':user flyttade en fil',
            'copied' => ':user kopierade en fil till :item',
        ],

        'calendar_feed' => [
            'created' => ':user skapade en kalenderlänk',
            'revoked' => ':user återkallade en kalenderlänk',
        ],

        'category' => [
            'created' => ':user skapade en kategori',
            'updated' => ':user ändrade :fields för en kategori',
            'deleted' => ':user tog bort en kategori',
            'template_applied' => ':user tillämpade en uppsättning kategorier',
        ],

        'container' => [
            'created' => ':user skapade containern',
            'two_factor_required' => ':user började kräva tvåfaktorsautentisering för att öppna containern',
            'two_factor_released' => ':user slutade kräva tvåfaktorsautentisering för att öppna containern',
            'updated' => ':user ändrade :fields för containern',
            'currencies_updated' => ':user ändrade valutorna för kostnader i containern',
            'agent_rules_updated' => ':user ändrade containerns regler för agenter',
            'deleted' => ':user flyttade containern till papperskorgen',
            'restored' => ':user återställde containern från papperskorgen',
            'transferred' => ':user lämnade över containern till ett annat konto',
            'purged' => 'Containern togs bort för gott',
        ],

        'cost_entry' => [
            'created' => ':user registrerade en kostnad på :item',
            'updated' => ':user ändrade :fields för en kostnad på :item',
            'deleted' => ':user tog bort en kostnad på :item',
        ],

        'export' => [
            'deleted' => ':user tog bort en export',
        ],

        'field' => [
            'deleted' => ':user tog bort ett fält',
        ],

        'field_point' => [
            'recorded' => ':user registrerade ett värde i en serie på :item',
            'updated' => ':user ändrade ett värde i en serie på :item',
            'deleted' => ':user tog bort ett värde i en serie på :item',
        ],

        'invitation' => [
            'created' => ':user skickade en inbjudan',
            'updated' => ':user ändrade nivån för en inbjudan',
            'revoked' => ':user drog tillbaka en inbjudan',
            'accepted' => ':user accepterade en inbjudan',
            'rejected' => ':user tackade nej till en inbjudan',
        ],

        'item' => [
            'created' => ':user skapade :item',
            'updated' => ':user ändrade :fields på :item',
            'deleted' => ':user flyttade :item till papperskorgen',
            'restored' => ':user återställde :item från papperskorgen',
            'moved' => ':user flyttade :item',
            'tags_changed' => ':user ändrade taggarna på :item',
        ],

        'item_link' => [
            'created' => ':user kopplade :item till ett annat objekt',
            'deleted' => ':user tog bort en koppling på :item',
            'restored' => ':user återställde en koppling på :item',
        ],

        'loan' => [
            'created' => ':user lånade ut :item',
            'updated' => ':user ändrade :fields för en utlåning av :item',
            'returned' => ':user fick tillbaka :item',
            'deleted' => ':user tog bort en utlåning av :item',
        ],

        'occurrence_dependency' => [
            'created' => ':user gjorde en uppgift på :item beroende av en annan',
            'deleted' => ':user tog bort ett beroende mellan uppgifter på :item',
        ],

        'ownership_transfer' => [
            'offered' => ':user erbjöd ett ägarbyte för containern',
            'revoked' => ':user drog tillbaka ägarbytet',
            'rejected' => ':user tackade nej till ägarbytet',
        ],

        'schedule' => [
            'created' => ':user skapade en uppgift på :item',
            'updated' => ':user ändrade :fields för en uppgift på :item',
            'deleted' => ':user tog bort en uppgift på :item',
            'moved' => ':user flyttade en uppgift',
        ],

        'schedule_dependency' => [
            'created' => ':user gjorde en uppgift på :item beroende av en annan',
            'deleted' => ':user tog bort ett beroende mellan uppgifter på :item',
        ],

        'schedule_occurrence' => [
            'completed' => ':user bockade av en uppgift på :item',
            'skipped' => ':user hoppade över en uppgift på :item',
            'reopened' => ':user öppnade en uppgift på :item igen',
            'changed' => ':user ändrade :fields för en uppgift på :item',
        ],

        'tag' => [
            'created' => ':user skapade en tagg',
            'updated' => ':user ändrade :fields för en tagg',
            'deleted' => ':user tog bort en tagg',
        ],
    ],

    // Fältens namn i uppräkningen `:fields`, alltid i bestämd form.
    'field' => [
        'allowed_currencies' => 'valutorna för kostnader',
        'amount' => 'beloppet',
        'anchor_date' => 'startdatumet',
        'assignee_user_id' => 'den ansvariga',
        'borrower_email' => 'låntagarens e-postadress',
        'borrower_name' => 'låntagaren',
        'category' => 'kategorin',
        'color' => 'färgen',
        'cover' => 'omslagsbilden',
        'currency' => 'valutan',
        'default_gtd_list' => 'listan vid upprepning',
        'description' => 'beskrivningen',
        'due_at' => 'förfallodatumet',
        'expires_at' => 'slutdatumet',
        'gtd_list' => 'listan',
        'icon' => 'ikonen',
        'icon_color' => 'ikonens färg',
        'incurred_on' => 'datumet',
        'interval_count' => 'intervallet',
        'interval_unit' => 'intervallet',
        'is_active' => 'pausen',
        'kind' => 'typen',
        'lead_days' => 'påminnelsetiden',
        'lent_at' => 'utlåningsdatumet',
        'level' => 'nivån',
        'manufacturer' => 'tillverkaren',
        'model' => 'modellen',
        'name' => 'namnet',
        'note' => 'anteckningen',
        'notes' => 'anteckningarna',
        'parent_id' => 'placeringen',
        'position' => 'ordningen',
        'position_note' => 'förvaringsplatsen',
        'purchased_at' => 'inköpsdatumet',
        'recurrence_type' => 'upprepningen',
        'returned_at' => 'återlämningsdatumet',
        'serial_number' => 'serienumret',
        'series_value' => 'serievärdet',
        'status' => 'statusen',
        'supplier' => 'leverantören',
        'tags' => 'taggarna',
        'title' => 'titeln',
        'warranty_until' => 'garantin',
    ],
];
