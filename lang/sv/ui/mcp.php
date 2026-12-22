<?php

// Sidorna där en AI-klient ansluts till kontot och kopplas från.
return [
    'authorize' => [
        'title' => 'Anslut en agent',
        'heading' => 'Anslut :client',
        'intro' => ':client vill ansluta till ditt Mimers-konto som agent.',
        'no_access' => 'En nyss ansluten agent har ingen åtkomst. Du bestämmer vad den får göra, och i vilka containrar, under Agenter i inställningarna. Ingenting delas förrän du slår på det där.',
        'logged_in_as' => 'Inloggad som :email',
        'approve' => 'Anslut agenten',
        'deny' => 'Avbryt',
        'reconnect_heading' => 'Den här agenten är redan ansluten',
        'reconnect_body' => 'Om du ansluter samma klient igen används agenten du redan har – namnet, åtkomsten och pausen är oförändrade.',
        'choose_heading' => 'Vilken agent ska :client använda?',
        'choose_new' => 'Anslut som en ny agent',
        'choose_new_disabled' => 'Du har redan :max agenter, vilket är det högsta antalet. Ersätt en av dem i stället.',
        'choose_replace' => 'Ersätt en befintlig agent',
        'replace_paused' => ':name (pausad)',
        'pro_heading' => 'MCP kräver Pro',
        'pro_body' => 'Agenter som läser och skriver i Mimers ingår i Pro och Pro+. Uppgradera din plan för att ansluta :client.',
        'pro_link' => 'Se planerna',
        'limit_heading' => 'Du har redan :max agenter',
        'limit_body' => 'Ett konto kan ha högst :max anslutna agenter. Koppla från en under Agenter, eller ersätt någon av agenterna nedan när du ansluter :client.',
        'agents_link' => 'Gå till Agenter',
    ],
    'disconnect_confirm' => [
        'title' => 'Koppla från agenten?',
        'heading' => 'Koppla från :agent?',
        'body' => ':agent förlorar sin åtkomst och dess token slutar att fungera direkt. En ny anslutning från samma klient börjar utan åtkomst.',
        'confirm' => 'Koppla från agenten',
        'cancel' => 'Behåll agenten',
    ],
    'disconnected' => [
        'title' => 'Agenten är frånkopplad',
        'heading' => 'Agenten har kopplats från',
        'body' => 'Dess åtkomst och token fungerar inte längre. Du kan ansluta en ny agent från samma klient när du vill – den börjar utan åtkomst.',
    ],
];
