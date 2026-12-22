<?php

// Familjeplanen: sidan under inställningarna och sidan för en inbjudan.
return [
    'title' => 'Familjeplan',
    'heading' => 'Familjeplan',
    'intro' => 'Dela din Pro+-plan med din familj. Alla behåller sina egna konton, och ni delar på lagringen.',

    'cap' => [
        'label' => 'Lagringsgräns',
        'none' => 'Ingen gräns',
    ],

    'pool' => [
        'heading' => 'Delad lagring',
    ],

    'payer' => [
        'members_heading' => 'Medlemmar',
        'members_empty' => 'Ingen har gått med i familjen ännu.',
        'used' => 'Använt: :used',
        'remove' => 'Ta bort',
        'remove_heading' => 'Ta bort :name ur familjen?',
        'remove_body' => 'Kontot går över till planen Free. Allt i personens konto finns kvar där.',
        'remove_confirm' => 'Ta bort',
        'invitations_heading' => 'Väntande inbjudningar',
        'invitations_empty' => 'Inga väntande inbjudningar.',
        'invitation_expires' => 'Går ut :date',
        'cancel_invitation' => 'Dra tillbaka inbjudan',
        'invite_heading' => 'Bjud in en familjemedlem',
        'email_label' => 'E-postadress',
        'invite_submit' => 'Skicka inbjudan',
        'limit_reached' => 'Familjen har så många medlemmar och väntande inbjudningar som det går att ha.',
    ],

    'member' => [
        'payer_label' => 'Betalas av',
        'cap_label' => 'Din lagringsgräns',
        'leave' => 'Lämna familjen',
        'leave_heading' => 'Lämna familjen?',
        'leave_body' => 'Ditt konto går över till planen Free, eller tillbaka till ditt eget abonnemang om du har ett.',
        'leave_confirm' => 'Lämna familjen',
    ],

    'none' => [
        'explanation' => 'Pro+ kan delas med familjemedlemmar. Alla behåller sina egna konton, och familjen delar på lagringen.',
        'link' => 'Se planerna',
    ],

    'invitation' => [
        'title' => 'Inbjudan till familjen',
        'heading' => 'Inbjudan till familjen',
        'intro' => ':inviter har bjudit in dig till familjeplanen för kontot :account.',
        'keeps_account' => 'Du behåller ditt eget konto, och ingenting i det delas med familjen.',
        'cap' => 'Den som betalar har satt en lagringsgräns på :cap för ditt konto.',
        'accept' => 'Acceptera',
        'decline' => 'Tacka nej',
        'unverified' => 'Verifiera din e-postadress innan du accepterar inbjudan. Du kan fortfarande tacka nej.',
        'unavailable' => 'Inbjudan gäller inte längre.',
        'home' => 'Tillbaka till startsidan',
    ],
];
