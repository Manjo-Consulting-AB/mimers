<?php

return [
    'title' => 'Sök',
    'heading' => 'Sök',

    'intro' => 'Söker i namn, beskrivning, tillverkare, modell och serienummer i alla containrar du har åtkomst till.',
    'match_rule' => 'Sökningen träffar även delar av ord: ”batteri” hittar också ”batteriladdare”.',
    'empty' => 'Inga träffar för ”:q”.',
    'empty_hint' => 'Inget matchar din sökning. Prova ett annat ord eller kontrollera stavningen.',
    'clear' => 'Rensa sökningen',
    // Står före containerns namn i en träff.
    'in_container' => 'i',
    'results' => 'Träffar: :total',
    'show_more' => 'Visa fler',

    'filter' => [
        'heading' => 'Filter',
        'scope' => 'Omfång',
        'scope_all' => 'Alla',
        'scope_owned' => 'Mina',
        'scope_shared' => 'Delade med mig',
        'containers' => 'Containrar',
        'filter_containers' => 'Filtrera containrar',
        'filter_containers_placeholder' => 'Filtrera containrar…',
        'category' => 'Kategori',
        'category_all' => 'Alla kategorier',
        'tags' => 'Taggar',
        'summary_all' => 'Alla containrar',
        'summary_owned' => 'Mina containrar',
        'summary_shared' => 'Delade med mig',
        'summary_selected' => 'Valda containrar: :count',
        'clear_filters' => 'Rensa filter',
    ],

    'field' => [
        'label' => 'Sök i alla containrar',
        'placeholder' => 'Sökord',
        'submit' => 'Sök',
    ],
];
