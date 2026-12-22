<?php

// Papperskorgen, både containerns och den samlade.
return [
    'title' => 'Papperskorg',
    'heading' => 'Papperskorg',
    'description' => 'Det som har tagits bort i containern. Efter 30 dagar tas det bort för gott.',
    'empty' => 'Papperskorgen är tom.',
    'empty_action' => 'Töm papperskorgen',
    'empty_confirm_title' => 'Tömma papperskorgen?',
    'empty_confirm_body' => 'Allt i den här containerns papperskorg tas bort för gott. Det går inte att ångra.',
    'empty_confirm_submit' => 'Töm papperskorgen',

    'deleted_at' => 'Togs bort :date',

    'type' => [
        'item' => 'Objekt',
        'attachment' => 'Bilaga',
        'category' => 'Kategori',
        'tag' => 'Tagg',
        'container' => 'Container',
        'link' => 'Relation',
    ],

    // Sätts mellan två objektnamn: *Regulator — ligger över — Manual*.
    'link' => [
        'parent' => 'ligger över',
        'related' => 'är relaterat till',
    ],

    'expires' => [
        'today' => 'Försvinner i dag',
        'day' => '1 dag kvar',
        'days' => ':days dagar kvar',
    ],

    'subcategories' => [
        'one' => '1 underkategori togs bort samtidigt',
        'many' => ':count underkategorier togs bort samtidigt',
    ],

    'restore' => 'Återställ',

    'overview' => [
        'description' => 'Allt du har tagit bort, i alla dina containrar och i din inkorg. Efter 30 dagar tas det bort för gott.',
        'search' => [
            'label' => 'Sök i papperskorgen',
            'placeholder' => 'Sök på namn',
        ],
        'filter' => [
            'label' => 'Visa',
            'all' => 'Alla',
            'item' => 'Objekt',
            'attachment' => 'Bilagor',
            'container' => 'Containrar',
            'link' => 'Relationer',
        ],
        'empty_filtered' => 'Inget i papperskorgen matchar din sökning.',
        'empty_confirm_body' => 'Allt i papperskorgen från dina egna containrar och din inkorg tas bort för gott, även borttagna containrar, kategorier och taggar. Det som har tagits bort i containrar som andra har delat med dig ligger kvar. Det går inte att ångra.',
        'load_more' => 'Visa fler',
        'in_container' => 'I :container',
        'in_item' => 'På :item i :container',
        'deleted_by' => 'Togs bort :date av :user',
        'deleted_by_former' => 'Togs bort :date av en tidigare användare',
        'deleted_by_agent' => 'Togs bort :date av :agent',
        'restore_agent_batch' => 'Återställ allt som agenten tog bort',
        'restore_agent_batch_title' => 'Återställa allt?',
        'restore_agent_batch_body' => 'Allt som agenten tog bort den här gången återställs från papperskorgen på en gång. Inget annat påverkas.',
        'restore_agent_batch_submit' => 'Återställ allt',
        'agent_batch_skipped' => 'Det gick inte att återställa :count av raderna, eftersom något som de är beroende av ligger kvar i papperskorgen.',
    ],

    'containers' => [
        'link' => 'Papperskorg',
    ],
];
