<?php

// Sidan för lagring under inställningarna.
return [
    'title' => 'Lagring',
    'heading' => 'Lagring',
    'intro' => 'Det du tar bort här tas bort för gott och kan inte återställas.',
    'text_note' => 'Text i objekt, uppgifter, kostnader och utlåningar räknas också in i din lagring. Den är oftast liten. Du frigör mest utrymme genom att ta bort filer.',

    'account_label' => 'Konto',
    'usage_heading' => 'Lagringsutrymme',

    'versioning' => [
        'heading' => 'Versionshistorik',
        'description' => 'Hur många tidigare versioner av varje objekt som sparas. De räknas in i kontots lagring.',
        'plan_limit' => 'Din plan tillåter upp till :count versioner per objekt.',
        'label' => 'Versioner per objekt',
        'saved' => 'Versionsgränsen är sparad.',
        'confirm_heading' => 'Sänka versionsgränsen?',
        'confirm_body' => 'Versioner utöver den nya gränsen tas bort. Det går inte att ångra.',
        'confirm_action' => 'Sänk gränsen',
    ],

    'list_heading' => 'Bilagor',
    'list_intro' => 'Störst först. Bocka i det som kan tas bort – de fyrtio semesterbilderna kan det, besiktningsprotokollet kan det inte.',
    'empty' => 'Kontot har inga bilagor.',

    'row' => [
        'location' => ':container — :item',
        'location_container' => ':container',
        'trashed' => 'Containern eller objektet ligger i papperskorgen. Bilagan räknas fortfarande in i kontots lagring.',
    ],

    'preview' => [
        'one' => 'En bilaga är vald: :freed frigörs och :remaining återstår.',
        'many' => ':count bilagor är valda: :freed frigörs och :remaining återstår.',
    ],

    'limit_exceeded' => 'Du kan rensa högst :max bilagor åt gången, och du har valt :count.',

    'confirm' => [
        'one' => 'En bilaga tas bort för gott och kan inte återställas. :freed frigörs direkt. Vill du fortsätta?',
        'many' => ':count bilagor tas bort för gott och kan inte återställas. :freed frigörs direkt. Vill du fortsätta?',
    ],

    'submit' => 'Ta bort för gott',

    'result' => [
        'one' => 'En bilaga har tagits bort för gott.',
        'many' => ':count bilagor har tagits bort för gott.',
        'none' => 'Inga bilagor togs bort – de var redan borta.',
        'usage' => 'Nu används :used.',
    ],
];
