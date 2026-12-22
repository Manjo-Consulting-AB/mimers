<?php

// Sidan där kontots ägare svarar på en betrodd kontakts begäran, nådd från mejlet.
return [
    'title' => 'Begäran om åtkomst',
    'heading' => 'En betrodd kontakt har begärt åtkomst',
    'intro' => ':contact har begärt åtkomst till containrarna i kontot :account. Begäran börjar gälla när väntetiden har gått ut, om inte kontot används innan dess.',
    'permission_transfer' => 'Begäran gäller att ta över ägandet av containrarna.',
    'permission_read' => 'Begäran gäller läsåtkomst till containrarna.',
    'scope_all' => 'Den omfattar alla containrar i kontot utom inkorgen.',
    'scope_selected' => 'Den omfattar: :containers.',
    'wait_days' => 'Väntetid: :days dagar.',
    'due' => 'Börjar gälla :date om du inte svarar eller använder kontot innan dess.',
    'approve' => 'Godkänn',
    'reject' => 'Avslå',
    'closed' => 'Begäran är redan besvarad eller inte längre öppen.',
    'unavailable' => 'Begäran kan inte besvaras just nu.',
    'recorded_approve' => 'Begäran har godkänts.',
    'recorded_reject' => 'Begäran har avslagits.',
    'recorded_blocked' => 'Begäran är godkänd men väntar fortfarande: det finns inte tillräckligt med utrymme på kontaktens konto.',
    'recorded_objection' => 'Begäran är godkänd, men en invändning i ett dödsboärende stoppar den tills vidare.',
    'recorded_held' => 'Begäran är godkänd men väntar fortfarande: kontaktens konto kan inte ta emot containern ännu.',
    'recorded_unavailable' => 'Begäran kunde inte genomföras. Kontakten eller containrarna är inte längre tillgängliga.',
    'recorded_skipped' => 'Begäran är inte längre öppen.',
    'home' => 'Tillbaka till startsidan',
];
