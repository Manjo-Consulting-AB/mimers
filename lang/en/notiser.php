<?php

return [
    'task_due' => [
        'subject' => ':title is due on :date',
        'greeting' => 'Hello!',
        'line' => 'The task ":title" on ":item" in the container ":container" is due on :date.',
        'action' => 'Open task',
    ],
    'task_overdue' => [
        'subject' => ':title was due on :date',
        'greeting' => 'Hello!',
        'line' => 'The task ":title" on ":item" in the container ":container" was due on :date and is now overdue.',
        'action' => 'Open task',
    ],
    // ADR-0123 § 13: någon annan gjorde dig ansvarig för uppgiften. Går
    // direkt, inte i veckosammanfattningen — ett ansvar man inte vet om är
    // inget ansvar.
    'task_assigned' => [
        'subject' => ':assigned_by assigned you ":title"',
        'greeting' => 'Hello!',
        'line' => ':assigned_by assigned you the task ":title" on ":item" in the container ":container". Reminders for it now come to you.',
        'action' => 'Open task',
    ],
    'loan_due' => [
        'subject' => ':item is due back :date',
        'greeting' => 'Hello!',
        'line' => 'The ":item" you lent to :borrower is due back :date.',
        'action' => 'Open loan',
    ],
    'quota_warning' => [
        'subject' => 'Your storage is :percent % full',
        'greeting' => 'Hello!',
        'line' => 'You have used :percent % of your storage space. When the quota is full you will not be able to upload more files.',
        'action' => 'View storage usage',
    ],
    'account_inactive' => [
        'subject' => 'Your account will close in :months months',
        'greeting' => 'Hello!',
        'line' => 'Your account has been inactive for :months months. If you do not log in before :close_at, the account will close and its data will be deleted.',
        'action' => 'Log in',
    ],
    'transfer_requested' => [
        'subject' => 'You have been offered the container ":container"',
        'greeting' => 'Hello!',
        'line' => 'A transfer request is waiting for the container ":container". Sign in to see it under Transfers.',
        'action' => 'View transfer',
    ],
    /*
     * Kontoexporten är klar (issue 1701 · [[ADR-0098 Kontoexporten]] § 8).
     * Filen ligger kvar i 24 timmar.
     */
    'account_export_ready' => [
        'subject' => 'Your account export is ready',
        'greeting' => 'Hello!',
        'line' => 'The export of your account is ready to download. The file is deleted after 24 hours.',
        'action' => 'Open Mimers',
    ],
    /*
     * Kontoexporten till dödsboet (issue 587 · [[ADR-0112 Konto efter
     * dödsfall]] § 8). Mejlet går till ärendets adress, aldrig till den
     * avlidnes, och länken bär exportens ULID.
     */
    'estate_export_ready' => [
        'subject' => 'The estate export is ready',
        'greeting' => 'Hello!',
        'line' => 'The export of the account is ready to download.',
        'action' => 'Download the export',
        'expires' => 'The file is deleted 24 hours after it was created.',
    ],
    /*
     * Medlemmarna får veta att containern raderas om tre månader (issue 587 ·
     * [[ADR-0112 Konto efter dödsfall]] § 9). Meningen säger inte varför:
     * ett dödsfall är personuppgifter om någon annan, samma avvägning som
     * `container.locked`.
     */
    'container_deletion_ahead' => [
        'subject' => 'The container ":container" will be deleted',
        'greeting' => 'Hello!',
        'line' => 'The container ":container" will be deleted in three months, because its owner can no longer manage the account. If you want to keep it, ask the account\'s representatives to transfer it to you before then.',
        'action' => 'Go to Mimers',
    ],
    /*
     * Containern raderades med kontot som ägde den (issue 1235 ·
     * [[ADR-0045 Radering av konto och person]] § Uppföljning 2026-11-14).
     * En mening per skäl: mottagaren ska veta om ägaren raderade sig själv
     * eller om kontot legat vilande i arton månader. Mejlet har ingen länk
     * till containern — den finns inte längre — så vyn väljer meningen ur
     * payloadens `reason` i stället för den vanliga `line`-nyckeln.
     */
    'container_deleted' => [
        'subject' => 'The container ":container" has been deleted',
        'greeting' => 'Hello!',
        'line_owner_deleted' => 'The container ":container" was deleted by its owner, who deleted their account. You no longer have access to it, or to anything you added there.',
        'line_account_inactive' => 'The container ":container" was deleted because the account that owned it had been inactive for 18 months. You no longer have access to it, or to anything you added there.',
        'line_owner_unavailable' => 'The container ":container" was deleted because its owner can no longer manage the account. You no longer have access to it, or to anything you added there.',
        'action' => 'Go to Mimers',
    ],
    /*
     * Ägaren varnas när ett konto som lagt innehåll i containern nedgraderas
     * (issue 1304 · ADR-0081 § 6a). `line_no_date` används när kontot saknar
     * frist och payloaden därför inte har `moves_on`; vyn väljer varianten.
     */
    'container_content_moving' => [
        'subject' => 'Content in ":container" is about to move to your storage',
        'greeting' => 'Hello!',
        'line' => 'The account ":account" is being downgraded. On :moves_on, the files and entries it added to ":container" (:bytes) move to your storage. You can remove anything you don\'t want before then.',
        'line_no_date' => 'The account ":account" is being downgraded. The files and entries it added to ":container" (:bytes) will move to your storage. You can remove anything you don\'t want before then.',
        'action' => 'Go to Mimers',
    ],
    /*
     * Agenten som anslöts, se [[ADR-0087 MCP-server för agenter]] Riktning 14
     * och issue 400 § 5. Mejlet kan inte stängas av och samlas aldrig i
     * `digest` — App\Support\Notification\NotificationPreferences håller
     * båda. Den signerade bortkopplingslänken renderas av
     * resources/views/mail/notification.blade.php ur `agent_ulid` i
     * payloaden; orden under `disconnect` hör till den.
     */
    'agent_connected' => [
        'subject' => ':client connected to your Mimers account',
        'greeting' => 'Hello!',
        'line' => ':client connected to your Mimers account as an agent on :connected_at. A new agent starts without access: you decide what it may do, and in which containers, under Agents in the settings.',
        'action' => 'Manage agents',
        'disconnect' => 'If you did not connect this agent, disconnect it here:',
        'disconnect_link' => 'Disconnect the agent',
    ],
    /*
     * En agent raderade innehåll, se [[ADR-0087 MCP-server för agenter]]
     * Riktning 8, 9 och 14 och issue 406 § 4. Notisen skapas 15 minuter efter
     * tillfällets sista radering och räknar upp vad som raderades; länken går
     * till papperskorgen, där hela tillfället kan återställas.
     *
     * `line_containers` används när en eller flera containrar raderades:
     * innehållet följer med containern till papperskorgen fast taket räknade
     * containern som EN radering, så raden säger hur många items som följde
     * med. Mejlet kan stängas av; appnotisen kan inte (se
     * App\Support\Notification\NotificationPreferences).
     */
    'agent_deleted' => [
        'subject' => 'An agent deleted :total thing|An agent deleted :total things',
        'greeting' => 'Hello!',
        'line' => 'The agent ":agent" deleted :total thing. Anything that went to the trash can be restored.|The agent ":agent" deleted :total things. Anything that went to the trash can be restored.',
        'line_containers' => 'The agent ":agent" deleted :total thing. Anything that went to the trash can be restored. The deleted containers held :container_items items in total.|The agent ":agent" deleted :total things. Anything that went to the trash can be restored. The deleted containers held :container_items items in total.',
        'action' => 'Open the trash',
    ],
    /*
     * En ägare gick till Gratis och användarens agenter tappade åtkomsten till
     * ägarens containrar (issue 409 · [[ADR-0087 MCP-server för agenter]]
     * Riktning 11 och 14). En notis per ägare, inte per container. Inget går
     * förlorat: åtkomsten är tillbaka när ägaren har Pro igen.
     */
    'agent_access_lost' => [
        'subject' => 'Your agents lost access to :owner\'s containers',
        'greeting' => 'Hello!',
        'line' => 'Your agents can no longer reach the containers owned by :owner, because their plan no longer includes MCP. Nothing was deleted, and the access returns if the plan does.',
        'action' => 'Manage agents',
    ],
    /*
     * Kontot är nedgraderat och det egna innehållet kan raderas i steg 4
     * (issue 1457 · [[Planer och kvoter]] § Nedgradering). Samma mening vid
     * alla tre tillfällen — steg 1, en månad och en vecka före fristen — och
     * datumet bär hur nära det är. `line_no_date` används för ett konto utan
     * prenumeration, där ingen frist finns.
     *
     * `mcp` läggs till som ett eget stycke bara när kontot har en giltig
     * agentanslutning (App\Actions\Agent\AccountHasConnectedAgent); vyn
     * väljer varianten ur `has_agents`.
     */
    'account_downgrade_warning' => [
        'subject' => 'Your account is read-only',
        'greeting' => 'Hello!',
        'line' => 'Your account is read-only. If nothing changes, on :grace_until data in your own containers is deleted for good, but only until the account fits within the Free plan: files first (those in the trash, then the newest), and only if that is not enough, items. Containers are never deleted. Pay to keep your plan, or export what you want to keep before then.',
        'line_no_date' => 'Your account is read-only. Pay to keep your plan, or export what you want to keep.',
        'mcp' => 'MCP access ends when the plan does: your connected agents can no longer read or change anything until you upgrade again.',
        'action' => 'View your plan',
    ],
    /*
     * M191 · Vilande containrar (issue 882 · [[ADR-0138 Vilande containrar]]
     * § 7). De två första går till ägarkontots ägare och administratörer och
     * kan inte stängas av; `container.paused` går till dem som delar
     * containern och nämner varken ägarens plan eller betalning. `action`
     * är `action_choose` när kontot ännu inte valt aktiv container.
     */
    'account_containers_paused' => [
        'subject' => 'Some of your containers are paused',
        'greeting' => 'Hello!',
        'line' => 'Your plan includes one container, and :active is the active one. These are paused: :containers. Nothing has been deleted, but reminders from them have stopped.',
        'tasks' => 'Coming up in the paused containers:',
        'action' => 'View your plan',
        'action_choose' => 'Choose your active container',
    ],
    'account_containers_pausing' => [
        'subject' => 'Your Pro period ends on :date',
        'greeting' => 'Hello!',
        'line' => 'After that your plan includes one container. The others are paused and their reminders stop. Nothing is deleted.',
        'action' => 'View your plan',
        'action_choose' => 'Choose your active container',
    ],
    /*
     * Issue 2815 · [[ADR-0139 Betalningen genom Paddle]]. Går till ägarkontots
     * ägare och administratörer och kan inte stängas av.
     */
    'subscription_renewing' => [
        'subject' => 'Your :plan subscription renews on :date',
        'greeting' => 'Hello!',
        'line' => 'We will charge :amount, including VAT, for another year. You do not need to do anything. If you do not want to renew, cancel before then under Settings → Plan.',
        'action' => 'View your plan',
    ],
    'subscription_payment_failed' => [
        'subject' => 'Your payment did not go through',
        'greeting' => 'Hello!',
        'line' => 'We could not charge your card for :plan. Paddle will try again over the next 30 days, and you keep :plan during that time. Update your card to be sure.',
        'action' => 'Update your card',
    ],
    'container_paused' => [
        'subject' => ':container is paused',
        'greeting' => 'Hello!',
        'line' => 'You can still read what is there, but not change it, and it sends no reminders.',
        'action' => 'Open container',
    ],
    /*
     * `versioning.skipped` (issue 412 · [[ADR-0088 Versionshistorik för
     * items]] Riktning 3) har ingen text här: typen går bara i appen, och
     * appens mening bor i `ui.php`. Mejlkanalen finns inte (se
     * App\Support\Notification\NotificationPreferences::NO_EMAIL_TYPES).
     */
    'digest' => [
        'subject' => 'Your week in Mimers: :count reminders',
        'greeting' => 'Hello!',
        'intro' => 'Here is what is coming up.',
        'more' => 'And :count more.',
    ],
    'unsubscribe' => [
        'footer' => 'Do not want this kind of notification? :link',
        'link' => 'Unsubscribe',
        'confirm_heading' => 'Stop receiving :type?',
        'confirm_button' => 'Yes, turn off',
        'done' => 'You will not receive this kind of notification anymore. You can turn it back on under notification settings.',
        'types' => [
            'task_due' => 'task reminders',
            'task_overdue' => 'overdue task alerts',
            'task_assigned' => 'task assignment notices',
            'loan_due' => 'loan reminders',
            'quota_warning' => 'storage quota warnings',
            'transfer_requested' => 'ownership transfer requests',
            'account_inactive' => 'inactive account warnings',
            'container_deleted' => 'container deletion notices',
            'container_content_moving' => 'notices about content moving to your storage',
            'agent_deleted' => 'agent deletion notices',
            'account_export_ready' => 'account export notices',
            'family_membership_ended' => 'family membership notices',
            'container_paused' => 'notices about shared containers that are paused',
        ],
    ],
    /*
     * Det andra språket, se [[ADR-0133 Svenska som andra språk]] § 7. `link`
     * skrivs alltid på språket den leder till: ett svenskt mejl bär den
     * engelska raden och tvärtom.
     */
    'language' => [
        'link' => 'Read this email in English',
        'unavailable_title' => 'Email not available',
        'unavailable' => 'This email can no longer be shown.',
    ],

    /*
     * Ramverkets fasta ord i ett mejl med båda språken. Ramverket har ingen
     * svensk översättning av dem; de engelska är ramverkets egna.
     */
    'mail' => [
        'greeting' => 'Hello!',
        'salutation' => 'Regards,',
        'subcopy' => "If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\ninto your web browser:",
    ],

    // Verifieringsmejlet, se App\Support\Notification\VerificationMail.
    // Orden är ramverkets.
    'verify_email' => [
        'subject' => 'Verify your email address',
        'line' => 'Please click the button below to verify your email address.',
        'action' => 'Verify Email Address',
        'not_you' => 'If you did not create an account, no further action is required.',
    ],

    /*
     * Mejlen som skickas av en Notification-klass direkt och inte genom
     * leveransloopen (app/Notifications/). De står här och inte i en egen fil
     * därför att de är samma slags text som resten: serverrenderat innehåll på
     * mottagarens språk. Nycklarna delar inget med typerna ovan — mejlet till
     * en mottagare som ännu inte har ett konto kan inte gå genom en
     * leveransrad, eftersom raden kräver en `User`.
     */
    'magic_link' => [
        'subject' => 'Your login link',
        'line' => 'Click the link below to log in.',
        'action' => 'Log in',
        'expires' => 'The link stops working in :minutes minutes and can only be used once.',
    ],
    /*
     * Lösenordsbytet, se [[M20 Kontot]] § 129. Transaktionellt och skickat av
     * Notification-klassen själv, så det står här med de andra direkta
     * utskicken och inte bland typerna ovan: det finns ingen notisrad att
     * läsa och ingenting att avregistrera sig från — användaren gjorde det
     * här själv.
     *
     * `not_you` är raden som gör mejlet värt att skicka: ett lösenordsbyte
     * användaren inte har gjort är det tydligaste tecknet på ett kapat konto
     * ([[ADR-0043 Tre loggar]] § Säkerhetsloggen), och av de två halvorna —
     * loggen hos oss och det här hos henne — är det bara den här som når
     * fram.
     */
    'password_changed' => [
        'subject' => 'Your password has been changed',
        'line' => 'The password for your account has been changed. Every other signed-in browser and every API token has been signed out.',
        'not_you' => 'If this was not you, someone else has access to your account. Log in again, change the password, and look through your recent logins under Settings → Security.',
    ],

    /*
     * En passkey lades till (issue 549 · [[ADR-0105 Passkeys]] § 4). Samma
     * form som `password_changed` ovan: ett transaktionellt mejl, ingen notisrad.
     */
    'passkey_added' => [
        'subject' => 'A passkey was added to your account',
        'line' => 'The passkey ":name" was added to your account. It can now be used to log in.',
        'not_you' => 'If this was not you, someone else has access to your account. Log in again, remove the passkey under Settings → Security, and change your password.',
    ],

    /*
     * Någon försökte registrera en adress som redan har ett konto (issue
     * 1057). Registreringens svar är detsamma för en ny och en befintlig
     * adress; det här mejlet är det enda ägaren får se.
     */
    'confirm_registration' => [
        'subject' => 'Confirm your email',
        'line' => 'Click the button to open your Mimers account.',
        'action' => 'Confirm and continue',
        'code' => 'Or type this code where you signed up: :code',
        'not_you' => 'It works for one hour. If this was not you, ignore this email. No account is created.',
    ],

    'registration_attempt' => [
        'subject' => 'Someone tried to register with your email address',
        'line' => 'Someone tried to create a Mimers account with this address, but you already have one. Nothing has been changed.',
        'not_you' => 'If it was you, log in instead — you can ask for a login link if you have forgotten the password. If it was not you, you do not need to do anything.',
    ],

    /*
     * Återställningskoderna har bytts. Transaktionellt, i samma form som
     * `password_changed` ovan. Bytet kräver ingen kodbekräftelse, så mejlet
     * är det som visar ägaren ett byte hon inte gjort själv.
     */
    'recovery_codes_regenerated' => [
        'subject' => 'Your recovery codes have been replaced',
        'line' => 'A new set of recovery codes was generated for your account. The previous codes no longer work.',
        'not_you' => 'If this was not you, someone else has access to your account. Log in, change the password, and look through your recent logins under Settings → Security.',
    ],

    // Supportens avstängning av tvåfaktorn, se [[ADR-0140 Supportens kommandon]] § 3.
    'two_factor_reset' => [
        'subject' => 'Two-factor authentication was turned off by support',
        'line' => 'At your request, Mimers Support turned off two-factor authentication for your account. You have been logged out everywhere. Log in and turn it on again under Settings → Security.',
        'not_you' => 'If you did not ask for this, write to :address right away and change your password.',
    ],

    /*
     * Lösenordsbytets bekräftelselänk, se [[M20 Kontot]] § 140. Mejlet går
     * till kontots EGEN adress — till skillnad från `email_change.confirm`
     * nedan, som går till den NYA adressen — och är beviset att den som
     * begärde bytet når brevlådan. Fram till issue 140 krävdes det nuvarande
     * lösenordet i stället, vilket stängde vägen ut för den som glömt sitt
     * ([[ADR-0011 Autentisering]] § Uppföljning 2026-09-26).
     *
     * `line` är det löfte flödet måste hålla: **ingenting ändras förrän
     * länken öppnas.** Den som tror att formuläret redan bytt lösenordet
     * stänger mejlet och står utan väg in. Samma uppdrag som
     * `email_change.confirm` och samma form som `password_changed` ovan, och
     * står därför här och inte bland typerna.
     */
    'password_change' => [
        'confirm' => [
            'subject' => 'Confirm your new password',
            'line' => 'Click the link below to start using the new password for your Mimers account. Until you do, nothing changes.',
            'action' => 'Confirm the new password',
            'expires' => 'The link stops working in :minutes minutes and can only be used once.',
            'not_you' => 'If you did not ask for this, you can ignore this email. The link only works for the account that made the request, and your password is not changed until it is opened.',
        ],
    ],

    /*
     * Personraderingens bekräftelselänk, se [[M22 Redo för testare]] § 145,
     * [[ADR-0045 Radering av konto och person]] § Beslut 3 och
     * App\Notifications\UserDeletionConfirmationNotification. Mejlet går till
     * kontots EGEN adress, som `password_change.confirm` ovan, och är beviset
     * att den som begärde raderingen når brevlådan.
     *
     * **`line` säger vad som raderas, och `action` är det enda stället i
     * produkten där ordet "Delete me" står.** En person har exakt ett konto
     * (Tony 2026-11-18, [[Konton och åtkomst]] § account), så texten säger
     * *your Mimers account and everything stored in it* — inte en uppräkning
     * av konton, som före M69 fynd 2026-11-21. Och den säger var det som
     * lagts i andras containrar tar vägen: det stannar hos dem.
     *
     * **`expires` lovar en gång, och det är bokstavligt sant här.** Länken
     * förbrukas av App\Actions\User\ConfirmUserDeletion, och en ny begäran
     * ogiltigförklarar den gamla. Skillnaden mot de andra bekräftelsemejlen är
     * att ett återanrop inte får något andra försök: personen finns inte längre.
     *
     * **`not_you` uppmanar till handling och inte till att ignorera**, till
     * skillnad från syskonen ovan. Ett lösenordsbyte kan göras om av den som
     * äger kontot; en personradering har ingen ångerfrist, och den som får
     * det här mejlet oombett sitter i ett kapat konto. Den enda nyttiga
     * uppmaningen är att byta lösenordet och läsa sin inloggningshistorik.
     */
    'user_deletion' => [
        'confirm' => [
            'subject' => 'Confirm that you want to be deleted',
            'line' => 'Click the link below to delete your Mimers account and everything stored in it. What you added to containers others share with you stays with them. Nothing is deleted until you open the link.',
            'action' => 'Delete me',
            'expires' => 'The link stops working in :minutes minutes and can only be used once.',
            'not_you' => 'If you did not ask for this, do not open the link — and change your password, because someone else has access to your account. Look through your recent logins under Settings → Security.',
        ],
    ],

    /*
     * Adressbytet, se [[M20 Kontot]] § 130. Två mejl och två helt olika
     * uppdrag, så de delar bara namnutrymme och inga nycklar.
     *
     * `confirm` går till den NYA adressen och bär länken — den enda plats
     * klartext-tokenet finns. `requested` går till den GAMLA adressen och har
     * med flit ingen länk och ingen ny adress: den som läser den brevlådan
     * behöver inte veta vart kontot är på väg, bara att något är på väg att
     * hända. Båda är transaktionella utskick i samma form som
     * `password_changed` ovan och står därför här och inte bland typerna.
     */
    'email_change' => [
        'confirm' => [
            'subject' => 'Confirm your new email address',
            'line' => 'Click the link below to start using this address for your Mimers account. Until you do, nothing changes.',
            'action' => 'Confirm the address',
            'expires' => 'The link stops working in :minutes minutes and can only be used once.',
            'not_you' => 'If you did not ask for this, you can ignore this email. The link only works for the account that made the request.',
        ],
        'requested' => [
            'subject' => 'An email change has been requested',
            'line' => 'Someone asked to change the email address of your Mimers account. The new address has been sent a link, and the change only happens if that link is opened.',
            'not_you' => 'If this was not you, someone else has access to your account. Log in, change the password, and look through your recent logins under Settings → Security.',
        ],
    ],

    'invitation' => [
        'subject' => 'You have been invited to :container',
        'line' => 'You have been invited to share ":container".',
        'line_verify' => 'To get access you need to create an account with this email address and verify it — everyone who reads anything in the system must be identified.',
        'action' => 'Open the invitation',
        'expires' => 'The invitation expires in :days days.',
    ],
    'ownership_transfer' => [
        'subject' => 'You have been offered the container ":container"',
        'line' => 'Someone wants to transfer the container ":container" to you.',
        'line_verify' => 'Create an account with this email address and verify it — everyone who reads anything in the system must be identified. Then log in and open the transfers tab to see the request.',
        'action' => 'View ownership transfer',
    ],

    'calendar' => [
        'name' => 'Mimers · :container',
        'description' => 'Upcoming maintenance for the container ":container".',
        'overdue_prefix' => 'Overdue: ',
    ],

    /*
     * M119 · Mejlet när ett dödsfall har anmälts för kontot (issue 585 ·
     * [[ADR-0112 Konto efter dödsfall]] § 9). Det går till kontots egen
     * adress, och länken avbryter anmälan. Texten säger att kontot fungerar
     * som vanligt och att ingenting har raderats — en levande användare ska
     * inte tro att kontot redan är stängt.
     */
    'deceased_reported' => [
        'subject' => 'A death has been reported for your Mimers account',
        'line' => 'Someone has reported that the owner of this account has died. Your account works as usual, and nothing has been deleted.',
        'action' => 'Cancel the report',
        'not_you' => 'If you are alive, cancel the report with the button above — even if you did not expect this email. Until you cancel, the report stays and the account is paused from deletion.',
    ],

    /*
     * M119 · Mejlet när dödsfallet har bekräftats och kontot låsts (issue 586
     * · [[ADR-0112 Konto efter dödsfall]] § 9). Det går till kontots egen
     * adress, och länken skriver en invändning i ärendet för den som lever.
     * Länken häver ingenting själv — personalen prövar den — och texten säger
     * att ingenting har raderats.
     */
    'deceased_confirmed' => [
        'subject' => 'Your Mimers account has been closed',
        'line' => 'We have received and verified documents confirming that the owner of this account has died. The account is now locked, and nothing has been deleted.',
        'action' => 'I am alive — report this',
        'not_you' => 'If you are alive, use the button above. Our staff will review your report; the link does not reopen the account by itself.',
    ],

    /*
     * M119 · Betrodda kontakter (issue 588 · [[ADR-0112 Konto efter
     * dödsfall]] § 2). Två transaktionella mejl och ingen notisrad:
     * inbjudan går till adressen, kvittot till ägaren. Adressen står i
     * inbjudan eftersom det är dit den gick; säkerhetsloggen får den aldrig.
     */
    /*
     * M177 · Pro+ Familj (issue 794 · [[ADR-0128 Pro+ Familj]] § Utformat av
     * Claude). Transaktionellt mejl med inbjudningslänken, inget notisrad —
     * som `trusted_contact_invitation`. Mejlet säger det ADR:en lovar: vem
     * som bjuder in, att mottagaren behåller sitt eget konto, att ingenting
     * delas, att betalaren ser hur mycket utrymme mottagaren använder, och
     * att en egen prenumeration fortsätter löpa.
     */
    'family_invitation' => [
        'subject' => ':inviter has invited you to a family plan',
        'line' => ':inviter has invited you to the family plan for the account ":account" in Mimers.',
        'line_own_account' => 'You keep your own account. Everything in it stays yours and nothing is shared with the family.',
        'line_shared' => 'A family shares the subscription, not an account: no containers, items or inbox are shared.',
        'line_storage' => 'The family shares a storage pool, and the person who pays can see how much storage your account uses.',
        'line_subscription' => 'If you already have a subscription of your own, it keeps running unchanged.',
        'line_verify' => 'You accept with a Mimers account with a verified email address.',
        'action' => 'Open the invitation',
        'not_you' => 'If you do not know this person, you can decline the invitation on the page the link opens.',
    ],

    'trusted_contact_invitation' => [
        'subject' => ':owner has named you as a trusted contact',
        'line' => ':owner has named you as a trusted contact for the account ":account" in Mimers. If you accept, you may later be able to read or take over the account\'s containers.',
        'line_verify' => 'You need a Mimers account with this email address, verified, to accept. The page shows whose contact you become before you say yes.',
        'action' => 'Open the invitation',
        'not_you' => 'If you do not know this person, you can decline the invitation on the page the link opens.',
    ],

    'trusted_contact_added' => [
        'subject' => 'A trusted contact was added to :account',
        'line' => ':contact was added as a trusted contact for the account ":account". The person has been invited and cannot do anything until the invitation is accepted.',
        'line_no_name' => 'A trusted contact was added to the account ":account". The person has been invited and cannot do anything until the invitation is accepted.',
        'not_you' => 'If this was not you, someone else has access to your account. Log in again, remove the contact under Settings → Security, and change your password.',
    ],

    'trusted_contact_changed' => [
        'subject' => 'A trusted contact was changed for :account',
        'line' => 'The terms for the trusted contact :contact on the account ":account" were changed. The person has not been told; the change is recorded in your security log.',
        'line_no_name' => 'The terms for a trusted contact on the account ":account" were changed. The change is recorded in your security log.',
        'not_you' => 'If this was not you, someone else has access to your account. Log in again, look through the trusted contacts under Settings → Security, and change your password.',
    ],

    'trusted_contact_removed' => [
        'subject' => 'A trusted contact was removed from :account',
        'line' => ':contact is no longer a trusted contact for the account ":account". Any pending access request is cancelled.',
        'line_no_name' => 'A trusted contact was removed from the account ":account". Any pending access request is cancelled.',
        'not_you' => 'If this was not you, someone else has access to your account. Log in again, look through the trusted contacts under Settings → Security, and change your password.',
    ],

    /*
     * M119 · Begäran och påminnelserna (issue 589 · [[ADR-0112 Konto efter
     * dödsfall]] § 3). En typ för alla tre tillfällen; `stage` i payloaden
     * väljer meningen. Den sista påminnelsen säger vad som händer imorgon,
     * eftersom det är den enda som kommer med kort varsel.
     */
    'trusted_contact_requested' => [
        'subject' => 'A trusted contact has asked for access to :account',
        'greeting' => 'Hello!',
        'line' => ':contact has asked for access to the containers in :account that you named for them. If you do nothing, the request takes effect when the waiting time runs out — unless you use the account before then. You can approve or decline now.',
        'line_reminder' => 'This is a reminder: :contact is still waiting for an answer about :account. The request takes effect when the waiting time runs out, unless you use the account before then.',
        'line_final' => 'Last chance: :contact\'s request for :account takes effect within a day unless you approve or decline it now.',
        'action' => 'Review the request',
    ],

    /*
     * M177 · Pro+ Familj (issue 794 · [[ADR-0128 Pro+ Familj]] § Utformat av
     * Claude). Notisen när medlemskapet upphör. `reason` i payloaden väljer
     * meningen: `left`, `removed` eller `plan_ended`. `account` är
     * betalarkontots namn.
     */
    'family_membership_ended' => [
        'subject' => 'You are no longer part of the family plan for :account',
        'greeting' => 'Hello!',
        'line' => 'You are no longer a member of the family plan for the account ":account".',
        'line_left' => 'You have left the family plan for the account ":account". Your own plan applies again.',
        'line_removed' => 'You have been removed from the family plan for the account ":account". Your own plan applies again.',
        'line_plan_ended' => 'The family plan for the account ":account" has ended. Your own plan applies again.',
        'action' => 'View your plan',
    ],

    /*
     * M119 · Kontaktens besked när användaren svarat (issue 589 · ADR-0112
     * § 3 och § 5). Ett transaktionellt mejl, ingen notistyp.
     *
     * Verkställandet säger inte VARFÖR det skedde: väntetiden kan ha löpt ut,
     * användaren kan ha godkänt, eller kontakten kan ha försökt igen sedan
     * kvoten strypte begäran. `line_read` gäller bara `read` — rätten lever
     * så länge kontot gör det (ADR-0112 § 5).
     */
    'trusted_contact_request_declined' => [
        'subject' => 'Your access request for :account was declined',
        'line' => 'The owner of :account declined your access request. You can ask again in 30 days, unless the contact is removed before then.',
    ],

    'trusted_contact_request_executed' => [
        'subject' => 'Your access request for :account was carried out',
        'line' => 'Your access request for :account has been carried out. Sign in to Mimers to see what you can now reach.',
        'line_read' => 'The read access lasts only as long as the account exists. If the account is deleted, the access disappears with the containers.',
    ],
];
