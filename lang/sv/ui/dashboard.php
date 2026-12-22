<?php

// Startsidan i appen, efter inloggning.
return [
    'title' => 'Start',
    'heading' => 'Start',
    'hero' => [
        'greeting' => 'Välkommen tillbaka, :name',
        'subtitle' => 'Dina containrar, uppgifter och kostnader i en överblick.',
    ],
    'tasks' => [
        'heading' => 'Uppgifter',
        'view_all' => 'Visa alla',
        'read_only_toggle' => 'Visa uppgifter jag inte kan bocka av',
    ],
    // `tasks` räknar försenade och dagens uppgifter. Underraden visar
    // försenade, inkorgen eller listan Nästa.
    'stats' => [
        'containers' => 'Containrar',
        'tasks' => 'Att göra nu',
        'overdue' => 'Försenade: :count',
        'inbox' => ':count i inkorgen',
        'next' => ':count härnäst',
    ],
    'costs' => [
        'month' => 'Den här månaden',
    ],
    'containers' => [
        'others' => 'Mina containrar',
        'items' => 'Objekt: :count',
        'todos' => 'Öppna uppgifter: :count',
    ],
    'activity' => [
        'heading' => 'Senaste aktivitet',
        'empty' => 'Ingenting har hänt ännu.',
    ],
];
