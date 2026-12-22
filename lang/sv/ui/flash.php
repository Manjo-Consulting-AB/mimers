<?php

// Besked efter en handling.
return [
    'field-point-saved' => 'Värdet är sparat.',
    'field-point-updated' => 'Värdet är uppdaterat.',
    'field-point-deleted' => 'Värdet är borttaget.',

    'trash-emptied' => 'Papperskorgen är tömd.',
    'trash-emptied-partly' => 'En del behölls eftersom borttagning är pausad på kontot.',
    'verification-link-sent' => 'Vi har skickat ett nytt verifieringsmejl.',
    'registration-pending' => 'Vi har skickat ett mejl till adressen du angav. Du kan logga in när du har läst det.',
    'magic-link-sent' => 'Om adressen finns hos oss har vi skickat en länk till den.',
    'totp-confirmed' => 'Tvåfaktorsautentiseringen är på.',
    'totp-disabled' => 'Tvåfaktorsautentiseringen är av.',
    'password-changed' => 'Ditt lösenord är bytt. Dina andra sessioner har loggats ut.',

    'password-change-requested' => 'Vi har skickat en bekräftelselänk till din e-postadress. Ingenting ändras förrän du öppnar den.',

    'user-deletion-requested' => 'Vi har skickat en bekräftelselänk till din e-postadress. Ingenting tas bort förrän du öppnar den.',
    'user-deletion-blocked' => 'Ingenting togs bort eftersom något står i vägen. Sidan nedan visar vad, och länken i mejlet fungerar fortfarande en stund.',
    'user-deleted' => 'Du är borttagen, tillsammans med alla konton där du var ensam medlem. Konton du delade med andra finns kvar, utan dig.',

    'email-change-requested' => 'Vi har skickat en bekräftelselänk till den nya adressen och meddelat den gamla adressen att ett byte har begärts. Ingenting ändras förrän länken öppnas.',
    'email-changed' => 'Din e-postadress är bytt och verifierad.',

    'profile-updated' => 'Din profil är sparad.',
    'account-updated' => 'Kontouppgifterna är sparade.',

    'trusted-contact-added' => 'Den betrodda kontakten är tillagd. Inbjudan har mejlats till adressen.',
    'trusted-contact-updated' => 'Den betrodda kontakten är uppdaterad.',
    'trusted-contact-removed' => 'Den betrodda kontakten är borttagen.',
    'trusted-contact-invitation-accepted' => 'Nu är du betrodd kontakt. Under Inställningar → Säkerhet ser du vems kontakt du är.',
    'trusted-contact-invitation-declined' => 'Du har tackat nej till inbjudan.',

    'family-invitation-sent' => 'Inbjudan är skickad.',
    'family-invitation-revoked' => 'Inbjudan är tillbakadragen.',
    'family-member-updated' => 'Medlemmens lagringsgräns är sparad.',
    'family-member-removed' => 'Medlemmen är borttagen ur familjen.',
    'family-membership-left' => 'Du har lämnat familjen.',
    'family-invitation-accepted' => 'Du har gått med i familjen.',
    'family-invitation-declined' => 'Du har tackat nej till inbjudan.',

    // Begäran från en betrodd kontakt. Vissa besked visas för kontakten, andra
    // för kontots ägare.
    'trusted-contact-request-created' => 'Begäran är skickad. Kontots ägare har fått besked, och begäran börjar gälla när väntetiden har gått ut, om inte kontot används innan dess.',
    'trusted-contact-request-executed' => 'Begäran är genomförd.',
    'trusted-contact-request-blocked' => 'Begäran väntar fortfarande: det finns inte tillräckligt med utrymme på ditt konto. Frigör utrymme och försök igen.',
    'trusted-contact-request-rejected' => 'Begäran har avslagits.',
    'trusted-contact-request-awaiting' => 'Kontot har använts efter begäran, så ägaren måste godkänna den.',
    'trusted-contact-request-objection' => 'Din begäran väntar fortfarande: en invändning i ett dödsboärende stoppar den tills vidare.',
    'trusted-contact-request-held' => 'Din begäran väntar fortfarande: ditt konto kan inte ta emot containern ännu. Vi försöker igen automatiskt när det är löst.',
    'trusted-contact-request-unavailable' => 'Din begäran kunde inte genomföras. Kontot eller containrarna är inte längre tillgängliga.',
    'trusted-contact-request-not-open' => 'Begäran är inte längre öppen.',
    'trusted-contact-request-approved-blocked' => 'Begäran är godkänd men väntar fortfarande: det finns inte tillräckligt med utrymme på kontaktens konto.',
    'trusted-contact-request-approved-objection' => 'Begäran är godkänd, men en invändning i ett dödsboärende stoppar den tills vidare.',
    'trusted-contact-request-approved-held' => 'Begäran är godkänd men väntar fortfarande: kontaktens konto kan inte ta emot containern ännu.',
    'trusted-contact-request-owner-unavailable' => 'Begäran kunde inte genomföras. Kontakten eller containrarna är inte längre tillgängliga.',

    'avatar-updated' => 'Din profilbild är sparad.',
    'avatar-removed' => 'Din profilbild är borttagen.',
    'avatar-cropped' => 'Utsnittet av din profilbild är sparat.',

    'hero-updated' => 'Din bild på Start är sparad.',
    'hero-removed' => 'Din bild på Start är borttagen.',
    'hero-cropped' => 'Utsnittet av din bild på Start är sparat.',

    'notification-preferences-updated' => 'Notisinställningarna är sparade.',
    'quiet-hours-updated' => 'De tysta timmarna är sparade.',
    'container-created' => 'Containern är skapad.',
    'container-updated' => 'Containern är sparad.',
    'template-saved' => 'Mallen är sparad.',
    'template-applied' => 'Mallen har tillämpats. Fält vars rubrik redan fanns hoppades över.',
    'template-renamed' => 'Mallen har bytt namn.',
    'template-deleted' => 'Mallen är borttagen.',
    'container-currencies-updated' => 'Valutorna för kostnader är sparade.',
    'access-updated' => 'Åtkomsten är sparad.',
    'access-revoked' => 'Åtkomsten är återkallad.',
    'container-left' => 'Du har lämnat containern.',
    'invitation-sent' => 'Inbjudan är skickad.',
    'invitation-updated' => 'Inbjudan är sparad.',
    'invitation-revoked' => 'Inbjudan är tillbakadragen.',
    'invitation-accepted' => 'Inbjudan är accepterad. Containern finns under Containrar.',
    'invitation-rejected' => 'Du har tackat nej till inbjudan.',
    'category-created' => 'Kategorin är skapad.',
    'category-updated' => 'Kategorin är sparad.',
    'category-deleted' => 'Kategorin är borttagen.',
    'tag-created' => 'Taggen är skapad.',
    'tag-updated' => 'Taggen är sparad.',
    'tag-deleted' => 'Taggen är borttagen.',
    'item-created' => 'Objektet är skapat.',
    'item-updated' => 'Objektet är sparat.',
    'item-version-restored' => 'Versionen är återställd.',
    'item-deleted' => 'Objektet ligger i papperskorgen. Det kan återställas inom 30 dagar.',
    'item-link-created' => 'Relationen är skapad.',
    'item-moved' => 'Objektet är flyttat.',
    'item-link-removed' => 'Kopplingen är borttagen. Båda objekten finns kvar.',

    'favorite-added' => 'Objektet är en av dina favoriter.',
    'favorite-removed' => 'Objektet är inte längre en av dina favoriter.',

    'attachment-uploaded' => 'Bilagan är uppladdad.',
    'attachment-deleted' => 'Bilagan ligger i papperskorgen. Den kan återställas inom 30 dagar.',

    'attachment-moved' => 'Bilagan är flyttad.',
    'attachment-copied' => 'Bilagan är kopierad.',

    'container-cover-updated' => 'Containerns bild är sparad.',
    'container-cover-removed' => 'Containerns bild är borttagen.',

    'loan-created' => 'Utlåningen är registrerad.',
    'loan-updated' => 'Utlåningen är sparad.',
    'loan-deleted' => 'Utlåningsraden är borttagen.',

    'cost-created' => 'Kostnaden är registrerad.',
    'cost-updated' => 'Kostnaden är sparad.',
    'cost-deleted' => 'Kostnadsraden är borttagen.',

    'trash-restored' => 'Innehållet är återställt.',

    'container-trashed' => 'Containern ligger i papperskorgen.',
    'container-restored' => 'Containern är återställd.',

    'schedule-created' => 'Uppgiften är skapad.',
    'schedule-updated' => 'Uppgiften är sparad.',
    'schedule-paused' => 'Uppgiften är pausad. Den öppnar inga nya tillfällen förrän du återupptar den.',
    'schedule-resumed' => 'Uppgiften är aktiv igen.',
    'schedule-deleted' => 'Uppgiften är borttagen.',

    'schedule-moved' => 'Uppgiften är flyttad.',

    'schedule-in-inbox' => 'Uppgiften är tillbaka i inkorgen.',
    'attachment-in-inbox' => 'Bilagan är tillbaka i inkorgen.',
    'schedule-processed' => 'Uppgiften är bearbetad.',

    'inbox-task-captured' => 'Uppgiften ligger i din inkorg.',
    'inbox-files-captured' => 'Filerna ligger i din inkorg.',
    'inbox-attachments-processed' => 'Filerna är flyttade.',

    'inbox-attachment-deleted' => 'Filen ligger i papperskorgen.',
    'inbox-attachments-deleted' => 'Filerna ligger i papperskorgen.',

    'occurrence-completed' => 'Uppgiften är avbockad.',
    'occurrence-skipped' => 'Uppgiften hoppades över och sparades som överhoppad, inte som klar.',
    'occurrence-reopened' => 'Uppgiften är öppen igen.',

    'schedule-dependency-created' => 'Beroendet är tillagt.',
    'schedule-dependency-removed' => 'Beroendet är borttaget. Båda uppgifterna finns kvar.',
    'occurrence-dependency-created' => 'Undantaget är tillagt.',
    'occurrence-dependency-removed' => 'Undantaget är borttaget. Båda uppgifterna och båda tillfällena finns kvar.',

    'calendar-feed-revoked' => 'Kalenderlänken är återkallad. Den slutar uppdateras i kalendern.',
    'webhook-updated' => 'Webhooken är sparad.',
    'webhook-destroyed' => 'Webhooken är borttagen. Hemligheten som hörde till den är också borta.',

    'transfer-created' => 'Ägarbytet är skickat. Mottagaren ser det under Ägarbyten.',
    'transfer-revoked' => 'Ägarbytet är tillbakadraget. Raden finns kvar i historiken.',
    'transfer-accepted' => 'Containern är din. Du hittar den i listan över containrar.',
    'transfer-rejected' => 'Du har tackat nej. Avsändaren måste skicka ett nytt ägarbyte om du ändrar dig.',

    'account-export-deleted' => 'Kontoexporten är borttagen.',
    'export-requested' => 'Exporten är beställd. Den packas nu och visas här när den är klar.',

    'session-expired' => 'Din session har gått ut. Försök igen.',
];
