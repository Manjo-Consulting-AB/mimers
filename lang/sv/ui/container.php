<?php

// Containerns sidor och flikar.
return [
    // En container som kräver tvåfaktorsautentisering, sedd av den som saknar det.
    'locked' => [
        'requires' => 'Kräver tvåfaktorsautentisering eller en passkey',
        'turn_on' => 'Slå på tvåfaktorsautentisering eller lägg till en passkey (Inställningar → Säkerhet)',
        'title' => 'Låst container',
        'aria' => ':name – kräver tvåfaktorsautentisering eller en passkey',
    ],

    // En container som ägarens plan inte har plats för (ADR-0138).
    'dormant' => [
        'badge' => 'Vilande',
        'title' => 'Den här containern vilar',
        'owner' => 'Din plan har en container. Du kan läsa, exportera och radera det som finns här, men inte ändra det. Påminnelserna är avstängda.',
        'shared' => 'Ägarens plan har färre containrar. Du kan läsa det som finns här, men inte ändra det. Påminnelserna är avstängda.',
        'link' => 'Visa din plan',
        'tab_empty' => 'Uppgifter och kostnader listas inte medan containern vilar. Öppna ett objekt för att se det som hör till det.',
        'search_note_one' => 'En vilande container är inte med i sökningen.',
        'search_note' => ':count vilande containrar är inte med i sökningen.',
    ],

    'search_in_container' => 'Sök i den här containern',

    'nav' => [
        'overview' => 'Översikt',
        'items' => 'Objekt',
        'documents' => 'Dokument',
        'tasks' => 'Uppgifter',
        'costs' => 'Ekonomi',
        'categories' => 'Kategorier',
        'tags' => 'Taggar',
        'fields' => 'Fält',
        'sharing' => 'Delning',
        'agents' => 'Agenter',
        'settings' => 'Inställningar',
        'calendar' => 'Kalender',
        'export' => 'Export',
        'trash' => 'Papperskorg',
        'transfer' => 'Ägarbyte',
        'history' => 'Historik',
    ],

    'overview' => [
        'kind' => 'Typ',
        'description' => 'Beskrivning',
        'items' => 'Objekt',
        // Räknar försenade och dagens uppgifter.
        'todos' => 'Att göra nu',
        'next' => ':count härnäst',
        'tasks' => 'Uppgifter',
        'costs' => 'Ekonomi',
        'costs_net' => 'Netto',
        'costs_total' => 'Totalt',
        'costs_empty' => 'Inga kostnader är registrerade ännu.',
        'all_hidden' => 'Alla paneler är dolda. Visa dem igen med Anpassa översikten på en större skärm.',
        'costs_open' => 'Öppna kostnaderna',
        'activity' => 'Senaste aktivitet',
        'images' => 'Senaste bilderna',
        'images_empty' => 'Inga bilder ännu.',
        'details' => 'Om containern',
        'storage' => 'Lagring',
        'storage_of' => ':used av :limit',
        'storage_unlimited' => ':used av obegränsat',
        'account' => 'Konto',
        'created' => 'Skapad',
        'view_all' => 'Visa alla',
        'more' => '+:count till',

        // `:panel` är panelens egen rubrik.
        'customize' => [
            'open' => 'Anpassa översikten',
            'done' => 'Klar',
            'reset' => 'Återställ standard',
            'hint' => 'Dra en panel i handtaget för att flytta den, och dra i nedre högra hörnet för att ändra storlek. Med tangentbordet markerar du handtaget och flyttar panelen med piltangenterna. Håll ner Skift och använd piltangenterna för att ändra storlek.',
            'handle' => 'Flytta eller ändra storlek på :panel',
            'position' => ':panel: kolumn :column, rad :row, bredd :width, höjd :height',
            'hide' => 'Dölj :panel',
            'hidden_heading' => 'Dolda paneler',
            'add' => 'Lägg till :panel',
            'hidden_one' => 'Panelen :panel är dold',
            'added' => 'Panelen :panel lades till längst ner',
        ],
    ],

    'index' => [
        'title' => 'Containrar',
        'heading' => 'Containrar',
        'create' => 'Ny container',
        'empty' => 'Du har inga containrar ännu.',
        'shared' => 'Delade med dig',
        'active' => 'Aktiv',
        'make_active' => 'Gör aktiv',
        'edit' => 'Redigera',
    ],

    'create' => [
        'title' => 'Ny container',
        'heading' => 'Ny container',

        'name' => 'Namn',
        'kind' => 'Typ',
        'description' => 'Beskrivning',
        'account' => 'Konto',
        'account_choose' => 'Välj ett konto',

        'start_from' => 'Utgå från',
        'start_empty' => 'En tom container',
        'start_own' => 'Dina mallar',
        'start_presets' => 'Inbyggda förslag',

        'submit' => 'Skapa',
    ],

    'edit' => [
        'title' => 'Inställningar',
        'heading' => 'Inställningar',

        'name' => 'Containerns namn',
        'kind' => 'Typ',
        'description' => 'Beskrivning',

        'currency' => 'Valuta',
        'currency_hint' => 'Lämna fältet tomt så använder containern kontots valuta (:currency).',

        'currencies' => 'Valutor för kostnader',
        'currencies_description' => 'Välj vilka valutor en kostnad i den här containern får ha.',
        'currencies_all' => 'Alla valutor kan användas.',
        'currencies_standard' => 'Containerns standardvaluta (:currency) är alltid tillåten.',
        'currencies_add' => 'Lägg till en valuta',
        'currencies_remove' => 'Ta bort',
        'currencies_saved' => 'Valutorna för kostnader är sparade.',

        'versioning' => 'Versionshistorik',
        'versioning_description' => 'Följ kontot, stäng av den för den här containern eller välj ett lägre antal versioner per objekt.',
        'versioning_label' => 'Versioner per objekt',
        'versioning_follow' => 'Följ kontot (:count)',
        'versioning_off' => 'Av',
        'versioning_saved' => 'Versionsgränsen är sparad.',
        'versioning_confirm_heading' => 'Sänka versionsgränsen?',
        'versioning_confirm_body' => 'Versioner utöver den nya gränsen tas bort. Det går inte att ångra.',
        'versioning_confirm_action' => 'Sänk gränsen',

        'sections' => 'Mer i den här containern',

        'submit' => 'Spara',

        'icon_saved' => 'Ikonen är sparad',
        'icon_removed' => 'Ikonen är borttagen',
    ],

    'destroy' => [
        'action' => 'Ta bort containern',
        'confirm' => ':name och allt i den flyttas till papperskorgen. Där ligger den kvar i 30 dagar och kan återställas. Vill du fortsätta?',
    ],

    'cover' => [
        'heading' => 'Containerns bild',
        'edit' => 'Byt bild',
        'camera' => 'Ta ett foto',
        'device' => 'Välj från din enhet',
        'remove' => 'Ta bort bilden',
        'description' => 'Bilden är containerns ansikte. Den visas i listan över containrar, på Start och överst i containern.',

        'crop_heading' => 'Vad som ska visas',
        'crop_help' => 'Dra i bilden, eller använd piltangenterna, och zooma tills rätt del syns.',
    ],

    'categories' => [
        'title' => 'Kategorier',
        'heading' => 'Kategorier',
        'description' => 'Var saker hör hemma. Ett objekt ligger i högst en kategori, och kategorierna bildar ett träd med högst fem nivåer.',

        'name' => 'Namn',
        // Kategorin som den här ligger under.
        'parent' => 'Ligger under',
        'parent_root' => '— ingen, lägg den överst —',
        'position' => 'Position',

        'drag' => 'Dra för att flytta den under en annan kategori',
        'drop_top_level' => 'Översta nivån',

        'create_heading' => 'Ny kategori',
        'create' => 'Skapa',
        'save' => 'Spara',
        'destroy' => 'Ta bort',
        'empty' => 'Inga kategorier ännu.',

        'destroy_confirm' => 'Den här kategorin används på :items objekt. Flytta den till papperskorgen? Du kan återställa den inom 30 dagar.',
        'destroy_confirm_tree' => 'Den här kategorin och dess underkategorier (:subcategories) används på :items objekt. Flytta dem till papperskorgen? Du kan återställa dem inom 30 dagar.',
        'destroy_confirm_tree_empty' => 'Den här kategorin och dess underkategorier (:subcategories) flyttas till papperskorgen. Du kan återställa dem inom 30 dagar.',
    ],

    'tags' => [
        'title' => 'Taggar',
        'heading' => 'Taggar',
        'description' => 'Allt annat du vill kunna filtrera på. Taggar har inga nivåer, de finns vid sidan av kategorin, och ett objekt kan ha hur många som helst.',

        'name' => 'Namn',
        'color' => 'Färg',
        'color_placeholder' => '#rrggbb',
        'no_color' => 'Ingen färg',

        'color_open' => 'Välj en färg',
        'color_heading' => 'Välj en färg',
        'color_wheel' => 'Nyans och mättnad',
        'color_lightness' => 'Ljushet',
        'color_done' => 'Klar',
        'color_close' => 'Stäng',

        'item_count' => 'På :count objekt',

        'create_heading' => 'Ny tagg',
        'create' => 'Skapa',
        'save' => 'Spara',
        'destroy' => 'Ta bort',
        'empty' => 'Inga taggar ännu.',

        'destroy_confirm' => 'Den här taggen används på :count objekt. Flytta den till papperskorgen? Du kan återställa den inom 30 dagar.',
    ],

    // Egna fält. `label` är rubriken som användaren själv skriver.
    'fields' => [
        'title' => 'Fält',
        'heading' => 'Fält',
        'description' => 'Dina egna fält för objekten i den här containern. Ett fält har en rubrik och en typ, och varje objekt kan fylla i det.',

        'label' => 'Rubrik',
        'type' => 'Typ',
        'count' => ':used av :limit fält',
        'limit_reached' => 'Containern har nått gränsen på :limit fält.',

        'type_locked' => 'Typen kan inte ändras eftersom fältet redan har värden.',

        'drag' => 'Dra för att ändra ordningen',
        'move_up' => 'Flytta upp',
        'move_down' => 'Flytta ner',

        'create_heading' => 'Lägg till fält',
        'create' => 'Lägg till',
        'save' => 'Spara',
        'destroy' => 'Ta bort',
        'empty' => 'Inga fält ännu.',

        'destroy_heading' => 'Ta bort ”:label”?',
        'destroy_body' => 'Fältet och dess värden flyttas till papperskorgen. Du kan återställa dem inom 30 dagar.',
        'destroy_confirm' => 'Ta bort',
    ],

    'templates' => [
        'save_heading' => 'Spara som mall',
        'save_description' => 'Spara containerns kategorier och fält som en mall på kontot. Inga objekt följer med.',
        'save' => 'Spara som mall',
        'save_dialog_heading' => 'Spara som mall',
        'name' => 'Mallens namn',
        'save_confirm' => 'Spara',
        'include_agent_rules' => 'Ta med regler för agenter',

        'preview_heading' => 'Det här läggs till',
        'preview_categories' => 'Kategorier: :count',
        'preview_fields' => 'Fält: :count',
        'preview_no_fields' => 'Inga fält läggs till.',
        'preview_skipped' => 'Hoppas över eftersom rubriken redan finns: :labels',
        'preview_none_skipped' => 'Inga fält hoppas över.',
        'preview_agent_rules' => 'Regler för agenter som containern får',
    ],

    'tasks' => [
        'title' => 'Uppgifter',
        'heading' => 'Uppgifter',
        'filter_maintenance' => 'Bara återkommande uppgifter',
        'done' => 'Klara',
        'empty' => 'Inga uppgifter i den här containern.',
        'shortcuts' => 'Genvägar',
        'quick' => [
            'label' => 'Titel på ny uppgift',
            // `:place` är *Inkorg* eller objektets namn.
            'placeholder' => 'Ny uppgift i :place…',
            'submit' => 'Lägg till',
            'hidden' => 'Uppgiften är tillagd, men den aktuella fliken eller filtret döljer den.',
        ],
    ],

    'costs' => [
        'title' => 'Ekonomi',
        'heading' => 'Ekonomi',

        'add' => 'Lägg till kostnad',
        'add_choose_item' => 'Vilket objekt?',
        'created_hidden' => 'Kostnaden är tillagd, men den valda perioden, filtret eller sidan döljer den.',

        'total' => 'Totalt',

        'donut' => 'Utgifter per objekt',

        'empty' => 'Containern har inga registrerade kostnader.',

        'date' => 'Datum',
        'description' => 'Beskrivning',
        'item' => 'Objekt',
        'supplier' => 'Leverantör',
        'amount' => 'Belopp',

        'filter_kind' => 'Typ',
        'kind_expenses' => 'Utgifter',
        'kind_income' => 'Intäkter',
        'counterparty' => 'Motpart',

        'previous' => 'Föregående',
        'next' => 'Nästa',
        'page' => 'Sida :page av :last',

        'upgrade' => 'Rapporter och filter kräver planen Pro.',
        'upgrade_owner' => 'Kontots ägare kan uppgradera planen.',
        'upgrade_link' => 'Se planerna',

        'filter_aria' => 'Filtrera rapporten',
        'filter_from' => 'Från',
        'filter_to' => 'Till',
        'filter_category' => 'Kategori',
        'filter_tags' => 'Taggar',
        'filter_tags_help_label' => 'Så fungerar filtret för taggar',
        'filter_tags_help' => 'En transaktion matchar en tagg när transaktionen själv eller dess objekt har den. Med flera taggar måste alla matcha.',
        'filter_all' => 'Alla',
        'filter_submit' => 'Använd',
        'filter_clear' => 'Rensa',

        'chart' => 'Utgifter över tid',
        'chart_income' => 'Utgifter och intäkter över tid',
        'breakdown' => 'Utgifter per kategori',
        'other' => 'Övrigt',

        'comparison_percent' => ':percent %',

        'period' => 'Period',
        'period_month' => 'Den här månaden',
        'period_year' => 'I år',
        'period_12m' => 'Senaste 12 månaderna',
        'period_all' => 'Hela tiden',
        'period_custom' => 'Egna datum',
        'filters' => 'Filter',
        'filters_count' => 'Filter (:count)',
        'currency' => 'Valuta',
        'by_currency' => 'Per valuta',
        'all_time' => 'Hela tiden',
        'stat_expenses' => 'Utgifter',
        'stat_income' => 'Intäkter',
        'stat_net' => 'Netto',
        'stat_vs_previous' => 'Utgifter mot förra perioden',
        'stat_expenses_this_year' => 'Utgifter i år (:year)',
        'nothing_to_compare' => 'Inget att jämföra med',

        'empty_filtered' => 'Inga kostnader under den valda perioden.',
    ],

    'documents' => [
        'title' => 'Dokument',
        'heading' => 'Dokument',
        'subheading' => 'Alla dokument som hör till :container',

        'add' => 'Lägg till dokument',
        'add_choose_item' => 'Vilket objekt?',
        'uploaded_hidden' => 'Dokumentet är uppladdat, men det valda filtret eller sidan döljer det.',

        'empty' => 'Containern har inga dokument.',
        'empty_filtered' => 'Inga dokument matchar filtret.',

        'recent' => 'Nyligen öppnade',
        'opened' => 'Öppnat :date',

        'date' => 'Uppladdad',
        'filename' => 'Fil',
        'item' => 'Objekt',
        'uploader' => 'Uppladdad av',
        'size' => 'Storlek',
        'download' => 'Ladda ner',
        'actions' => 'Åtgärder',

        'view_label' => 'Visning',
        'view_list' => 'Lista',
        'view_grid' => 'Rutnät',

        'sort_label' => 'Sortera',
        'sort_newest' => 'Nyast först',
        'sort_oldest' => 'Äldst först',
        'sort_name' => 'Namn',
        'sort_size' => 'Storlek',

        'filter_aria' => 'Filtrera dokumenten',
        'type' => 'Typ',
        'filter_item' => 'Objekt',
        'filter_uploader' => 'Uppladdad av',
        'filter_from' => 'Från',
        'filter_to' => 'Till',
        'filter_all' => 'Alla',
        'filter_submit' => 'Använd',
        'filter_clear' => 'Rensa',

        'filter_heading' => 'Filter',
        'filter_clear_all' => 'Rensa alla',
        'filter_all_documents' => 'Alla dokument',
        'filter_item_search' => 'Sök objekt',
        'filter_all_uploaders' => 'Alla användare',
        'filter_dates' => 'Datumintervall',
        'search_label' => 'Sök i dokumenten',
        'search_placeholder' => 'Sök dokument…',

        'previous' => 'Föregående',
        'next' => 'Nästa',
        'page' => 'Sida :page av :last',

        // `:account` är kontot som uppladdningar här räknas på.
        'uploads' => 'Uppladdningar räknas på kontot :account',
        'of' => ':used av :limit',
        'unlimited' => ':used använt',
        'percent' => ':percent %',
    ],
];
