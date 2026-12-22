<?php

// Sidorna bakom länkarna i mejlen när ett dödsfall har anmälts för ett konto.
return [
    'cancel_report' => [
        'title' => 'Avbryt anmälan om dödsfall',
        'heading' => 'Ett dödsfall har anmälts för det här kontot',
        'body' => 'Om du lever kan du avbryta anmälan. Ditt konto fungerar som vanligt, och ingenting har tagits bort.',
        'confirm' => 'Avbryt anmälan',
        'cancel' => 'Låt den vara',
    ],
    'report_cancelled' => [
        'title' => 'Anmälan har avbrutits',
        'heading' => 'Anmälan om dödsfall har avbrutits',
        'body' => 'Ditt konto fungerar som vanligt. Ingenting har tagits bort.',
    ],
    // Här lämnar kontots ägare själv ett besked. Det kallas *meddelande* så att
    // det inte blandas ihop med anmälan om dödsfallet.
    'objection' => [
        'title' => 'Meddela att du lever',
        'heading' => 'Är du ägare till det här kontot?',
        'body' => 'Meddela oss om du lever. Vi granskar ditt meddelande, och kontot förblir låst tills vi har gjort det.',
        'confirm' => 'Ja, jag lever',
        'cancel' => 'Låt det vara',
    ],
    'objection_recorded' => [
        'title' => 'Ditt meddelande har kommit fram',
        'heading' => 'Vi har fått ditt meddelande',
        'body' => 'Vår personal kommer att granska det. Kontot förblir låst tills de har gjort det.',
    ],
];
