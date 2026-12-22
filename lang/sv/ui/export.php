<?php

// Containerns exportsida, raderna i listan och dialogen på objektets sida.
return [
    'title' => 'Export',
    'heading' => 'Export',

    'intro' => 'Exporten samlar hela containern i en ZIP-fil: objekten med kategorier, taggar och anteckningar, deras kostnader och intäkter, tidigare versioner, händelseloggen – vem som gjorde vad, och när – och bilagorna. Den är gratis i alla planer, och filen är något du hämtar – inte ett arkiv vi sparar åt dig.',
    'create' => 'Beställ en export',

    'available_exports' => 'Tillgängliga exporter',

    'list_heading' => 'Beställda exporter',
    'empty' => 'Ingen export har beställts ännu.',

    'created_at' => 'Beställd :date',

    'generating_hint' => 'Din export skapas.',

    'available_until' => 'Tillgänglig till :date',

    'size' => 'Storlek: :size',

    'download' => 'Ladda ner',

    'delete' => 'Ta bort',
    'delete_heading' => 'Ta bort exporten?',
    'delete_body_active' => 'Filen tas bort direkt och går inte att återställa. Du kan beställa en ny export när som helst.',
    'delete_body_inactive' => 'Raden tas bort från listan.',

    'kind' => [
        'zip' => 'ZIP-export',
        'pdf_binder' => 'PDF-pärm',
        'pdf_binder_item' => 'PDF-pärm · :item',
        'account' => 'Kontoexport',
    ],

    'pdf_binder_item_heading' => 'Skapa PDF-pärm',
    'pdf_binder_item_intro' => 'Det här objektet som ett PDF-dokument med omslag och sidnummer. Välj vad som ska ingå.',
    'pdf_binder_item_created' => 'Din PDF-pärm skapas',
    'pdf_binder_item_where' => 'Du hittar den, och en länk för att ladda ner den, på exportsidan.',
    'pdf_binder_item_link' => 'Gå till exportsidan',
    'pdf_binder_item_close' => 'Stäng',

    'pdf_binder_heading' => 'PDF-pärm',
    'pdf_binder_intro' => 'Hela containern som ett PDF-dokument med omslag, innehållsförteckning och sidnummer. Välj vad som ska ingå.',
    'pdf_binder_free' => 'PDF-pärmen ingår i Pro.',
    'pdf_binder_plans' => 'Se planerna',
    'pdf_binder_create' => 'Skapa PDF-pärm',
    'pdf_binder_sections' => 'Avsnitt',
    'pdf_binder_attachments' => 'Bilagor',
    'pdf_binder_mode_link' => 'Lägg till som länkar',
    'pdf_binder_mode_merge' => 'Infoga i PDF-pärmen',
    'pdf_binder_pick' => 'Välj bilagor för varje objekt',
    'pdf_binder_none' => 'Inget objekt har bilagor.',
    'pdf_binder_select_all' => 'Markera alla',
    'pdf_binder_error_attachments' => 'Du har valt för många bilagor. Välj högst 1000 och försök igen.',
    'pdf_binder_error_sections' => 'Välj åtminstone de avsnitt som PDF-pärmen ska innehålla.',
    'pdf_binder_error_mode' => 'Välj hur bilagorna ska läggas till.',
    'pdf_binder_select_all_for' => 'Markera alla bilagor för :item',
    'section' => [
        'items' => 'Objekt',
        'relations' => 'Relationer',
        'schedules' => 'Uppgifter och underhåll',
        'history' => 'Historik',
        'costs' => 'Ekonomi',
    ],

    'status' => [
        'pending' => 'Skapas',
        'running' => 'Skapas',
        'ready' => 'Klar',
        'failed' => 'Misslyckades',
        'expired' => 'Utgången',
    ],
];
