<?php

// Uppgiftslistan på /tasks. Delar av den visas även på Start, containern och
// objektet.
return [
    'title' => 'Uppgifter',
    'heading' => 'Uppgifter',

    'due' => 'Förfaller :date',
    'complete' => 'Bocka av',
    'reopen' => 'Markera som inte klar',

    'list' => [
        'label' => 'Lista',
        'inbox' => 'Inkorg',
        'next' => 'Nästa',
        'waiting' => 'Väntar',
        'someday' => 'Någon gång',
    ],

    'location' => [
        'inbox' => 'Inkorg',
    ],

    'tabs' => [
        'label' => 'Uppgiftslistor',
        'active' => 'Aktiva',
        'in_progress' => 'Pågående',
        'calendar' => 'Kalender',
        'done' => 'Klara',
    ],

    'gtd_panel' => [
        'heading' => 'Listor',
    ],

    // `total` står under siffran i mitten av diagrammet.
    'overview' => [
        'heading' => 'Snabb översikt',
        'total' => 'uppgifter',
    ],

    'containers' => [
        'heading' => 'Mina containrar',
    ],

    'back_to_inbox' => 'Tillbaka till inkorgen',

    // `in_progress` är radens tillstånd, `mark_in_progress` knappen dit.
    'in_progress' => 'Pågår',
    'mark_in_progress' => 'Markera som pågående',

    'row_menu' => 'Åtgärder',

    'no_date' => 'Inget datum',

    'blocked' => 'Blockerad',

    'assignee_you' => 'Du',

    'new' => 'Ny uppgift',
    'create' => [
        'title' => 'Ny uppgift',
        'place' => 'Plats',
        'inbox' => 'Inkorg',
        // Står före platsens namn på en knapp.
        'to' => 'Till',
        'change' => 'Byt…',
        'no_match' => 'Inget objekt matchar.',
    ],

    'group' => [
        'overdue' => 'Försenade',
        'today' => 'I dag',
        'this_week' => 'Den här veckan',
        'upcoming' => 'Kommande',
        'no_date' => 'Inget datum',
    ],

    'group_count' => ':count uppgifter',
    'group_count_one' => '1 uppgift',

    'toggle' => 'Visa kommande uppgifter',

    'empty' => [
        'no_containers' => 'Du har inga containrar ännu.',
        'create' => 'Skapa en container',
        'nothing' => 'Inget att göra just nu.',
    ],

    'pagination' => [
        'previous' => 'Föregående',
        'next' => 'Nästa',
    ],

    'filters' => [
        'label' => 'Filtrera uppgifter',
        'container' => 'Container',
        'all_containers' => 'Alla containrar',
        'list' => 'Lista',
        'all_lists' => 'Alla listor',
        'status' => 'Status',
        'all_statuses' => 'Alla statusar',
        'status_open' => 'Öppen',
        'assignee' => 'Ansvarig',
        'assignee_anyone' => 'Alla',
        'assignee_me' => 'Mina',
        'assignee_none' => 'Utan ansvarig',
        'sort' => 'Sortera',
        'sort_due_asc' => 'Förfallodatum ↑',
        'sort_due_desc' => 'Förfallodatum ↓',
        'clear' => 'Rensa filter',
    ],
];
