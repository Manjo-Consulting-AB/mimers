<?php

// Objektets sida, formulär, flikar och uppgifter. *Över* och *under* säger
// bara var ett objekt ligger.
return [
    'version' => [
        'heading' => 'Tidigare versioner',
        'replaced_by' => 'Ersatt av :name',
        'changed' => 'Ändrad',
        // Uppläses för rader i anteckningen som tagits bort eller lagts till.
        'notes_removed' => 'Borttaget',
        'notes_added' => 'Tillagt',
        'unchanged_lines' => ':count oförändrade rader',
        'unchanged_lines_one' => '1 oförändrad rad',
        'show_whole' => 'Visa hela versionen',
        'show_changes' => 'Visa ändringarna',
        'empty' => '—',
        'no_tags' => 'Inga',
        'icon' => 'Ikon',
        'icon_none' => 'Ingen',
        'cover' => 'Omslagsbild',
        'cover_set' => 'En bild är vald',
        'cover_none' => 'Ingen bild',
        'restore' => 'Återställ',
        'restore_heading' => 'Återställa den här versionen?',
        'restore_body' => 'De nuvarande värdena sparas först som en ny version, så du kan ångra återställningen.',
        'restored_skipped' => 'Återställd, men de här fälten lämnades som de var: :fields.',
        'skipped' => [
            'category' => 'kategori',
            'tags' => 'taggar',
            'cover' => 'omslagsbild',
        ],
    ],

    // Värdena i en serie: ett fält med många värden över tid.
    'series' => [
        'heading' => 'Värden',
        'open_label' => 'Öppna värdena för :label',
        'add' => 'Lägg till värde',
        'add_heading' => 'Lägg till värde',
        'edit_heading' => 'Redigera värde',
        'at' => 'Datum och tid',
        'value' => 'Värde',
        'note' => 'Anteckning',
        'save' => 'Spara',
        'cancel' => 'Avbryt',
        'edit' => 'Redigera',
        'delete' => 'Ta bort',
        'delete_heading' => 'Ta bort det här värdet?',
        'delete_body' => 'Värdet tas bort från serien. Det finns kvar i historiken.',
        'replace_warning' => 'Det finns redan ett värde för den tidpunkten. Sparar du ersätts det.',
        'limit_reached' => 'Serien har nått gränsen på :limit värden.',
        'list_heading' => 'Värden',
        'loading' => 'Läser in värdena…',
        'load_failed' => 'Det gick inte att läsa in värdena.',
        'empty' => 'Inga värden ännu.',
        'close' => 'Stäng',
        'show_more' => 'Visa fler',
    ],

    'index' => [
        'title' => 'Objekt',
        'heading' => 'Objekt',
        'create' => 'Nytt objekt',
        'created_hidden' => 'Objektet är tillagt, men det valda filtret döljer det.',
        'empty' => 'Containern är tom.',

        'status_ok' => 'OK',
        'status_overdue' => 'Försenad',

        'filter_heading' => 'Filter',
        'filter_q' => 'Sökord',
        'filter_tags' => 'Taggar',
        'filter_category' => 'Kategori',
        'filter_category_all' => '— alla kategorier —',
        'filter_active' => 'Aktiva filter',
        'filter_clear' => 'Rensa alla',
        // `:filter` är en av texterna `filter_label_*`, till exempel *taggen Motor*.
        'filter_remove' => 'Ta bort :filter',

        'filter_dropped' => 'Ett filter i länken finns inte längre och har tagits bort.',

        'filter_empty' => 'Inga träffar med de här filtren: :filters.',

        'filter_label_q' => 'sökordet ”:value”',
        'filter_label_tag' => 'taggen :name',
        'filter_label_tags' => 'taggarna :names',
        'filter_label_category' => 'kategorin :name',

        'filter_fields' => 'Fält',
        'filter_field_any' => 'Alla datum',
        'filter_field_boolean_any' => 'Alla',
        'filter_field_today' => 'I dag',
        'filter_field_within' => 'Inom :days dagar',
        'filter_field_past' => 'Senaste :days dagarna',
        'filter_field_min' => 'Från',
        'filter_field_max' => 'Till',
        'filter_sort' => 'Sortera efter',
        'filter_sort_name' => 'Namn',
        'filter_direction' => 'Ordning',
        'filter_direction_asc' => 'Stigande',
        'filter_direction_desc' => 'Fallande',

        'filter_label_field_eq' => ':label: :value',
        'filter_label_field_range' => ':label: :min–:max',
        'filter_label_field_min' => ':label: från :value',
        'filter_label_field_max' => ':label: till :value',
    ],

    'show' => [
        'overview' => 'Översikt',

        'add_document' => 'Lägg till dokument',
        'add_task' => 'Lägg till uppgift',
        'add_cost' => 'Lägg till kostnad',
        'add_relation' => 'Lägg till relation',

        'description' => 'Beskrivning',
        'notes' => 'Anteckningar',
        'overview_empty' => 'Inget är skrivet om objektet ännu.',
        'activity' => 'Senaste aktivitet',
        'activity_all' => 'All historik',
        'manufacturer' => 'Tillverkare',
        'model' => 'Modell',
        'serial_number' => 'Serienummer',
        'purchased_at' => 'Inköpsdatum',
        'warranty_until' => 'Garanti till',
        'position_note' => 'Förvaringsplats',
        'category' => 'Kategori',
        'tags' => 'Taggar',
        'tags_empty' => 'Objektet har inga taggar ännu.',
        'tags_add' => 'Lägg till taggar',

        // *Placering* är en plats i strukturen, inte ett tillfälle och inte
        // förvaringsplatsen ovan.
        'placements' => 'Placeringar',
        'placement_current' => 'Aktuell',
        'placement_go' => 'Gå till',
        'breadcrumb' => 'Var objektet ligger',

        'favorite_add' => 'Lägg till i favoriter',
        'favorite_remove' => 'Ta bort från favoriter',
    ],

    'backlinks' => [
        'heading' => 'Länkas från',
        'more' => 'Fler objekt länkar hit.',
        'in_container' => 'i :container',
    ],

    'notes' => [
        'placeholder' => 'Skriv en anteckning…',
        'markdown_supported' => 'Du kan använda Markdown. Skriv [[ för att länka till ett annat objekt.',
        'toolbar_hint' => 'Skriv [[ för att länka till ett annat objekt.',
        'formatting_help' => 'Hjälp med formatering',
        'saving' => 'Sparar…',
        'saved' => 'Sparat',
        'not_saved' => 'Inte sparat',
        'try_again' => 'Försök igen',
        'fullscreen' => 'Helskärm',
        'exit_fullscreen' => 'Lämna helskärm',
        'fullscreen_region' => 'Anteckning, helskärm',
        'toolbar' => [
            'label' => 'Formatering',
            'bold' => 'Fet',
            'italic' => 'Kursiv',
            'strikethrough' => 'Genomstruken',
            'heading' => 'Rubrik',
            'bullet_list' => 'Punktlista',
            'numbered_list' => 'Numrerad lista',
            'checklist' => 'Checklista',
            'link' => 'Länk',
            'item_link' => 'Länk till objekt',
        ],
        'link' => [
            'list' => 'Länka till ett objekt',
            'empty' => 'Inga objekt hittades',
            'hint' => 'Skriv för att söka bland dina objekt',
        ],
    ],

    'structure' => [
        'heading' => 'Struktur',
        'tree' => 'Träd',
        'expand' => 'Fäll ut :name',
        'collapse' => 'Fäll ihop :name',
        'panel_collapse' => 'Fäll ihop strukturpanelen',
        'panel_expand' => 'Fäll ut strukturpanelen',
        // Namnet på en strömbrytare: samma ord när den är av och på.
        'expand_all' => 'Fäll ut allt',
        'filter' => 'Filtrera objekt',
        'no_matches' => 'Inga objekt matchar.',
    ],

    // Tabellens kolumnrubriker. `documents` och `tasks` står över antal.
    'tree' => [
        'name' => 'Namn',
        'category' => 'Kategori',
        'tags' => 'Taggar',
        'documents' => 'Dokument',
        'tasks' => 'Uppgifter',
        'last_updated' => 'Senast ändrad',
        'expand_all' => 'Fäll ut allt',
        'collapse_all' => 'Fäll ihop allt',
        'add_child' => 'Lägg till ett objekt under :name',
    ],

    'view' => [
        'label' => 'Objektvy',
        'tree' => 'Träd',
        'map' => 'Karta',
    ],

    'depth' => [
        'label' => 'Kartans zoomnivå',
        'focus' => 'Fokus',
        'neighbourhood' => 'Närområdet',
        'all' => 'Hela containern',
    ],

    'graph' => [
        'label' => 'Alla objekt som är kopplade till :name, ritade i ringar efter avstånd',
        'center' => 'mitten',
        'label_all' => 'Alla objekt i containern och relationerna mellan dem',
        'zoom_in' => 'Zooma in',
        'zoom_out' => 'Zooma ut',
        'fit' => 'Anpassa till skärmen',
        'truncated' => 'Containern är för stor för att ritas som en karta. Använd Fokus eller Närområdet, eller trädet.',
        'status' => [
            'ok' => 'I fas',
            'overdue' => 'Försenad',
        ],
    ],

    'preview' => [
        'no_tasks' => 'Inga schemalagda uppgifter',
        'tasks_scope' => 'Antalen gäller objektet och allt som ligger under det.',
        'attachments' => ':count bilagor',
        'attachments_one' => '1 bilaga',
        'transactions' => ':count transaktioner',
        'transactions_one' => '1 transaktion',
        'updated' => 'Ändrat :date',
        'error' => 'Det gick inte att läsa in förhandsvisningen',
        'loading' => 'Läser in förhandsvisningen…',
        // `:group` är en grupprubrik från uppgiftslistan, till exempel *Försenade*.
        // Rubriken har versal, så antalet står efter den och inte före.
        'summary_group' => ':group: :count',
        'summary' => 'Uppgifter här och under (:counts).',
        'summary_none' => 'Inga schemalagda uppgifter.',
        'open_item' => 'Öppna objektet',
        'centre_here' => 'Centrera här',
        'close' => 'Stäng',
        'sheet' => 'Förhandsvisning av objektet',
        'loaded' => 'Förhandsvisningen är inläst',
    ],

    'map' => [
        'heading' => 'Karta',
        'panel_collapse' => 'Fäll ihop kartpanelen',
        'panel_expand' => 'Fäll ut kartpanelen',

        // Står under varje nod på kartan och i teckenförklaringen.
        'kind' => [
            'parent' => 'Över',
            'child' => 'Under',
            'related' => 'Relaterat',
            'container' => 'Container',
        ],

        'legend' => ':kind (:count)',
        'same_item' => 'Samma objekt',
        'path' => 'Sökväg',
        'placements' => ':count placeringar',
        'open' => 'Öppna :name',
        'node_menu' => 'Skapa i :name',
        'more' => '+:count till',

        'collapse' => 'Visa färre',

        'open_full' => 'Öppna i kartan',

        'hits' => 'Träffar',
        'show_all' => 'Visa alla :count i trädet',

        'fullscreen' => 'Helskärm',
        'exit_fullscreen' => 'Lämna helskärm',
        'fullscreen_region' => 'Objektkarta, helskärm',
    ],

    'form' => [
        'name' => 'Namn',
        'description' => 'Beskrivning',
        'notes' => 'Anteckningar',
        'more_details' => 'Fler detaljer',
        'manufacturer' => 'Tillverkare',
        'model' => 'Modell',
        'serial_number' => 'Serienummer',
        'purchased_at' => 'Inköpsdatum',
        'warranty_until' => 'Garanti till',
        'position_note' => 'Förvaringsplats',

        'category' => 'Kategori',
        'category_none' => '— ingen kategori —',
        'categories_empty' => 'Containern har inga kategorier ännu.',

        'tags' => 'Taggar',
        'tags_empty' => 'Containern har inga taggar ännu.',

        'taxonomy_search' => 'Sök',
        'taxonomy_remove' => 'Ta bort :name',
        'taxonomy_no_matches' => 'Inga träffar',

        'taxonomy_create' => 'Skapa ”:name”',

        'account' => 'Konto',

        'location' => 'Placering',
        'location_root' => 'Översta nivån',
        'location_hint' => 'Skapas under :name',
        'location_change' => 'Byt',
        'child_above' => 'Över: :name',
        'child_remove' => 'Ta bort',

        'leave_heading' => 'Lämna utan att spara?',
        'leave_body' => 'Det du har fyllt i går förlorat.',
        'leave_confirm' => 'Lämna',

        'parent_heading' => 'Välj vilket objekt det ska ligga under',
        'parent_search' => 'Sök objekt',
        'parent_choose' => 'Välj här',
        'parent_cancel' => 'Avbryt',
        'parent_empty' => 'Inga objekt matchar.',

        'cover' => 'Omslagsbild',
        'cover_none' => 'Inget omslag',

        'icon' => 'Ikon',
        'image' => 'Bild',
        'image_only' => 'Välj en bildfil.',
        'icon_choose' => 'Välj ikon',
        'icon_heading' => 'Välj en ikon',
        'icon_search' => 'Sök ikoner',
        'icon_show_more' => 'Visa fler',
        'icon_color' => 'Färg',
        'icon_colors' => [
            'slate' => 'Skiffer',
            'blue' => 'Blå',
            'sky' => 'Himmelsblå',
            'teal' => 'Blågrön',
            'green' => 'Grön',
            'amber' => 'Bärnsten',
            'orange' => 'Orange',
            'violet' => 'Violett',
        ],
        'icon_remove' => 'Ta bort ikonen',
        'icon_done' => 'Klar',
    ],

    // Egna fält. `label` och `type` är formulärets rubriker för ett nytt fält.
    'fields' => [
        'label' => 'Rubrik',
        'type' => 'Typ',
        'add' => 'Lägg till fält',
        'add_cancel' => 'Avbryt',
        'limit_reached' => 'Objektet har nått gränsen på :limit egna fält.',

        'remove' => 'Ta bort',
        'remove_heading' => 'Ta bort ”:label”?',
        'remove_body' => 'Fältet och dess värden flyttas till papperskorgen. Du kan återställa dem inom 30 dagar.',
        'remove_confirm' => 'Ta bort',
    ],

    'target' => [
        'search' => 'Sök objekt',
        'empty' => 'Det finns inget objekt du kan lägga till i.',
        'loading' => 'Läser in…',
        'choose' => 'Välj',
    ],

    'create' => [
        'title' => 'Nytt objekt',
        'heading' => 'Nytt objekt',
        'submit' => 'Skapa',
        'submit_another' => 'Spara och lägg till ett till',
        'cancel' => 'Avbryt',
        'created' => 'Skapade :name',
        'image_failed' => 'Objektet skapades, men bilden kunde inte laddas upp.',
    ],

    'edit' => [
        'action' => 'Redigera',
        'title' => 'Redigera objekt',
        'heading' => 'Redigera objekt',
        'submit' => 'Spara',
    ],

    'menu' => [
        'label' => 'Fler åtgärder',
        'move' => 'Flytta',
        'pdf_binder' => 'Skapa PDF-pärm',
        'trash' => 'Flytta till papperskorgen',
    ],

    'move' => [
        'heading' => 'Flytta :name till',
        'choose' => 'Flytta hit',
        'current' => 'Nuvarande plats',
        'placement_heading' => 'Vilken placering vill du flytta?',
        'placement_back' => 'Tillbaka',

        'audience' => [
            'named' => ':names får åtkomst till :name och allt som ligger under.',
            'unnamed' => 'Fler personer får åtkomst till :name och allt som ligger under.',
            'confirm' => 'Flytta',
        ],
    ],

    // Raderingen går att ångra: objektet ligger i papperskorgen.
    'destroy' => [
        'action' => 'Ta bort',
        'confirm_heading' => 'Ta bort :name?',
        'confirm_body' => ':name flyttas till papperskorgen och ligger kvar där i :days dagar. Fram till dess kan du återställa därifrån.',
    ],

    'links' => [
        'heading' => 'Relationer',
        'description' => 'Vad objektet ligger under och vad som ligger under det.',
        'current' => 'Aktuellt objekt',

        // Rubriker över grupperna, sett från det andra objektets sida.
        'group' => [
            'parent' => 'Över',
            'child' => 'Under',
            'related' => 'Relaterade objekt',
        ],

        'empty' => 'Objektet är inte kopplat till något.',
        'remove' => 'Koppla bort',
        'remove_heading' => 'Koppla bort :name?',
        'unlink_node' => 'Koppla bort :name',
        'remove_confirm' => 'Bara kopplingen tas bort. Båda objekten finns kvar. Vill du fortsätta?',

        'create_child' => [
            'action' => 'Nytt objekt under det här',
        ],

        'form_heading' => 'Koppla till ett annat objekt',
        'counterpart' => 'Objekt',
        'counterpart_none' => '— välj ett objekt —',
        'no_counterparts' => 'Det finns inga andra objekt att koppla till.',

        // Etiketten och valet läses ihop: *Det andra objektet* + *ligger över*.
        'relation' => [
            'label' => 'Det andra objektet',
            'none' => '— välj en riktning —',
            'parent' => 'Ligger över det här',
            'child' => 'Ligger under det här',
            'related' => 'Är relaterat till det här',
        ],

        'relation_note' => 'Delar du ett objekt delas även objekten under det. Relaterade objekt delar ingenting.',

        'submit' => 'Koppla',
    ],

    'attachment' => [
        'heading' => 'Dokument',
        'empty' => 'Objektet har inga bilagor.',

        'kind' => [
            'image' => 'Bild',
            'document' => 'Dokument',
            'other' => 'Annat',
        ],

        'download' => 'Ladda ner',
        'more' => 'Mer',
        'delete' => 'Ta bort',
        'destroy' => 'Ta bort',
        'destroy_confirm' => 'Bilagan flyttas till papperskorgen och kan återställas inom 30 dagar. Vill du fortsätta?',

        'move' => 'Flytta…',
        'copy' => 'Kopiera…',
        'use_as_cover' => 'Använd som omslag',
        'move_heading' => 'Flytta till objekt',
        'copy_heading' => 'Kopiera till objekt',

        // Strömbrytaren på flikarna Dokument, Ekonomi och Utlåningar.
        'include_children' => 'Ta med objekten under',
        'children_help' => 'Visar dokument från :item och objekten under.',

        'viewer_heading' => 'Bildvisare',
        'pdf_viewer_heading' => 'PDF-visare',
        'viewer_close' => 'Stäng',
        'file_icon' => 'Filen visas som en ikon',
        'pdf_fallback' => 'Kan du inte se PDF-filen? Ladda ner den i stället.',

        'transactions_heading' => 'Transaktioner',

        'billing_note' => 'Utrymmet räknas på kontot nedan, inte på containerns ägare.',
        'account' => 'Kontot som betalar',
        'dropzone' => 'Dra filer hit, eller klicka för att välja.',
        'choose_item_first' => 'Välj ett objekt först.',
        'choose_item_for_files' => 'Välj vilket objekt filerna hör till.',

        'status' => [
            'waiting' => 'Väntar',
            'uploading' => 'Laddar upp',
            'failed' => 'Misslyckades',
        ],

        'progress' => 'Laddar upp :current av :total…',

        'summary' => 'Uppladdade filer: :uploaded av :total.',
        'throttled' => 'För många uppladdningar. Vänta en stund och fortsätt.',
        'interrupted' => 'Anslutningen bröts. Kontrollera listan och försök igen.',
        'dismiss' => 'Stäng',

        'submit' => 'Ladda upp',
    ],

    'cost' => [
        'heading' => 'Ekonomi',
        'description' => 'Vad objektet har kostat och gett i intäkter.',

        'children_help' => 'Visar kostnader från :item och objekten under.',

        'empty' => 'Inga kostnader är registrerade på objektet.',
        'edit' => 'Ändra',
        'cancel' => 'Avbryt',

        'destroy' => 'Ta bort raden',
        'destroy_confirm' => 'Raden tas bort. Vill du fortsätta?',

        'form_incurred_on' => 'Datum',
        'form_incurred_on_hint' => 'I dag om du lämnar tomt',
        'form_amount' => 'Belopp',
        'form_currency' => 'Valuta',
        'form_description' => 'Beskrivning',
        'form_supplier' => 'Leverantör',
        'form_submit' => 'Spara',

        'form_kind' => 'Typ',
        'kind_expense' => 'Utgift',
        'kind_income' => 'Intäkt',
        'form_paid_to' => 'Betalt till',
        'form_received_from' => 'Mottaget från',
        'form_quantity' => 'Antal',
        'row_income' => 'Intäkt',
        'row_unit_price' => ':quantity × :price',
        'total_expenses' => 'Utgifter',
        'total_income' => 'Intäkter',
        'total_net' => 'Netto',

        'documents_heading' => 'Dokument',
        'documents_upload' => 'Ladda upp',
        'documents_upload_heading' => 'Ladda upp dokument',
        'documents_select' => 'Välj befintliga',
        'documents_remove' => 'Ta bort',
        'documents_picker_heading' => 'Välj dokument',
        'documents_search' => 'Sök på filnamn',
        'documents_selected' => 'Valda: :count',
        'documents_done' => 'Klar',
        'documents_picker_empty' => 'Objektet har inga dokument ännu.',
        'documents_no_match' => 'Inga dokument matchar sökningen.',
        'documents_none' => 'Inga dokument är kopplade till transaktionen.',
    ],

    'loan' => [
        'heading' => 'Utlåningar',
        'description' => 'Vem som har objektet och när det ska vara tillbaka.',

        'children_help' => 'Visar utlåningar av :item och objekten under.',
        'children_heading' => 'Utlånat bland objekten under',

        'not_lent' => 'Objektet är inte utlånat.',

        'borrowed_by' => 'Utlånat till :name',
        'lent_at' => 'Utlånat :date',
        'due_at' => 'Ska tillbaka :date',
        'no_due_at' => 'Inget återlämningsdatum',

        'overdue' => 'Försenad',

        'contact' => 'Kontaktuppgifter',
        'copy' => 'Kopiera adressen',
        'copied' => 'Adressen är kopierad',
        'email_note' => 'Adressen används aldrig för utskick. Systemet mejlar inte låntagaren – påminnelsen går till dig.',

        'return_today' => 'Tillbaka i dag',
        'return_date' => 'Återlämningsdatum',
        'return_submit' => 'Registrera',

        'history_heading' => 'Tidigare utlåningar',
        'returned_at' => 'Tillbaka :date',

        'destroy' => 'Ta bort raden',
        'destroy_confirm' => 'Raden tas bort. Det här är ingen återlämning – objektet är fortfarande utlånat, och återlämningen registreras med den andra knappen. Vill du fortsätta?',

        'form_heading' => 'Låna ut',
        'form_name' => 'Utlånat till',
        'form_email' => 'E-postadress',
        'form_lent_at' => 'Utlånat',
        'form_due_at' => 'Ska tillbaka',
        'form_returned_at' => 'Återlämnat',
        'form_note' => 'Anteckning',
        'form_submit' => 'Låna ut',
    ],

    'schedule' => [
        'heading' => 'Uppgifter',
        'empty' => 'Objektet har inga uppgifter.',
        'add' => 'Ny uppgift',

        'include_children' => 'Ta med objekten under',

        'subtitle' => 'Uppgifter för objektet, och för objekten under om du väljer det.',
        'children_help' => 'Visar uppgifter från :item och objekten under.',

        'back' => 'Tillbaka till objektet',
        'back_to_list' => 'Tillbaka',
        'back_to_task' => 'Tillbaka till uppgiften',

        'next_due' => 'Förfaller nästa gång: :date',
        'no_next_due' => 'Inget öppet tillfälle.',

        'edit' => 'Redigera',
        'pause' => 'Pausa',
        'resume' => 'Återuppta',

        'actions_menu' => 'Fler åtgärder',
        'more' => 'Mer',

        'paused' => 'Pausad',
        'paused_note' => 'Uppgiften får inga nya tillfällen så länge den är pausad.',

        'destroy' => 'Ta bort',
        'destroy_confirm' => 'Uppgiften och dess kommande tillfällen tas bort. Vill du fortsätta?',

        'move' => 'Flytta…',
        'move_heading' => 'Flytta uppgiften till objekt',

        // Hela meningar. `_count` används när antalet inte är 1.
        'recurrence' => [
            'none' => 'En gång',

            'fixed' => [
                'day' => 'Varje dag enligt kalendern',
                'day_count' => 'Med :count dagars mellanrum enligt kalendern',
                'week' => 'Varje vecka enligt kalendern',
                'week_count' => 'Med :count veckors mellanrum enligt kalendern',
                'month' => 'Varje månad enligt kalendern',
                'month_count' => 'Med :count månaders mellanrum enligt kalendern',
                'year' => 'Varje år enligt kalendern',
                'year_count' => 'Med :count års mellanrum enligt kalendern',
            ],

            'interval' => [
                'day' => 'Varje dag, räknat från senast utfört',
                'day_count' => 'Med :count dagars mellanrum, räknat från senast utfört',
                'week' => 'Varje vecka, räknat från senast utfört',
                'week_count' => 'Med :count veckors mellanrum, räknat från senast utfört',
                'month' => 'Varje månad, räknat från senast utfört',
                'month_count' => 'Med :count månaders mellanrum, räknat från senast utfört',
                'year' => 'Varje år, räknat från senast utfört',
                'year_count' => 'Med :count års mellanrum, räknat från senast utfört',
            ],
        ],

        'form' => [
            'groups' => [
                'details' => 'Detaljer',
                'repetition' => 'Upprepning',
                'lists' => 'Listor',
            ],

            'title' => 'Titel',
            'notes' => 'Anteckningar',
            'recurrence_type' => 'Upprepas',

            'type' => [
                'none' => 'Upprepas inte',
                'fixed' => 'Enligt kalendern',
                'interval' => 'Efter avbockning',
            ],

            'recurrence_none' => 'Görs en gång. Uppgiften försvinner från dina listor när du bockar av den.',
            'recurrence_fixed' => 'Följer kalendern, oavsett när du bockar av den. Försäkringen förnyas den 1 januari även om du betalade sent.',
            'recurrence_interval' => 'Räknas från dagen du bockar av den. En service tolv månader efter den förra.',

            // Enheten står i en lista efter ett antal, under `repeat_every`.
            // Enheten böjs efter antalet: ental här, flertal i `units_many`.
            'unit' => 'Enhet',
            'units' => [
                'day' => 'dag',
                'week' => 'vecka',
                'month' => 'månad',
                'year' => 'år',
            ],
            'units_many' => [
                'day' => 'dagar',
                'week' => 'veckor',
                'month' => 'månader',
                'year' => 'år',
            ],
            'unit_none' => '— välj enhet —',
            'interval_count' => 'Antal',
            'repeat_every' => 'Mellanrum',

            'anchor_date' => 'Första förfallodatum',
            'anchor_date_fixed' => 'Seriens start',
            'anchor_date_next' => 'Nästa förfallodatum',
            'anchor_date_optional' => 'Förfallodatum (valfritt)',
            'anchor_date_clear' => 'Rensa datumet',

            'gtd_list' => 'Lista',
            'default_gtd_list' => 'Lista vid upprepning',
            'default_gtd_list_hint' => 'Förvalet sätts när uppgiften skapas, eller när den bearbetas från inkorgen.',

            // Fältet läses: *Påminn mig* [antal] *dagar före förfallodatum*.
            'reminder' => 'Påminn mig',
            'lead_days' => 'dagar före förfallodatum',
            'lead_days_hint' => 'Du får en notis så många dagar innan uppgiften förfaller. Uppgiften syns i dina listor oavsett.',

            'assignee' => 'Ansvarig',
            'assignee_none' => 'Ingen',
            'assignee_you' => ':name (du)',

            'summary_heading' => 'Så upprepas den',
            'summary_consequence_fixed' => 'Missade datum hoppas över.',
            'summary_consequence_interval' => 'Bockar du av den sent flyttas nästa förfallodatum fram lika mycket.',
            'summary_first_due' => 'Förfaller första gången: :date',
            'summary_recalculated' => 'Nästa förfallodatum räknas om när du sparar.',
        ],

        'create' => [
            'title' => 'Ny uppgift',
            'heading' => 'Ny uppgift',
            'submit' => 'Skapa',
        ],

        'update' => [
            'title' => 'Redigera uppgift',
            'heading' => 'Redigera uppgift',
            'submit' => 'Spara',
        ],

        // Ett tillfälle är en enskild gång uppgiften ska göras.
        'occurrence' => [
            'heading' => 'Öppet tillfälle',
            'none' => 'Inget öppet tillfälle.',
            'done' => 'Uppgiften är klar.',

            'view' => 'Tillfällen',

            'due' => 'Förfaller :date',
            'visible_from' => 'Påminnelse :date',
            'window' => ':days dagar på dig',
            'window_one' => '1 dag på dig',

            'overdue' => 'Försenad',

            'account' => 'Konto',
            'account_hint' => 'Kontot som skrivs i loggen. Organisationen, inte personen.',

            'note' => 'Anteckning',
            'note_hint' => 'Valfritt. Sparas i historiken.',

            'complete' => 'Bocka av',
            'skip' => 'Hoppa över',

            'skip_confirm' => 'Uppgiften avslutas som överhoppad, inte som klar, och nästa tillfälle öppnas precis som efter en avbockning. Vill du fortsätta?',

            'history' => 'Historik',
            'history_empty' => 'Inga avslutade tillfällen ännu.',

            // Tillståndet för ett tillfälle, därav neutrum.
            'status' => [
                'open' => 'Öppet',
                'completed' => 'Klart',
                'skipped' => 'Överhoppat',
            ],

            'completed_at' => 'Avslutat :date',
            'completed_by' => 'av :name',
        ],

        // `_schedule` gäller varje gång, `_occurrence` bara den här gången.
        'dependency' => [
            'heading' => 'Beroenden',
            'saved_directly' => 'Ändringar här sparas direkt. De ingår inte i Spara ovanför.',

            'heading_schedule' => 'Väntar alltid på',
            'heading_occurrence' => 'Väntar på, bara den här gången',

            'note_schedule' => 'Varje gång uppgiften kommer upp väntar den på att den andra uppgiften blir klar först.',
            'note_occurrence' => 'Gäller bara det aktuella förfallodatumet. Nästa gång börjar utan det.',

            'empty_schedule' => 'Väntar inte på något.',
            'empty_occurrence' => 'Väntar inte på något den här gången.',

            'counterpart' => 'Den andra uppgiften',
            'counterpart_none' => '— välj en uppgift —',
            'no_counterparts' => 'Det finns inga andra uppgifter att vänta på.',

            'submit' => 'Lägg till',
            'remove' => 'Ta bort',
            'remove_confirm_schedule' => 'Beroendet tas bort. Båda uppgifterna finns kvar. Vill du fortsätta?',
            'remove_confirm_occurrence' => 'Undantaget tas bort. Båda uppgifterna finns kvar. Vill du fortsätta?',

            'satisfied' => 'Klar',
            'blocking' => 'Blockerar',
        ],
    ],
];
