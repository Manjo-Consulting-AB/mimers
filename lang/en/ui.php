<?php

/*
 * The interface text, se issue 52 § Beslut 4 och 5. Engelska är enda
 * levererade språket ([[ADR-0034 Engelska vid lansering]]) och det här är
 * den enda katalogen: en nyckel utan värde är en bugg, inte en
 * "tills vidare"-platshållare (Beslut 6).
 *
 * Copyn beskriver produkten enligt [[ADR-0033 Produktens omfång]] § Beslut:
 * containern är ett sammanhang — en båt, en bil, en fastighet, en kund eller
 * ett projekt — och exemplen spänner över bredden. Den som skriver en ny
 * sträng ska läsa det beslutet först; den smala formuleringen kröp in en
 * sträng i taget och var svår att upptäcka i efterhand.
 */
return [
    'common' => [
        'brand' => 'Mimers',
        'footer' => '© :year Manjo Consulting AB · Mimers :version',
        'tagline' => 'The place for everything you own, use or work with.',
        'to_dashboard' => 'Go to the dashboard',
        'discount_saved' => 'Your discount code is saved. You will see the discounted price when your account is ready.',
        'discount_active' => 'Your discount is active: :price for your first year of :plan. Then :then per year.',
        'home' => 'Back to the start page',
        'pending' => [
            'default' => 'Working…',
            'upload' => 'Uploading…',
            'export' => 'Ordering export…',
            'pdf_binder' => 'Creating the PDF binder…',
            'complete' => 'Checking off…',
            'reopen' => 'Reopening…',
            'transfer' => 'Taking over the container…',
        ],
    ],

    /*
     * Nätverksfel utan svar — se issue 2232 och [[ADR-0079 Övervakning]]
     * § Tillägg 2026-12-09. Raden visas ovanför layouten när ett Inertia-besök
     * aldrig får något svar; `dismiss` är stängknappens etikett för
     * skärmläsaren.
     */
    'connection' => [
        'lost' => 'Couldn\'t reach Mimers. Check your connection and try again.',
        'dismiss' => 'Dismiss',
    ],

    /*
     * The shared hero's headings and subtitles, se issue 437 och 438 ·
     * [[ADR-0090 Dashboardens hjälte]] § Tillägg 2026-11-22. Every top-level
     * page without a hero of its own draws AppHero, and only the heading and
     * the subtitle differ: a page keeps its existing heading key
     * (`container.index.heading` and so on), except the settings pages, which
     * share the layout's *Settings*. The subtitle lives here so that one file
     * lists the whole row of pages. The dashboard keeps
     * `dashboard.hero.subtitle`.
     */
    'hero' => [
        'heading' => [
            'settings' => 'Settings',
        ],
        'subtitle' => [
            'containers' => 'All your containers in one place.',
            'containers_create' => 'Set up a new container for your things.',
            'inbox' => 'Capture first, sort later.',
            'tasks' => 'Everything you need to do, across your containers.',
            'tasks_create' => 'Add a task to one of your containers.',
            'documents' => 'Every file, across your containers.',
            'finances' => 'Costs and income, across your containers.',
            'history' => 'What has happened, across your containers.',
            'search' => 'Find anything across your containers.',
            'trash' => 'Deleted things, waiting to be restored or removed for good.',
            'notifications' => 'What has happened that concerns you.',
            'transfers' => 'Ownership transfers waiting for your answer.',
            'settings' => 'Your profile, plan and preferences.',
        ],
        // The compact cost summary in the hero, see issue 474 · [[ADR-0090
        // Dashboardens hjälte]] § Tillägg 2026-11-24 ·
        // resources/js/components/HeroCosts.vue. The heading names the
        // question and `month` fixes the period: the month is the server's,
        // so it is not a choice the reader can change
        // ([[ADR-0038 Gränsen för Pro i kostnaderna]]).
        'costs' => [
            'heading' => 'Costs',
            'month' => 'This month',
            'link' => 'Costs this month, open all finances',
        ],
    ],

    // The currency field's own words, see issue 1253 · [[ADR-0078 Valutor ur
    // ISO 4217]] § 2 · resources/js/components/CurrencyField.vue. `inherit` is
    // the empty choice a container offers — an empty box is the answer
    // "follow the account", not a missing value ([[ADR-0037 Valutans arv]]).
    'currency' => [
        'inherit' => 'Inherit from the account',
    ],

    // The app's own confirmation dialog, see issue 330 · [[ADR-0068 Itemets sida
    // och skapandet]] § 6 · resources/js/components/UiConfirmDialog.vue. The
    // dialog carries only the word it owns itself: the question, the body and
    // the confirming label come from the caller, translated.
    'confirm' => [
        'cancel' => 'Cancel',
    ],

    /*
     * The shared crop editor, see issue 433 · [[ADR-0090 Dashboardens hjälte]]
     * § 4 · resources/js/components/ImageCropEditor.vue. One set of words for
     * both surfaces — the profile picture's round frame and the container
     * image's wide one — because it is one component: `label` names the
     * surface for a screen reader and says what the arrow keys do, and the
     * three buttons are the ways out of the draft.
     */
    'crop' => [
        'label' => 'The image’s framing. Drag it or use the arrow keys.',
        'zoom' => 'Zoom',
        'save' => 'Save',
        'reset' => 'Reset',
        'cancel' => 'Cancel',
    ],

    // The discard question of the collapsible create form, see issue 356 ·
    // [[ADR-0074 Registrering i vyn]] § 3 · resources/js/components/InlineCreate.vue.
    'inline_create' => [
        'discard' => [
            'heading' => 'Discard your changes?',
            'confirm' => 'Discard',
            'cancel' => 'Keep editing',
        ],
    ],

    /*
     * Datumregeln, se issue 104 och [[ADR-0042 Designsystemet]] § Konsekvenser.
     *
     * Meningarna används av varje yta som skriver ut ett förfallodatum —
     * todo-vyn, itemets förekomst och containerns underhållspanel — och de är
     * HELA meningen: en relativ rad bär sin egen preposition och står för sig
     * själv, medan det absoluta datumet får panelens egna ord runt sig
     * ("Due :date"). Panelen väljer ramen, `useRelativeDate.js` väljer formen.
     *
     * `overdue_one` och `overdue` finns som två nycklar därför att `t()` inte
     * kan pluralisera (issue 52 § Beslut 4): en dag har sin egen mening.
     *
     * Ordet är produktens, inte ett fjärde: `overdue` bär redan begreppet i
     * tre led — kolumnens härledning ([[Scheman och uppgifter]] § förekomst),
     * `Overdue`-brickan i OpenOccurrence och *förfallna* i bildens taltuta —
     * och [[ADR-0032 Produktens ord]] finns för att systemet inte ska bära
     * två ord för samma sak.
     */
    'date' => [
        'today' => 'Today',
        'tomorrow' => 'Tomorrow',
        'in_days' => 'In :days days',
        'overdue' => 'Overdue by :days days',
        'overdue_one' => 'Overdue by 1 day',
        // Issue 116 · [[ADR-0043 Tre loggar]] § Händelseloggen: the history
        // rows look BACKWARDS, and the two forms point in opposite
        // directions. `in_days` above is a due date — "In 3 days" about
        // something that happened three days ago is wrong however carefully
        // it is counted — so the past has its own words. `today` is shared:
        // a day is a day whichever way you look at it.
        'yesterday' => 'Yesterday',
        'days_ago' => ':days days ago',
    ],

    'nav' => [
        'menu' => 'Menu',
        'menu_close' => 'Close the menu',
        // Issue 805 · ADR-0130: the desktop panel's collapse button.
        'collapse_menu' => 'Collapse menu',
        'expand_menu' => 'Expand menu',
        'dashboard' => 'Dashboard',
        // The way to the to-do view, see issue 122: the row sits next to the
        // dashboard because the two pages were one until then, and the label
        // is the page's own word (`todo.heading`) rather than the route's —
        // the user should meet the same words in the menu and on the page.
        'tasks' => 'Tasks',
        // The way into the inbox, see M27 · issue 245 and [[ADR-0054 Inboxen]]
        // § 7: the row sits next to the to-do view, and the label is the page's
        // own word (`inbox.page.heading`) rather than the route's. The row
        // carries a count — the user's unsorted tasks and files — so the shell
        // tells her there is something to process without her opening the page.
        'inbox' => 'Inbox',
        // The way into the global document list, see M28 · issue 255: the row
        // sits after the inbox and before the containers — the same place the
        // documents tab has inside a container ([[ADR-0050 Desktopdesignen]]
        // § 4) — and its label is the page's own word (`documents.heading`).
        'documents' => 'Documents',
        // Finances across the whole account, see issue 1806 · ADR-0103: the
        // row sits directly after the documents.
        'finances' => 'Finances',
        'containers' => 'Containers',
        // The way into the global history, see M30 · issue 272: the row sits
        // after the containers and before the search — the history covers
        // every container the user reaches, the same place the tab has inside
        // a container ([[ADR-0050 Desktopdesignen]] § 17) — and its label is
        // the page's own word (`history.heading`).
        'history' => 'History',
        // The last row of the shell's container list, see issue 677: the way
        // to create a container, drawn for every signed-in user. It carries no
        // permission flag — `GET /containers/create` has no gate, and `POST
        // /containers` tries `ContainerPolicy::create()`.
        'add_container' => 'Add container',
        'transfers' => 'Ownership transfers',
        // The way into the global search, see issue 78 decision 2: the field
        // in the header is not enough of a way in — someone who does not
        // already know the search exists looks for a row in the menu.
        'search' => 'Search',
        // The way into the settings, see issue 79 decision 1: the section list
        // only renders once you are already on a settings page, so without
        // this row the security page — and two-factor — was reachable only by
        // someone already standing there. The link points at /settings, which
        // redirects to the profile (issue 53c).
        'settings' => 'Settings',
        // The way into the collected trash, see M39 · issue 320 and
        // [[ADR-0065 Den samlade papperskorgen]] § 1: the row sits at the
        // bottom of the shell, above the user's own row. The word is the
        // page's own (`trash.heading`) and the same word the container's
        // trash tab carries (`container.nav.trash`) — one word for one place.
        'trash' => 'Trash',
        // M78 · issue 458: the row above Trash, same word as the page's heading.
        'help' => 'Help',
        'login' => 'Log in',
        // The FAVOURITES section in the shell, see issue 106. The word is the
        // section's heading AND the nav element's accessible name: the section
        // carries no other text, and a second key for the aria-label would be
        // the same word in two places.
        'favorites' => 'Favourites',
        // The RECENTLY VISITED section in the shell, see issue 160 and
        // [[ADR-0049 Nyligen besökta]]. Same two jobs as `favorites` above —
        // heading and accessible name — and the row's own words about time
        // come from the `date.*` keys, written by useRelativeDate().
        'recent_visits' => 'Recently visited',
        // The mobile shell, see issue 151 and
        // resources/js/components/MobileTabBar.vue. `tabbar` is the bottom
        // bar's accessible name and never a visible word; `back` is the label
        // of the arrow in the container's top bar, which carries an icon and
        // nothing else (resources/js/layouts/ContainerLayout.vue).
        'tabbar' => 'Main navigation',
        'back' => 'Back',
    ],

    /*
     * Plusknappen och dess meny, se issue 152 ·
     * [[ADR-0048 Mobilen och plusknappen]] § 2 och resources/js/components/
     * CreateButton.vue, UiSheet.vue och CreateMenu.vue.
     *
     * `label` är knappens tillgängliga namn och det enda en skärmläsare möter:
     * knappen är ett plustecken och bär inget synligt ord, i flikraden lika
     * lite som i sidhuvudet. `close` är arkets stängknapp och tryckytan
     * utanför det, samma ord som sidomenyns `nav.menu_close` och av samma skäl
     * — en ikon utan namn är en knapp en skärmläsare inte kan läsa.
     *
     * `rows` är menyraderna, nycklade med radens `key` ur
     * App\Support\Frontend\CreateTarget. Fem rader sedan issue 168, då
     * *Kostnad* fick sin yta — itemets kostnadsflik — och menyns sista döda
     * länk försvann. Ordningen står i ADR-0048 § 2, och raderna kommer i den
     * ordningen ur CreateTarget::forItem().
     */
    'create' => [
        // Ordet är *Add* och inte *Create* (M28 · issue 248): resten av
        // produkten säger *Add* — `nav.add_container`, `container.costs.add`
        // och formulärknapparna — och plusmenyn var den enda ytan som sade
        // något annat. Formulärknapparnas `submit`/`create` är andra nycklar
        // och står kvar.
        'label' => 'Add',
        'close' => 'Close',
        // Kortkommandot `N` (issue 1401): skalet lyssnar på bokstaven, och
        // knappen bär den i `aria-keyshortcuts` och i sin tooltip. Formen på
        // tooltipen är etiketten följd av kortkommandot — *Add (N)* — och står
        // här i stället för i komponenten, som all annan text användaren möter.
        'shortcut' => 'N',
        'title' => ':label (:shortcut)',
        // Arkets rubrik. Samma ord som knappens — ytan är knappens meny, och
        // två ord för samma sak hade glidit isär.
        'heading' => 'Add',
        // Rubriken på containerns flikar (M28 · testarnas fynd 2026-10-07).
        // Fliken listar en rad per item man får skapa i, och rubriken säger
        // vad valet är — nyckeln kommer från CreateTarget::forContainerTab()
        // och slås upp som `create.pick_item`.
        'pick_item' => 'Choose item',
        'rows' => [
            // Ett nytt item som blir förälder till itemet man står på (issue 1298).
            'parent_item' => 'Parent',
            // Ett child till itemet man står på.
            'item' => 'Child',
            // En `related`-länk till ett annat item.
            'relation' => 'Relation',
            // Ett dokument. Singular som övriga rader, se [[ADR-0068 Itemets sida
            // och skapandet]] § 1.
            'attachment' => 'Document',
            // Ett schema.
            'schedule' => 'Task',
            // En kostnadsrad på itemet (issue 168). Raden leder till itemets
            // kostnadsflik och byggs bara för den som får skapa på itemet.
            'cost' => 'Cost',
        ],
    ],

    /*
     * Notisklockan i sidhuvudet, se issue 127 och
     * resources/js/components/NotificationBell.vue.
     *
     * `label` är klockans ord och bär knappens tillgängliga namn, flikens
     * synliga etikett och — sedan rubriken togs bort i issue 647 — panelens
     * namn. Knappen ritar en ikon och en siffra och har ingen text av sin
     * egen, och en andra nyckel för aria-label hade varit samma ord på flera
     * ställen (samma grepp som `nav.favorites`).
     *
     * **Typerna är nycklade med sin egen typsträng.** Typen är ett
     * öppet namnrum ([[Notiser]] § notification), och `translate()` slår upp
     * punktnycklar rakt i den här arrayen — `task.due` blir alltså
     * `inbox.task.due`. Det finns därför ingen översättningstabell i
     * JavaScript som kan glida isär från `Notification`-konstanterna: nyckeln
     * ÄR typen, och en typ som glöms här syns i vyn som sin egen nyckel.
     *
     * **Inbjudningarna har ingen typrad, och det är inte ett förbiseende.**
     * En inbjudan är ingen notis: `CreateInvitation` skickar mejlet direkt,
     * och sedan issue 146 finns ingen notistyp för den. Klockan visar ändå en
     * rad per väntande inbjudan — den ligger under `inbox.invitation.received`
     * och läses ur `invitation` (issue 131, [[M20 Kontot]] § 131).
     *
     * **Meningarna byggs ur radens `payload` och bär ingen färdig text**
     * ([[Notiser]] § notification, Beslut 5). Fälten är generatorernas egna:
     * `GeneratesTaskNotifications` bär titel, item och datum,
     * `GeneratesLoanNotifications` item, låntagare och datum,
     * `GeneratesQuotaWarnings` andelen, `OfferOwnershipTransfer` containern
     * och `AdvancesAccountLifecycle` månaderna och stängningsdagen.
     *
     * **Datumet kommer färdigt ur datumregeln** (issue 104,
     * resources/js/composables/useRelativeDate.js) och bär sina egna ord:
     * *In 3 days*, *Today*, *Overdue by 3 days* eller ett absolut datum. Det
     * är därför de två uppgiftsmeningarna har samma form och ändå läses olika
     * — riktningsordet är datumets och aldrig radens, och en rad som sade
     * "overdue" en gång till hade sagt samma sak två gånger.
     */
    'inbox' => [
        'label' => 'Notifications',
        'empty' => 'Nothing new.',
        // Issue 647: knappen under listan som tömmer panelen och nollställer
        // siffran. Kort och i klockskalet, som `empty` ovan.
        'clear' => 'Clear',

        'task' => [
            'due' => ':title on :item — :date',
            'overdue' => ':title on :item — :date',
            // ADR-0123 § 13: någon annan gjorde dig ansvarig.
            'assigned' => ':assigned_by assigned you :title on :item',
        ],
        'loan' => [
            'due' => ':item is on loan to :borrower — :date',
        ],
        'quota' => [
            'warning' => ':percent% of the storage is used',
        ],
        // Issue 412: containerns ägare fick veta att en version inte rymdes.
        'versioning' => [
            'skipped' => 'The storage is full — no new versions of :container are saved',
        ],
        'transfer' => [
            'requested' => ':container has been offered to you',
        ],
        // Issue 1518: the notification type. `ready_item` is
        // used for a single item (`ready` is a string, so it has no children).
        // Issue 1529 (M75): someone left a container you own.
        'access' => [
            'left' => ':person left the container ":container"',
        ],
        // ADR-0106 § Tillägg 2026-11-30: a new version is out. The row links
        // to /changelog#{version}.
        'release' => [
            'published' => 'Mimers :version is out. See what\'s new.',
        ],
        'binder' => [
            'ready' => 'Your PDF binder for :container is ready',
            'ready_item' => 'Your PDF binder for :item is ready',
        ],
        // Issue 1701: the account export is ready.
        'account_export' => [
            'ready' => 'Your account export is ready',
        ],
        // Issue 589: a trusted contact asked for access.
        'trusted_contact' => [
            'requested' => ':contact has asked for access to :account',
        ],
        // Issue 794 · ADR-0128 Pro+ Familj: the membership ended. The sentence
        // has no payload field so the bell works without a special case in
        // notificationPresentation.js.
        'family' => [
            'membership_ended' => 'You are no longer a member of a family plan',
        ],

        // Issue 131: the clock's invitation row, read from `invitation` and
        // not from `notification`. An invitation has no notification type —
        // issue 146 removed `invitation.received`, since the email goes
        // directly — so the key is the row's own name and not a type.
        'invitation' => [
            'received' => ':inviter has invited you to :container',
        ],

        'account' => [
            'inactive' => 'Your account has been inactive for :months months — it closes :close_at',
            // Issue 1457: kontot är nedgraderat och det egna innehållet kan
            // raderas i steg 4. Klockans mening; appraden använder
            // `notifications.list.type.account.downgrade_warning`.
            'downgrade_warning' => 'Your account is read-only — files and items in your own containers can be deleted',
            // Issue 882 · ADR-0138 § 7.
            'containers_paused' => 'Some of your containers are paused',
            'containers_pausing' => 'Your Pro period is ending, and some containers will be paused',
        ],

        // Issue 2815 · ADR-0139.
        'subscription' => [
            'renewing' => 'Your :plan subscription renews on :date',
            'payment_failed' => 'Your payment did not go through',
        ],

        // Issue 1235: the container was deleted with the account that owned
        // it. The clock has no page to link to, so the row is text.
        'container' => [
            'deleted' => ':container was deleted',
            // Issue 882 · ADR-0138 § 7.
            'paused' => ':container is paused',
            // Issue 1304: a downgraded account's content in the container is
            // about to move to its owner. The sentence is ready for the clock;
            // resources/js/** is outside this issue, so the row still uses the
            // neutral fallback until notificationPresentation.js learns the type.
            'content_moving' => 'Content added to :container by a downgraded account is moving to your storage',
            /*
             * Issue 587 · [[ADR-0112 Konto efter dödsfall]] § 9. Klockan
             * får en mening UTAN platshållare: dess uppslag
             * (resources/js/components/notificationPresentation.js) skickar
             * ingen payload för en okänd typ, och resources/js ligger
             * utanför issuen. Den fullständiga raden i notislistan bär
             * containerns namn genom `notifications.list.type.container.
             * deletion_ahead` nedan.
             */
            'deletion_ahead' => 'A container you have access to will be deleted in three months',
        ],

        /*
         * Issue 400 · MCP. `agent.connected` går bara som mejl — klockan får
         * aldrig en `in_app`-rad för den (App\Support\Notification\
         * NotificationPreferences) — men SprakTest kräver en mening åt varje
         * `TYPE_`-konstant, och en typ utan ord är en typ någon lägger till
         * kanalen för utan att märka att texten saknas.
         */
        'agent' => [
            'connected' => ':client is connected as an agent',
            // Issue 406 · [[ADR-0087 MCP-server för agenter]] Riktning 8 och
            // 14. The clock's sentence; the notification row itself uses
            // `notifications.list.type.agent.deleted`
            // (resources/js/components/NotificationRow.vue), which also
            // carries the container counts.
            'deleted' => ':agent deleted :total things',
            'deleted_one' => ':agent deleted 1 thing',
            // Issue 409. The clock's sentence; the mail carries the owner.
            'access_lost' => 'Your agents lost access to :owner\'s containers',
        ],

        /*
         * M27 · issue 245 — the `/inbox` page, see [[ADR-0054 Inboxen]] § 4, 6
         * and 7.
         *
         * **Its own `page` branch and not flat keys beside the bell's.** The
         * keys ABOVE in
         * this block are the notification clock's (issue 127): `inbox.label`
         * and `inbox.empty` are already the bell's, and NotificationBell reads
         * them, plus SprakTest pins them. The page is a different thing that
         * happens to share the word — a place to catch and sort, not the
         * bell. Nesting the page's copy keeps the two apart, and the heading
         * is the page's own word, the same as `nav.inbox`, so the menu and the
         * page say the same thing.
         *
         * **The two empty states are told apart on purpose**, the same rule as
         * `todo.empty`: a page with nothing caught yet is not a page whose
         * rows were filtered away. Neither sentence mentions a number or hints
         * that anything was left out (issue 73 decision 6).
         *
         * **The three list words are NOT repeated here.** Next, Waiting and
         * Someday already live in `todo.list.*` (M26 · issue 236) and are the
         * same four column values (ADR-0052 § 1) — a second copy would be a
         * second truth about what the lists are called.
         */
        'page' => [
            'title' => 'Inbox',
            'heading' => 'Inbox',

            // The card headings carry their count, the mockup's *Tasks (2)*
            // and *Files (1)*. The count is the prop's length, so an empty
            // list reads *Tasks (0)* — the empty sentence below still says
            // what that means.
            'tasks_heading' => 'Tasks (:count)',
            'empty_tasks' => 'Nothing to process.',
            'attachments_heading' => 'Files (:count)',
            'empty_attachments' => 'No files here.',

            'capture' => [
                'task_label' => 'New task',
                'task_placeholder' => 'What needs doing?',
                'task_submit' => 'Add task',
                'files_label' => 'Add files',
                // The drop zone (Beslut 2). `files_drop` is the sentence
                // inside it and `files_browse` the button that opens the
                // browser's own picker; both fill the same field as the
                // hidden `<input type="file">`, and the POST is unchanged.
                'files_drop' => 'Drag and drop files here or choose files',
                'files_browse' => 'Browse files',
                'files_hint' => 'Documents and images. Pick one or more.',
                'files_submit' => 'Add files',
                // The heading over the chosen files (issue 268 · Beslut 3):
                // what *Browse files* and the drop zone have collected, shown
                // before the upload so a mis-picked file is visible. `t()`
                // does not pluralise, so the singular has its own sentence —
                // same reason as `stats.files_one` right below.
                'files_selected' => ':count files selected',
                'files_selected_one' => '1 file selected',
            ],

            /*
             * The three tiles (Beslut 3): the tasks, the files and the sum of
             * the two. **The third one never says *items*.** An item is a
             * concept in Mimers — the thing a container holds — and a row
             * waiting in the inbox is not one; the mockup's word would have
             * taught the reader a second meaning for it.
             *
             * `tasks_one`/`files_one` exist for the same reason as
             * `todo.group_count_one`: `t()` does not pluralise, so the
             * singular has its own sentence. `to_process` is the label under
             * all three, and it is the tile's word and not the number's.
             */
            'stats' => [
                'tasks' => ':count tasks',
                'tasks_one' => '1 task',
                'files' => ':count files',
                'files_one' => '1 file',
                'total' => ':count',
                'to_process' => 'to process',
            ],

            // The file row's sub-line (Beslut 4): the type, the size and
            // *Added …* from `created_at`, written by the date rule
            // (`resources/js/composables/useRelativeDate.js`) like every
            // other date in the app.
            'added' => 'Added :date',

            // The task row: *Process…* opens the item picker (issue 242) and
            // then the schedule form in its *process* mode (M128 · issue
            // 2117, ADR-0054 § 6). The form's own words live under
            // `item.schedule.form`; only the heading and the confirming label
            // belong to this page.
            'process' => 'Process…',
            'process_heading' => 'Where does it belong?',
            'process_confirm' => 'Process',

            // The file rows: a checkbox each, and *Move selected…* opens the
            // same picker. The error the server answers with is drawn above
            // the list under `move_error`.
            'move_selected' => 'Move selected…',
            'selected_count' => ':count selected',
            'move_heading' => 'Where do the files belong?',
            'move_confirm' => 'Move',
            'move_error' => 'The files could not be moved.',

            /*
             * M28 · issue 775 — the deletion, see [[ADR-0054 Inboxen]] § 2 and
             * § 6. Each row carries a ⋯ menu with one word, and the file rows
             * carry *Delete selected* beside *Move selected…*.
             *
             * **The confirmation is the browser's own dialogue**, the same as
             * *Delete* on the task's page (issue 63a): one question for a row
             * and one for the batch, because the batch can take several files
             * at once and the count is the only thing telling the two apart.
             */
            'delete' => 'Delete',
            'delete_selected' => 'Delete selected',
            'delete_confirm' => 'Delete it?',
            'delete_selected_confirm' => 'Delete the selected files?',

            // The ⋯ summary carries no visible word, so it needs one for the
            // screen reader — same job as the aria-label on the icon buttons
            // in the shell.
            'row_menu' => 'Actions',

            // Drawn under the row or the list when the server refuses. The
            // refusal is a field error (`schedule` or `attachments`), and
            // without this sentence a 422 would pass in silence.
            'delete_error' => 'It could not be deleted.',
        ],
    ],

    /*
     * Finances across the whole account, see issue 1806 · [[ADR-0103 Finances
     * över hela kontot]]. The totals, the tile labels and the table's words
     * are the container tab's (`container.costs.*`); only what is new lives
     * here.
     */
    'finances' => [
        'title' => 'Finances',
        'heading' => 'Finances',
        'container' => 'Container',
        'donut' => 'Expenses by container',
        'category_includes' => 'A category includes its subcategories.',
        'share' => ':percent%',
        'share_small' => '<1%',
        'other_count' => 'Other (:count)',
        'show_all' => 'Show all',
        'show_fewer' => 'Show fewer',
        'filter_container' => 'Containers',
        'breakdown_container' => 'By container',
        'breakdown_category' => 'By category',
        'excluded_one' => ':count container isn\'t in the report because its owner doesn\'t have Pro',
        'excluded' => ':count containers aren\'t in the report because their owner doesn\'t have Pro',
        'empty' => 'There are no transactions in your containers yet.',
    ],

    /*
     * M28 (testarnas fynd 2026-10-07) · Den globala dokumentlistan,
     * `GET /documents`, se App\Http\Controllers\DocumentController och
     * resources/js/pages/Documents/Index.vue.
     *
     * **Sidan är containerns dokumentflik över hela kontot**: samma filer, men
     * i varje container användaren når och i hennes egen inbox på en gång.
     * Formen kom med #780 (issue 255): filterkolumnen till vänster, tabellen
     * med kolumnen *Container* till höger (resources/js/pages/Documents/
     * Index.vue).
     *
     * **Orden är sidans egna och inte `container.documents.*`.** Flikens ord
     * hör till fliken, och den globala listan har sin egen rubrik; att låna
     * flikens nycklar hade gjort två ytor till en och låst dem till varandra.
     * `type`, `item` och `container` namnger både KOLUMNEN i tabellen och
     * GRUPPEN i filterkolumnen: en kolumn och ett filter för samma sak ska
     * inte heta två olika ord.
     *
     * **`inbox` är samma ord som i sidopanelen** (`nav.inbox`) och som
     * `/inbox`-sidans rubrik — platsen heter *Inbox* överallt ([[ADR-0054
     * Inboxen]] § 7), och raden för en inboxfil säger det ordet i stället för
     * ett containernamn den inte får se. Det står i BÅDE item- och
     * containerkolumnen, för en inboxfil har ingen av dem.
     *
     * **De två tomma lägena sägs åtskilda**, som på fliken: en lista som blev
     * tom av ett filter svarar på FRÅGAN, en tom lista på innehållet (issue 73
     * § Beslut 6). Ingen av dem nämner ett tal.
     */
    'documents' => [
        'title' => 'Documents',
        'heading' => 'Documents',
        'empty' => 'No files here.',
        'empty_filtered' => 'No files match the filter.',
        'inbox' => 'Inbox',
        'previous' => 'Previous',
        'next' => 'Next',
        'page' => 'Page :page of :last',

        // Tabellens sex kolumner. `filename` är *File* och inte flikens fyra
        // mockup-typer ([[ADR-0050 Desktopdesignen]] § 12): kolumnen bär
        // filens namn, och typen är sin egen kolumn intill.
        'filename' => 'File',
        'type' => 'Type',
        'item' => 'Item',
        'container' => 'Container',
        'uploaded' => 'Uploaded',
        'size' => 'Size',

        // Filterkolumnen (Beslut 3): rubriken, rensningen och de två
        // gruppernas namn. Gruppnamnen är kolumnernas ord (`type`,
        // `container`) — samma fråga, samma ord.
        'filter_heading' => 'Filter',
        'filter_clear_all' => 'Clear all',

        // Sorteringen i verktygsraden. Samma fyra lägen som fliken.
        'sort_label' => 'Sort',
        'sort_newest' => 'Newest first',
        'sort_oldest' => 'Oldest first',
        'sort_name' => 'Name',
        'sort_size' => 'Size',
    ],

    /*
     * The global history — `GET /history`, see M30 · issue 272 · [[ADR-0043
     * Tre loggar]] § Händelseloggen and App\Http\Controllers\HistoryController.
     *
     * The page is the container's history tab over the whole account, so it
     * borrows the tab's words: the day headings, the two empty states, the
     * charts and the filter field all come from `audit.history.*`, and only
     * the page's own title and heading live here. The two are separate keys
     * and not `audit.history.title`: the tab's title names the TAB, this one
     * names the PAGE — same split as `documents.title` against the container's
     * documents tab (`container.documents.title`).
     */
    'history' => [
        'title' => 'History',
        'heading' => 'History',

        /*
         * The actor line, when an agent acted for the person (issue 428 ·
         * [[ADR-0087 MCP-server för agenter]] Riktning 3 och 8). The row's
         * sentence opens with `:user`, and these two keys fill that slot with
         * the person AND the agent: *Anna via Claude created the item*. A row
         * without an agent keeps the plain name and never meets these keys.
         *
         * `actor_via_removed_agent` is the third state in
         * App\Actions\Audit\PresentAuditEvents: the row carries an `agent_id`
         * but the agent row is gone, so there is no name to print. Saying
         * only *Anna* would claim she did it herself, which is exactly what
         * the agent mark exists to prevent — hence a phrase and not a blank.
         *
         * `agent_badge` is the word on the mark beside the actor, and it is
         * a NOUN and not a sentence: the badge names who acted, the sentence
         * says what happened.
         */
        'row' => [
            'actor_via_agent' => ':user via :agent',
            'actor_via_removed_agent' => ':user via a removed agent',
            'agent_badge' => 'Agent',
        ],
    ],

    'auth' => [
        'login' => [
            'title' => 'Log in',
            'heading' => 'Welcome back',
            'subheading' => 'Log in to your account to continue.',
            'forgot' => 'Forgot your password?',
            'no_account' => 'Don\'t have an account?',
            'submit' => 'Log in',
            // Issue 550 · the passkey button on /login, see [[ADR-0105 Passkeys]] § 2.
            'passkey' => 'Sign in with passkey',
            'passkey_failed' => 'That passkey could not be used.',

            // M126 · 623 · rutan *Remember me*, se [[ADR-0116 Känd
            // webbläsare och Kom ihåg mig]] § 4. Samma text på /login, på
            // bekräftelsesidan och på kodsidan.
            'remember' => 'Remember me',

            // Issue 263 · den privata betan, se [[ADR-0055 Inbjudningskoder
            // och stängd registrering]] § 1. Rubriken ritas bara i läget
            // `invite_only`; i läget `open` finns ingen grind att förklara.
            'beta_heading' => 'Private beta · Invite only',
        ],

        /*
         * Vänsterhalvan och raden överst på `/login` och `/register`, M190 ·
         * [[ADR-0137 Vägen in]] § 5. Fotot och de fyra argumenten är borta.
         */
        'shell' => [
            'back' => 'Back to the front page',
            'back_short' => 'Back',
            'login_heading' => 'Welcome back.',
            'login_subheading' => 'Everything is where you left it.',
            'register_heading' => 'Start with one thing.',
            'register_subheading' => 'The rest will follow.',
        ],

        /*
         * M190 · Vägen in, [[ADR-0137 Vägen in]] § 2. Stegen överst på
         * registreringens sidor och sidorna efter formuläret.
         */
        'steps' => [
            'label' => 'Steps',
            'account' => 'Account',
            'email' => 'Email',
            'first' => 'First thing',
        ],

        'confirm' => [
            'shell_heading' => 'Your place is ready.',
            'shell_subheading' => 'One click and you are in.',
            'heading' => 'Check your email',
            'body' => 'We have sent an email to :email. Click the button in it and you are in.',
            'code' => 'Reading it on another device? Type the code from the email.',
            'submit' => 'Confirm',
            'code_wrong' => 'That code is not right.',
            'code_locked' => 'Too many tries. Send a new email and use the code in it.',
            'missing_heading' => 'Nothing there?',
            'missing_body' => 'Check that the address above is right, and look in the spam folder.',
            'change' => 'Change address',
            'resend' => 'Send it again',
            'resent' => 'Sent. Use the newest email.',
            'wait' => 'Wait a minute before you send it again.',
            'no_more' => 'No more emails can be sent. Start again with Change address.',
            'link_heading' => 'Confirm your email',
            'link_submit' => 'Confirm and continue',
            'invalid_heading' => 'This link no longer works',
            'invalid_body' => 'It may be more than an hour old, or already used.',
            'again' => 'Start again',
        ],

        'landing' => [
            'links' => [
                'about' => 'About Mimers',
                'privacy' => 'Privacy policy',
                'terms' => 'Terms of use',
                'security' => 'Security',
                'refund_policy' => 'Refund policy',
                'contact' => 'Contact',
                'help' => 'Help',
                'changelog' => "What's new",
            ],
        ],

        'code' => [
            'label' => 'One-time code or recovery code',
        ],

        'register' => [
            'title' => 'Create an account',
            'heading' => 'Create your free account',
            'intro' => 'Room for your first container, with reminders and export. No card needed.',
            'voucher_toggle' => 'I have an invite code',
            'submit' => 'Continue',
            'link' => 'Create an account',
            'password_hint' => 'At least eight characters.',
            'login' => 'Already have an account? Log in',

            // Issue 1691 · M91. Länkarna skrivs [text](url) och ritas av Register.vue.
            'terms' => 'I am 18 or older and accept the [Terms of Use](/terms). I have read the [Privacy Policy](/privacy).',
            'terms_required' => 'Confirm that you are 18 or older and accept the Terms.',

            /*
             * Issue 263 · inbjudningskoden, se [[ADR-0055 Inbjudningskoder
             * och stängd registrering]] § 2, § 3 och § 8.
             *
             * Fältet har tre ansikten och orden följer dem: koden KRÄVS i
             * `invite_only` utan inbjudan, är FRIVILLIG i `open`, och
             * behövs inte alls när sessionen bär en inbjudan. Den sista
             * raden förklarar varför fältet då står tomt utan att vara fel.
             */
            'voucher_code' => 'Invite code',
            'voucher_code_optional' => 'Invite code (optional)',
            'voucher_help' => 'You need an invite code during the private beta.',
            'via_invitation' => 'You\'re joining through an invitation — no code needed.',
        ],

        'magic_link' => [
            'title' => 'Log in with a link',
            'heading' => 'Log in with a link',
            'link' => 'Log in with a link',
            'intro' => 'We will send a login link to your email address. The link can be used once and is valid for fifteen minutes.',
            'submit' => 'Send the link',
            'login' => 'Back to the login',

            // Steg två, se issue 80 § Beslut 2 och
            // resources/js/pages/Auth/MagicLinkCode.vue — samma nycklar som
            // lang/sv/ui.php.
            'code' => [
                'title' => 'Enter your code',
                'heading' => 'Enter your code',
                'intro' => 'The link has been used. Enter the code from your authenticator app, or a recovery code, to log in.',
                'submit' => 'Log in',
            ],
            'request_again' => 'Ask for a new link',
            'confirm_heading' => 'Log in to Mimers',
            'confirm_body' => 'You are about to log in as :email.',
            'confirm_submit' => 'Log in',
        ],

        'verify' => [
            'title' => 'Verify your email address',
            'heading' => 'Verify your email address',
            'banner' => 'Your email address is not verified yet.',
            'body' => 'We have sent an email with a verification link to your address. Click the link in the email to confirm it. Can\'t find it? Check your spam folder or send it again.',
            'send' => 'Resend the verification email',
            'send_again' => 'Send again',
        ],

        'logout' => 'Log out',
    ],

    /*
     * M190 · issue 875 · [[ADR-0137 Vägen in]] § 4: /start, the first
     * container. `things` are the choices; the word is also what `kind` is
     * saved as, in the user's language.
     */
    'start' => [
        'title' => 'Your first container',
        'shell_heading' => 'A place of its own.',
        'shell_subheading' => 'Now give it something to remember.',
        'heading' => 'What do you want to keep track of first?',
        'body' => 'Pick one and give it a name.',
        'name' => 'Name',
        'submit' => 'Add it to Mimers',
        'skip' => 'Skip and look around',
        'discount_saved' => 'Your discount code is saved.',
        'discount_link' => 'See the discounted price',
        'things' => [
            'home' => 'Home',
            'car' => 'Car',
            'boat' => 'Boat',
            'pet' => 'Pet',
            'project' => 'Project',
            'other' => 'Something else',
        ],
    ],

    'form' => [
        'name' => 'Name',
        'email' => 'Email',
        'password' => 'Password',
    ],

    /*
     * The types an own field can have, see issue 419 ·
     * [[ADR-0089 Egna fält på items]] § Riktning 1. The three values are
     * `ItemField::TYPES` and come to the client as a prop from the
     * controller; these keys are only the words on screen. The type is the
     * system's and the heading is the user's, so a type has a translation
     * while a field's label never does.
     */
    'field' => [
        'type' => [
            'text' => 'Text',
            'number' => 'Number',
            'date' => 'Date',
            'boolean' => 'Checkbox',
            // Issue 618 · [[ADR-0115 Seriefält]] § 4: a series of measurements.
            'series' => 'Series',
        ],
        // A yes/no field is always shown; no row means No (ADR-0099).
        'value' => [
            'yes' => 'Yes',
            'no' => 'No',
        ],
    ],

    /*
     * M119 · Mejlets landningssida för en betrodd kontakt (issue 588 ·
     * [[ADR-0112 Konto efter dödsfall]] § 2) och
     * resources/js/pages/TrustedContacts/Invitations/Show.vue.
     *
     * Sidan visar vems kontakt mottagaren blir innan hon accepterar.
     * `mismatch` säger INTE vilken adress inbjudan gäller — samma regel som
     * för containerinbjudan.
     */
    'trusted_contacts' => [
        'invitation' => [
            'title' => 'Trusted contact invitation',
            'heading' => 'Trusted contact invitation',
            'intro' => ':owner has named you as their trusted contact for :account.',
            'permission_transfer' => 'If you accept, you can later ask to take over the containers.',
            'permission_read' => 'If you accept, you can later ask to read the containers.',
            'scope_all' => 'The invitation covers all containers in the account, except the inbox.',
            'scope_selected' => 'The invitation covers: :containers.',
            'wait_days' => 'A request can take effect no earlier than :days days after it is made.',
            'accept' => 'Accept',
            'decline' => 'Decline',
            'unverified' => 'Verify your email address before you accept the invitation. You can still decline it.',
            'mismatch' => 'This invitation was sent to another email address. Log in with that account to answer it.',
            'unavailable' => 'The invitation is no longer valid.',
            'home' => 'Back to the start page',
        ],
    ],

    /*
     * M177 · Pro+ Familj (issue 794 · [[ADR-0128 Pro+ Familj]] § Utformat av
     * Claude) och resources/js/pages/Family/Invitations/Show.vue. Sidan
     * visar vem som bjuder in och vad inbjudan innebär innan mottagaren
     * accepterar eller avböjer.
     */
    'family' => [
        /*
         * M177 · Pro+ Familj (issue 796 · [[ADR-0128 Pro+ Familj]] § Beslut)
         * och resources/js/pages/Settings/Family.vue. Vyn har tre lägen:
         * betalarens, medlemmens och förklaringen för Free och Pro. Inga tal
         * står i vyn; taket och potten kommer från servern och bytena är
         * formaterade där (Beslut 5).
         */
        'title' => 'Family plan',
        'heading' => 'Family plan',
        'intro' => 'Share your Pro+ plan with your family. Everyone keeps their own account, and the storage is shared.',

        /*
         * Takvalen byggs av servern (FamilyController::capOptions()), så bara
         * ordet för det obegränsade valet står här.
         */
        'cap' => [
            'label' => 'Storage limit',
            'none' => 'No limit',
        ],

        'pool' => [
            'heading' => 'Shared storage',
        ],

        'payer' => [
            'members_heading' => 'Members',
            'members_empty' => 'No one has joined the family yet.',
            'used' => 'Used: :used',
            'remove' => 'Remove',
            'remove_heading' => 'Remove :name from the family?',
            'remove_body' => 'The account goes to the Free plan. Everything in their account stays there.',
            'remove_confirm' => 'Remove',
            'invitations_heading' => 'Pending invitations',
            'invitations_empty' => 'No pending invitations.',
            'invitation_expires' => 'Expires :date',
            'cancel_invitation' => 'Cancel invitation',
            'invite_heading' => 'Invite a family member',
            'email_label' => 'Email address',
            'invite_submit' => 'Send invitation',
            'limit_reached' => 'The family has the maximum number of members and pending invitations.',
        ],

        'member' => [
            'payer_label' => 'Payer',
            'cap_label' => 'Your storage limit',
            'leave' => 'Leave family',
            'leave_heading' => 'Leave the family?',
            'leave_body' => 'Your account goes to the Free plan, or back to your own subscription if you have one.',
            'leave_confirm' => 'Leave family',
        ],

        'none' => [
            'explanation' => 'Pro+ can be shared with family members. Everyone keeps their own account, and the family shares the storage.',
        ],

        'invitation' => [
            'title' => 'Family invitation',
            'heading' => 'Family invitation',
            'intro' => ':inviter has invited you to the family plan for :account.',
            'keeps_account' => 'You keep your own account, and nothing in it is shared with the family.',
            'cap' => 'The payer has set a storage limit of :cap for your account.',
            'accept' => 'Accept',
            'decline' => 'Decline',
            'unverified' => 'Verify your email address before you accept the invitation. You can still decline it.',
            'unavailable' => 'The invitation is no longer valid.',
            'home' => 'Back to the start page',
        ],
    ],

    /*
     * M119 · Beslutsidan bakom mejlets signerade länk (issue 589 ·
     * [[ADR-0112 Konto efter dödsfall]] § 3) och
     * resources/js/pages/TrustedContacts/Decision.vue.
     */
    'trusted_contact_requests' => [
        'title' => 'Access request',
        'heading' => 'A trusted contact has asked for access',
        'intro' => ':contact has asked for access to the containers in :account. The request takes effect when the waiting time runs out, unless the account is used before then.',
        'permission_transfer' => 'The request is to take over ownership of the containers.',
        'permission_read' => 'The request is for read access to the containers.',
        'scope_all' => 'It covers all containers in the account, except the inbox.',
        'scope_selected' => 'It covers: :containers.',
        'wait_days' => 'Waiting time: :days days.',
        'due' => 'Takes effect on :date unless you answer or use the account before then.',
        'approve' => 'Approve',
        'reject' => 'Decline',
        'closed' => 'This request has already been answered or is no longer open.',
        'unavailable' => 'The request cannot be answered now.',
        'recorded_approve' => 'The request has been approved.',
        'recorded_reject' => 'The request has been declined.',
        'recorded_blocked' => 'The request was approved, but it is still waiting: there is not enough room in the contact\'s account.',
        'recorded_objection' => 'The request was approved, but an objection in an estate case stops it for now.',
        'recorded_held' => 'The request was approved, but it is still waiting: the contact\'s account cannot receive the container yet.',
        // Fynden i granskningen 2026-12-03: ett utfall som inte är ett ja får
        // aldrig läsas som ett. `unavailable` stänger raden på servern, så
        // kontakten kan göra en ny begäran när hindret är borta.
        'recorded_unavailable' => 'The request could not be carried out. The contact or the containers are no longer available.',
        'recorded_skipped' => 'The request is no longer open.',
        'home' => 'Back to the start page',
    ],

    // Issue 359: the link after a flash message, one per code that has an
    // address in FlashMessage's table.
    'flash_link' => [
        'inbox-task-captured' => 'Open Inbox',
    ],

    // Issue 2589 · ADR-0042 § Tillägg 2026-12-20: the action under a reply drawn
    // in place (SentNotice).
    'flash_action' => [
        'use_another_address' => 'Use another address',
        'start_over' => 'Start over',
    ],

    'flash' => [
        /*
         * Issue 620 · [[ADR-0115 Seriefält]] § 11. A value written in a
         * series answers `back()` with one of these; `field-point-updated`
         * is also what a NEW value at an existing time gets, because that
         * write replaces the value rather than adding a row.
         */
        'field-point-saved' => 'The value has been saved.',
        'field-point-updated' => 'The value has been updated.',
        'field-point-deleted' => 'The value has been deleted.',

        'trash-emptied' => 'The trash has been emptied.',
        'trash-emptied-partly' => 'Some things were kept because deletion is paused on the account.',
        'verification-link-sent' => 'A new verification email has been sent.',
        'magic-link-sent' => 'If the address exists with us, we have sent a link to it.',
        'totp-confirmed' => 'Two-factor authentication is on.',
        'totp-disabled' => 'Two-factor authentication is off.',
        // Issue 129: the same code whether a password was changed or set for
        // the first time — the user knows which of the two she did, and the
        // page she lands on shows which mode she is in.
        'password-changed' => 'Your password has been changed. Your other sessions have been signed out.',

        /*
         * Issue 140. Two codes and not one, of the same reason as the email
         * pair below: the two halves happen at different times.
         * `password-change-requested` is what the security page says right
         * after the form was sent — nothing has changed yet, the password is
         * only written when the link in the mail is opened — and
         * `password-changed` above is what it says when that link has been
         * opened.
         */
        'password-change-requested' => 'We have sent a confirmation link to your email address. Nothing changes until you open it.',

        /*
         * Issue 145. Two codes, one for the request and one
         * for the brake. `user-deletion-requested` is the security page right
         * after the form was sent — nothing is deleted yet, and the copy says
         * so, because a user who believes the form already deleted her would
         * close the mail and still be here. `user-deletion-blocked` is the
         * security page after a link was opened and something turned out to
         * be in the way: nothing was deleted, and the page below the message
         * shows exactly what it was. The receipt for a completed deletion is a
         * page of its own (`settings.security.deleted`).
         */
        'user-deletion-requested' => 'We have sent a confirmation link to your email address. Nothing is deleted until you open it.',
        'user-deletion-blocked' => 'Nothing was deleted — something is in the way. The page below shows what, and the link in the email still works for a while.',

        /*
         * Issue 130. Two codes and not one, because the two halves of the
         * exchange happen at different times and mean different things:
         * `email-change-requested` is what the profile page says right after
         * the form was sent (nothing has changed yet — the address is only
         * changed when the link in the mail is opened), and `email-changed` is
         * what the profile page says when that link has been opened.
         */
        'email-change-requested' => 'We have sent a confirmation link to the new address, and the old address has been told that a change was requested. Nothing changes until the link is opened.',
        'email-changed' => 'Your email address has been changed and verified.',

        'profile-updated' => 'Your profile has been saved.',
        'account-updated' => 'The account details have been saved.',

        /*
         * Issue 588 · betrodda kontakter. One code per half of the flow:
         * added/updated/removed are the owner's actions, the two invitation
         * codes are the contact's answer. The invitation mail is the
         * receipt the owner also gets; the flash is what the actor sees.
         */
        'trusted-contact-added' => 'The trusted contact has been added. The invitation has been emailed to the address.',
        'trusted-contact-updated' => 'The trusted contact has been updated.',
        'trusted-contact-removed' => 'The trusted contact has been removed.',
        'trusted-contact-invitation-accepted' => 'You are now a trusted contact. You can see whose contact you are under Settings → Security.',
        'trusted-contact-invitation-declined' => 'You have declined the invitation.',

        // Issue 794 · ADR-0128 Pro+ Familj: betalarens och medlemmens kvitton.
        'family-invitation-sent' => 'The invitation has been sent.',
        'family-invitation-revoked' => 'The invitation has been withdrawn.',
        'family-member-updated' => 'The member\'s storage limit has been saved.',
        'family-member-removed' => 'The member has been removed from the family.',
        'family-membership-left' => 'You have left the family.',
        'family-invitation-accepted' => 'You have joined the family.',
        'family-invitation-declined' => 'You have declined the invitation.',
        // Issue 589 · begäran och dess svar. Ett eget par för varje part: en
        // begäran som väntar är inte samma sak som en som verkställts.
        'trusted-contact-request-created' => 'The request has been sent. The account owner has been told, and the request takes effect when the waiting time runs out unless the account is used before then.',
        'trusted-contact-request-executed' => 'The request has been carried out.',
        'trusted-contact-request-blocked' => 'The request is still waiting: there is not enough room in your account. Free up space and try again.',
        'trusted-contact-request-rejected' => 'The request has been declined.',
        // Kontaktens väg (retry) och ägarens svar (decide) har egna besked
        // per utfall: "ditt konto" i en kvotmening är kontaktens, och en
        // invändning är inte en kvot. Att mappa allt annat än `executed` till
        // kvotstoppet gav ägaren en falsk mening.
        'trusted-contact-request-awaiting' => 'The account has been used since the request, so the owner has to approve it.',
        'trusted-contact-request-objection' => 'Your request is still waiting: an objection in an estate case stops it for now.',
        'trusted-contact-request-held' => 'Your request is still waiting: your account cannot receive the container yet. It is tried again automatically once that is resolved.',
        'trusted-contact-request-unavailable' => 'Your request could not be carried out. The account or the containers are no longer available.',
        'trusted-contact-request-not-open' => 'The request is no longer open.',
        'trusted-contact-request-approved-blocked' => 'The request was approved, but it is still waiting: there is not enough room in the contact\'s account.',
        'trusted-contact-request-approved-objection' => 'The request was approved, but an objection in an estate case stops it for now.',
        'trusted-contact-request-approved-held' => 'The request was approved, but it is still waiting: the contact\'s account cannot receive the container yet.',
        'trusted-contact-request-owner-unavailable' => 'The request could not be carried out. The contact or the containers are no longer available.',

        // Issue 380 · [[ADR-0076 Profilbilden]]. Two codes and not one:
        // setting and removing are two different things, and the removal is
        // NOT "deleted" — a profile picture never enters the trash, it is
        // purged at once (ADR-0076 § 2), so the sentence must not promise a
        // restore that does not exist.
        'avatar-updated' => 'Your profile picture has been saved.',
        'avatar-removed' => 'Your profile picture has been removed.',

        // Issue 382 · [[ADR-0076 Profilbilden]] § 7. The crop is a third
        // write path and says that the framing was saved — not that the
        // picture was changed, because it was not.
        'avatar-cropped' => 'The framing of your profile picture has been saved.',

        // Issue 434 · [[ADR-0090 Dashboardens hjälte]] § 2. The hero image is
        // its own picture with its own write paths, so it has its own three
        // receipts — the same three meanings as the profile picture's above.
        'hero-updated' => 'Your dashboard image has been saved.',
        'hero-removed' => 'Your dashboard image has been removed.',
        'hero-cropped' => 'The framing of your dashboard image has been saved.',

        // Issue 65a § Decision 6. Two codes and not one: the page has two
        // forms, and "saved" without saying what had been true but not an
        // answer to what happened.
        'notification-preferences-updated' => 'The notification settings have been saved.',
        'quiet-hours-updated' => 'The quiet hours have been saved.',
        'container-created' => 'The container has been created.',
        'container-updated' => 'The container has been saved.',
        // Issue 422 · templates. `template-applied` says that skipped fields
        // were skipped: the preview said which ones before the call, and the
        // receipt has to be true to the same rule.
        'template-saved' => 'The template has been saved.',
        'template-applied' => 'The template has been applied. Fields whose heading already existed were skipped.',
        'template-renamed' => 'The template has been renamed.',
        'template-deleted' => 'The template has been deleted.',
        // Issue 1254 · [[ADR-0078 Valutor ur ISO 4217]] § 4. The currency
        // selection saves on every change (#1245), so its own status line in
        // the section says what happened — this is the flash for a redirect
        // that lands anywhere else.
        'container-currencies-updated' => 'The currencies for costs have been saved.',
        'access-updated' => 'The access has been saved.',
        'access-revoked' => 'The access has been revoked.',
        // Issue 1529 (M75): the receipt after leaving a container.
        'container-left' => 'You have left the container.',
        'invitation-sent' => 'The invitation has been sent.',
        // Issue 430: the level of a waiting invitation was saved.
        'invitation-updated' => 'The invitation has been saved.',
        'invitation-revoked' => 'The invitation has been withdrawn.',
        'invitation-accepted' => 'The invitation has been accepted. The container is under Containers.',
        'invitation-rejected' => 'The invitation has been declined.',
        'category-created' => 'The category has been created.',
        'category-updated' => 'The category has been saved.',
        'category-deleted' => 'The category has been deleted.',
        'tag-created' => 'The tag has been created.',
        'tag-updated' => 'The tag has been saved.',
        'tag-deleted' => 'The tag has been deleted.',
        'item-created' => 'The item has been created.',
        'item-updated' => 'The item has been saved.',
        // Issue 413 · [[ADR-0088 Versionshistorik för items]] Riktning 5. The
        // receipt after a version was restored. The fields that were skipped
        // are listed by the History tab itself, because a flash code carries
        // no parameters.
        'item-version-restored' => 'The version has been restored.',
        'item-deleted' => 'The item is in the trash. It can be restored within 30 days.',
        'item-link-created' => 'The relation has been created.',
        'item-moved' => 'The item has been moved.',
        // Unlinking removes the connection and nothing else — the row is
        // deleted hard (issue 14 decision 10), but both items remain.
        'item-link-removed' => 'The link is gone. Both items remain.',

        // Issue 105. The star in the item's head is the only surface, and the
        // two codes say what happened to the MARKING — never that the item
        // changed. A favourite is a fact about the relationship between a
        // user and an item ([[ADR-0042 Designsystemet]] § Konsekvenser), so
        // the sentence says *favourite* and nothing about the item itself.
        'favorite-added' => 'The item is one of your favourites.',
        'favorite-removed' => 'The item is no longer one of your favourites.',

        // Issue 60 decision 9. The attachment is soft-deleted — `deleted_at`
        // is set and the bytes stay until the trash purges them (ADR-0008) —
        // so the sentence says the trash and the 30 days, never "deleted".
        'attachment-uploaded' => 'The attachment has been uploaded.',
        'attachment-deleted' => 'The attachment is in the trash. It can be restored within 30 days.',

        // Issue 242 · [[ADR-0053 Flytt och kopiering]]. A move keeps the same
        // row and a copy makes a new one, but both leave a file where the user
        // asked for it — the confirmation says what happened, not which of the
        // two the database did.
        'attachment-moved' => 'The attachment has been moved.',
        'attachment-copied' => 'The attachment has been copied.',

        // Issue 159 · [[ADR-0047 Containerns bild]]. Two codes and not one:
        // setting and removing are two different things, and the removal is
        // NOT "deleted" — a container image never enters the trash, it is
        // purged at once (ADR-0047 § Beslut, fjärde stycket), so the sentence
        // must not promise a restore that does not exist.
        'container-cover-updated' => 'The container image has been saved.',
        'container-cover-removed' => 'The container image has been removed.',

        // Issue 67a decision 1. Three codes and not one: the three buttons do
        // three different things, and "saved" without saying what would have
        // been true but not an answer to what happened. `loan-deleted` says the
        // ROW is gone and never that the thing is back — the row is
        // soft-deleted and does not enter the trash (issue 76 decision 3), so
        // the sentence promises no restore.
        'loan-created' => 'The loan has been registered.',
        'loan-updated' => 'The loan has been saved.',
        'loan-deleted' => 'The loan row is gone.',

        // Issue 168 decision 2. Three codes and not one, for the same reason as
        // the loan's three: registering, changing and removing are three
        // different things. `cost-deleted` says the ROW is gone and never that
        // the money came back — the row is soft-deleted and does not enter the
        // trash (issue 45a decision 9), so the sentence promises no restore.
        'cost-created' => 'The cost has been registered.',
        'cost-updated' => 'The cost has been saved.',
        'cost-deleted' => 'The cost row is gone.',

        // Issue 62a decision 7. ONE code for all four types: the restore takes
        // `type` in the body and shares one list, so the view has no reason to
        // know which of them just came back — but the sentence says content,
        // not item (same reason as issue 20a decision 1).
        'trash-restored' => 'The content has been restored.',

        // Issue 62b decisions 5 and 6. The deletion lands on the container list —
        // and the sentence points at the trash, where the link sits right
        // below. The restore says the container is back; it does NOT become
        // active on its own, because choosing a container is the user's action.
        'container-trashed' => 'The container is in the trash.',
        'container-restored' => 'The container has been restored.',

        // Issue 63a decisions 6 and 8. The pause is the same write as a
        // changed title and therefore gets its own sentence: "saved" would
        // have been true but would not have answered what happened.
        // `schedule-deleted` mentions neither the trash nor 30 days — the
        // schedule cannot be restored from a view (issue 20a decision 3), and
        // a restore that does not exist must not be promised in a flash.
        'schedule-created' => 'The task has been created.',
        'schedule-updated' => 'The task has been saved.',
        'schedule-paused' => 'The task is paused. It opens no new occurrences until you resume it.',
        'schedule-resumed' => 'The task is active again.',
        'schedule-deleted' => 'The task has been removed.',

        // Issue 240 · [[ADR-0053 Flytt och kopiering]] § 6. The move keeps the
        // row and its whole history — the occurrences follow the task — so the
        // confirmation says what happened to the task, not to the item it left.
        'schedule-moved' => 'The task has been moved.',

        // Issue 244 · [[ADR-0054 Inboxen]] § 6. One code per action and not a
        // shared "saved": *Back to Inbox* puts the row back in the queue (and
        // nulls its list), while processing gives it a place, a list and
        // maybe a date. `schedule-in-inbox` says the inbox, not "moved",
        // because the target is not the user's to choose.
        'schedule-in-inbox' => 'The task is back in the inbox.',
        'attachment-in-inbox' => 'The attachment is back in the inbox.',
        'schedule-processed' => 'The task has been processed.',

        // M27 · issue 245. The three writes on `/inbox` get one sentence each,
        // for the same reason as the loan's and the cost's three: catching a
        // task, catching files and moving files out are three different
        // things, and "saved" would answer none of them. The keys sit here
        // under `flash` and not under `inbox` because FlashMessage reads
        // `flash.<code>` and nothing else (issue 51 decision 5) — the copy is
        // the mechanism's, not the page's.
        'inbox-task-captured' => 'The task is in your inbox.',
        'inbox-files-captured' => 'The files are in your inbox.',
        'inbox-attachments-processed' => 'The files have been moved.',

        // M28 · issue 775. The deletion on `/inbox` gets its own sentences and
        // NOT `attachment-deleted`, which promises the trash can be emptied
        // back within 30 days. That promise does not hold here: the inbox
        // container is on no trash page, so a file deleted from the inbox
        // cannot be restored in the web (ADR-0054 § 2 and Beslut 4). Saying
        // "it is in the trash" is true; saying "you can get it back" would not
        // be. A task uses `schedule-deleted` — that sentence promises nothing
        // to restore, and the task's own page says the same thing.
        'inbox-attachment-deleted' => 'The file is in the trash.',
        'inbox-attachments-deleted' => 'The files are in the trash.',

        // Issue 63b decisions 5 and 8. Checking off and skipping get one
        // sentence each: they close the same row but say different things
        // about the work, and a shared "the occurrence is closed" would make
        // the log unreadable.
        'occurrence-completed' => 'The task has been checked off.',
        'occurrence-skipped' => 'The task was skipped and saved as such — not as done.',
        'occurrence-reopened' => 'The task is open again.',

        // Issue 63c decision 7. `removed` says that nothing else disappeared:
        // the row is hard-deleted (issue 23 decision 7) and what is lost is the
        // link — both schedules and both occurrences remain.
        'schedule-dependency-created' => 'The dependency has been added.',
        'schedule-dependency-removed' => 'The dependency is gone. Both tasks remain.',
        'occurrence-dependency-created' => 'The exception has been added.',
        'occurrence-dependency-removed' => 'The exception is gone. Both tasks and both occurrences remain.',

        // Issue 65b decisions 2, 3 and 4. Creating a feed and an endpoint has
        // no code of its own: there the secret itself is the message, and a
        // "created" line above it would only repeat it. Revoking and the two
        // webhook writes get one sentence each — the one says the link is dead,
        // the other that the row was saved.
        'calendar-feed-revoked' => 'The calendar link has been revoked. It will stop updating in the calendar.',
        'webhook-updated' => 'The webhook has been saved.',
        'webhook-destroyed' => 'The webhook is gone. The secret that belonged to it is gone too.',

        // Issue 67b decisions 4 and 7. The first three belong to the sender —
        // she sends, withdraws, and learns that the recipient declined — and
        // the fourth to the recipient. `transfer-rejected` says what the
        // decision means for HER (the container is not hers), not what the server
        // did, and `transfer-accepted` says that the container is now in her list.
        'transfer-created' => 'The transfer has been sent. The recipient sees it under Ownership transfers.',
        'transfer-revoked' => 'The transfer has been withdrawn. The row stays in the history.',
        'transfer-accepted' => 'The container is yours. You will find it in the container list.',
        'transfer-rejected' => 'You have declined. The sender must send a new transfer if you change your mind.',

        // Issue 565: a row in the export list is the confirmation, so ordering
        // from the export page (and from the profile) flashes nothing. The one
        // exception is a pdf_binder ordered from the item page — that page has
        // no list, and the dialog shows that the pdf_binder is being created.
        'account-export-deleted' => 'The account export has been deleted.',
        'export-requested' => 'The export has been ordered. The bag is being packed and shows up here when it is done.',

        'session-expired' => 'Your session expired. Please try again.',
    ],

    'error' => [
        'title' => 'Error :status',
        '403' => 'You do not have access to this page.',
        '429' => 'Too many attempts. Wait a moment and try again.',
        '500' => 'Something went wrong on our side. Try again in a moment.',
        '503' => 'Mimers is busy right now. Try again in a minute.',
        '503_saved' => 'Nothing you have saved is lost.',
        '503_retry' => 'Try again',

        // Issue 2884 · [[ADR-0136 De öppna sidornas uttryck]] § Tillägg 2026-12-27.
        'not_found' => [
            'heading' => 'This page isn\'t in the inventory.',
            'guest_body' => 'We looked in the garage, the attic and the boat. Mimers keeps track of the things you own. This page was never one of them.',
            'body' => 'It may have been removed, or the link may be wrong.',
            'cta' => 'Get started for free',
            'home' => 'Start page',
            'pricing' => 'Pricing',
            'help' => 'Help',
        ],

        // Issue 2887 · objektets sida i webben, när objektet inte går att visa.
        'missing_item' => [
            'heading' => 'We can\'t find this item.',
            'body' => 'It no longer exists, or you don\'t have access to it.',
            'trashed_heading' => ':name is in the trash.',
            'trashed_body' => 'It was deleted on :date. Restore it and everything is back where it was.',
            'restore' => 'Restore',
            'to_container' => 'Go to :name',
            'to_dashboard' => 'Go to the dashboard',
        ],

        // Issue 2889 · containerns sida i webben, när containern inte går att visa.
        'missing_container' => [
            'heading' => 'We can\'t find this container.',
            'body' => 'It no longer exists, or you don\'t have access to it.',
            'trashed_heading' => ':name is in the trash.',
            'trashed_body' => 'It was deleted on :date. Restore it and the items in it come back too.',
            'restore' => 'Restore',
        ],

        'generic' => 'Something went wrong. Try again in a moment.',

        // Issue 1689 · ADR-0054 § 2: the inbox does not carry items, with or without a parent.
        'item' => [
            'inbox_not_allowed' => 'Items cannot be added to the inbox.',
        ],

        /*
         * M119 · De fem svar en betrodd kontakt kan få (issue 588 ·
         * [[ADR-0112 Konto efter dödsfall]] § 2). Koderna är stabila och
         * App\Support\Frontend\ApiErrorTranslator väljer meningen; webben ser
         * aldrig koden.
         */
        'trusted_contact' => [
            'limit_reached' => 'You already have the maximum number of trusted contacts. Remove one first.',
            'inbox_not_allowed' => 'The inbox cannot be part of a trusted contact\'s scope.',
            'invalid_container' => 'One of the chosen containers is no longer available. Choose again.',
            'transfer_conflict' => 'Another trusted contact already has the right to take over one of these containers. Remove that right first, or choose different containers.',
            'email_unverified' => 'Verify your email address before you accept the invitation.',
            'email_mismatch' => 'This invitation was sent to another email address. Log in with that account to answer it.',
            // Issue 589 · begäran och svaret.
            'two_factor_required' => 'Turn on two-factor authentication, or sign in with a passkey, before you ask for access.',
            'request_open' => 'A request from this contact is already waiting.',
            'two_factor_totp_required' => 'One of these containers requires an authenticator app. Turn on two-factor authentication with an authenticator app before you ask for access; a passkey is not enough here.',
            'request_cooldown' => 'The last request was declined. You can ask again after :available_at.',
            'request_not_open' => 'This request has already been answered or is no longer open.',
        ],

        /*
         * M177 · Pro+ Familj (issue 794 · [[ADR-0128 Pro+ Familj]]). Stabila
         * koder som App\Support\Frontend\ApiErrorTranslator väljer mening åt
         * på webben; `/api` svarar med koden själv.
         */
        'plan' => [
            'active_container_already_chosen' => 'You have already chosen your active container.',
            'active_container_not_needed' => 'Your plan has room for all your containers, so there is nothing to choose.',
        ],

        'family' => [
            'limit_reached' => 'The family already has the maximum number of members and pending invitations (:used of :limit). Remove a member or withdraw an invitation first.',
            'not_payer' => 'Only the account that pays for Pro+ can have a family. A member cannot invite anyone.',
            'invitation_invalid' => 'The invitation is no longer valid.',
            'already_member' => 'This account is already part of a family, or has family members of its own.',
            'email_unverified' => 'Verify your email address before you accept the invitation.',
            'cap_exceeded' => 'The storage limit can be at most :limit_bytes.',
        ],

        'rate_limit' => [
            'writes_exceeded' => "You're making changes faster than we allow. Try again in :seconds seconds.",
        ],

        'quota' => [
            'containers_exceeded' => 'The account has reached its limit for the number of containers (:used of :limit).',
            // Issue 55b decision 6: the two limits an invitation form can hit.
            'shared_users_exceeded' => 'The sharing has reached the account limit (:used of :limit).',
            'pending_invitations_exceeded' => 'The account has reached its limit for outstanding invitations (:used of :limit).',

            // Issue 60 decision 5: the two upload limits on the web.
            // :limit_bytes, :used_bytes and :file_bytes are formatted into
            // readable numbers by App\Support\Frontend\ApiErrorTranslator
            // (decision 6) — a limit of "5368709120" is not a limit anyone
            // understands. The sentences must use the numbers: a message that
            // throws away `data` is worse than the error code it replaced.
            'max_file_size_exceeded' => 'The file is too large. The limit is :limit_bytes, and this one is :file_bytes.',
            'storage_exceeded' => 'The storage is full. The account has :used_bytes of :limit_bytes, and the file is :file_bytes.',
            // Issue 1303: the same code when text is written (data carries
            // `added_bytes`, not `file_bytes`).
            'storage_exceeded_text' => 'The storage is full. The account has :used_bytes of :limit_bytes, and this change adds :added_bytes.',
            // ADR-0128 Pro+ Familj: the member's own cap, set by the family
            // payer. Same two forms as storage_exceeded.
            'family_cap_exceeded' => 'Your family payer has set a storage limit for this account. The account has :used_bytes of :limit_bytes, and the file is :file_bytes.',
            'family_cap_exceeded_text' => 'Your family payer has set a storage limit for this account. The account has :used_bytes of :limit_bytes, and this change adds :added_bytes.',
        ],

        // Issue 55a decision 9: PATCH on a revoked or expired row answers
        // `container_access.revoked` on /api and this sentence in the web.
        'container_access' => [
            'revoked' => 'The access has been revoked or has expired and cannot be changed.',
            'agent_level_too_high' => 'Agent access cannot be higher than the level of the access itself.',
        ],

        // Issue 159 · [[ADR-0047 Containerns bild]]. A container image is
        // always an image, and the refusal comes from
        // App\Actions\Attachment\StoreAttachment::handleForContainer() as
        // `attachment.not_image` — after the file is sniffed, never from the
        // filename. On the web it becomes a field error on `file` and this
        // sentence; the code itself never reaches a browser (ADR-0013).
        'attachment' => [
            'not_image' => 'That file is not an image. A container image must be a picture.',

            // Issue 242: a move whose target is the item the file is already
            // on. The picker will not offer it (issue 243), but the code is
            // reachable from a hand-made request and from /api (issue 247).
            'same_item' => 'The file is already on that item.',

            // Issue 244 · [[ADR-0054 Inboxen]] § 6: *Back to Inbox* on a file
            // that is already in the inbox. The action goes to the user's OWN
            // inbox and is never a choice in the picker, so the only way to
            // hit this is a hand-made request — or a second tap before the
            // page redrew.
            'already_in_inbox' => 'The file is already in the inbox.',

            // M27 · issue 245 · [[ADR-0054 Inboxen]] § 6: processing files
            // that do not all lie in the user's OWN inbox. One code for the
            // whole batch — a missing ULID, a file on a real item and a file
            // in someone else's inbox are the same answer, and the request is
            // refused whole: nothing is moved. The sentence says what the
            // action needs, not which file was wrong.
            'not_in_inbox' => 'Only files in your own inbox can be processed.',
        ],

        // Issue 380 · [[ADR-0076 Profilbilden]] § 3. A person without a
        // personal account has no quota to charge, so she cannot save a
        // profile picture — she keeps her initials and gets this sentence.
        // The code is `avatar.no_personal_account`; on the web it becomes a
        // field error on `file`, on /api it stays a code.
        'avatar' => [
            'no_personal_account' => 'A profile picture needs a personal account, and you do not have one.',
        ],

        // Issue 62a decision 7: `RestoreContent` throws `trash.parent_deleted`
        // when the parent is still in the trash — an attachment whose item is
        // deleted, or a subcategory whose parent is. On the web the code
        // becomes this sentence in a box above the list, never a JSON body.
        'trash' => [
            'parent_deleted' => 'It cannot be restored: what the content belongs to is still in the trash. Restore that first.',
            'legal_hold' => 'The trash cannot be emptied right now.',
            'deceased_paused' => 'The trash cannot be emptied right now.',
        ],

        // Issue 1060: the storage view deletes for good, so a legal hold stops
        // it. The sentence is deliberately empty of reasons — a hold must not
        // be revealed.
        'storage' => [
            'legal_hold' => 'Attachments cannot be deleted right now.',
        ],

        // Issue 55b: the invitation error codes. Never a raw JSON body in a
        // browser, same rule as issue 54 decision 4.
        'invitation' => [
            'agent_level_too_high' => 'Agent access cannot be higher than the level the invitation gives.',
            'already_pending' => 'This address already has an invitation waiting for an answer.',
            'not_pending' => 'The invitation has already been answered and cannot be withdrawn.',
            'expired' => 'The invitation has expired.',
            'email_mismatch' => 'The invitation is for a different email address than the one you are signed in with.',
            'email_not_verified' => 'Verify your email address first, then try again.',
        ],

        // The category error codes, see issue 56a decision 4. The three
        // belong to a MOVE and land on the `parent` field. The two deletion
        // codes — `has_children` and `has_items` — were retired by issue 150:
        // a category is deleted with its whole subtree after a question in
        // the view, so there is no refusal left to translate.
        /*
         * The own-field error codes, see M68 · issue 417 and 418 ·
         * [[ADR-0089 Egna fält på items]] § Riktning 3 och 4, and issue 419,
         * which puts them on screen. App\Actions\Field\FieldRules throws
         * them as App\Exceptions\Api\ApiException, and
         * App\Support\Frontend\ApiErrorTranslator turns the code into the
         * sentence below on the web — never a raw JSON body
         * ([[ADR-0020 Plattformsidentitet och frontendgräns]] § Konsekvenser).
         *
         * `limit_reached` carries `limit` and `scope` in `data`; the sentence
         * uses the number and says nothing about the scope, because the page
         * the user stands on already shows which of the two lists she filled
         * (the container's or the item's own). `label_taken` names the
         * heading she typed, so the row she has to change is unambiguous.
         *
         * `not_applicable` never reaches this block: it is a validation
         * message from App\Actions\Field\FieldAppliesToItem and lives in
         * lang/en/validation.php. On `/api` it is `field.not_applicable`,
         * see App\Support\Api\ValidationErrorMapper.
         */
        'field' => [
            'limit_reached' => 'No more fields can be added: the limit is :limit.',
            'label_taken' => 'A field called “:label” already exists.',
            'type_locked' => 'The type cannot be changed: the field already has values.',

            // Issue 618 · [[ADR-0115 Seriefält]] § 11. The item form never
            // writes a series; the values go through the series' own
            // endpoint. The code is reachable from /api and from a tab that
            // still has the old form open.
            'series_points_only' => 'A series is filled in through its own values, not in this form.',
            // Moving a value onto a time that already has one.
            'point_time_taken' => 'There is already a value at that time.',
        ],

        'category' => [
            'max_depth_exceeded' => 'A category can be at most :max_depth levels deep.',
            'cycle' => 'A category cannot be moved into itself or into one of its own subcategories.',
            'parent_not_in_container' => 'The chosen parent category is not in this container.',
        ],

        /*
         * Issue 422 · the two errors a template can meet on the web, thrown
         * by App\Actions\Template\SaveContainerTemplate and ApplyTemplate and
         * turned into a field error by
         * App\Http\Controllers\ContainerTemplateController.
         *
         * `limit_reached` is the account's 50-template ceiling; the sentence
         * uses the number so the reader knows what she has hit.
         * `max_categories_exceeded` is the total category-node ceiling in one
         * template — nothing is written when it fires.
         */
        'template' => [
            'limit_reached' => 'The account has reached its limit of :limit templates.',
            'max_categories_exceeded' => 'The template has more categories than the limit of :limit.',
        ],

        // The relation form's four domain errors, see issue 58 decision 6.
        // They arrive as App\Exceptions\Api\ApiException from
        // App\Actions\Item\LinkItems and become field errors in
        // App\Http\Controllers\ItemLinkController — never a raw JSON body in
        // the middle of a page.
        //
        // `self`, `cross_container` and `pair_exists` belong to the `item`
        // field (which item was chosen), `cycle` to `relation` (which
        // direction was chosen). `pair_exists` carries the existing relation
        // in `data.relation` and the sentence MUST say it — the words below
        // are the code turned into an adjective, and a message that throws
        // `data` away is worse than the error code it replaced.
        'item_link' => [
            'self' => 'An item cannot be linked to itself.',
            'cross_container' => 'Relations only go between items in the same container.',
            'pair_exists' => 'The two are already linked: the counterpart is :relation.',
            'relation_word' => [
                'parent' => 'a parent',
                'child' => 'a child',
                'related' => 'a related item',
            ],
            'cycle' => 'That direction would make a circle: this item is already above the counterpart, directly or through other items.',
        ],

        // The move's six domain errors, see issue 344 and ADR-0069 decision
        // 5. They become field errors on `to_parent` in
        // App\Http\Controllers\ItemMoveController.
        'item_move' => [
            'from_parent_required' => 'This item has more than one parent. Choose which placement to move.',
            'not_a_parent' => 'The chosen placement is not a parent of this item.',
            'same_parent' => 'The item is already there.',
            'cycle' => 'An item cannot be moved into itself or into one of its own descendants.',
            'already_child' => 'The item is already under that item, as another placement. Remove the placement on the relations tab instead.',
            'pair_exists' => 'The item and the new parent already have another relation. Remove it first.',
        ],

        // The loan domain error on the web, see issue 67a decision 6 and issue
        // 76 decision 4. The code comes from App\Exceptions\Api\ApiException
        // and `data.loan` carries the ULID of the blocking row — it is kept for
        // the client, but the sentence is the user's.
        'loan' => [
            'already_open' => 'The item is already lent out. Register the return first.',
        ],

        // The cost codes, see issue 168. They come from
        // App\Support\Transaction\MinorUnits as App\Exceptions\Api\ApiException and
        // become a field error on `amount` in
        // App\Http\Controllers\ItemTransactionController — never a raw JSON body in
        // the middle of a page (same rule as issue 54 decision 4).
        //
        // Two sentences and not one: the client cannot mark the right field or
        // phrase the message without knowing which limit was hit, which is
        // exactly why the codes carry `data` (issue 45a decision 5).
        // `amount_format_invalid` is the web's own rejection when the field
        // does not match the user's number format (issue 615 · [[ADR-0114
        // Format för tal och datum]] § 6). `:example` is 1200,50 written in
        // that format by `formatAmountExample()` in useFormat.js — the
        // sentence stays here, the number is formatted, never typed.
        // `amount_invalid` stays as it is for the server, REST and MCP, which
        // accept both a dot and a comma.
        'cost' => [
            'amount_invalid' => 'The amount is not a number. Write it as 1200.50 or 1200,50.',
            'amount_format_invalid' => 'The amount doesn\'t match your number format. Write it as :example.',
            'amount_decimals' => 'The amount has too many decimals for :currency, which has at most :max_decimals.',
        ],

        // The container's currency selection, see issue 1254 · [[ADR-0078
        // Valutor ur ISO 4217]] § 4. The code is `currency.not_allowed` and
        // `:allowed` is the list the container accepts, standard currency
        // included. The sentence is the field error the web form shows on
        // `currency`; `/api` keeps the code and the data, as always
        // ([[ADR-0013 Språk och i18n]]).
        'currency' => [
            'not_allowed' => 'This container doesn\'t use :currency. Choose one of: :allowed.',
        ],

        // The export's only domain error on the web, see issue 67c decision 4.
        // `export.already_running` carries the ULID of the running row in
        // `data.export` — it is kept for an API client, but the sentence is
        // the user's and a ULID tells her nothing. What she needs to know is
        // that a bag is already being packed and WHERE it is: the row sits in
        // the list just below the button, with the status "the bag is being
        // packed". The same trade-off `error.loan.already_open` made in 67a.
        'export' => [
            'already_running' => 'An export is already being packed. It is in the list below — wait until it is done.',
            // Issue 1564: a row that is being packed cannot be deleted — the
            // job writes the file after us.
            'still_running' => 'The export is still being packed. Wait until it is done, then delete it.',
        ],

        // Issue 1702 · [[ADR-0098 Kontoexporten]]. `in_progress` is a 409 on
        // /api; on the web the sentence becomes the form error on `export`.
        'account_export' => [
            'in_progress' => 'An account export is already being packed. It is in the list below — wait until it is done.',
            'no_account' => 'You have no personal account to export.',
            'too_many_requests' => 'You can order three account exports per day. Try again tomorrow.',
        ],

        // Issue 450 · [[ADR-0092 Tvåfaktor som krav för delade containrar]].
        'two_factor' => [
            'owner_not_enrolled' => 'Set up two-factor authentication yourself before you require it from others.',
            'required_by_sharing' => 'Two-factor authentication is required for the people you share with, so you cannot turn it off. Remove the requirement first.',
            'last_strong_method' => 'You require two-factor authentication or a passkey from the people you share with, so you cannot remove your last one. Remove the requirement first.',
        ],

        // The ownership transfer's domain errors on the web, see issue 67b
        // decisions 3, 4, 6 and 9.
        //
        // **The branch is called `transfer`, not `ownership_transfer`**, even
        // though the sentences belong to the ownership transfer: the API's
        // error codes are `transfer.*` (39a and 39b), and
        // App\Support\Frontend\ApiErrorTranslator looks a code up by replacing
        // the first segment with `error.` — `transfer.expired` is looked up as
        // `error.transfer.expired`. An `error.ownership_transfer.expired` would
        // be a key nobody asks for, and every refused transfer would fall back
        // to `error.generic`.
        'transfer' => [
            'already_pending' => 'The container already has a transfer waiting for an answer. Withdraw it first if you want to change the recipient.',
            'not_pending' => 'The transfer has already been answered or withdrawn and cannot be changed.',
            'expired' => 'The transfer has expired. The sender must send a new one.',
            'account_frozen' => 'Your account is frozen and cannot receive a container right now.',
            'legal_hold' => 'The container cannot change owner right now.',
            'recipient_two_factor_required' => 'This container requires two-factor authentication. The new owner must set it up before the container can change owner.',
        ],

        // The close flow's domain errors on the web, see issue 63b decision 6.
        // They arrive as App\Exceptions\Api\ApiException from
        // App\Actions\Schedule\CloseOccurrence and become a form error on the
        // `occurrence` key — never a raw JSON body in the middle of a page.
        //
        // `blocked` is two keys, not one: `data.blocked_by` is a LIST, and
        // ApiErrorTranslator passes `data` straight into `trans()` as
        // replacements. The controller writes the leading sentence itself and
        // appends one `blocked_row` per blocker after it.
        'occurrence' => [
            'blocked' => 'This task cannot be checked off yet — these are not done:',
            'blocked_row' => '• :title — due :date',
            'not_open' => 'This occurrence is already closed and cannot be checked off again.',
            'not_completed' => 'Only a completed task can be reopened.',
            'next_started' => 'The next occurrence of this task has already been started or closed. Reopen that one first.',

            // Issue 63c decision 6: the three error codes of the occurrence
            // dependency, from App\Actions\Schedule\DependOccurrence. All land
            // on the `depends_on` field. The cycle sentence uses `data`: the
            // code carries the two ULIDs of the edge that was attempted, and
            // the sentence names them with their schedule titles.
            // Issue 244 · [[ADR-0054 Inboxen]] § 5: a list cannot be set on an
            // occurrence that lies in the inbox. The list is set when the task
            // is PROCESSED (App\Actions\Inbox\ProcessInboxTask), and the row's
            // picker is not drawn for an inbox row either (issue 244 § 6).
            'in_inbox' => 'This task is in the inbox. Process it to give it a list.',

            'dependency_self' => 'An occurrence cannot wait for itself.',
            'dependency_cycle' => 'This direction would create a circle: ":schedule" already waits for ":depends_on", directly or through other occurrences.',
            'dependency_not_in_container' => 'Dependencies only run between occurrences in the same container.',
        ],

        'schedule' => [
            'inactive' => 'The task is paused, and checking off would open a new occurrence on a task nobody wants occurrences on. Resume the task first.',

            // Issue 63c decision 6: the three error codes of the schedule
            // dependency, from App\Actions\Schedule\DependSchedule.
            'dependency_self' => 'A task cannot wait for itself.',
            'dependency_cycle' => 'This direction would create a circle: ":schedule" already waits for ":depends_on", directly or through other tasks.',
            'dependency_not_in_container' => 'Dependencies only run between tasks in the same container.',

            // Issue 240 · [[ADR-0053 Flytt och kopiering]] § 6. Dependencies are
            // written within one container, so a task that has any — on either
            // level and in either direction — cannot be moved to another one.
            // The move is refused, never silently stripped of its dependencies:
            // the user removes them first. The same error is also given by
            // *Back to Inbox* (App\Actions\Inbox\SendToInbox): the inbox is a
            // container too, so the wording names the action and not the target
            // (issue 269 § Beslut 2).
            'has_dependencies' => "Remove the task's dependencies before this action.",

            // Issue 240: a move whose target is the item the task is already
            // on. The picker will not offer it (issue 243), but the code is
            // reachable from a hand-made request and from /api (issue 247).
            'same_item' => 'The task is already on that item.',

            // Issue 244 · [[ADR-0054 Inboxen]] § 6. Only a task that lies in
            // the user's OWN inbox can be processed — the gate (`delete` on
            // the source) stops someone else's inbox with a 403, and this code
            // answers where the task actually lies.
            'not_in_inbox' => 'Only a task in your own inbox can be processed.',

            // Issue 244 · ADR-0054 § 6: *Back to Inbox* on a task that is
            // already there. The action goes to the user's own inbox and is
            // never a choice in the picker.
            'already_in_inbox' => 'The task is already in the inbox.',

            // Issue 244 · ADR-0054 § 6: processing a task whose target is an
            // inbox item. The picker (issue 242) never offers one, but the
            // code is reachable from a hand-made request and from /api
            // (issue 247).
            'not_a_valid_target' => 'Choose an item outside the inbox as the target.',

            // M149 · issue 693 · [[ADR-0123 Ansvarig för en uppgift]] § 5:
            // the person chosen as assignee does not reach the item on
            // `write`. The code is shared by create, change and processing,
            // and on the web it becomes a field error on `assignee`.
            'assignee_not_eligible' => "That person can't be assigned. They need edit access to the item.",
        ],

        // Issue 65b decision 5: the feature gate. `Entitlements::assertFeature()`
        // throws `plan.feature_unavailable` with the feature name in
        // `data.feature` — a CODE (`webhooks`), like `item_link.pair_exists`
        // carries one — and App\Http\Controllers\WebhookEndpointController
        // translates it in two steps: first to a name, then into the sentence.
        // The sentence is the same on the page and in the field error, because
        // it is written once and sent both as a prop and as an error.
        //
        // The plan is named because webhooks is the Pro feature: the server
        // answers which feature is missing, not which plan applies, and Pro is
        // the only plan that has it. If a second plan gets the feature, or a
        // second feature gets a web surface, this is where the sentence becomes
        // per-feature.
        'plan' => [
            // The sentence deliberately carries no link, also now that the plan page
            // exists (66a). The string is also delivered inside the API error envelope,
            // and markup in a translation string becomes either escaped text for an API
            // client or `v-html` in the view. If someone wants a link to the plan it is
            // a separate key and a separate link beside the error box in Webhooks.vue,
            // not an `<a>` in here.
            'feature_unavailable' => ':feature requires the Pro plan.',
            'feature_name' => [
                'webhooks' => 'Webhooks',
                // Issue 67b decision 3: the ownership transfer's web surface
                // reads the same gate, and `data.feature` is the code
                // `ownership_transfer`. The name lives here and not in a
                // sentence per surface — the question "which plan is needed"
                // is answered in one place.
                'ownership_transfer' => 'Ownership transfer',
                'pdf_binder' => 'PDF binder',
            ],
        ],

        // Issue 65b decision 7: the SSRF answer on the web. `UrlSafetyValidator`
        // answers `webhook.unsafe_url` with a REASON in `data.reason` — also a
        // code (`reserved_ip`, `invalid_scheme`, …) — and the controller
        // translates it in two steps just like above. The error lands on the
        // `url` field: it is about what the user typed, and the server's
        // sentence is what the user meets. The page runs no check of its own
        // for private ranges, `localhost` or metadata services.
        'webhook' => [
            'unsafe_url' => 'The address cannot be used: :reason.',

            'unsafe_reason' => [
                'unparseable_url' => 'it cannot be read as an address',
                'invalid_scheme' => 'it has to start with https://',
                'userinfo' => 'it must not carry a user name or password',
                'invalid_port' => 'the port is not allowed',
                'reserved_hostname' => 'it points at the server itself',
                'dns_lookup_failed' => 'the address cannot be looked up',
                'reserved_ip' => 'it points at a private network',
            ],
        ],
    ],

    'settings' => [
        'title' => 'Settings',

        // The group headings of the settings menu, see issue 861 ·
        // [[ADR-0135 Inställningarnas indelning]] § 1.
        'nav_groups' => [
            'you' => 'You',
            'account' => 'Account',
            'connections' => 'Connections',
        ],

        'nav' => [
            'profile' => 'Profile',
            // Issue 66a decision 1: the plan page sits after the profile,
            // which carries the account's name and currency since issue 398.
            'plan' => 'Plan',
            // Issue 66b decision 1: the storage page sits directly after the
            // plan — it is step 2 of the downgrade and the answer to the
            // plan's own prompt, and the plan page links here.
            'storage' => 'Storage',
            'notifications' => 'Notifications',
            // Issue 65b decision 1: the webhooks belong to the ACCOUNT and
            // therefore live among the settings, after the notifications — both
            // are about what leaves the system, but one is about the person and
            // the other about the account.
            'webhooks' => 'Webhooks',
            'agents' => 'Agents',
            'security' => 'Security',
            // Issue 422 · the account's templates — a container's categories
            // and fields saved for reuse ([[ADR-0089 Egna fält på items]]
            // § Riktning 6). The page sits after the agents and before the
            // security page: it is the account's own reusable structure, not
            // an exit and not a personal setting.
            'templates' => 'Templates',
        ],

        /*
         * Issue 422 · the account's templates, see
         * resources/js/pages/Settings/Templates.vue.
         *
         * A template is a COPY and not a link (ADR-0089 § Riktning 6): the
         * deletion question says that containers made from it keep their
         * categories and fields, because that is what happens and the reader
         * would otherwise fear the opposite.
         *
         * `count` reads the template's content: how many categories and
         * fields it carries. The number is the same for every template and
         * needs no unit word of its own.
         */
        'templates' => [
            'title' => 'Templates',
            'heading' => 'Templates',
            'description' => 'Your templates for containers: the categories and fields you have saved to use again. A template is copied into the container — changing or deleting it later never touches containers made from it.',

            'empty' => 'No templates yet. Save one from a container\'s settings.',

            'name' => 'Name',
            'save' => 'Save',
            'destroy' => 'Delete',
            'count' => ':categories categories · :fields fields',
            'has_agent_rules' => 'Includes agent rules',

            'destroy_heading' => 'Delete “:name”?',
            'destroy_body' => 'The template is removed from the account. Containers made from it keep their categories and fields.',
            'destroy_confirm' => 'Delete',
        ],

        'locales' => [
            'sv_SE' => 'Swedish',
            'en_GB' => 'English',
        ],

        'units' => [
            'metric' => 'Metric',
            'imperial' => 'Imperial',
        ],

        'profile' => [
            'title' => 'Profile',
            'heading' => 'Profile',

            'name' => 'Name',

            'email' => 'Email',
            'region_heading' => 'Language and region',
            'data_heading' => 'Your data',
            'email_verified' => 'The address is verified.',
            'email_unverified' => 'The address is not verified yet.',

            /*
             * Issue 130 · the address can be changed. The form is its own
             * component (resources/js/components/EmailChangeForm.vue) and
             * posts to its own route, so the strings live under their own key
             * and not among the profile fields above. `intro` is the promise
             * the flow has to keep: the address is NOT changed when the form
             * is sent — it is changed when the link in the mail is opened.
             */
            'email_change' => [
                'heading' => 'Change the email address',
                'intro' => 'We send a link to the new address. Open it to move the account there — nothing changes until you do. The old address is told that a change was requested.',

                'new_label' => 'New email address',
                'current_label' => 'Current password',

                'code_note' => 'Two-factor authentication is on. The change needs a code from your authenticator app, or one of your recovery codes.',

                'submit' => 'Send the confirmation link',

                // Ett konto som bara använt magic link har inget lösenord att
                // ange, och kan därför inte flytta kontot. Samma mening som
                // serverns valideringsfel bär — se App\Http\Requests\Settings\
                // RequestEmailChangeRequest::messages().
                'password_first' => 'You need a password before you can change your address.',
                'password_first_link' => 'Set one under Security',

                // Serverns valideringsfel vid bekräftelsen: adressen togs av
                // någon annan under timmen mellan begäran och länken.
                'taken' => 'That address is already in use. Try another one.',
            ],

            /*
             * Issue 1702 · [[ADR-0098 Kontoexporten]]. The section sits on the
             * profile, as the export is the person's own whole account. The
             * rows reuse the `export.*` words (status, size, download).
             */
            'account_export' => [
                'heading' => 'Export your account',
                'intro' => 'All containers you own, with their files, and the data we hold about you. Containers shared with you are listed but not included.',
                'create' => 'Export account',
                'available_exports' => 'Available exports',
                'retention' => 'The file is deleted 24 hours after it is ready.',
                'list_heading' => 'Your account exports',
                'empty' => 'You have not exported your account yet.',
            ],

            /*
             * Issue 381 · [[ADR-0076 Profilbilden]] § 6. The section is its
             * own key because the picture is its own write path: the file is
             * posted straight to /settings/profile/avatar (no form around
             * it), and Remove is a DELETE against the same address.
             * `uploading` is the status line that says the file is on its
             * way — the buttons are disabled meanwhile.
             */
            'avatar' => [
                'heading' => 'Profile picture',
                'upload' => 'Upload',
                'remove' => 'Remove',
                'uploading' => 'Uploading the picture…',

                /*
                 * Issue 382 · [[ADR-0076 Profilbilden]] § 7. Adjust opens the
                 * editor; since issue 433 the surface, the slider and the
                 * three ways out live in the shared ImageCropEditor, whose
                 * words are `crop.*` — one set for both surfaces.
                 */
                'adjust' => 'Adjust',
                'crop_heading' => 'Adjust the picture',
            ],

            /*
             * Issue 434 · [[ADR-0090 Dashboardens hjälte]] § 2. The hero image
             * has its own section under the profile picture: upload, Remove
             * and the same shared crop editor with `shape="wide"`. Its words
             * mirror the profile picture's, because the two sections behave
             * identically — only the surface the picture ends up on differs.
             */
            'hero' => [
                'heading' => 'Dashboard image',
                'upload' => 'Upload',
                'remove' => 'Remove',
                'uploading' => 'Uploading the picture…',
                'adjust' => 'Adjust',
                'crop_heading' => 'Adjust the picture',
            ],

            'locale' => 'Language',

            'timezone' => 'Time zone',

            'unit_system' => 'Unit system',

            /*
             * Issue 2035 · [[ADR-0114 Format för tal och datum]] § 3. The
             * first choice saves `null` and shows the tag the browser
             * actually gave; the rest are the formats in the configuration,
             * each with a country name and an example. The example is
             * computed by `Intl` — the separators are words and live here.
             */
            'format_locale' => 'Number and date format',
            'format_same_as_browser' => 'Same as browser (:locale)',
            'format_option' => ':country — :example',
            'format_example' => ':amount · :date · :time',

            // Personal account section, issue 398 · [[ADR-0085 Profilen bär
            // personkontot]]. The name is its own field and others can see it.
            'account' => [
                'heading' => 'Account',
                'name' => 'Account name',
                'name_hint' => 'Others can see this name, for example in the list of participants.',
                // Issue 85 · [[ADR-0037 Valutans arv]] — the currency is the
                // bottom of the inheritance: a container without one of its
                // own falls back on this value.
                'currency' => 'Currency',
                'read_only' => 'You can see the account details but not change them.',
            ],

            'submit' => 'Save',
        ],

        'security' => [
            'title' => 'Security',
            'heading' => 'Security',

            /*
             * Lösenordsbytet, se [[M20 Kontot]] § 140. Two modes from one
             * prop (`hasPassword`): an account that has a password changes
             * it, an account that has only used magic links sets its first.
             * The two intros say which one you are in — the submit label
             * differs too, and a user who has never had a password should
             * not think she is replacing one.
             *
             * **Both intros promise the same thing: nothing changes until
             * the link is opened.** Since issue 140 the current password is
             * no longer asked for ([[ADR-0011 Autentisering]]
             * § Uppföljning 2026-09-26) — the request only sends a mail to
             * the account address, and the password is written when that
             * link is opened. A user who believes the form already changed
             * it would close the mail and be locked out.
             *
             * `intro_set` says the link still works: setting a password is
             * not a replacement for magic links ([[ADR-0011 Autentisering]]
             * § Motivering — both ways in, so that a mail outage does not
             * lock everyone out).
             */
            'password' => [
                'heading' => 'Password',
                'intro' => 'Choose a new password. We send a link to your email address — the password is not changed until you open it.',
                'intro_set' => 'You log in with a link today. Set a password here and you will be able to log in with it as well — the link keeps working. We send a confirmation link to your email address, and the password is not set until you open it.',

                'new_label' => 'New password',
                'confirm_label' => 'Repeat the new password',

                'code_note' => 'Two-factor authentication is on. The change needs a code from your authenticator app, or one of your recovery codes.',

                'submit' => 'Change the password',
                'submit_set' => 'Set a password',
            ],

            'totp' => [
                'heading' => 'Two-factor authentication',
                'intro' => 'Two-factor authentication requires a one-time code from an authenticator app every time you log in.',

                'enable' => 'Enable two-factor',
                'setup_intro' => 'Scan the QR code with your authenticator app, or enter the secret by hand. Then confirm with the code the app shows.',
                'qr_label' => 'QR code for your authenticator app',
                'uri_label' => 'Link for the authenticator app',
                'secret_label' => 'Secret to enter by hand',
                'copy' => 'Copy the link',
                'copied' => 'The link is copied',
                'code_label' => 'One-time code',
                'confirm' => 'Confirm and turn on',
                'confirmed_at' => 'Two-factor authentication has been on since :date.',

                'recovery_heading' => 'Recovery codes',
                'recovery_remaining' => 'Codes left: :count',
                'recovery_warning' => 'A new sheet makes every previous code unusable right away.',
                'recovery_generate' => 'Generate new codes',
                'recovery_once' => 'The codes are shown this once only. Save them where you can reach them without the app.',

                'disable_heading' => 'Turn off two-factor authentication',
                'disable_warning' => 'Turning it off deletes the recovery codes. Turning it on again gives you a new sheet.',
                'disable_submit' => 'Turn off two-factor',
                'locked_by_sharing' => 'You cannot turn off two-factor while it is required for the people you share with (:containers containers). Remove the requirement first.',
            ],

            /*
             * Passkeys, se issue 549 och [[ADR-0105 Passkeys]] § 1. The list
             * of the user's own passkeys with name, when it was added and when
             * it was last used; add, rename and remove. `error.*` are the
             * codes the server answers with (`passkey.*` and `auth.totp_*`):
             * the server never sends a sentence, the view picks one here.
             * `registration_failed` deliberately does not say which check
             * failed.
             */
            'passkeys' => [
                'heading' => 'Passkeys',
                'intro' => 'A passkey lets you prove who you are with your device — a fingerprint, a face or a PIN — and cannot be phished.',
                'empty' => 'No passkeys yet.',
                'added' => 'Added :date',
                'last_used' => 'Last used :date',
                'never_used' => 'Never used',
                'name_label' => 'Name',
                'name_hint' => 'For example "Work laptop" or "Phone".',
                'code_label' => 'One-time code',
                'add' => 'Add a passkey',
                'rename' => 'Rename',
                'save' => 'Save',
                'cancel' => 'Cancel',
                'remove' => 'Remove',
                'unsupported' => 'This browser does not support passkeys.',
                'limit_note' => 'You can have at most :limit passkeys.',
                'error' => [
                    'generic' => 'Something went wrong. Try again.',
                    'cancelled' => 'The passkey was not created.',
                    'limit_reached' => 'You already have the maximum number of passkeys. Remove one first.',
                    'challenge_missing' => 'The request is no longer valid. Try again.',
                    'challenge_expired' => 'The request took too long. Try again.',
                    'registration_failed' => 'The passkey could not be verified. Try again.',
                    'totp_required' => 'Enter a code from your authenticator app first.',
                    'totp_invalid' => 'That code is not valid.',
                ],
            ],

            /*
             * Betrodda kontakter, se [[ADR-0112 Konto efter dödsfall]] § 2
             * och resources/js/components/Settings/TrustedContactSection.vue
             * (issue 588). The owner names up to five contacts; the inbox is
             * never part of the scope, and the copy says so rather than
             * leaving it out silently.
             *
             * `recent_login_required` is the field error the server answers
             * when the login is too old to make the change — the same key as
             * the other errors on the section, so the view shows one
             * sentence and no code.
             */
            'trusted_contacts' => [
                'heading' => 'Trusted contacts',
                'intro' => 'You can name up to :max trusted contacts who can take over or view your containers if you can no longer manage them. The inbox is never included.',
                'empty' => 'No trusted contacts yet.',

                'email_label' => 'Email address',
                'email_hint' => 'The invitation is sent to this address. The person accepts it with a Mimers account with this verified address.',

                'scope_label' => 'Scope',
                'scope_all' => 'All containers',
                'scope_selected' => 'Selected containers',
                'containers_label' => 'Containers',
                'containers_none' => 'You have no containers outside the inbox to choose.',

                'permission_label' => 'What the contact gets',
                'permission_transfer' => 'Take over ownership',
                'permission_read' => 'Read access',

                'wait_days_label' => 'Waiting time',
                'wait_days_option' => ':days days',

                'add' => 'Add a trusted contact',
                'save' => 'Save',
                'cancel' => 'Cancel',
                'edit' => 'Edit',
                'remove' => 'Remove',

                'pending' => 'Invitation not accepted yet',
                'accepted_by' => 'Accepted by :name',
                'limit_note' => 'You can have at most :max trusted contacts.',
                'recent_login_required' => 'Log in again before you change trusted contacts.',

                // Issue 589 · en öppen begäran på ägarens lista. Ägaren
                // godkänner eller nekar här, eller i mejlet.
                'request_heading' => 'Waiting for your answer',
                'request_from' => ':contact has asked for access to the containers in this account.',
                'request_due' => 'If you do nothing, it takes effect on :date.',
                'request_awaiting' => 'You have used the account since the request was made, so it waits for your answer.',
                'request_blocked' => 'The request is waiting for room in the contact\'s account.',
                'request_approved' => 'Approved, waiting for an obstacle to be removed.',
                'approve' => 'Approve',
                'reject' => 'Decline',
            ],

            /*
             * Kontaktens egen rad på säkerhetssidan, se [[ADR-0112 Konto
             * efter dödsfall]] § 2 och
             * resources/js/components/Settings/TrustedContactOfSection.vue.
             * Bara rader där personen är kontakt — listan svarar på "vems
             * kontakt är jag" och ger henne en väg att avböja.
             */
            'trusted_contact_of' => [
                'heading' => 'You are a trusted contact',
                'intro' => 'These people have named you as their trusted contact.',
                'row' => ':owner (:account)',
                'permission_transfer' => 'May later take over ownership',
                'permission_read' => 'May later get read access',
                'wait_days' => 'Waiting time: :days days',
                'decline' => 'Decline',

                /*
                 * Issue 589 · kontaktens väg att begära och följa sin
                 * begäran. `request` kräver bekräftad tvåfaktor eller en
                 * passkey-session; servern prövar, vyn förklarar.
                 */
                'request' => 'Ask for access',
                'retry' => 'Try again',
                'request_pending' => 'A request is waiting. It takes effect on :date unless the account is used before then.',
                'request_awaiting' => 'The account has been used since your request. The owner has to approve it.',
                'request_blocked' => 'There is not enough room in your account. Free up space and try again.',
                'request_approved' => 'Approved, waiting for an obstacle to be removed.',
                'request_cooldown' => 'You can ask again after :date.',
                'two_factor_required' => 'Turn on two-factor authentication, or sign in with a passkey, before you ask for access.',
                'request_open' => 'A request is already waiting.',
            ],

            /*
             * Inloggningshistoriken, se issue 117 och [[ADR-0043 Tre loggar]]
             * § Säkerhetsloggen. The user's own logins, the twenty latest, and
             * the one place in the product where the security log is read by
             * anyone but us: the best protection against a hijacked account is
             * that the user notices it themselves.
             *
             * `unknown_device` is the replacement and not a device: the
             * browser string was never stored (issue 113), so a row without a
             * device name is a row we could not name — a client without a
             * `User-Agent`, or one we do not recognise. It is a noun phrase
             * and lower case, like `audit.fallback.*`, because it fills the
             * same slot: the device's.
             *
             * `succeeded` and `failed` are the outcome. The view picks between
             * them and chooses nothing else; which action the row carried is
             * ours (App\Http\Controllers\Settings\SecurityController).
             */
            'logins' => [
                'heading' => 'Recent logins',
                'empty' => 'No logins recorded yet.',
                'unknown_device' => 'unknown device',
                'succeeded' => 'Succeeded',
                'failed' => 'Failed',
            ],

            /*
             * Aktiva sessioner, se [[ADR-0104 Säkerhetslöften]] § 2. One row
             * per web session the user has; `Delete` signs that device out.
             * The device name reuses `logins.unknown_device` as its fallback.
             */
            'sessions' => [
                'heading' => 'Active sessions',
                'this_device' => 'This device',
                'delete' => 'Delete',
                'network' => 'IP group :group ·',
                'agents_note' => 'Connected agents are not listed here; they have their own page.',
                'agents_link' => 'Manage agents',

                // M126 · 623 · *Sign out everywhere else*, se [[ADR-0116
                // Känd webbläsare och Kom ihåg mig]] § 7. Knappen tar bort
                // alla andra rader och gör remember-kakorna ogiltiga; raden
                // säger det, eftersom en ihågkommen webbläsare inte syns i
                // listan.
                'sign_out_others' => 'Sign out everywhere else',
                'sign_out_others_note' => 'Browsers that have ticked Remember me are signed out too. This browser stays signed in until its session expires. Connected agents and API tokens keep working; you disconnect agents on their own page.',
            ],

            /*
             * Personraderingen, se [[M22 Redo för testare]] § 145,
             * [[ADR-0045 Radering av konto och person]] § Beslut 3 och
             * resources/js/components/UserDeletionForm.vue.
             *
             * **Ordet.** The account is `account` in the interface and is
             * something other than the person. The copy therefore never says
             * *Delete account*. It says what is deleted — **the account and
             * everything stored in it** — and where the rest goes: what the
             * person added to containers others share with her stays with
             * them. `intro` carries that in one sentence, so a user who reads
             * only the heading and the button has still been told the truth.
             *
             * **Kontolistorna är borta sedan M69 fynd 2026-11-21.** A person
             * has exactly one account (Tony 2026-11-18, [[Konton och
             * åtkomst]] § account), so listing accounts that are deleted and
             * accounts that are kept said nothing. `accounts_deleted_heading`,
             * `accounts_left_heading` and `accounts_none` are gone with them.
             *
             * **Ingen ångerfrist, och texten lovar ingen.** There is no undo
             * and no grace period; the two steps (the request, then the link
             * in the mail) are the only brake there is, and the intro does
             * not dress the deletion up as something reversible.
             *
             * **Spärrarna är egna meningar, med `:account` och `:containers`
             * ifyllda av vyn.** The codes come from
             * App\Support\User\DeletionBlocker and are spelled in one place;
             * the view picks a sentence per code and never formulates the
             * reason itself. `legal_hold` is the exception that confirms the
             * rule: it carries no data at all, and its sentence names nothing
             * — that a container is under legal hold is itself information
             * about an investigation (DeletionBlocker::legalHold()).
             *
             * **Upplysningarna har sin egen rubrik och sina egna ord.** Sedan
             * [[ADR-0045 Radering av konto och person]] § Uppföljning
             * 2026-11-14 är en delad container ingen spärr: containrarna
             * raderas med kontot och medlemmarna förlorar åtkomsten. Det är
             * något personen ska veta och kryssa i, inte ett hinder — därför
             * `warnings_heading`, `warning.shared_container`,
             * `warning_confirm` och `delete_anyway`, och därför står
             * `shared_container` inte längre under `blocker`. `:members` fylls
             * med medlemmarnas namn av vyn, precis som `:containers`.
             *
             * **En väntande inbjudan har inget namn att räkna upp.**
             * `containersWithActiveMembers()` räknar en obesvarad inbjudan som
             * aktiv medlem, men mottagaren har inget konto och bidrar därför
             * inte med ett namn — `members` är då tom, och meningen med
             * `:members` hade slutat i "active members: .". Vyn väljer i det
             * läget `warning.shared_container_invited`, som nämner containrarna
             * i stället för medlemmarna.
             *
             * **`warning_confirm_required` är fältfelet**, både på begäran
             * och på bekräftelsen. Samma nyckel på båda ställena, så de två
             * inte kan glida isär.
             */
            'deletion' => [
                'heading' => 'Delete yourself',

                'intro' => 'This deletes your Mimers account and everything stored in it. What you added to containers others share with you stays with them. We\'ll send you a confirmation by email — nothing is deleted until you confirm.',

                'blocked_heading' => 'Deletion isn\'t possible right now',
                'blocked' => 'Something is in the way, so no request can be made right now.',
                'blocked_button' => 'Deletion is not possible',

                'warnings_heading' => 'Before you delete your account',
                'warning' => [
                    'shared_container' => 'The account :account has containers with active members: :members. Mimers recommends handing over ownership of these containers before the account is deleted. If you go ahead, the containers are deleted and the members lose their access, along with anything they added.',
                    // Läget utan medlemsnamn: bara en obesvarad inbjudan. Samma
                    // konsekvens, men ingen att räkna upp — därför `:containers`
                    // i stället för `:members`.
                    'shared_container_invited' => 'The account :account has containers with pending invitations: :containers. Mimers recommends handing over ownership of these containers before the account is deleted. If you go ahead, the containers are deleted, and the invitations can no longer be accepted.',
                ],
                'warning_confirm' => 'I understand. Delete the containers and remove the members\' access.',
                'warning_confirm_required' => 'Confirm that you understand what happens to the containers before you continue.',
                'delete_anyway' => 'Delete anyway',

                'blocker' => [
                    'sole_owner' => 'You are the only owner of :account, which has other members. An account cannot be left without an owner — hand the ownership over to another member first.',
                    // Neutralt med flit: nyckeln bär ingen data, meningen får
                    // inte avslöja vilket konto den gäller, och samma rad
                    // används för en rättslig spärr och för ett anmält
                    // dödsfall — det senare ska inte beskrivas som en
                    // rättslig spärr som inte finns.
                    'legal_hold' => 'The deletion can\'t be done right now. Contact us if you want to know more.',
                ],

                'code_note' => 'Two-factor authentication is on. The deletion needs a code from your authenticator app, or one of your recovery codes.',

                'submit' => 'Request deletion',
            ],

            /*
             * Länken i mejlet, se [[M22 Redo för testare]] § 145,
             * [[ADR-0045 Radering av konto och person]] § Uppföljning
             * 2026-09-28 och resources/js/pages/Settings/ConfirmUserDeletion.vue.
             *
             * **Sidan är den andra halvan av flödet och möts av en gäst.**
             * `heading` och `intro` är bekräftelsesidans egna — de säger att
             * det är NU det händer, till skillnad från formulärets inledning,
             * som säger att ingenting hänt än. Spärrarnas och upplysningarnas
             * egna meningar lånas ur `deletion` ovan: samma sak visas på båda
             * ställena, och UserDeletionSummary ritar dem åt båda.
             *
             * **`blocked` är sidans egen mening, och det är avsiktligt.**
             * Formulärets `deletion.blocked` säger att ingen BEGÄRAN kan
             * göras; här finns ingen begäran att göra, bara en radering som
             * inte kan genomföras. Samma spärr, samma ruta, olika besked.
             *
             * **`invalid` avslöjar inte vilket skäl det är.** Okänt, utgånget
             * och redan använt ger samma sida, och texten nämner därför båda
             * möjligheterna utan att säga vilken — se
             * App\Actions\User\ConfirmUserDeletion::validDeletion().
             */
            'deletion_link' => [
                'heading' => 'Confirm the deletion',

                'intro' => 'This is the last step. The button below deletes your Mimers account and everything stored in it. What you added to containers others share with you stays with them.',

                'blocked' => 'Something is in the way, so the deletion cannot be carried out right now. The link still works once it has been cleared.',

                'submit' => 'Delete me now',

                'invalid_heading' => 'This link no longer works',
                'invalid' => 'The link has expired, or it has already been used. You can request a new one under Settings → Profile.',
            ],

            /*
             * The page after a completed deletion (issue 2837), see
             * resources/js/pages/Settings/UserDeleted.vue. Everything is
             * already done when it is drawn, so the rows are in the past.
             */
            'deleted' => [
                'heading' => 'Your account has been deleted',
                'attachments' => 'Attachments deleted',
                'items' => 'Items deleted',
                'containers' => 'Containers deleted',
                'account' => 'Account closed',
                'subscription' => 'Your subscription is being cancelled. You will not be charged again.',
                'left_accounts' => 'Accounts you shared with others are still there, without you.',
                'shared_content' => 'Anything you added to containers that others shared with you stays with them.',
                'thanks' => 'Thank you for the time together.',
                'home' => 'Go to the start page',
            ],
        ],
    ],

    // Mejlet vid inloggning från en ny enhet, se [[ADR-0104 Säkerhetslöften]]
    // § 10. Transaktionellt och går inte att stänga av.
    'new_sign_in' => [
        'subject' => 'New sign-in to Mimers',
        'line' => 'Someone signed in to your Mimers account from a browser we have not seen in the last 12 months.',
        'time' => 'Time (UTC): :time',
        'device' => 'Device: :device',
        'group' => 'IP group: :group',
        'method' => 'Sign-in method: :method',
        'methods' => [
            'password' => 'Password',
            'magic_link' => 'Magic link',
            'api_token' => 'API token',
            'passkey' => 'Passkey',
        ],
        'unknown_device' => 'Unknown device',
        'unknown_group' => 'Unknown',
        'not_you' => 'If this wasn\'t you, sign in, end the session and change your password under Security.',
        'action' => 'Open security settings',
    ],

    // Notification settings, see issue 65a. The type keys are the values
    // of `notification.type` (`task.due`) and are nested under `type`:
    // the key form is `notifications.type.<type>.label`, and the dot in
    // the type name is the same dot that separates the parts of a
    // translation key.
    'notifications' => [
        'title' => 'Notifications',
        'heading' => 'Notifications',
        'intro' => 'Choose what you want email about, and when you do not want to be disturbed.',

        'types_heading' => 'What you want email about',

        // The default and the reason for it (Decision 3).
        'digest_default' => 'The weekly summary is the default for task reminders.',

        // The mark on a type the user has never touched. The value comes
        // from `is_default` in the server response (31b § Decision 2).
        'default_badge' => 'Default',

        'type' => [
            'task' => [
                'due' => [
                    'label' => 'Task falls due',
                    'description' => 'The day a recurring task is to be done.',
                ],
                'overdue' => [
                    'label' => 'Task is overdue',
                    'description' => 'When a task has passed its date without being ticked off.',
                ],
                // ADR-0123 § 13: växeln bredvid de två andra uppgiftstyperna.
                'assigned' => [
                    'label' => 'Task assigned to you',
                    'description' => 'When someone makes you responsible for a task.',
                ],
            ],
            'loan' => [
                'due' => [
                    'label' => 'Loan is due back',
                    'description' => 'When an item you have lent out nears its return date.',
                ],
            ],
            'quota' => [
                'warning' => [
                    'label' => 'Storage is running out',
                    'description' => 'When a quota in your plan nears its limit.',
                ],
            ],
            'invitation' => [
                'received' => [
                    'label' => 'Invitation to a container',
                    'description' => 'When someone invites you to a container.',
                ],
            ],
            'transfer' => [
                'requested' => [
                    'label' => 'Someone wants to take over an account',
                    'description' => 'When a request for a change of owner is waiting for you.',
                ],
            ],
            'account' => [
                'inactive' => [
                    'label' => 'Account closes from inactivity',
                    'description' => 'Before an account you are a member of closes because it has not been used.',
                ],
            ],
            'container' => [
                'paused' => [
                    'label' => 'A container you share is paused',
                    'description' => 'When a container someone shared with you starts to rest. You can still read it, but not change it.',
                ],
                'deleted' => [
                    'label' => 'Container is deleted',
                    'description' => 'When a container you had access to is deleted together with the account that owned it.',
                ],
            ],
            /*
             * Issue 406 · [[ADR-0087 MCP-server för agenter]] Riktning 14.
             * The email can be turned off here; the In app channel cannot,
             * because reading the notification is what releases the agent's
             * deletion limit (Riktning 13). The In app switch is therefore not
             * drawn — the type is not in NotificationPreferences::IN_APP_DEFAULTS.
             */
            'agent' => [
                'deleted' => [
                    'label' => 'An agent deleted content',
                    'description' => 'When an agent connected to your account deletes something. The notification in the app cannot be turned off, because reading it releases the agent\'s deletion limit.',
                ],
            ],
            /*
             * Issue 412 · [[ADR-0088 Versionshistorik för items]] Riktning 3.
             * Goes to the owner of the container when a version does not fit
             * in their quota. Off by default in email; on in the app.
             */
            'release' => [
                'published' => [
                    'label' => 'A new version is released',
                    'description' => 'When a new version of Mimers is out and has an entry in the changelog. Shown in the app only.',
                ],
            ],
            'versioning' => [
                'skipped' => [
                    'label' => 'Storage is full',
                    'description' => 'When an earlier version of an item could not be saved because the storage is full. The change itself still goes through.',
                ],
            ],
            /*
             * Issue 589 · [[ADR-0112 Konto efter dödsfall]] § 3. The request
             * and its reminders. On in email and in the app by default; the
             * email can be turned off, the app row follows the same switch.
             */
            'trusted_contact' => [
                'requested' => [
                    'label' => 'A trusted contact asks for access',
                    'description' => 'When a trusted contact you named asks for access to your containers, with reminders until the request is due.',
                ],
            ],
            /*
             * Issue 794 · ADR-0128 Pro+ Familj. Beskedet att ett
             * familjemedlemskap upphör. På i mejl och i appen som förval; en
             * medlem som lämnat eller tagits bort får veta det direkt.
             */
            'family' => [
                'membership_ended' => [
                    'label' => 'Family membership ended',
                    'description' => 'When you are no longer a member of a family plan, for example because you left or the payer removed you.',
                ],
            ],
        ],

        // The three modes, see Decision 2.
        'mode' => [
            'direct' => [
                'label' => 'Straight away',
                'description' => 'An email when it happens.',
            ],
            'digest' => [
                'label' => 'In the weekly summary',
                'description' => 'Collected in one email a week.',
            ],
            'never' => [
                'label' => 'Never',
                'description' => 'No email of this kind.',
            ],
        ],

        // The In app column next to the email choice, see M60 · issue 386.
        'in_app' => [
            'intro' => 'Some types can also show up in the notification list in the app. Switch that on or off per type under In app.',
            'label' => 'In app',
        ],

        'submit' => 'Save',

        'quiet_hours' => [
            'heading' => 'Quiet hours',
            'intro' => 'No email is sent during these hours.',

            'start' => 'From',
            'end' => 'To',

            'empty_note' => 'Empty fields mean no quiet hours. Fill in both if you want a window.',
            'midnight_note' => 'The window may cross midnight: 22:00 to 07:00 means evening to morning.',

            'delays_note' => 'A notification that falls inside the quiet window arrives afterwards instead — it is not lost.',

            'timezone' => 'The hours apply in the time zone :timezone.',
            'timezone_follows_account' => 'The hours apply in the account time zone.',
            'timezone_link' => 'Change the time zone on your profile.',

            'submit' => 'Save quiet hours',
        ],

        /*
         * Notislistan i appen, see M60 · issue 385 and
         * [[ADR-0077 Notislistan i appen]] § 2, 3 and 7. The words belong to
         * the same `notifications` branch as the settings above, but the
         * settings already own `notifications.type.<type>.label` and
         * `.description`. The row messages therefore live under `list`, so
         * the two surfaces can never shadow each other: a type is a dot name
         * (`container.deleted`), and the lookup nests on the same dot.
         *
         * The three types with a message are the first ones that carry the
         * `in_app` channel (§ 4). A type with no message gets the neutral
         * `fallback`, never its own key (resources/js/i18n/translate.js).
         */
        'list' => [
            'title' => 'Notifications',
            'heading' => 'Notifications',

            // The bell's accessible name: the count when there is one, and
            // the bare name when there is nothing to count.
            'bell' => 'Notifications',
            'bell_unread' => 'Notifications, :count unread',

            'see_all' => 'See all',
            'mark_all_read' => 'Mark all as read',
            'load_more' => 'Load more',
            'empty' => 'You have no notifications.',
            'fallback' => 'You have a new notification.',

            // One sentence per type. `container.deleted` carries the reason in
            // its payload, and the two sentences say the same as the email in
            // lang/en/notiser.php: who deleted the container, and why.
            'type' => [
                /*
                 * Issue 677 · [[ADR-0077 Notislistan i appen]] § Tillägg
                 * 2026-12-10: uppgiftsnotiserna i appen. Samma mening som
                 * klockans (`inbox.task.*`), så klockan och raden säger samma
                 * sak; datumet kommer färdigt ur datumregeln
                 * (NotificationRow.vue, useRelativeDate.js).
                 */
                'task' => [
                    'due' => ':title on :item — :date',
                    'overdue' => ':title on :item — :date',
                    // ADR-0123 § 13: samma mening som klockans
                    // `inbox.task.assigned`.
                    'assigned' => ':assigned_by assigned you :title on :item',
                ],
                // Issue 566, ADR-0106 § Tillägg 2026-11-30: same sentence as
                // inbox.release.published, so the bell and the row agree.
                'release' => ['published' => 'Mimers :version is out. See what\'s new.'],
                'container' => [
                    // Issue 882 · ADR-0138 § 7. Says nothing about the owner's plan.
                    'paused' => 'The container ":container" is paused. You can still read what is there, but not change it.',
                    'deleted' => [
                        'owner_deleted' => 'The container ":container" was deleted by its owner, who deleted their account. You no longer have access to it, or to anything you added there.',
                        'account_inactive' => 'The container ":container" was deleted because the account that owned it had been inactive for 18 months. You no longer have access to it, or to anything you added there.',
                        'owner_unavailable' => 'The container ":container" was deleted because its owner can no longer manage the account. You no longer have access to it, or to anything you added there.',
                    ],
                    /*
                     * Issue 586 · [[ADR-0112 Konto efter dödsfall]] § 9. The
                     * container is locked and can only be read; the sentence
                     * deliberately gives no reason. A death is someone else's
                     * personal data and must not leak through a notification.
                     */
                    'locked' => 'The container ":container" can no longer be changed. You can still read what is there.',
                    /*
                     * Issue 587 · [[ADR-0112 Konto efter dödsfall]] § 9. The
                     * container will be deleted in three months; the sentence
                     * gives no reason, as `locked` above.
                     */
                    'deletion_ahead' => 'The container ":container" will be deleted in three months, because its owner can no longer manage the account. Ask the account\'s representatives to transfer it to you if you want to keep it.',
                ],
                'transfer' => [
                    'requested' => 'A transfer request is waiting for the container ":container".',
                ],
                'quota' => [
                    'warning' => 'You have used :percent % of your storage space.',
                ],
                /*
                 * Issue 406 · Riktning 8 and 14. One sentence per occasion,
                 * with the count; a deleted container also says how many items
                 * it held, because the content follows the container into the
                 * trash while the limit counted the container as one deletion
                 * (Riktning 9). resources/js/components/NotificationRow.vue
                 * joins the container sentences after the first.
                 */
                'agent' => [
                    'deleted' => ':agent deleted :total things. Anything in the trash can be restored.',
                    'deleted_one' => ':agent deleted 1 thing. Anything in the trash can be restored.',
                    'container' => 'The container ":container" held :items items.',
                    /*
                     * Issue 409 followed by the follow-up: the row for
                     * `agent.access_lost` says the same as the email
                     * (lang/en/notiser.php § agent_access_lost), and the
                     * owner's name comes from the payload. The row links to
                     * /settings/agents (App\Support\Notification\
                     * NotificationTarget).
                     */
                    'access_lost' => 'Your agents can no longer reach the containers owned by :owner, because their plan no longer includes MCP. Nothing was deleted, and the access returns if the plan does.',
                ],
                /*
                 * Issue 412 · [[ADR-0088 Versionshistorik för items]] Riktning
                 * 3. The row links to /settings/storage
                 * (App\Support\Notification\NotificationTarget).
                 */
                'versioning' => [
                    'skipped' => 'Your storage is full, so earlier versions of items in ":container" are not being saved. Free up space under Storage.',
                ],
                // Issue 1518: the new type. The row links to the
                // container's export page.
                // Issue 1529 (M75). The row links to the container's sharing page.
                'access' => [
                    'left' => ':person left the container ":container".',
                ],
                'binder' => [
                    'ready' => 'Your PDF binder for :container is ready.',
                    'ready_item' => 'Your PDF binder for :item is ready.',
                ],
                // Issue 1701: the account export. No container, no link yet.
                'account_export' => [
                    'ready' => 'Your account export is ready. The file is deleted after 24 hours.',
                ],
                /*
                 * Issue 1457 · [[Planer och kvoter]] § Nedgradering. The row
                 * links to /settings/plan
                 * (App\Support\Notification\NotificationTarget). The deadline
                 * is written by the date rule and is null for an account
                 * without a grace period; the row then uses the no-date
                 * sentence. `_mcp` is added only when the account has a valid
                 * agent connection (ADR-0087 Riktning 11) — a separate key
                 * beside it, because `downgrade_warning` is already a string.
                 */
                // Issue 2815 · ADR-0139: the app's sentence is the mail's subject.
                'subscription' => [
                    'renewing' => 'Your :plan subscription renews on :date',
                    'payment_failed' => 'Your payment did not go through',
                ],
                'account' => [
                    // Issue 882 · ADR-0138 § 7.
                    'containers_paused' => 'Your plan includes one container, and :active is the active one. These are paused: :containers. Nothing has been deleted, but reminders from them have stopped.',
                    'containers_pausing' => 'Your Pro period ends on :date. After that your plan includes one container. The others are paused and their reminders stop. Nothing is deleted.',
                    'downgrade_warning' => 'Your account is read-only. If nothing changes, data in your own containers is deleted for good, but only until the account fits within the Free plan: files first (those in the trash, then the newest), and only if that is not enough, items. Containers are never deleted. Pay to keep your plan, or export what you want to keep. Deadline: :date.',
                    'downgrade_no_date' => 'Your account is read-only. Pay to keep your plan, or export what you want to keep.',
                    'downgrade_mcp' => 'MCP access ends when the plan does: your connected agents can no longer read or change anything until you upgrade again.',
                ],
                /*
                 * Issue 589 · [[ADR-0112 Konto efter dödsfall]] § 3. The row
                 * is the same for the request, the weekly reminder and the
                 * final one; the mail separates them by `stage`.
                 */
                'trusted_contact' => [
                    'requested' => ':contact has asked for access to your containers in :account. You can approve or decline on the security page.',
                ],
                /*
                 * Issue 794 · ADR-0128 Pro+ Familj. Row for
                 * `family.membership_ended`. The reason and the payer's
                 * account name are in the payload; the row links to
                 * /settings/family (issue 796).
                 */
                'family' => [
                    'membership_ended' => 'You are no longer a member of the family plan for :account.',
                ],
            ],
        ],
    ],

    // The container's calendar link, see issue 65b decisions 2 and 4 and
    // resources/js/pages/Containers/CalendarFeed.vue.
    //
    // The address is in practice a password to the container's tasks ([[Notiser]]
    // § ICS-kalenderfeed), and the texts say so in two places: `url_once` at
    // the display and `revoke_confirm` at the revocation. Whoever lost the link
    // has nothing to retrieve — the answer is to revoke and create a new one.
    'calendar' => [
        'title' => 'Calendar',
        'heading' => 'Calendar',
        'intro' => 'Subscribe to the container\'s tasks in the calendar you already use. The link is personal and shows only what you can see yourself.',

        'url_label' => 'The calendar address',
        'url_description' => 'Add the address to your calendar app. It fetches the tasks itself and keeps itself up to date.',
        'url_once' => 'This is the only time the address is shown. If you lose it, revoke the link and create a new one.',

        'copy' => 'Copy the address',
        'copied' => 'The address is copied',

        'create' => 'Create a calendar link',

        'list_heading' => 'Your links to this container',
        'empty' => 'You have no calendar links to this container yet.',

        'revoke' => 'Revoke',
        'revoke_confirm' => 'Revoke the calendar link? The calendar stops updating, and the address cannot be retrieved.',

        // A revoked row STAYS in the list (decision 4) and says when the link
        // died — whoever wonders why the calendar stopped updating should see
        // the answer rather than an empty list.
        'row' => [
            'created' => 'Created :date',
            'last_fetched' => 'Last fetched :date',
            'never_fetched' => 'Not fetched yet',
            'revoked_badge' => 'Revoked',
            'revoked_note' => 'The link was revoked :date and the calendar no longer updates.',
        ],
    ],

    // The account's webhooks, see issue 65b decisions 1, 3, 5, 6, 7 and 8 and
    // resources/js/pages/Settings/Webhooks.vue.
    //
    // Two secrets in the same shape: `secret_once` matches the calendar's
    // `url_once` and for the same reason. `secret_description` explains what
    // the secret is FOR — HMAC-SHA256 over the body — because a secret without
    // an explanation is a string you paste somewhere and forget.
    // Issue 407: /settings/agents, ADR-0087 decision 12. The address is the
    // one a client is given; the sentences say what MCP is and that a new
    // agent starts with no access.
    'agents' => [
        'title' => 'Agents',
        'heading' => 'Agents',
        'intro' => 'AI agents you have connected over MCP. Each agent starts with no access; you decide what it may do and where.',
        'empty' => 'MCP lets an AI assistant such as Claude read and change your items on your behalf. No agent is connected yet. Add this address in your client to connect one:',
        'address_label' => 'Address',
        'connected_at' => 'Connected',
        'last_used' => 'Last used',
        'never_used' => 'Never',
        'containers_count' => 'Containers',
        'paused' => 'Paused',
        'back' => 'All agents',
        'name_label' => 'Name',
        'save' => 'Save',
        'rights_heading' => 'Permissions',
        'rights_intro' => 'A choice is saved at once. Lowering a level also lowers it in the containers where the agent is switched on.',
        'level_none' => 'No access',
        'all_label' => 'Everything in the group',
        'create_containers' => 'May create containers',
        'group' => [
            'items' => 'Items, relations, categories and tags',
            'schedules' => 'Recurring maintenance and tasks',
            'costs' => 'Costs',
            'loans' => 'Loans',
            'files' => 'Attachments',
            'containers' => 'Container details',
        ],
        'level' => [
            'read' => 'Read',
            'create' => 'Read and create',
            'write' => 'Read, create and edit',
            'delete' => 'Read, create, edit and delete',
        ],
        // Issue 408: the *Agents* section in a container's settings.
        'container' => [
            'heading' => 'Agents',
            'intro' => 'Every agent starts switched off here. Switch one on to decide what it may do in this container, never more than its account allows.',
            'empty' => 'You have no connected agents.',
            'off' => 'Off',
            'on' => 'On',
            'switch_on' => 'Switch on',
            'switch_off' => 'Switch off',
            'everything' => 'Everything up to the account level',
            'everything_hint' => 'Saves the account\'s levels as they are now. Raising the account later does not change this container.',
            'per_group' => 'Or choose a level per group',
            'account_level' => 'Account: :level',
            'owner_ceiling' => 'The owner allows your agents up to: :level.',
            'owner_disallows' => 'The owner of this container does not allow agents.',
            'unknown_group' => 'Unknown agent group.',
            'saved' => 'Saved',
        ],
        // Issue 513 · ADR-0100: the rules for agents, written by a person in
        // the app. `user_*` is the box on /settings/agents, `container_*` the
        // box on a container's agents page; the rest is shared.
        'rules' => [
            'user_heading' => 'Rules for your agents',
            'user_hint' => 'The rules are sent to every agent you have connected, in every container it reaches. They never give an agent more access than it has.',
            'container_heading' => 'Rules for agents in this container',
            'container_hint' => 'The rules are sent to every agent that reaches this container, whoever connected it. They never give an agent more access than it has. Only the owner can change them.',
            'container_readonly_hint' => 'The owner of this container gives these rules to every agent that reaches it. They never give an agent more access than it has.',
            'label' => 'Rules',
            'counter' => ':count / :max',
            'save' => 'Save',
            'saved' => 'Saved',
            'versions' => 'Earlier versions (:count)',
            'version' => 'Version :revision',
            'empty_version' => '(empty)',
            'deleted_user' => 'Deleted user',
            'use_version' => 'Use this version',
        ],
        // Issue 439: the field answers what the person's agents may do, in
        // everyday words, and folds behind a summary so it does not compete
        // with the level choice above it.
        'access_field' => [
            'summary' => 'AI agent permissions',
            'label' => 'Allow AI agents',
            'none' => 'No agent access',
            'hint' => 'Controls what this person\'s AI agents can access in this container. Agent permissions can never exceed the person\'s own permissions.',
            'saved' => 'Agent access updated',
        ],
        'pause_label' => 'Pause this agent',
        'pause_hint' => 'While paused, every call from the agent is refused. Permissions and connection stay.',
        // Issue 1685: the agent's rights in the person's inbox.
        'inbox_heading' => 'Inbox',
        'inbox_intro' => 'Your inbox takes tasks and attachments only. A choice is saved at once. The agent has no access to the inbox until you switch it on.',
        'inbox_locked' => 'Switch this group on under Permissions first.',
        'containers_heading' => 'Containers where the agent is switched on',
        'containers_empty' => 'The agent is not switched on in any container. Do that in a container\'s settings.',
        'events_heading' => 'Latest events',
        'events_empty' => 'The agent has not done anything yet.',
        'disconnect' => 'Disconnect',
        'disconnect_heading' => 'Disconnect this agent?',
        'disconnect_body' => 'Its permissions are deleted and its keys stop working. Connecting again creates a new agent that starts with no access.',
    ],

    'webhook' => [
        'title' => 'Webhooks',
        'heading' => 'Webhooks',
        'intro' => 'Send events to your own systems. Every delivery is signed, so the receiver can check that it comes from us.',

        'account_label' => 'Account',

        'secret_label' => 'The secret',
        'secret_description' => 'Verify the signature with it: HMAC-SHA256 over the body, with the secret as the key. Without it our deliveries cannot be told apart from anyone else\'s.',
        'secret_once' => 'This is the only time the secret is shown. If you lose it, remove the webhook and create a new one.',

        'copy' => 'Copy the secret',
        'copied' => 'The secret is copied',

        'create_heading' => 'New webhook',

        'url_label' => 'Address',
        // The page runs no check of its own for private ranges, `localhost` or
        // metadata services (decision 7) — but whoever types an address should
        // know the rules before the server answers.
        'url_hint' => 'A public https address. Addresses on private networks, on the server itself, or without https are rejected.',

        'event_types_label' => 'Events',

        // A name and a one-line explanation per type, like the notification
        // types in issue 65a decision 7. The keys follow the type name in
        // App\Models\WebhookEndpoint::EVENT_TYPES (`task.due` becomes
        // `event_type.task.due`), so a new type puts its text here and nowhere
        // else.
        'event_type' => [
            'task' => [
                'due' => [
                    'label' => 'Task falls due',
                    'description' => 'When a recurring task becomes visible or falls due.',
                ],
                'overdue' => [
                    'label' => 'Task is overdue',
                    'description' => 'When a task has passed its date without being checked off.',
                ],
            ],
            'loan' => [
                'due' => [
                    'label' => 'Loan is due back',
                    'description' => 'When a lent item approaches its return date.',
                ],
            ],
            'quota' => [
                'warning' => [
                    'label' => 'Storage is running out',
                    'description' => 'When a quota in the plan passes 80 or 100 percent.',
                ],
            ],
            'invitation' => [
                'received' => [
                    'label' => 'Invitation to a container',
                    'description' => 'When someone invites a member to the account.',
                ],
            ],
            'transfer' => [
                'requested' => [
                    'label' => 'Ownership transfer requested',
                    'description' => 'When someone wants to take over an account.',
                ],
            ],
            'account' => [
                'inactive' => [
                    'label' => 'The account is closed for inactivity',
                    'description' => 'Before an account is closed because it has not been used.',
                ],
            ],
        ],

        'create' => 'Create webhook',

        // Edit mode (decision 3): the SAME form as create, but PATCH instead
        // of POST and without the secret — changing the address or adding an
        // event type must not rotate the secret, because then the receiver
        // would have to be reconfigured for a reason that is not the secret's.
        'edit' => 'Edit',
        'save' => 'Save',
        'cancel' => 'Cancel',

        'list_heading' => 'The account\'s webhooks',
        'empty' => 'The account has no webhooks yet.',

        'inactive_badge' => 'Disabled',

        // The difference is the whole point of the flag from the server's
        // answer (decision 8): a row that merely looked disabled would look as
        // if the user had done it. The system sentence also says the counter
        // starts over, because that is what reactivation does on the server.
        'disabled_by_system' => 'The system disabled it after repeated delivery failures. Turn it back on once the address works — the count then starts over from zero.',
        'disabled_by_user' => 'You disabled it. Turn it back on when you want the deliveries again.',

        'deactivate' => 'Disable',
        'activate' => 'Turn on',

        'destroy' => 'Remove',
        'destroy_confirm' => 'Remove the webhook? The secret goes with it, and a new webhook gets a new secret.',
    ],

    // The plan page, see issue 66a decisions 4–9 and [[Planer och kvoter]].
    //
    // The storage quota module in the mobile menu and its panel (issue 459 ·
    // M79). The heroes draw the storage card instead (issue 477). All of it
    // lives under `quota.*`; the same breakdown is drawn on /settings/storage.
    'quota' => [
        'details' => 'Storage details',
        'used_of' => ':used of :limit',
        'used_unlimited' => ':used used',
        'in_container' => ':container in the container · :used of :limit',
        'in_container_unlimited' => ':container in the container · :used used',
        'panel_heading' => 'What the storage is used for',
        'loading' => 'Loading…',
        'files' => 'Files',
        'text' => 'Text',
        // The storage card in the hero, see issue 476 · [[ADR-0090
        // Dashboardens hjälte]] § Tillägg 2026-11-24. The heading names the
        // question and `open` is the whole card's accessible name: the card
        // is one link, so the name says where it goes rather than repeating
        // the numbers inside it.
        'card' => [
            'heading' => 'Storage',
            'open' => 'Open storage settings',
        ],
        'largest_containers' => 'Largest containers',
        'largest_items' => 'Largest items',
        'largest_files' => 'Largest files',
        'none' => 'Nothing here yet.',
        'in_trash' => 'In the trash',
        'item_in' => 'in :container',
        'other_accounts' => 'Other accounts',
        'other_account' => ':name · :used of :limit',
        'other_account_unlimited' => ':name · :used used',
        'manage' => 'Manage storage',
    ],

    // A branch of its own at the top level, like `trash` and `sharing`: the
    // plan page is a surface with a vocabulary of its own, and the keys live
    // under `plan.*` and nowhere else (decision 9).
    'plan' => [
        'title' => 'Plan and usage',
        'heading' => 'Plan and usage',
        'intro' => 'What the account has, how much of each limit is used, and what a downgrade would mean.',

        'account_label' => 'Account',
        'name_label' => 'Plan',
        'price_label' => 'Price',
        'current_heading' => 'Current plan',

        // The purchase through Paddle (issue 2812, ADR-0139 § Köpet).
        'upgrade' => [
            'heading' => 'Upgrade',
            'intro' => 'Yearly subscription. VAT or sales tax is included, and you can cancel at any time.',
            'buy' => 'Upgrade to :plan',
            'replaces' => 'You have :plan until :date. If you subscribe now, the new subscription starts today.',
            'processing' => 'Payment received. We are activating your plan.',
            'done' => ':plan is active.',
            'slow' => 'This is taking longer than usual. Your plan is activated as soon as we hear from Paddle, and you can leave this page.',
            'unavailable' => 'We could not reach Paddle. You have not been charged. Try again in a moment.',
            'discount_unknown' => 'The discount code is not valid.',
            'discount_size' => ':discount off',
            'discount_first' => 'First year with code :code. Then :price per year.',
            'discount_years' => 'Per year for the first :count years with code :code. Then :price per year.',
            'discount_always' => 'Per year with code :code.',
            'conflict' => "This email address is already used for another account's payments. Contact us and we will help you.",
        ],

        // Portal, cancellation and Pro to Pro+ (issue 2813, ADR-0139).
        'billing' => [
            'manage' => 'Manage billing',
            'manage_hint' => 'Change your card, download receipts or cancel. Opens at Paddle.',
            'renews' => 'Renews on :date.',
            'ends' => 'Cancelled. You keep :plan until :date.',
            'past_due' => 'The last payment did not go through. Update your card to keep :plan.',
            'change' => 'Upgrade to Pro+',
            'change_body' => 'You pay :amount today for the rest of the current period. From :date, Pro+ costs :price per year.',
            'change_failed' => 'The payment did not go through, so your plan has not changed.',
            'change_unknown' => 'We did not get an answer from Paddle, so we do not know yet if the change went through. Reload this page in a minute before you try again.',
            'downgrade_hint' => 'To go from Pro+ to Pro, cancel your subscription and choose Pro when the period ends.',
            'delete_notice' => 'Your subscription ends when the account is deleted, without a refund. If you want your money back, ask for the refund first.',
        ],

        'active_container' => [
            'heading' => 'Your active container',
            'intro' => 'Your plan includes one container. Choose which one stays active. The others are paused: you can still read, export and delete what is in them, but not change it.',
            'once' => 'You can only choose once. All containers become active again if you upgrade.',
            'submit' => 'Keep this one active',
            'chosen' => ':name is your active container.',
        ],

        // Plan names per `code` (decision 9). The keys are the value of the
        // `plan.code` column, never the plan name from the database: a
        // translation per code gives the answer in the reader's language, and
        // a plan whose code is missing shows up as `plan.names.…` instead of
        // silently turning English.
        'names' => [
            'free' => 'Free',
            'pro' => 'Pro',
            'pro_plus' => 'Pro+',
            'pro_founder' => 'Pro',
            'pro_plus_founder' => 'Pro+',
            'broker' => 'Broker',
            'yard' => 'Yard',
            'charter' => 'Charter',
        ],

        'price_free' => 'Free of charge',
        'period' => [
            'year' => 'per year',
            'month' => 'per month',
        ],

        // The status of the account stands at the top and is not buried
        // (decision 5). The keys are the values of `account.read_only_reason`
        // — a code, like `attachment.kind` — so a new reason is a new line here
        // and no `if` in the view. An `active` account has no reason and gets
        // no box.
        //
        // The days are phrased with 62a's two plural keys
        // (`trash.expires.day` and `trash.expires.days`), see Plan.vue: the
        // same sentence about the same thing, and `t()` has no pluralisation
        // (issue 52 decision 4).
        'status' => [
            'payment_failed' => 'The account is frozen: a payment has not gone through.',
            'over_quota' => 'The account is frozen: it is over the limit for its plan.',
            'inactivity' => 'The account is frozen: it has not been used for a long time.',
            'grace' => 'The grace period ends:',
        ],

        'usage_heading' => 'Usage and limits',

        // The four numeric limits (decision 4). The keys are the keys of
        // `plan.limits`, never names of our own making.
        'limits' => [
            'containers' => 'Containers',
            'storage_bytes' => 'Storage',
            'max_file_bytes' => 'Largest file size',
            'shared_users_per_container' => 'Shared users per container',
            'versioning_max_versions' => 'Version history',
            'mcp_rate_factor' => 'Agent request limits',
            'family_members' => 'Family sharing',
            'per_item' => ':count per item',
            'family_people' => 'Up to :count people, sharing the storage',
            'standard' => 'Standard',
            'times_standard' => ':factor× standard',
        ],

        // `:used` and `:limit` are formatted by the server — the bytes with
        // Number::fileSize(), the same formatting as the quota sentences in
        // 60a.
        'of' => ':used of :limit',
        'of_unlimited' => ':used of unlimited',
        'per_container' => ':limit per container',

        // `null` is unlimited and is written as a word, never as zero and
        // never as a full bar (decision 4).
        'unlimited' => 'Unlimited',
        'storage_bar' => ':percent percent of the limit used',

        // The split of used space between attachments and text (ADR-0081).
        'storage_split' => 'Files :files · Text :text',

        // The feature table: one row per key in ReadPlanUsage::FEATURES
        // (decision 9).
        'features_heading' => 'Features',
        'features' => [
            'webhooks' => 'Webhooks',
            'pdf_binder' => 'PDF binder',
            'ownership_transfer' => 'Ownership transfer',
            'loan_reminders' => 'Loan reminders',
            'cost_reports' => 'Cost reports',
            'priority_support' => 'Priority support',
        ],
        'included' => 'Included',
        'not_included' => 'Not included',

        // The downgrade explained before it happens, and no longer word for
        // word from [[Planer och kvoter]] § Nedgradering: the text is Tony's
        // proposal, corrected against how the downgrade works after #1060 and
        // #1231 — step 4 deletes for good, which is what #1231 made true, and
        // since #1304 (ADR-0081 § 6) it takes items too when attachments are
        // not enough. What the page may promise is that containers are never
        // deleted by a downgrade — nothing more. It must not say that items
        // or costs are safe.
        //
        // **The bold is the title.** Every step is `{title, body}` and the
        // view draws the title in `<strong>`; no key carries markup. The last
        // step has a title and no body — an empty string is a missing string
        // (SprakTest), so `body` is absent rather than blank.
        'downgrade' => [
            'heading' => 'What happens if you downgrade?',
            'lead' => 'After three months, data is deleted for good, but only until your account fits within the Free plan. Containers are never deleted.',
            'intro' => 'Only in your own containers, and only as much as it takes to fit within the Free plan: attachments first, and only if that is not enough, items. A downgrade never deletes a container. Containers beyond what your plan includes are paused.',

            'steps' => [
                'freeze' => [
                    'title' => 'Your account becomes read-only.',
                    'body' => 'If a payment fails or your subscription ends, you can still view and export everything, but you can\'t add or change anything. Nothing is deleted.',
                ],
                'choose' => [
                    'title' => 'You choose what to remove.',
                    'body' => 'Your attachments are what take up the space. You\'ll see them listed, largest first, and decide which ones to keep. What you remove is deleted permanently and frees up space right away.',
                ],
                'grace' => [
                    'title' => 'You have three months.',
                    'body' => 'Renew your subscription or export your data. We\'ll remind you a month and a week before anything is removed.',
                ],
                'purge' => [
                    'title' => 'Otherwise, data is deleted automatically,',
                    'body' => 'only until your account fits within the Free plan: attachments first (those in the trash, then the newest), and only if that is not enough, items (those in the trash, then the newest). Only in your own containers. It is deleted permanently and does not go to the trash.',
                ],
                'restore' => [
                    'title' => 'Your account returns to Free.',
                ],
            ],

            // The closing paragraph: the item stays, the cost rows stay.
            'kept' => 'Containers are never deleted by a downgrade. Only what goes beyond the Free plan\'s limits is removed, and only until the account fits.',

            // The preview (decision 7). Concrete when the account is over the
            // free limit, and "everything fits" with no numbers about deletion
            // when it is not. `remove_one`/`remove_many` are two keys for the
            // same reason as `trash.expires.day`/`days`: `t()` does not
            // pluralise.
            'preview' => [
                'over' => 'The account is :over over :free.',
                'remove_one' => 'One attachment would be deleted, newest first.',
                'remove_many' => ':count attachments would be deleted, newest first.',
                'fits' => 'Everything you store at the moment fits within Free.',
                'cleanup_link' => 'Choose yourself what has to go',
            ],
        ],
    ],

    /*
     * M131 · issue #2135: startsidan, `/` — [[ADR-0119 Startsidan och
     * prissidan]] § 2–9 och docs/Design/Landningssida.md.
     *
     * **Copy är briefens, ordagrant.** Sektionerna följer ordningen i
     * briefen § 2, och det som står under *Skriv inte* i briefen står inte
     * här: ingen versionshistorik i ägarbytet, ingen kryptering i
     * förtroendesektionen och ingen ångerfunktion som produkten inte har.
     *
     * **Användningsområdena namnger *Boat* med flit.** SprakTest har en regel
     * att produktens copy inte ska namnge ett fordon; startsidan är det
     * godkända undantaget (designbriefen § 2, mergad i #2130 och #2131), och
     * provet undantar `landing.*` med den hänvisningen.
     *
     * **Inget belopp och ingen gräns här** (§ 7). Planerna kommer ur
     * App\Support\Plan\PlanSummary; planradernas namn, pris och gränser står
     * i tabellen `plan`. De generiska planorden (per year, Free, Included,
     * Founder price, Prices include VAT) delas med prissidan under `pricing.*`
     * så att samma sak inte sägs med två ord.
     */
    'landing' => [
        'meta' => [
            'title' => 'A place for everything that matters',
            'description' => 'Keep track of what you own, what it needs and everything that goes with it. Documents, costs, service records and reminders in one place.',
            'image_alt' => 'A map in Mimers that connects a home, a car, a boat, a cat and more.',
        ],

        'nav' => [
            'label' => 'Main',
            'use_cases' => 'Use cases',
            'product' => 'Product',
            'security' => 'Security',
            'pricing' => 'Pricing',
            'login' => 'Log in',
            'get_started' => 'Get started',
        ],

        // 01 – Hero. H2:an är briefens konkreta beskrivning och har nästan
        // samma visuella tyngd som H1 (§ 1).
        'hero' => [
            'heading' => 'A place for everything that matters.',
            'subheading' => 'Keep track of what you own, what it needs and everything that goes with it.',
            'primary_cta' => 'Get started for free',
            'secondary_cta' => 'See how it works',

            // Hjältens karta ([[ADR-0132 Startsidans nya uttryck]] § 2). Nycklarna
            // under nodes är noderna i components/landing/HeroMap.vue.
            'map' => [
                'label' => 'Things in Mimers and how they connect',
                'hint' => 'Pick anything to go there',
                'pause' => 'Pause',
                'play' => 'Play',
                'nodes' => [
                    'me' => 'Your Mimers',
                    'home' => 'Home',
                    'volvo' => 'Volvo V60',
                    'freya' => 'Freya',
                    'bathroom' => 'Bathroom',
                    'pumps' => 'Spare pumps',
                    'recipes' => 'Recipes',
                    'moon' => 'Moon',
                    'heat_pump' => 'Heat pump',
                    'dishwasher' => 'Dishwasher',
                    'winter_tyres' => 'Winter tyres',
                    'engine' => 'Engine',
                    'home_insurance' => 'Home insurance',
                    'brake_discs' => 'Brake discs, receipt',
                    'renew_insurance' => 'Renew insurance 1 Feb',
                    'running_costs' => 'Running costs',
                    'launch' => 'Launch 12 May',
                    'winter_storage' => 'Winter storage',
                    'service_yard' => 'Service yard',
                    'plumber' => 'Plumber €2,850',
                    'bathroom_drawings' => 'Drawings',
                    'tiles' => 'Tiles €1,640',
                    'supplier' => 'Fjordlund Pumps',
                    'pump_drawings' => 'Drawings',
                    'stock_count' => 'Count stock in June',
                    'meatballs' => 'Sunday meatballs',
                    'margin_notes' => 'Notes in the margin',
                    'photos' => 'Photos',
                    'vaccination' => 'Vaccination in March',
                    'vet_visits' => 'Vet visits',
                    'pet_passport' => 'Pet passport',
                    'heat_service' => 'Service in 5 days',
                    'heat_manual' => 'Manual',
                    'installer' => 'Installer',
                    'dishwasher_receipt' => 'Receipt',
                    'dishwasher_warranty' => 'Warranty to March 2028',
                    'dishwasher_manual' => 'Manual',
                    'tyre_change' => 'Change in April',
                    'tyre_receipt' => 'Receipt',
                    'impeller' => 'Change impeller',
                    'service_record' => 'Service record',
                    'spare_parts' => 'Spare parts',
                ],
            ],
        ],

        // 02 – Use cases. Ett område i taget. Varje område har en liten rubrik,
        // en rubrik och en krok, och bevisen ritas av komponenterna under
        // components/landing/proofs/. *Something else* väntar utan liten rubrik
        // och bevis ([[ADR-0119 Startsidan och prissidan]]
        // § Tillägg 2026-12-11 (3)). Länken *Discover Mimers for your …* ritas
        // inte, eftersom de sidorna inte finns än (issuen § 2).
        'use_cases' => [
            'heading' => 'What matters to you?',
            'items' => [
                'home' => [
                    'label' => 'Home',
                    'eyebrow' => 'Your home, always in order',
                    'heading' => 'Know your home. Take care of it.',
                    'hook' => 'When did you last change the filter? Where\'s the dishwasher receipt? Is the warranty still valid?',
                    'proof' => [
                        'tasks' => [
                            'title' => 'Coming up',
                            'items' => [
                                'filter' => [
                                    'title' => 'Change the ventilation filter',
                                    'when' => 'In 3 days',
                                ],
                                'gutters' => [
                                    'title' => 'Clean the gutters',
                                    'when' => 'Next week',
                                ],
                                'heat_pump' => [
                                    'title' => 'Service the heat pump',
                                    'when' => 'Done in June',
                                ],
                            ],
                        ],
                        'item' => [
                            'title' => 'Dishwasher',
                            'details' => [
                                'receipt' => 'Receipt attached',
                                'warranty' => 'Warranty until March 2028',
                                'manual' => 'Manual (PDF)',
                            ],
                        ],
                    ],
                ],
                'vehicles' => [
                    'label' => 'Vehicles',
                    'eyebrow' => 'Your vehicle, fully documented',
                    'heading' => 'Know your vehicle. Keep it running.',
                    'hook' => 'When is the next service due? Where\'s the receipt for the tyres?',
                    'proof' => [
                        'history' => [
                            'title' => 'The full history',
                            'body' => 'Every service, repair and owner, ready to hand over when you sell.',
                        ],
                        'service' => [
                            'title' => 'Service on time',
                            'body' => 'Reminders before the next service, inspection or tyre change.',
                        ],
                        'papers' => [
                            'title' => 'Papers in one place',
                            'body' => 'Registration, insurance, warranties and receipts.',
                        ],
                        'costs' => [
                            'title' => 'What it really costs',
                            'body' => 'Fuel, repairs and running costs over time.',
                        ],
                    ],
                ],
                'boat' => [
                    'label' => 'Boat',
                    'eyebrow' => 'Your boat, season by season',
                    'heading' => 'Ready for the season, every season.',
                    'hook' => 'When was the impeller last changed? Are the flares still in date? What did winter storage cost last year?',
                    'proof' => [
                        'current' => 'You are here',
                        'seasons' => [
                            'spring' => 'Spring',
                            'summer' => 'Summer',
                            'autumn' => 'Autumn',
                            'winter' => 'Winter',
                        ],
                        'tasks' => [
                            'antifouling' => 'Antifouling',
                            'engine' => 'Engine service',
                            'launch' => 'Launch · 12 May',
                            'safety' => 'Check the safety gear',
                            'haul_out' => 'Haul out',
                            'winterise' => 'Winterise the engine',
                            'storage' => 'Winter storage',
                        ],
                    ],
                ],
                'business' => [
                    'label' => 'Business',
                    'eyebrow' => 'Your business, shared right',
                    'heading' => 'Everyone sees what they need. Nothing more.',
                    'hook' => 'Does the new colleague have access? Has the supplier got the latest drawings? When does the consultant\'s access end?',
                    'proof' => [
                        'title' => 'Rack B3 · Spare pumps',
                        'people' => [
                            'colleague' => [
                                'name' => 'Anna Lind',
                                'role' => 'Colleague',
                                'access' => 'Can edit',
                            ],
                            'supplier' => [
                                'name' => 'Fjordlund Pumps',
                                'role' => 'Supplier',
                                'access' => 'Can view',
                            ],
                            'consultant' => [
                                'name' => 'Jonas Ek',
                                'role' => 'Consultant',
                                'access' => 'Until 31 January',
                            ],
                        ],
                        'shared' => 'Shared with three people',
                    ],
                ],
                'projects' => [
                    'label' => 'Projects',
                    'eyebrow' => 'Your project, every cost counted',
                    'heading' => 'From the first sketch to the final invoice.',
                    'hook' => 'What has the bathroom cost so far? Where\'s the plumber\'s invoice? Where are the drawings?',
                    'proof' => [
                        'title' => 'Bathroom renovation',
                        'total' => '€5,820',
                        'costs' => [
                            'plumber' => [
                                'label' => 'Plumber',
                                'amount' => '€2,850',
                            ],
                            'tiles' => [
                                'label' => 'Tiles',
                                'amount' => '€1,640',
                            ],
                            'electrician' => [
                                'label' => 'Electrician',
                                'amount' => '€1,120',
                            ],
                            'drawings' => [
                                'label' => 'Drawings',
                                'amount' => '€210',
                            ],
                        ],
                    ],
                ],
                'something_else' => [
                    'label' => 'Something else',
                    'eyebrow' => 'Your thing, your way',
                    'heading' => 'If you can name it, Mimers can keep it.',
                    'hook' => 'A recipe collection, a cat, a home network. Same tools, your structure.',
                    'ideas' => [
                        'recipes' => [
                            'title' => 'Recipes',
                            'line' => 'Your cookbook, with photos and notes in the margin.',
                        ],
                        'pets' => [
                            'title' => 'Pets',
                            'line' => 'Vet visits, vaccinations and the next reminder.',
                        ],
                        'network' => [
                            'title' => 'Network',
                            'line' => 'Devices, configs and where everything lives.',
                        ],
                        'finances' => [
                            'title' => 'Finances',
                            'line' => 'Income and costs across everything you own.',
                        ],
                        'travel' => [
                            'title' => 'Travel',
                            'line' => 'Bookings, passports and packing lists.',
                        ],
                        'studies' => [
                            'title' => 'Studies',
                            'line' => 'Notes and sources, subject by subject.',
                        ],
                    ],
                ],
            ],
        ],

        // 03 – Reminders and time.
        'reminders' => [
            'heading' => 'Never lose track of what needs attention.',
            'body' => 'Every task belongs to a thing. Mimers reminds you before maintenance, renewals and other important dates are due.',

            // Året i components/landing/YearLine.vue ([[ADR-0132 Startsidans
            // nya uttryck]] § 4). Inget årtal skrivs ut.
            'year' => [
                'months' => [
                    'jan' => 'Jan',
                    'feb' => 'Feb',
                    'mar' => 'Mar',
                    'apr' => 'Apr',
                    'may' => 'May',
                    'jun' => 'Jun',
                    'jul' => 'Jul',
                    'aug' => 'Aug',
                    'sep' => 'Sep',
                    'oct' => 'Oct',
                    'nov' => 'Nov',
                    'dec' => 'Dec',
                ],
                'tasks' => [
                    'smoke_alarms' => ['title' => 'Replace smoke alarm batteries', 'detail' => '5 Jan, Home'],
                    'car_insurance' => ['title' => 'Renew the car insurance', 'detail' => '1 Feb, Volvo V60'],
                    'vaccination' => ['title' => 'Vaccination', 'detail' => '14 Mar, Moon'],
                    'launch' => ['title' => 'Launch', 'detail' => '12 May, Freya'],
                    'spare_pumps' => ['title' => 'Count the spare pumps', 'detail' => '14 Jun, Rack B3'],
                    'inspection' => ['title' => 'Annual inspection', 'detail' => '20 Jul, Volvo V60'],
                    'chimney' => ['title' => 'Chimney sweep', 'detail' => '8 Sep, Home'],
                    'haul_out' => ['title' => 'Haul out', 'detail' => '3 Oct, Freya'],
                    'heat_pump' => ['title' => 'Service the heat pump', 'detail' => '27 Nov, Home'],
                ],
            ],
        ],

        // 04 – Product overview.
        'product' => [
            'heading' => 'Everything connected.',
            'body' => 'Documents, costs, tasks and details gather around the thing they belong to. Open any of them to see it in Mimers.',

            // Kartan i components/landing/ItemMap.vue ([[ADR-0132 Startsidans
            // nya uttryck]] § 5): bilen i mitten, sex delar och fem saker.
            // Namnet är medvetet en annan bil än den på bilden.
            'car' => 'Volvo V60',
            'wink' => 'Yes, we know that isn’t a Volvo. Your things, your pictures.',
            'parts' => [
                'switch' => 'Choose a part',
                'close' => 'Close',
                'details' => [
                    'label' => 'Details',
                    'line' => 'Registration, warranty, odometer',
                    'alt' => 'The structured details of a car',
                ],
                'documents' => [
                    'label' => 'Documents',
                    'line' => '7 files, from manual to receipts',
                    'alt' => 'The documents attached to the car, some with the cost they belong to',
                ],
                'costs' => [
                    'label' => 'Costs',
                    'line' => '9 entries, with date and supplier',
                    'alt' => 'The costs recorded for the car',
                ],
                'tasks' => [
                    'label' => 'Tasks',
                    'line' => 'Front brake pads, in 2 days',
                    'alt' => "The car's tasks, grouped as overdue, this week and upcoming",
                ],
                'history' => [
                    'label' => 'History',
                    'line' => 'Who changed what, and when',
                    'alt' => 'The history of changes to the car',
                ],
                'relations' => [
                    'label' => 'Relations',
                    'line' => '3 child items, 5 related',
                    'alt' => 'The car with its container, its related items and its child items',
                ],
            ],
            'things' => [
                'roof_box' => 'Roof box',
                'winter_tyres' => 'Winter tyres',
                'garage' => 'Garage',
                'ev_charger' => 'EV charger',
                'boat_trailer' => 'Boat trailer',
            ],
        ],

        // 06–08 – Delning, AI och förtroende är ett avsnitt
        // ([[ADR-0132 Startsidans nya uttryck]] § 7).
        'sharing' => [
            'heading' => 'Share without losing control.',
            'body' => 'You decide what each person can see and do. An AI assistant is just one more name on the list.',
            // Listan över vem som har åtkomst. Roller och nivåer står inte
            // här: de läses ur `sharing.*` och `agents.*`.
            'people' => [
                'partner' => 'Partner',
                'service_yard' => 'Service yard',
                'insurer' => 'Insurer',
                'claude' => 'Claude',
            ],
            'assistant' => 'Your AI assistant',
            'until' => 'Until 31 Mar 2027',
        ],

        // 06 – Ownership transfer. Kroken och fotnoten är beslutade
        // (Tony 2026-12-06); villkoren är ordagrant de i [[ADR-0093
        // Ägarbytets bonus till nya kunder]] och får inte kortas bort.
        'ownership' => [
            'heading' => 'When it changes hands, its records go with it.',
            'hook' => 'Selling? The buyer gets a year of Pro, on us.',
            'footnote' => 'For buyers new to Mimers, from a paid Pro account. Up to two per year. Ownership transfer is included in Pro.',

            'photo_alt' => 'A sailing boat at sunset',

            // Båtens historia, [[ADR-0132 Startsidans nya uttryck]] § 6.
            // Versionshistorik och agentregler följer inte med vid ett
            // ägarbyte och nämns därför inte.
            'log' => [
                'engine' => ['when' => '2022', 'title' => 'Engine service', 'detail' => 'Receipt and service record'],
                'mainsail' => ['when' => '2024', 'title' => 'New mainsail', 'detail' => '€6,900, with the invoice'],
                'transfer' => ['when' => 'March', 'title' => 'Freya gets a new owner', 'detail' => 'You choose what to keep, such as your private logbook.'],
                'antifouling' => ['when' => '18 April', 'title' => 'Antifouling', 'detail' => 'Already on the new owner’s schedule'],
                'launch' => ['when' => '12 May', 'title' => 'Launch', 'detail' => 'Comes back every spring'],
            ],
        ],

        // 07 – AI assistants and agents. Mikrotexten säger bara Pro och Pro+,
        // vilket är vad [[ADR-0087 MCP-server för agenter]] redan gäller.
        'ai' => [
            'heading' => 'Make your information work for you.',
            'body' => 'Assistant access is off by default and enabled per container. An assistant can never see or do more than you can.',
            'included' => 'Included in Pro and Pro+.',

            // Filmen i högra kolumnen ([[ADR-0119 Startsidan och prissidan]] § Tillägg
            // 2026-12-17 (2) punkt 7). Filmen bär innehåll, så den har etiketter.
            'video' => [
                'description' => 'Claude on a phone, answering questions about a Volvo with information from Mimers.',
                'enlarge' => 'Show the video larger',
                'play' => 'Play the video',
                'pause' => 'Pause the video',
                'close' => 'Close',
            ],
        ],

        // 08 – Trust, privacy and control. Sektionen lovar bara det som står i
        // [[ADR-0104 Säkerhetslöften]] § 7; ingen kryptering av innehållet
        // utlovas (briefen § 2, *Skriv inte*).
        'trust' => [
            'heading' => 'Your information. Your control.',
            'points' => [
                'storage' => 'Stored in Sweden and France.',
                'export' => 'Export your information, including on the Free plan.',
                'training' => 'Your content is not used for AI training.',
                'advertising' => 'No advertising or profiling based on your content.',
            ],
            'links' => [
                'security' => 'Security',
                'privacy' => 'Privacy',
                'subprocessors' => 'Subprocessors',
            ],
        ],

        // 09 – Pricing. Rubriken och brödtexten är briefens; planerna och
        // siffrorna ritas ur PlanSummary, och de generiska orden delas med
        // prissidan under `pricing.*` (§ 7 och § 2).
        'pricing' => [
            'heading' => 'Simple pricing.',
            'body' => 'Start with the essentials and choose more room and capabilities as your needs grow.',
            'see_plans' => 'See plans and pricing →',
            'recommended' => 'Recommended',
        ],

        // 10 – Final CTA.
        'final' => [
            'heading' => 'Keep what matters.',
            'body' => 'Start with one thing. The rest will follow.',
            'cta' => 'Get started for free',
        ],

        // Sidfoten, briefen § 3 och § 4.
        'footer' => [
            'label' => 'Footer',
            'about' => 'About',
            'security' => 'Security',
            'privacy' => 'Privacy',
            'terms' => 'Terms',
            'refund' => 'Refund policy',
            'subprocessors' => 'Subprocessors',
            'contact' => 'Contact',
            'pricing' => 'Pricing',
            'help' => 'Help',
            'changelog' => 'What\'s new',
        ],

        // Alt-texterna till bilderna i public/images/landing/. De beskriver
        // bilden Tony ska leverera; platshållaren ritar samma yta.
        'images' => [
            'use-vehicles' => 'A yellow classic car on a cobbled street',
        ],
    ],

    /*
     * M131 · issue #2134: prissidan, `/pricing` — [[ADR-0119 Startsidan och
     * prissidan]] § 2–8 och resources/js/pages/Pricing.vue.
     *
     * **Inget belopp, ingen gräns och ingen planlista här** (§ 7). Priserna,
     * gränserna och planernas namn kommer ur tabellen `plan` genom
     * App\Support\Plan\PlanSummary, så en ändring i planerna syns på sidan
     * utan att en sträng rörs. Det som står här är sidans egna ord: rubriken,
     * radnamnen och FAQ:n.
     *
     * **`rows` är jämförelsens radordning** (§ 3). Nycklarna är de nycklar
     * PlanSummary svarar med, plus de två prisraderna; vyn slår upp dem med
     * `pricing.rows.<nyckel>`.
     *
     * FAQ:n får inte säga något som valvet inte säger: byte av plan ur
     * [[ADR-0086 Pro, Pro+ och grundarpris]] § 1, uppsägning ur
     * återbetalningspolicyn § 4, nedgraderingen ur [[Planer och kvoter]]
     * § Nedgradering och återbetalningen ur [[ADR-0014 Prismodell]]
     * § Tillägg 2026-11-24.
     */
    'pricing' => [
        'title' => 'Pricing',
        'heading' => 'Simple pricing.',
        'upgrade_note' => 'Start with a free account, then upgrade to :plan inside Mimers.',
        'intro' => 'Start with the essentials and choose more room and capabilities as your needs grow.',

        'per_year' => 'per year',
        'free_price' => 'Free',
        'most_popular' => 'Most popular',
        'vat' => 'Prices include VAT or sales tax.',
        'currency_note' => 'The currency follows the country you pay from: kronor in Sweden, dollars in the United States and euros everywhere else.',

        // Förklaringen ur [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg
        // 2027-01-01: grundarpriset gäller den som startar en prenumeration
        // under open beta, så länge prenumerationen löper.
        'founder_explanation' => 'Founder price during open beta. We\'re still building Mimers, so you pay less. Subscribe during the beta and keep the price for as long as your subscription runs.',
        'founder_explanation_until' => 'A thank-you to our first customers. Subscribe by :date and keep your founder price for as long as your subscription runs. We won\'t raise it.',
        'discount_off' => ':amount off',
        'first_year' => 'for your first year',
        'then_per_year' => 'Then :price per year.',
        'founder_keep' => 'Yours for as long as you stay subscribed.',
        'regular_price' => 'Regular price: :price',

        // `null` är obegränsat och skrivs som ett ord, aldrig som noll (§ 3).
        'unlimited' => 'Unlimited',
        'included' => 'Included',
        'not_included' => 'Not included',
        'per_item' => ':count per item',
        'family_people' => 'Up to :count people, sharing the storage',
        'standard' => 'Standard',
        'times_standard' => ':factor× standard',

        'compare_heading' => 'Compare plans',
        'feature_column' => 'Feature',

        'cta' => [
            'free' => 'Get started for free',
            'pro' => 'Choose Pro',
            'pro_plus' => 'Choose Pro+',
        ],

        // Direkt under knapparna (§ 7).
        'links' => [
            'terms' => 'Terms',
            'refund' => 'Refund policy',
            'privacy' => 'Privacy',
        ],

        'rows' => [
            'price_per_year' => 'Price per year',
            'founder_price' => 'Founder price',
            'containers' => 'Containers',
            'storage_bytes' => 'Storage',
            'max_file_bytes' => 'Largest file',
            'versioning_max_versions' => 'Version history',
            'shared_users_per_container' => 'Shared users per container',
            'reminders_ics' => 'Reminders and calendar (ICS)',
            'export' => 'Export',
            'cost_registration' => 'Register costs',
            'cost_reports' => 'Cost reports',
            'pdf_binder' => 'PDF binder',
            'ownership_transfer' => 'Ownership transfer',
            'loan_reminders' => 'Loan reminders',
            'webhooks' => 'Webhooks',
            'ai_assistants' => 'AI assistants',
            'mcp_rate_factor' => 'Agent request limits',
            'priority_support' => 'Priority support',
            'family_members' => 'Family sharing',
        ],

        'faq' => [
            'heading' => 'Frequently asked questions',

            // [[ADR-0137 Vägen in]] § 1: registreringen nämner ingen plan.
            'upgrade' => [
                'question' => 'How do I get Pro or Pro+?',
                'answer' => 'Create a free account first. You can upgrade from inside Mimers whenever you are ready.',
            ],

            // [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-17:
            // Pro+ skiljer sig i utrymme, versionstak, agentgränser och
            // prioriterad support. Inga tal — gränserna står i planraderna.
            'switch' => [
                'question' => 'Can I switch between Pro and Pro+?',
                'answer' => 'Yes. Pro+ adds more storage, a longer version history, higher limits for AI assistants, priority support and family sharing. Everything else is the same.',
            ],

            // Återbetalningspolicyn § 4: uppsägningen stoppar förnyelsen,
            // planen gäller perioden ut.
            'cancel' => [
                'question' => 'How do I cancel my subscription?',
                'answer' => 'You can cancel at any time. Pro or Pro+ stays available until the end of the period you have paid for.',
            ],

            // [[Planer och kvoter]] § Nedgradering: read_only, tre månaders
            // frist, bilagorna först och items sist — bara i kontots egna
            // containrar. Innehåll kontot betalar för i andras containrar
            // flyttas till ägaren, det raderas inte.
            'downgrade' => [
                'question' => 'What happens to my content if I downgrade?',
                'answer' => 'If your account uses more storage than the Free plan allows, it becomes read-only and you have three months to remove files, export your data or subscribe again. After that, content in your own containers is removed for good until you are within the Free storage limit — attachments first, items only if that is not enough.',
            ],

            // [[ADR-0014 Prismodell]] § Tillägg 2026-11-24 och
            // återbetalningspolicyn § 1.
            'refund' => [
                'question' => 'Can I get my money back?',
                'answer' => 'Yes. Every payment for Pro or Pro+ can be refunded in full within 30 days, no questions asked.',
            ],

            // [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-17.
            // Ingen svarstid lovas — bara att förfrågorna besvaras först.
            'priority' => [
                'question' => 'What does priority support mean?',
                'answer' => 'Support requests from Pro+ accounts are answered first. We don\'t promise a specific response time.',
            ],
        ],
    ],

    /*
     * Issue 400 · MCP-anslutningen, se [[ADR-0087 MCP-server för agenter]]
     * Riktning 5, 12 och 19 och resources/js/pages/Mcp/Authorize.vue.
     *
     * A branch of its own at the top level: the consent page sits outside
     * `/settings` (it is reached by an OAuth client, not by the menu), and
     * its words are about the connection, not about an agent's rights — those
     * come with issue 407. `agents_*` names the page issue 407 builds; the
     * link is there already because the user is told where the rights will
     * be set, even before the page exists.
     */
    'mcp' => [
        'authorize' => [
            'title' => 'Connect an agent',
            'heading' => 'Connect :client',
            'intro' => ':client wants to connect to your Mimers account as an agent.',
            'no_access' => 'A newly connected agent has no access. You decide what it may do, and in which containers, under Agents in the settings. Nothing is shared until you turn it on there.',
            'logged_in_as' => 'Signed in as :email',
            'approve' => 'Connect agent',
            'deny' => 'Cancel',
            'reconnect_heading' => 'This agent is already connected',
            'reconnect_body' => 'Connecting the same client again reuses the agent you already have — its name, its access and its pause stay as they are.',
            'choose_heading' => 'Which agent should :client use?',
            'choose_new' => 'Connect as a new agent',
            'choose_new_disabled' => 'You already have :max agents, the maximum. Replace one of them instead.',
            'choose_replace' => 'Replace an existing agent',
            'replace_paused' => ':name (paused)',
            'pro_heading' => 'MCP requires Pro',
            'pro_body' => 'Agents that read and write in Mimers are part of Pro and Pro+. Upgrade your plan to connect :client.',
            'pro_link' => 'See plans',
            'limit_heading' => 'You already have :max agents',
            'limit_body' => 'An account can have at most :max connected agents. Disconnect one under Agents, or replace one of the agents below when you connect :client.',
            'agents_link' => 'Go to Agents',
        ],
        // Mejlets signerade bortkoppling går först till en bekräftelse:
        // länken får inte radera något när en skanner hämtar den.
        'disconnect_confirm' => [
            'title' => 'Disconnect the agent?',
            'heading' => 'Disconnect :agent?',
            'body' => ':agent loses its access and its tokens stop working at once. A new connection from the same client starts without access.',
            'confirm' => 'Disconnect agent',
            'cancel' => 'Keep the agent',
        ],
        'disconnected' => [
            'title' => 'Agent disconnected',
            'heading' => 'The agent has been disconnected',
            'body' => 'Its access and its tokens no longer work. You can connect a new agent from the same client whenever you want — it starts without access.',
        ],
    ],

    /*
     * M119 · Länken i mejlet som avbryter en anmälan om dödsfall (issue 585 ·
     * [[ADR-0112 Konto efter dödsfall]] § 9). Den enda webbdelen i ärendet.
     * Sidan ritas utan inloggning, och texten säger att kontot fungerar som
     * vanligt och att ingenting har raderats.
     */
    'estate' => [
        'cancel_report' => [
            'title' => 'Cancel the reported death',
            'heading' => 'A death has been reported for this account',
            'body' => 'If you are alive, you can cancel the report. Your account works as usual, and nothing has been deleted.',
            'confirm' => 'Cancel the report',
            'cancel' => 'Leave it',
        ],
        'report_cancelled' => [
            'title' => 'The report was cancelled',
            'heading' => 'The reported death was cancelled',
            'body' => 'Your account works as usual. Nothing has been deleted.',
        ],
        /*
         * M119 · Issue 586 · the link in the confirmation email, see
         * App\Http\Controllers\EstateObjectionController and
         * [[ADR-0112 Konto efter dödsfall]] § 9. The objection is registered
         * for staff to review; the link itself changes nothing.
         */
        'objection' => [
            'title' => 'Report that you are alive',
            'heading' => 'Are you the owner of this account?',
            'body' => 'If you are alive, tell us. We will review your report, and the account stays locked until we have done so.',
            'confirm' => 'Yes, I am alive',
            'cancel' => 'Leave it',
        ],
        'objection_recorded' => [
            'title' => 'Your report has been received',
            'heading' => 'We have received your report',
            'body' => 'Our staff will review it. The account remains locked until they have done so.',
        ],
    ],

    // The storage page, see issue 66b decisions 1–9 and [[Planer och kvoter]]
    // § Nedgradering. **A branch of its own at the top level**, like `plan`
    // and `trash`: the cleanup is step 2 of the downgrade, and the keys live
    // under `storage.*` and nowhere else. No string in a .vue file.
    //
    // Two keys for the same sentence where the number inflects
    // (`preview.one`/`many`, `confirm.one`/`many`, `result.one`/`many`/`none`):
    // `t()` does not pluralise (issue 52 decision 4), so the number picks the
    // key. `none` is a case of its own and not a zero in a plural form — a
    // cleanup where every selected row had already gone is no cleanup, and the
    // sentence should say so rather than count zero files.
    //
    // The wording comes from the document's own: "you know which forty holiday
    // photos can go and which inspection report cannot." The text points at
    // the trash and the 30 days (62a) and never says "deleted permanently" —
    // the attachments are soft-deleted ([[ADR-0008 Soft delete och
    // papperskorg]]).
    'storage' => [
        'title' => 'Storage',
        'heading' => 'Storage',
        'intro' => 'What you remove here is deleted for good and cannot be restored.',
        'text_note' => 'Text in items, tasks, costs and loans also counts toward your storage. It\'s usually small. Removing files frees the most space.',

        'account_label' => 'Account',
        'usage_heading' => 'Storage space',

        // Version history (issue 411 · [[ADR-0088 Versionshistorik för items]]
        // Riktning 1). The number is saved the moment it is chosen — a
        // picker, not text, so no Save (Tony's rule 2026-11-14, #1245). The
        // sentence says where the versions are counted: against the
        // account's storage, not as extra.
        'versioning' => [
            'heading' => 'Version history',
            'description' => 'How many earlier versions of each item are kept. They are counted toward the account\'s storage.',
            'plan_limit' => 'Your plan allows up to :count versions per item.',
            'label' => 'Versions per item',
            'saved' => 'The version limit has been saved.',
            'confirm_heading' => 'Lower the version limit?',
            'confirm_body' => 'Versions beyond the new limit are removed. This cannot be undone.',
            'confirm_action' => 'Lower the limit',
        ],

        'list_heading' => 'Attachments',
        'list_intro' => 'Largest first. Tick what can go — the forty holiday photos can, the inspection report cannot.',
        'empty' => 'The account has no attachments.',

        // Container and item per row, in that order: the context is what makes
        // the choice possible. The separator lives in the sentence and not in
        // the template.
        'row' => [
            'location' => ':container — :item',
            // A container attachment (the container's picture) has no item.
            'location_container' => ':container',
            // An attachment whose item or container is in the trash still counts
            // against the account and must be visible (decision 3).
            'trashed' => 'The container or the item is in the trash. The attachment still counts against the account.',
        ],

        // The selection preview (decision 4): computed on the client from
        // `byte_size` of the selected rows. It is a selection and not the
        // usage — the usage after a cleanup comes from the server's answer.
        'preview' => [
            'one' => 'One attachment selected: :freed will be freed and :remaining remains.',
            'many' => ':count attachments selected: :freed will be freed and :remaining remains.',
        ],

        // The ceiling of 100 ULIDs per request (decision 5). The sentence
        // states both the ceiling and what she has selected, so she knows how
        // much has to go.
        'limit_exceeded' => 'You can clear at most :max attachments at a time, and you have selected :count.',

        // The confirmation (decision 6): the number of files, the space
        // freed, and that the deletion is for good (issue 1060 — the trash
        // would free nothing once it counts against the quota).
        'confirm' => [
            'one' => 'One attachment is deleted for good and cannot be restored. :freed is freed now. Do you want to continue?',
            'many' => ':count attachments are deleted for good and cannot be restored. :freed is freed now. Do you want to continue?',
        ],

        'submit' => 'Delete for good',

        // The answer after a cleanup (decision 8). `usage` carries the
        // server's usage AFTER the cleanup, formatted with
        // Number::fileSize() — never the client's subtraction.
        'result' => [
            'one' => 'One attachment has been deleted for good.',
            'many' => ':count attachments have been deleted for good.',
            'none' => 'No attachments were removed — they were already gone.',
            'usage' => 'Usage is now :used.',
        ],
    ],

    'container' => [
        // A container that requires two-factor, seen by a member without it
        // (ADR-0092, issue 449): the name, a lock and these two lines.
        'locked' => [
            'requires' => 'Requires two-factor authentication or a passkey',
            'turn_on' => 'Set up two-factor or a passkey (Settings → Security)',
            'title' => 'Locked container',
            'aria' => ':name — requires two-factor authentication or a passkey',
        ],

        // A container the owner's plan has no room for (ADR-0138 · issue
        // 2799): readable, exportable and deletable, but not changeable.
        // `locked` above is two-factor; this is the plan.
        'dormant' => [
            'badge' => 'Paused',
            'title' => 'This container is paused',
            'owner' => 'Your plan includes one container. You can read, export and delete what is here, but not change it. Reminders are off.',
            'shared' => "The owner's plan includes fewer containers. You can read what is here, but not change it. Reminders are off.",
            'link' => 'View your plan',
            'tab_empty' => 'Tasks and costs are not listed while the container is paused. Open an item to see what belongs to it.',
            'search_note_one' => 'One paused container is not included in the search.',
            'search_note' => ':count paused containers are not included in the search.',
        ],

        // Ingen `kind`-etikett sedan issue 84 · [[ADR-0036 Containerns art]]:
        // arten är ett fritt textfält, och vyn skriver ut strängen användaren
        // matat in. `t()` returnerar nyckeln själv när uppslaget misslyckas, så
        // en etikett per värde hade gett `container.kind.Segelbåt` på skärmen
        // första gången någon skrev en egen art.

        // The link in the container's hero that opens the global search with
        // this container selected (issue 2198 ·
        // [[ADR-0121 Sökningens omfång och filter]] § 8).
        'search_in_container' => 'Search in this container',

        'nav' => [
            // Issue 101 · [[ADR-0042 Designsystemet]]: the tab row. `overview`
            // has no row in containerSections.js — it is the container's OWN
            // page and not a subpage (issue 89 · [[ADR-0039 Containerns
            // översikt]]) — and is written in `containerTabs` instead. It is
            // first because it is where the container opens.
            'overview' => 'Overview',
            // `items` comes first among the sections, like the row in
            // containerSections.js: the items are the container, the
            // categories and tags are how it is organised.
            'items' => 'Items',
            // Issue 178 · [[ADR-0050 Desktopdesignen]] § 12–15: the
            // container's documents tab. The row sits after `items` and before
            // `tasks` in containerSections.js — the place ADR-0050 § 4 gives
            // it (*Overview, Items, Documents, Tasks, Costs, History*), and
            // the last of the six that enumeration names. It is *Documents*
            // and not a list of the mockup's document types: the picture draws
            // *Manual*, *Receipt*, *Service* and *Insurance*, and those are a
            // later decision (§ 12). The tab is every attachment in the
            // container — the type is a FILTER on `attachment.kind`.
            'documents' => 'Documents',
            // Issue 174 · [[ADR-0050 Desktopdesignen]] § 4 and 16: the
            // container's task board. The row sits after `items` and before
            // `history` in containerSections.js — the place ADR-0050 § 4
            // gives it (*Overview, Items, Documents, Tasks, Costs, History*).
            // It is
            // *Tasks* (restored 2026-11-14, matching the main menu) and not the mockup's *Maintenance* beside it: the two
            // are ONE surface and the difference is a filter on
            // `recurrence_type` (§ 4, [[ADR-0042 Designsystemet]]
            // § Bildernas avvikelser).
            'tasks' => 'Tasks',
            // Issue 175 · [[ADR-0050 Desktopdesignen]] § 9: the container's
            // costs tab. The row sits after `tasks` and before `history` in
            // containerSections.js — the next step of the same enumeration
            // (*Overview, Items, Documents, Tasks, Costs, History*), whose
            // last row came with issue 178. The free half of the surface
            // lives here: the rows, the total, *this year* and the donut per
            // item. The Pro half — the period, the filters and the graph — is
            // issue 176 ([[ADR-0038 Gränsen för Pro i kostnaderna]]).
            // Renamed *Finances* in issue 1782 (ADR-0102 § Riktning 6).
            'costs' => 'Finances',
            'categories' => 'Categories',
            'tags' => 'Tags',
            // M68 · issue 419 · [[ADR-0089 Egna fält på items]] § Riktning 1:
            // the container's own typed fields, the page where they are
            // defined. It sits after the tags in containerSections.js — the
            // fields belong to the structure, like the categories — and the
            // word is the page's own (`container.fields.heading`).
            'fields' => 'Fields',
            'sharing' => 'Sharing',
            // Issue 1483: the container's own agents page, after `sharing` in
            // containerSections.js — the same word as the account's page
            // (`agents.heading`), because it is the same thing in its
            // container. The row is drawn only when the page exists.
            'agents' => 'Agents',
            'settings' => 'Settings',
            // Issue 65b decision 1: the calendar link is a WAY OUT of the
            // product — the container's tasks subscribed to from someone else's
            // calendar — and sits after the settings, before the trash. The row
            // is in the same place in containerSections.js.
            'calendar' => 'Calendar',
            // Issue 67c decision 1: the export is a WAY OUT of the product,
            // like the calendar link — but where the link feeds the container's
            // tasks into someone else's calendar, the export takes the whole
            // container out in a file. The row is in the same place in
            // containerSections.js, and it sits in the NAVIGATION and not
            // behind a setting: the export is free on every plan on purpose.
            'export' => 'Export',
            // Last, like the row in containerSections.js — the trash is where
            // you go when something went wrong (issue 62a decision 1).
            'trash' => 'Trash',
            // After the trash in both the list and the navigation: an
            // ownership transfer is the most consequential action in the
            // product and not something you do often (issue 67b decision 1).
            'transfer' => 'Ownership transfer',
            // Issue 116 · [[ADR-0043 Tre loggar]] § Händelseloggen: the last
            // tab, like the last row in containerSections.js. The history is
            // what HAS happened — no surface you work in, but the one you read
            // afterwards. Issue 101 left the place empty on purpose, in the
            // words "historiken ritas inte ännu"; that premise falls here.
            'history' => 'History',
        ],

        // Issue 89 · [[ADR-0039 Containerns översikt]]: the container's own URL
        // answers with an overview and the item list moved to `…/items`. The
        // head carries the name, the kind and the description; the two tiles
        // count what the user HERSELF reaches — never a total, never "of N",
        // never a word about rows kept back ([[ADR-0028 Åtkomst på itemnivå]]
        // § Konsekvenser, issue 73 decision 6).
        //
        // `kind` is the LABEL only. Its value is written out verbatim from
        // `container.kind`: the field is free ([[ADR-0036 Containerns art]]),
        // so no key can be built from it. The label is *Kind* and not the
        // mockup's *Category*, which is taken by the category tree on items —
        // one word, one meaning ([[ADR-0032 Produktens ord]]).
        //
        // `todos` is ONE tile, not two: `schedule` has no field separating a
        // task from maintenance and will not get one ([[ADR-0033 Produktens
        // omfång]]).
        'overview' => [
            'kind' => 'Type',
            'description' => 'Description',
            'items' => 'Items',
            // M24 · issue 702 § Beslut 2: the tile counts what is DUE, not
            // what exists — since issue 697 the count is overdue plus today.
            // The red *Overdue: :count* sub-line is unchanged.
            'todos' => 'Tasks due',
            // M146 · issue 2286: the hero's single sub-line when the tile is
            // not zero — the container's *Next*. Not pluralised (issue 52,
            // decision 4).
            'next' => ':count next',

            /*
             * Panelerna på översikten, se issue 172 · [[ADR-0050
             * Desktopdesignen]] § 7.
             *
             * `tasks` is the panel's heading and not the tile's: the tile
             * counts what is open (`todos` above) while the panel shows
             * overdue, today and undated tasks too. Both panels are called
             * *Tasks* ([[ADR-0075 Tasks som listans namn]]), and it is a
             * second key rather than a shared one because the two pages are
             * two contexts — a sentence that changes on one of them must not
             * change on the other.
             *
             * `view_all` is ONE key for both panels that link onward (tasks
             * and items): same word, same meaning, one key
             * ([[ADR-0032 Produktens ord]]).
             *
             * `account` and `storage` are labels of the details list.
             * `kind` above is its first label, now *Type* like the container
             * settings — the same word the mobile header already prints, and
             * deliberately not a second key.
             *
             * `storage` counts bytes as the user is billed for them: no dedup
             * (two attachments sharing a stored file count twice) and the
             * trash counts too (soft-deleted attachments and attachments on
             * soft-deleted items).
             *
             * The cost panel has its own empty state, `costs_empty` (ADR-0073
             * § 4). The two panels that borrow the sentences that
             * already exist for the same situation on the same container —
             * `todo.empty.nothing` and `audit.history.empty` — rather than
             * saying the same thing in a third way.
             */
            'tasks' => 'Tasks',
            // Issue 1782 · ADR-0102 § Riktning 6: the panel is named *Finances*
            // and shows the net under the total when the container has income.
            'costs' => 'Finances',
            'costs_net' => 'Net',
            // The caption inside the cost ring. The dashboard's ring says
            // *This month* because its row set is a month; the container's is
            // the whole container and has no period ([[ADR-0038 Gränsen för
            // Pro i kostnaderna]]), so it says *Total*. Two keys and not one:
            // the words name two different row sets.
            'costs_total' => 'Total',
            // The empty state of the cost panel (issue 1113 · ADR-0073 § 4):
            // the panel is always drawn and says so instead of hiding.
            'costs_empty' => 'No costs recorded yet.',
            'all_hidden' => 'All panels are hidden. Use Customize overview on a larger screen to show them again.',
            // Accessible name of the cost ring when it links to the cost page
            // (issue 1119).
            'costs_open' => 'Open costs',
            'activity' => 'Recent activity',
            // The image panel (issue 173). *Recent images* and not *Images*:
            // the panel is a glimpse of the newest five, not the container's
            // pictures — those live on the documents tab (issue 178), and a
            // heading that promised the whole set would be a heading the
            // panel does not keep.
            //
            // The panel has no empty state: it is not drawn at all when the
            // container has no images, and an image without a thumbnail is
            // drawn with `item.attachment.file_icon` — the same words about
            // the same surface as the item view's attachment section.
            'images' => 'Recent images',
            'images_empty' => 'No images yet.',
            'details' => 'Container details',
            'storage' => 'Storage',
            'storage_of' => ':used of :limit',
            'storage_unlimited' => ':used of unlimited',
            'account' => 'Account',
            'created' => 'Created',
            'view_all' => 'View all',
            'more' => '+:count more',

            // The edit mode of the overview (issue 1114 · ADR-0073 § 5). The
            // panel's name in `:panel` is the panel's own heading above.
            'customize' => [
                'open' => 'Customize overview',
                'done' => 'Done',
                'reset' => 'Reset to default',
                'hint' => 'Drag a panel by its handle to move it, and drag its bottom right corner to resize it. With the keyboard, focus the handle and use the arrow keys to move the panel, and Shift with the arrow keys to resize it.',
                'handle' => 'Move or resize :panel',
                'position' => ':panel: column :column, row :row, :width columns wide, :height rows tall',
                'hide' => 'Hide :panel',
                'hidden_heading' => 'Hidden panels',
                'add' => 'Add :panel',
                'hidden_one' => ':panel hidden',
                'added' => ':panel added at the bottom',
            ],
        ],

        'index' => [
            'title' => 'Containers',
            'heading' => 'Containers',
            'create' => 'New container',
            'empty' => 'You have no containers yet.',
            'shared' => 'Shared with you',
            'active' => 'Active',
            'make_active' => 'Make active',
            'edit' => 'Edit',
        ],

        'create' => [
            'title' => 'New container',
            'heading' => 'New container',

            'name' => 'Name',
            'kind' => 'Type',
            // The container's one free-text field beyond the name, see issue 88
            // · [[ADR-0039 Containerns översikt]]. Voluntary, and shown as
            // written: no label asks for a model or a year, because those fields
            // do not exist and must not ([[ADR-0033 Produktens omfång]]).
            'description' => 'Description',
            'account' => 'Account',
            'account_choose' => 'Choose an account',

            // Issue 422 · *Start from*: an empty container, one of the
            // account's templates, or a built-in suggestion. The built-in
            // ones live in resources/js/data/categoryPresets.js and are sent
            // as `template_content` — the server never learns what the words
            // mean ([[ADR-0004 Fria taggar och kategorier]] § Konsekvenser).
            'start_from' => 'Start from',
            'start_empty' => 'An empty container',
            'start_own' => 'Your templates',
            'start_presets' => 'Built-in suggestions',

            'submit' => 'Create',
        ],

        'edit' => [
            'title' => 'Settings',
            'heading' => 'Settings',

            'name' => 'Container name',
            'kind' => 'Type',
            'description' => 'Description',

            // The container's own currency, see issue 85 · [[ADR-0037 Valutans
            // arv]]. The field is prefilled with the container's own value and
            // is EMPTY when the container inherits — an empty box is the answer
            // "follow the account", not a missing value, and `currency_hint`
            // names the account's currency instead of saying "the account's":
            // what the container falls back on has to be readable on the page.
            'currency' => 'Currency',
            'currency_hint' => 'Leave the field empty and the container uses the account\'s currency (:currency).',

            // Issue 1254 · [[ADR-0078 Valutor ur ISO 4217]] § 4 och 5. The
            // section under the icon and the image: the currencies a cost in
            // this container may use. Each change saves at once (#1245), so
            // nothing here is a *Save*.
            //
            // `currencies_standard` names the currency that always stays:
            // it is not in the selection, but it is always allowed — saying
            // so is the difference between a rule the owner can see and one
            // she discovers when a cost is refused.
            'currencies' => 'Currencies for costs',
            'currencies_description' => 'Choose the currencies a cost in this container may use.',
            'currencies_all' => 'All currencies can be used.',
            'currencies_standard' => 'The container\'s default currency (:currency) is always allowed.',
            'currencies_add' => 'Add a currency',
            'currencies_remove' => 'Remove',
            'currencies_saved' => 'The currencies for costs have been saved.',

            // Issue 411 · [[ADR-0088 Versionshistorik för items]] Riktning 1.
            // The container's own limit for the version history. *Follow
            // account* is `null`, *Off* is 0, and a number can only be chosen
            // up to the account's limit. The choice saves at once (#1245);
            // lowering it or turning it off first asks, because the versions
            // above the new limit are removed (issue 414).
            'versioning' => 'Version history',
            'versioning_description' => 'Follow the account, turn it off for this container, or choose a lower number of versions per item.',
            'versioning_label' => 'Versions per item',
            'versioning_follow' => 'Follow account (:count)',
            'versioning_off' => 'Off',
            'versioning_saved' => 'The version limit has been saved.',
            'versioning_confirm_heading' => 'Lower the version limit?',
            'versioning_confirm_body' => 'Versions beyond the new limit are removed. This cannot be undone.',
            'versioning_confirm_action' => 'Lower the limit',

            // Issue 101: the seven sections that did not fit in the tab row are
            // gathered here — categories, tags, sharing, the calendar link, the
            // export, the trash and the ownership transfer. The heading is the
            // list's visible name and the `nav`'s accessible one: a list of
            // links without a name is a list a screen reader reads as "list".
            'sections' => 'More in this container',

            'submit' => 'Save',

            // Ett ikonval sparas direkt (Tonys regel 2026-11-14: ett val i en
            // väljare sparas direkt, text sparas med *Save*). Raden under
            // väljaren säger vad som hände, och valet syns redan i rutan
            // bredvid — därför två korta besked och ingen bekräftelsedialog.
            'icon_saved' => 'Icon saved',
            'icon_removed' => 'Icon removed',
        ],

        // The deletion, see issue 62b decisions 4 and 5. `confirm` carries the
        // container's name: a confirmation that does not say what disappears is a
        // confirmation people click away. It says that everything comes along,
        // that the container stays in the trash for 30 days and that it can be
        // restored from there — and NEVER "deleted permanently", because the
        // deletion is soft (issue 8) and that word would be untrue.
        'destroy' => [
            'action' => 'Delete the container',
            'confirm' => ':name and everything in it moves to the trash. It stays there for 30 days and can be restored from there. Do you want to continue?',
        ],

        // The container's image, see issue 159 · [[ADR-0047 Containerns bild]]
        // § Beslut — the surface. Two ways lead to the same choice: the pencil
        // on the image at the top of the container, and the section under the
        // container's settings. Both open the same sheet with the same three
        // rows, always all three, and `heading` is the name both the sheet and
        // the section carry — a user who meets the two surfaces should not
        // have to wonder whether they do the same thing.
        //
        // `camera` says what the row DOES, not what it opens: there is no
        // camera in the app — the row is a file picker with `capture`, and the
        // phone's own camera answers. A word promising a built-in camera would
        // be untrue. `device` is the other half of the same pair: the same
        // picker without `capture`, which on a phone opens the photo library.
        //
        // `remove` is the third row and is always there, also on a container
        // without an image: the sheet is one choice with three answers
        // (ADR-0047 § Beslut), and a row that comes and goes is a second shape
        // of the same sheet. App\Actions\Container\RemoveContainerCover makes
        // the call a no-op, so nothing breaks.
        'cover' => [
            'heading' => 'Container image',
            'edit' => 'Change the image',
            'camera' => 'Take a photo',
            'device' => 'Choose from your device',
            'remove' => 'Remove the image',
            'description' => 'The image is the container\'s face. It is shown in the container list, on the dashboard and at the top of the container.',

            // Issue 433 · [[ADR-0090 Dashboardens hjälte]] § 4–5. The
            // container's own heading above the shared editor; the editor's
            // slider and buttons come from `crop.*`, the same words the
            // profile picture uses. The old click picker's four keys
            // (`focus_heading`, `focus_help`, `focus_label`, `focus_reset`)
            // went with it.
            'crop_heading' => 'What to show',
            'crop_help' => 'Drag the image, or use the arrow keys, and zoom until the right part is visible.',
        ],

        // The category tree, see issue 56a decisions 1, 2, 3 and 4.
        'categories' => [
            'title' => 'Categories',
            'heading' => 'Categories',
            'description' => 'Where things belong. An item sits in at most one category, and the categories form a tree of at most five levels.',

            'name' => 'Name',
            'parent' => 'Parent category',
            'parent_root' => '— none, put it at the root —',
            'position' => 'Position',

            // Issue 1484: the row's drag handle and the surface above the
            // tree. The handle is the mouse's way to move a category; the
            // parent selector stays the keyboard's way, and it is the only
            // way under `md:`. `drop_top_level` names the surface that is
            // visible only while a drag is in progress.
            'drag' => 'Drag to move under another category',
            'drop_top_level' => 'Top level',

            'create_heading' => 'New category',
            'create' => 'Create',
            'save' => 'Save',
            'destroy' => 'Delete',
            'empty' => 'No categories yet.',

            // The question before a deletion, see issue 150 and CategoryRow.vue.
            // A category is deleted with its whole subtree, so the sentence
            // says both numbers: how many subcategories follow and how many
            // items the category or any of them sits on. `DeleteCategory`
            // refuses nothing any more — this question is the warning, and the
            // trash is the undo.
            //
            // Three keys and not one because `t()` has no pluralisation (issue
            // 52 decision 4) and a sentence that says "used on 0 items" is
            // worse than no sentence at all: `destroy_confirm` is the plain
            // category with items, `destroy_confirm_tree` the one that also
            // carries subcategories, `destroy_confirm_tree_empty` the subtree
            // with no items on any of it. A category with neither is deleted
            // without a question, and `destroy` stays the button's word.
            'destroy_confirm' => 'This category is used on :items items. Move it to the trash? You can restore it within 30 days.',
            'destroy_confirm_tree' => 'This category and its :subcategories subcategories are used on :items items. Move them to the trash? You can restore them within 30 days.',
            'destroy_confirm_tree_empty' => 'This category and its :subcategories subcategories will be moved to the trash. You can restore them within 30 days.',
        ],

        // The tag list, see issue 56a decisions 6 and 8.
        'tags' => [
            'title' => 'Tags',
            'heading' => 'Tags',
            'description' => 'Everything else you want to filter on. A tag is flat, sits alongside the category, and an item can carry any number of them.',

            'name' => 'Name',
            'color' => 'Colour',
            'color_placeholder' => '#rrggbb',
            // The colour is optional and `null` is an answer — no default
            // colour is chosen for the user (decision 8).
            'no_color' => 'No colour',

            // The colour picker, see issue 165. The dot beside the text field
            // is the button that opens the wheel, and the wheel is a dialog
            // with a hue ring, a saturation centre and a lightness slider.
            //
            // `color_open` and `color_heading` carry the same words on
            // purpose, as `title` and `heading` do above: one is the button's
            // accessible name and the other the surface's, and they are two
            // roles even when they read alike.
            'color_open' => 'Choose a colour',
            'color_heading' => 'Choose a colour',
            // The wheel's accessible name. It says what the two dimensions
            // are, because the lightness the third one needs has a control of
            // its own right below.
            'color_wheel' => 'Hue and saturation',
            'color_lightness' => 'Lightness',
            // The button that closes the picker and keeps the value. Escape
            // and a press outside do the same thing.
            'color_done' => 'Done',
            'color_close' => 'Close',

            'item_count' => 'On :count items',

            'create_heading' => 'New tag',
            'create' => 'Create',
            'save' => 'Save',
            'destroy' => 'Delete',
            'empty' => 'No tags yet.',

            // The question before a deletion, see issue 150 and TagRow.vue.
            // The count is the SAME scoped hit counter the row shows
            // (`container.tags.item_count`): a recipient who reaches four
            // items is asked about her four, never about the container's
            // ninety. Only asked when the count is greater than zero — a tag
            // on nothing is deleted without a question, as before.
            'destroy_confirm' => 'This tag is used on :count items. Move it to the trash? You can restore it within 30 days.',
        ],

        /*
         * The container's own fields, see M68 · issue 419 ·
         * [[ADR-0089 Egna fält på items]] § Riktning 1–4 and
         * resources/js/pages/Containers/Fields.vue.
         *
         * **`label` is the field's heading and the user writes it herself** —
         * the system does not know what *Litre* or *Model year* means, so no
         * key can be built from it. `type` is the system's and its three
         * words live under `field.type.*`.
         *
         * `count` is the sentence the issue asks for: how many of the limit
         * the container uses, e.g. *12 of 25 fields*. `limit_reached` is the
         * same number on its own, shown where the form would have been when
         * the container is full.
         *
         * `type_locked` explains a disabled select: a field with values
         * cannot change type ([[ADR-0089 Egna fält på items]] § Riktning 3).
         * A greyed control without a reason looks like a broken page.
         *
         * `drag`, `move_up` and `move_down` are the three ways to change the
         * order: the handle's tooltip and the two buttons the keyboard uses.
         * The order itself is saved by the list, not the row.
         *
         * `destroy_body` names the trash and the 30 days, like every other
         * deletion question since ADR-0008: the field and its values can be
         * restored, and the sentence says so instead of "deleted for good",
         * which would be untrue.
         */
        'fields' => [
            'title' => 'Fields',
            'heading' => 'Fields',
            'description' => 'Your own fields for the items in this container. A field has a heading and a type, and every item can fill it in.',

            'label' => 'Heading',
            'type' => 'Type',
            'count' => ':used of :limit fields',
            'limit_reached' => 'The container has reached its limit of :limit fields.',

            'type_locked' => 'The type cannot be changed: the field already has values.',

            'drag' => 'Drag to change the order',
            'move_up' => 'Move up',
            'move_down' => 'Move down',

            'create_heading' => 'Add field',
            'create' => 'Add',
            'save' => 'Save',
            'destroy' => 'Delete',
            'empty' => 'No fields yet.',

            'destroy_heading' => 'Delete “:label”?',
            'destroy_body' => 'The field and its values go to the trash. You can restore them within 30 days.',
            'destroy_confirm' => 'Delete',
        ],

        /*
         * Issue 422 · templates in the container's settings, see
         * resources/js/pages/Containers/Create.vue and Edit.vue and
         * resources/js/components/templates/**.
         *
         * **The apply preview is the point of the section.** A template adds
         * categories and fields, but a field whose heading already exists is
         * skipped ([[ADR-0089 Egna fält på items]] § Riktning 6), and the
         * reader has to see that BEFORE she applies — not as a surprise in
         * the flash message afterwards. `preview_categories` and
         * `preview_fields` count what will be added; `preview_skipped` names
         * the fields that will not be, one heading each.
         *
         * **The save question names the account.** A template belongs to the
         * account and not to the container (ADR-0089 § Riktning 6), and the
         * sentence says so — otherwise the reader cannot know where to look
         * for it afterwards. It also says that no items follow, because a
         * template without its items is the whole point.
         */
        'templates' => [
            'save_heading' => 'Save as template',
            'save_description' => 'Save this container\'s categories and fields as a template on the account. No items follow.',
            'save' => 'Save as template',
            'save_dialog_heading' => 'Save as template',
            'name' => 'Template name',
            'save_confirm' => 'Save',
            'include_agent_rules' => 'Include agent rules',

            'preview_heading' => 'What will be added',
            'preview_categories' => 'Categories: :count',
            'preview_fields' => 'Fields: :count',
            'preview_no_fields' => 'No fields will be added.',
            'preview_skipped' => 'Skipped — the heading already exists: :labels',
            'preview_none_skipped' => 'No fields will be skipped.',
            'preview_agent_rules' => 'Agent rules the container will get',
        ],

        /*
         * The container's task board, see issue 174 · [[ADR-0050
         * Desktopdesignen]] § 4 and 16 and
         * resources/js/pages/Containers/Tasks.vue.
         *
         * **Three of the four column headings are not here.** *Overdue*,
         * *Today* and *Upcoming* are the groups the server sorts the open
         * rows into, and they keep the words they already have under
         * `todo.group.*` — the same group, the same word, one key. A copy
         * under `container.tasks.*` would be a second truth about what a
         * group is called, and the two would drift the day one of them was
         * reworded. `done` is the fourth column and IS new: the server has
         * no such group constant — *Done* is a list of closed occurrences
         * and not one of `ListTodo`'s three groups (decision 3).
         *
         * **The two shortcuts borrow the tab row's words.** They lead to the
         * calendar feed and the export, which is exactly what
         * `container.nav.calendar` and `container.nav.export` name, and a
         * second pair of words for the same two destinations would be the
         * same drift in the other direction. Only the section's own heading
         * is new.
         *
         * **`filter_maintenance` names the filter, not the rows.** The box
         * is unticked by default, so the sentence has to read as a
         * restriction and not as the state of the board: *Recurring tasks
         * only*, never *All tasks*. The key keeps its name (M28 · issue 248)
         * — only the word changed, because the filtered rows are the
         * recurring tasks and *Maintenance* named something else.
         *
         * The page's `title` and `heading` are two keys with the same word,
         * like every other container page (`container.categories`,
         * `container.tags`): the browser tab and the page heading are two
         * surfaces, and the day one of them needs to say more than the other
         * the key is already there.
         */
        'tasks' => [
            'title' => 'Tasks',
            'heading' => 'Tasks',
            'filter_maintenance' => 'Recurring tasks only',
            'done' => 'Done',
            'empty' => 'No tasks in this container.',
            'shortcuts' => 'Shortcuts',
            'quick' => [
                'label' => 'New task title',
                // `:place` is *Inbox* or the item's name: the placeholder says
                // where the task lands ([[ADR-0074 Registrering i vyn]]
                // § Tillägg 2026-12-10, punkt 5).
                'placeholder' => 'Add a task to :place…',
                'submit' => 'Add',
                'hidden' => 'The task was added, but the current tab or filter hides it.',
            ],
        ],

        /*
         * The container's costs tab, see issue 175 · [[ADR-0050
         * Desktopdesignen]] § 9 and resources/js/pages/Containers/Costs.vue.
         *
         * **The free half of the cost surface, and the words say so.**
         * [[ADR-0038 Gränsen för Pro i kostnaderna]] draws the line at the
         * QUESTION: a fixed summary the user cannot ask anything of is free,
         * everything queryable is Pro. `total` and `this_year` are the two
         * fixed periods on this page — neither can be changed — and `total`
         * is ONE key for both the tile and the caption inside the donut,
         * because the two name the same row set: the whole container
         * ([[ADR-0040 Underträdets summor]]). It is a key of its own and not
         * `container.overview.costs_total`: the two pages are two surfaces,
         * and a sentence that changes on one of them must not change on the
         * other.
         *
         * `upgrade`, `upgrade_owner` and `upgrade_link` are the Pro surface
         * that stands where issue 176 will draw the period picker, the
         * filters and the graph. The sentence names the feature and not the
         * plan, like `error.plan.feature_unavailable`; the link is its own
         * key because the string is also readable as a sentence on its own,
         * and markup inside a translation is either escaped text or
         * `v-html` (issue 65b decision 5). The owner sentence is what a GUEST
         * meets instead of the link: she is not a member of the container's
         * account and cannot open that account's plan page at all.
         *
         * `add` is the label of the collapsible form above the table (issue
         * 1170 · [[ADR-0074 Registrering i vyn]]); a cost belongs to an item
         * ([[ADR-0016 Kostnadsregistrering]]), so `add_choose_item` is the
         * item picker's own question inside it. `created_hidden` is the
         * status line when the period, filter or page hides the new row.
         *
         * The five column words are the table's. `item` is the item's name,
         * printed verbatim: it is the user's own word and is never looked up
         * here (the same rule as `container.overview.costs`'s slices).
         */
        'costs' => [
            'title' => 'Finances',
            'heading' => 'Finances',

            'add' => 'Add cost',
            'add_choose_item' => 'Which item?',
            'created_hidden' => 'The cost was added, but the current period, filter or page hides it.',

            'total' => 'Total',

            // The donut panel's heading. It names the BREAKDOWN and not the
            // total, because the ring's own caption already says *Total* —
            // and the axis is the item and not the category
            // ([[ADR-0040 Underträdets summor]]: `item_transaction` has no category
            // column, and the slices are the items that carry rows).
            'donut' => 'Expenses by item',

            'empty' => 'The container has no costs registered.',

            'date' => 'Date',
            'description' => 'Description',
            'item' => 'Item',
            'supplier' => 'Supplier',
            'amount' => 'Amount',

            // Issue 1782 · ADR-0102 § Riktning 6: the direction filter and the
            // counterparty's new name in the filter.
            'filter_kind' => 'Type',
            'kind_expenses' => 'Expenses',
            'kind_income' => 'Income',
            'counterparty' => 'Counterparty',

            // The pagination. `page` is the whole sentence and not the two
            // numbers joined in the view: the order of "page" and "of" is the
            // language's, and `t()` has no pluralisation to hide it behind
            // (issue 52 decision 4).
            'previous' => 'Previous',
            'next' => 'Next',
            'page' => 'Page :page of :last',

            'upgrade' => 'Reports and filters require the Pro plan.',
            'upgrade_owner' => 'The account owner can upgrade the plan.',
            'upgrade_link' => 'See plans',

            /*
             * The Pro part, see issue 176 and [[ADR-0050 Desktopdesignen]] § 9.
             *
             * `from`/`to` name the two ends of the period, and the picker is a
             * range and not a preset list: the server fills both ends from the
             * current calendar month only when neither was given. An empty
             * field therefore means "open" — the question *everything up to
             * this date* is answered as asked and never silently made into a
             * reversed, empty period.
             *
             * `category` is the item's category — `item_transaction` has no category
             * column ([[ADR-0040 Underträdets summor]]) — and `other` is the
             * bucket the engine returns with a null key for rows on items
             * without one. It is not a category in the container: it is the
             * rows that have none.
             *
             * `comparison_percent` carries the sign in its value, so `+12%` and
             * `-4%` are the same sentence with different numbers and the view
             * never assembles it from a plus sign and a unit.
             */
            'filter_aria' => 'Filter the report',
            'filter_from' => 'From',
            'filter_to' => 'To',
            'filter_category' => 'Category',
            'filter_tags' => 'Tags',
            'filter_tags_help_label' => 'How tag filtering works',
            'filter_tags_help' => 'A transaction matches a tag when the transaction itself or its item has it. With several tags, all must match.',
            'filter_all' => 'All',
            'filter_submit' => 'Apply',
            'filter_clear' => 'Clear',

            'chart' => 'Expenses over time',
            'chart_income' => 'Expenses and income over time',
            'breakdown' => 'Expenses per category',
            'other' => 'Other',

            'comparison_percent' => ':percent%',

            // ADR-0131: one currency and one period at a time. The currency
            // picker is the browser's own and never asks the server.
            'period' => 'Period',
            'period_month' => 'This month',
            'period_year' => 'This year',
            'period_12m' => 'Last 12 months',
            'period_all' => 'All time',
            'period_custom' => 'Custom dates',
            'filters' => 'Filters',
            'filters_count' => 'Filters (:count)',
            'currency' => 'Currency',
            'by_currency' => 'By currency',
            'all_time' => 'All time',
            'stat_expenses' => 'Expenses',
            'stat_income' => 'Income',
            'stat_net' => 'Net',
            'stat_vs_previous' => 'Expenses vs. previous period',
            'stat_expenses_this_year' => 'Expenses this year (:year)',
            'nothing_to_compare' => 'Nothing to compare with',

            // A Pro user's table always follows the period, so its empty state
            // is a statement about the filter and never about the container:
            // *The container has no costs registered* would be false the moment
            // a month without rows was selected.
            'empty_filtered' => 'No costs in the selected period.',
        ],

        /*
         * The container's documents tab, see issue 178 · [[ADR-0050
         * Desktopdesignen]] § 12–15.
         *
         * **`kind` names the three types the data model actually has.** The
         * mockup draws *Manual*, *Receipt*, *Service* and *Insurance* beside
         * each other, and those are a later decision (§ 12): `attachment.kind`
         * is `image`, `document` or `other`, derived from the sniffed MIME type
         * by App\Actions\Attachment\StoreAttachment::kindFromMime(), and the
         * filter offers exactly those three. The picture's four types would be
         * a filter the rows cannot answer.
         *
         * **`uploads` is the billing account's name**, and the sentence is the
         * whole of it: an upload in the container is charged to that account
         * (§ 15), and the bar sits above the list so that the number is read
         * BEFORE the button rather than after a rejected upload.
         * `unlimited` has no `:limit` — an account without a ceiling shows its
         * consumption and nothing else.
         *
         * **`recent_empty` is not written.** The *Recently opened* strip is
         * drawn only when the user has opened something here; a heading over
         * nothing is a claim that something exists. There is therefore no key
         * for that state — the view omits the panel.
         *
         * `page` is the whole sentence and not two numbers joined in the view:
         * the order of "page" and "of" is the language's (the same rule as
         * `container.costs.page`).
         */
        'documents' => [
            'title' => 'Documents',
            'heading' => 'Documents',
            // The line under the heading. `:container` is the container's own
            // name, written by the user and never looked up.
            'subheading' => 'All documents belonging to :container',

            'add' => 'Add document',
            'add_choose_item' => 'Which item?',
            // Shown when a finished upload is not among the rows now listed
            // (the filter or the page hides it).
            'uploaded_hidden' => 'The document was uploaded, but the current filter or page hides it.',

            'empty' => 'The container has no documents.',
            'empty_filtered' => 'No documents match the filter.',

            'recent' => 'Recently opened',
            // A card in the *Recently opened* strip. `:date` comes from the
            // date rule (`date.*`) and not from a second formatting.
            'opened' => 'Opened :date',

            'date' => 'Uploaded',
            'filename' => 'File',
            'item' => 'Item',
            'uploader' => 'Uploaded by',
            'size' => 'Size',
            'download' => 'Download',
            'actions' => 'Actions',

            'view_label' => 'View',
            'view_list' => 'List',
            'view_grid' => 'Grid',

            'sort_label' => 'Sort',
            'sort_newest' => 'Newest first',
            'sort_oldest' => 'Oldest first',
            'sort_name' => 'Name',
            'sort_size' => 'Size',

            // `type` names the FIELD in the filter and the COLUMN in the
            // table; its three values are the words under
            // `item.attachment.kind.*` and not copies: one word, one meaning,
            // and a filter that named a type differently from the row it
            // filters would be two names for the same thing.
            'filter_aria' => 'Filter the documents',
            'type' => 'Type',
            'filter_item' => 'Item',
            'filter_uploader' => 'Uploaded by',
            'filter_from' => 'From',
            'filter_to' => 'To',
            'filter_all' => 'All',
            'filter_submit' => 'Apply',
            'filter_clear' => 'Clear',

            /*
             * The filter column (M24 · Decisions 1–3) and the search field in
             * the toolbar (Decision 4).
             *
             * **The column is the same question as the bar, with multi-select
             * and one group per line.** `filter_all_documents` and
             * `filter_all_uploaders` are the *no choice* rows — a checkbox
             * group cannot express "none of them", so the empty group has its
             * own row that carries the total. `filter_dates` is the group
             * heading; the two date fields reuse `filter_from` and `filter_to`
             * so the column and the mobile bar name them the same.
             *
             * **`search_*` is the free-text search over the LIST** and not the
             * `filter_item_search` over the item OPTIONS: one asks the server
             * for rows, the other only hides rows already on screen.
             */
            'filter_heading' => 'Filter',
            'filter_clear_all' => 'Clear all',
            'filter_all_documents' => 'All documents',
            'filter_item_search' => 'Search items',
            'filter_all_uploaders' => 'All users',
            'filter_dates' => 'Date range',
            'search_label' => 'Search documents',
            'search_placeholder' => 'Search documents…',

            'previous' => 'Previous',
            'next' => 'Next',
            'page' => 'Page :page of :last',

            // The storage bar (§ 15). `uploads` names the account an upload
            // here is charged to; the three below are its numbers.
            'uploads' => 'Uploads are charged to :account',
            'of' => ':used of :limit',
            'unlimited' => ':used used',
            // The number beside the bar. Drawn only when there is a ceiling to
            // fill, and hidden from a screen reader — the sentence above it
            // already states the same ratio.
            'percent' => ':percent%',
        ],
    ],

    /*
     * The event log as a sentence, see issue 116 and [[ADR-0043 Tre loggar]]
     * § Händelseloggen.
     *
     * **One key per action, and the key IS the action name.** `audit_log.action`
     * is an open namespace whose values are the constants on App\Models\AuditLog
     * (`item.created`, `container.transferred`), and the two dot-separated
     * parts are already the shape a translation key wants: the string for
     * `item.created` is `ui.audit.action.item.created`, and nothing has to be
     * mapped, spelled out or kept in sync by hand. SprakTest reads the
     * constants off the model and proves every one of them resolves — a new
     * action without a sentence falls there and not in a view.
     *
     * **The sentence is the whole row.** `:user` is the acting person's name,
     * looked up when the row is read (App\Actions\Audit\PresentAuditEvents) —
     * never stored in the log, because a log that remembers what someone was
     * called is a second register of what the user wrote. `:item` is the
     * item's name or its neutral replacement, and `:fields` the names of the
     * fields a change touched. Attributes an action does not use are simply
     * left in the string; `translate()` replaces what it finds and leaves the
     * rest alone.
     *
     * **Two sentences have no `:user`, and that is deliberate.**
     * `container.purged` and `account.deleted` are written by the nightly job
     * and not by a person: `audit_log.user_id` is null for them, and the
     * resource does not invent a system user (issue 40 decision 11). Had they
     * carried `:user` they would have been rendered as "a former user
     * permanently deleted the container" — a sentence about someone who was
     * never there. Every other action IS a person's, and a row whose user has
     * since been deleted meets the replacement: [[ADR-0043 Tre loggar]]
     * § Konsekvenser, a deleted user's rows show *a former user*.
     *
     * The words for the two replacements and for the fields live below; the
     * heading and the empty state live under `history`.
     */
    'audit' => [
        'history' => [
            // The tab's label, the page's heading and the browser tab. The
            // `title` key is the same word as `heading` and still its own key:
            // every other container page carries one (`container.categories`,
            // `container.tags`), and the day a page title needs to say more
            // than its heading does, the key is already there.
            'title' => 'History',
            'heading' => 'History',
            // The first time, and not "nothing matches": without a filter the
            // log is the whole content of the tab, so an empty list means
            // nothing has happened here yet (issue 99's two states).
            'empty' => 'Nothing has happened here yet.',
            // The second state, since issue 179 put filters on the page
            // ([[ADR-0050 Desktopdesignen]] § 17): with a filter set, an empty
            // list means the question had no answer — never that nothing has
            // happened. Saying *nothing has happened here yet* under a filter
            // would be untrue, and the two states mean different things.
            'empty_filtered' => 'No events match the filter.',
            // The day's heading, with the day's own count under it: the row
            // says when, the heading says how many that day held. It is also
            // the count on an active item's row (issue 180), where the thing
            // counted is the item's events — same words, same thing.
            'day_count' => ':count events',
            // The three charts (issue 180 · [[ADR-0050 Desktopdesignen]]
            // § 17): the headings of the two cards, and the panel's own. The
            // words name the set the numbers are drawn from, like
            // `container.overview.*` does for its panels.
            'activity_over_time' => 'Activity over time',
            'activity_types' => 'Activity types',
            'recent_items' => 'Recently active items',
            // The two column headings of the bar chart's text alternative, and
            // the word under the donut's total. *Events* is the noun the rest
            // of the tab counts in; a chart that said *count* would be the
            // only place in the product that does.
            'chart_date' => 'Day',
            'chart_events' => 'Events',
            // A row without a `subject_type` ([[ADR-0043 Tre loggar]]
            // § Händelseloggen — the name space is open). It is counted as its
            // own slice rather than dropped, so the donut sums to the total
            // the heading promises, and this is the word it is drawn with.
            'type_other' => 'Other',
            // The filter field (issue 179 § Beslut 4). The query string carries
            // the values; these are their names in the form.
            'filter_aria' => 'Filter the history',
            // The container select, which only the GLOBAL history has (M30 ·
            // issue 272): the tab is already inside a container, and the page
            // over the whole account has to say which one it shows. The three
            // words are the field's label, the empty choice, and the choice
            // for the rows that belong to no container at all (the third
            // branch of ListAuditEvents — `account.deleted`). *All containers*
            // is not
            // `filter_all`: this one names what it lets through, because the
            // list below it is a list of containers.
            'filter_container' => 'Container',
            'filter_container_all' => 'All containers',
            'filter_account' => 'Account activity',
            'filter_type' => 'Type',
            'filter_user' => 'User',
            // The agent select, beside *User* (issue 428): only agents that
            // occur in the rows the reader may see, and each option names the
            // agent and the person it acts for — two agents may share a name,
            // and the owner is what tells them apart.
            'filter_agent' => 'Agent',
            'filter_agent_option' => ':agent (:owner)',
            'filter_item' => 'Item',
            'filter_from' => 'From',
            'filter_to' => 'To',
            'filter_all' => 'All',
            'filter_submit' => 'Filter',
            'filter_clear' => 'Clear filters',
            // The place an account row stands in, on the global history (M30 ·
            // issue 272). A row with `container: null` belongs to the account
            // and not to any container, and the row has to say so where the
            // container's name would have stood — an empty slot reads as a
            // rendering fault, and the row is not broken, it is account-wide.
            // *Account* is a PLACE and not the actor: the actor is already in
            // the sentence (`:user`), which is why it is not *Account
            // activity* here.
            'account_place' => 'Account',
        ],

        /*
         * The words for `audit_log.subject_type`, see [[ADR-0043 Tre loggar]]
         * § Händelseloggen and issue 179.
         *
         * `subject_type` is a domain name and not a class name, and the type
         * filter on the history tab offers the ones that actually occur in the
         * container's readable rows — so the key is the value, exactly like
         * `audit.action.*` and `audit.field.*`. A `subject_type` added without
         * a word here shows as `audit.subject.<value>` in the filter and is
         * found the first time someone opens it.
         *
         * They are plural nouns and not sentences: the slot is a select option
         * that groups rows ("Costs", "Tasks"), never the subject of a sentence.
         */
        'subject' => [
            'account' => 'Account',
            'attachment' => 'Files',
            'calendar_feed' => 'Calendar links',
            'category' => 'Categories',
            'container' => 'The container',
            'container_access' => 'Access',
            'cost_entry' => 'Costs',
            'field' => 'Fields',
            'invitation' => 'Invitations',
            'item' => 'Items',
            'loan' => 'Loans',
            'ownership_transfer' => 'Transfers',
            'schedule' => 'Tasks',
            'schedule_occurrence' => 'Task occurrences',
            'tag' => 'Tags',
        ],

        /*
         * The neutral replacement, see [[ADR-0043 Tre loggar]] § Konsekvenser
         * and issue 116.
         *
         * The log outlives what it is about: the foreign keys were dropped in
         * issue 107, an item can be purged and a user deleted, and a row that
         * pointed at them still stands. It is shown with a replacement and
         * NEVER with an empty field — a blank space reads as a rendering
         * fault, and the row is not broken, it is old.
         *
         * Both are noun phrases and not sentences, because that is the slot
         * they fill: `:user` is the subject of the sentence and `:item` the
         * object, so "a former user created a deleted item" is a complete and
         * truthful sentence. Lower case on purpose — they are substituted
         * mid-sentence, and only `container.purged` and `account.deleted`
         * begin one.
         */
        'fallback' => [
            'user' => 'a former user',
            'item' => 'a deleted item',
            // The container, on the dashboard's activity panel (issue 126):
            // the row stands outside its container there and names it, and a
            // container that has been purged — or is in the trash — has no
            // name left to give. Same rule as the two above: the replacement
            // is a sentence the user reads, never a blank field.
            'container' => 'a deleted container',
        ],

        /*
         * The actions, one sentence each — the key is the action (see the
         * block comment above). `:user` opens every sentence a person wrote,
         * `:item` names the item when the action is about one, and `:fields`
         * lists what a change touched.
         *
         * `:item` is the item's NAME and never its ULID or its id: the id is
         * an internal running number that never leaves the building
         * ([[Datamodell – översikt]]), and the ULID is an identifier, not
         * something a person reads.
         */
        'action' => [
            'account' => [
                'deleted' => 'The account and its content were permanently deleted',
                'two_factor_required' => ':user required two-factor authentication for everyone the account shares with',
                'two_factor_released' => ':user stopped requiring two-factor authentication for the account',
            ],

            'access' => [
                'granted' => ':user gave someone access',
                'updated' => ':user changed :fields on an access',
                'revoked' => ':user revoked an access',
                'agent_level_changed' => ':user changed what a member\'s agents may do in the container',
            ],

            'agent' => [
                'enabled_in_container' => ':user turned an agent on in the container',
                'disabled_in_container' => ':user turned an agent off in the container',
            ],

            'attachment' => [
                'created' => ':user added a file to :item',
                'deleted' => ':user moved a file on :item to the trash',
                'restored' => ':user restored a file on :item',
                // Issue 242: one sentence for BOTH rows of a move between
                // containers — the `out` row and the `in` row — and no `:item`
                // in it. The log row's own item column says where the reader
                // is, and `:item` would be the SOURCE item on the `out` row,
                // which would read as "moved a file TO" the item it left.
                // The direction itself lives in `meta.direction`; the wording
                // ADR-0053 § 7 asks for ("out of" / "into the container") needs
                // a frontend change and belongs to issue 243.
                'moved' => ':user moved a file',
                // Only ever written in the target container, with `item_id` set
                // to the target — so `:item` is true here.
                'copied' => ':user copied a file to :item',
            ],

            'calendar_feed' => [
                'created' => ':user created a calendar link',
                'revoked' => ':user revoked a calendar link',
            ],

            'category' => [
                'created' => ':user created a category',
                'updated' => ':user changed :fields on a category',
                'deleted' => ':user deleted a category',
                // One row for the whole action and not one per category it
                // creates (issue 111): the set is what the person chose.
                'template_applied' => ':user applied a set of categories',
            ],

            'container' => [
                'created' => ':user created the container',
                'two_factor_required' => ':user required two-factor authentication to open the container',
                'two_factor_released' => ':user stopped requiring two-factor authentication to open the container',
                'updated' => ':user changed :fields on the container',
                // Issue 1254 · [[ADR-0078 Valutor ur ISO 4217]] § 4. Its own
                // action and not a field on `container.updated`: the currency
                // selection is a list, written by its own route, and
                // `meta.values.allowed_currencies` carries both lists.
                'currencies_updated' => ':user changed the currencies for costs on the container',
                // Issue 512 · ADR-0100: the text is never in `meta`, only the revision.
                'agent_rules_updated' => ':user changed the agent rules for the container',
                'deleted' => ':user moved the container to the trash',
                'restored' => ':user restored the container from the trash',
                'transferred' => ':user transferred the container to another account',
                // No `:user` — see the block comment above. The container was
                // emptied thirty days after it was put in the trash, and the
                // row is what the log's own cleanup counts twelve months from
                // (issue 107 and issue 115).
                'purged' => 'The container was permanently deleted',
            ],

            'cost_entry' => [
                'created' => ':user registered a cost on :item',
                'updated' => ':user changed :fields on a cost on :item',
                'deleted' => ':user deleted a cost on :item',
            ],

            // Issue 423 · [[ADR-0089 Egna fält på items]] § Riktning 8. The
            // label is free text and never appears in the log; the row says
            // only that a field definition was deleted.
            // Issue 1564: an export that could still be downloaded was
            // deleted, and its file with it.
            'export' => [
                'deleted' => ':user deleted an export',
            ],

            'field' => [
                'deleted' => ':user deleted a field',
            ],

            // Issue 618 · [[ADR-0115 Seriefält]] § 8. A series value has no
            // trash: the log carries the value and its time, and the row says
            // what happened. The field's label and the measurement live in
            // `meta`, never in the sentence.
            'field_point' => [
                'recorded' => ':user recorded a value in a series on :item',
                'updated' => ':user changed a value in a series on :item',
                'deleted' => ':user deleted a value in a series on :item',
            ],

            'invitation' => [
                'created' => ':user sent an invitation',
                // Issue 430: the level (and agent ceiling) of a waiting
                // invitation was changed. The address never appears in the
                // log, and the row says what was touched, not what it said.
                'updated' => ':user changed the level of an invitation',
                'revoked' => ':user withdrew an invitation',
                'accepted' => ':user accepted an invitation',
                'rejected' => ':user declined an invitation',
            ],

            'item' => [
                'created' => ':user created :item',
                'updated' => ':user changed :fields on :item',
                'deleted' => ':user moved :item to the trash',
                'restored' => ':user restored :item from the trash',
                'moved' => ':user moved :item',
                // Its own action and not a field on `item.updated`: a tag is
                // a link to another table, and `meta` carries which tags were
                // added and removed (issue 109).
                'tags_changed' => ':user changed the tags on :item',
            ],

            'item_link' => [
                'created' => ':user linked :item to another item',
                'deleted' => ':user removed a link on :item',
                'restored' => ':user restored a link on :item',
            ],

            'loan' => [
                'created' => ':user lent out :item',
                'updated' => ':user changed :fields on a loan of :item',
                // Its own action and not `loan.updated`: getting the item
                // back is what a loan exists for (issue 110).
                'returned' => ':user got :item back',
                'deleted' => ':user deleted a loan of :item',
            ],

            'occurrence_dependency' => [
                'created' => ':user made a task on :item depend on another',
                'deleted' => ':user removed a dependency between tasks on :item',
            ],

            'ownership_transfer' => [
                'offered' => ':user offered to transfer the container',
                'revoked' => ':user withdrew the transfer',
                'rejected' => ':user declined the transfer',
            ],

            'schedule' => [
                'created' => ':user created a task on :item',
                'updated' => ':user changed :fields on a task on :item',
                'deleted' => ':user deleted a task on :item',
                // Issue 240: one sentence for BOTH rows of a move between
                // containers — the `out` row and the `in` row — and no `:item`
                // in it, for the same reason as `attachment.moved`: the log
                // row's own item column says where the reader is, and `:item`
                // would be the SOURCE item on the `out` row, which would read
                // as "moved a task TO" the item it left. Within one container
                // the single row carries `from_item`/`to_item` instead, and
                // `:item` is the target.
                'moved' => ':user moved a task',
            ],

            'schedule_dependency' => [
                'created' => ':user made a task on :item depend on another',
                'deleted' => ':user removed a dependency between tasks on :item',
            ],

            'schedule_occurrence' => [
                // The occurrence the completion OPENS is not logged — it is a
                // consequence and not an action (issue 110).
                'completed' => ':user completed a task on :item',
                // Skipping is its own action and not a completion with a
                // flag: the history tells them apart, and the next interval
                // due date is counted from a different date (issue 110).
                'skipped' => ':user skipped a task on :item',
                'reopened' => ':user reopened a task on :item',
                // The list and the status were changed (M26 · issue 235). The
                // same sentence as `schedule.updated`: the row is read by a
                // person, and which of the two changed is what `meta.changed`
                // and the field words below say.
                'changed' => ':user changed :fields on a task on :item',
            ],

            'tag' => [
                'created' => ':user created a tag',
                'updated' => ':user changed :fields on a tag',
                'deleted' => ':user deleted a tag',
            ],
        ],

        /*
         * The names of the fields a change touched, see [[ADR-0043 Tre
         * loggar]] § Händelseloggen: *the row says that the name and the note
         * changed, not what they said*. `meta.changed` carries the column
         * names, and these are their words — the key is the value in `meta`,
         * so a field added to an update action without a word here shows as
         * `audit.field.<column>` in the row and is found the first time
         * someone reads it.
         *
         * The values are noun phrases, because they are substituted into
         * `:fields` — the list a sentence like ":user changed :fields on the
         * item" reads out. Free text never appears here or anywhere else in
         * the log: not the name, the description, the note, the file name or
         * the supplier.
         */
        'field' => [
            'allowed_currencies' => 'the currencies for costs',
            'amount' => 'the amount',
            'anchor_date' => 'the start date',
            'assignee_user_id' => 'the assignee',
            'borrower_email' => 'the borrower\'s email address',
            'borrower_name' => 'the borrower',
            'category' => 'the category',
            'color' => 'the colour',
            'cover' => 'the cover image',
            'currency' => 'the currency',
            'default_gtd_list' => 'the default list',
            'description' => 'the description',
            'due_at' => 'the due date',
            'expires_at' => 'the expiry date',
            'gtd_list' => 'the list',
            'icon' => 'the icon',
            'icon_color' => 'the icon colour',
            'incurred_on' => 'the date',
            'interval_count' => 'the interval',
            'interval_unit' => 'the interval',
            'is_active' => 'the pause',
            'kind' => 'the kind',
            'lead_days' => 'the notice',
            'lent_at' => 'the loan date',
            'level' => 'the level',
            'manufacturer' => 'the manufacturer',
            'model' => 'the model',
            'name' => 'the name',
            'note' => 'the note',
            'notes' => 'the notes',
            'parent_id' => 'the parent',
            'position' => 'the position',
            'position_note' => 'the place',
            'purchased_at' => 'the purchase date',
            'recurrence_type' => 'the repetition',
            'returned_at' => 'the return date',
            'serial_number' => 'the serial number',
            'series_value' => 'the series value',
            'status' => 'the status',
            'supplier' => 'the supplier',
            'tags' => 'the tags',
            'title' => 'the title',
            'warranty_until' => 'the warranty',
        ],
    ],

    // The item pages, see issue 57a decision 10. Same split as `container`:
    // `index` is the list, `show` is the detail view.
    'item' => [
        /*
         * Versionerna av ett item, se issue 413 · [[ADR-0088
         * Versionshistorik för items]] Riktning 5 och
         * resources/js/components/ItemVersion*.vue.
         *
         * `replaced_by` säger vem som ersatte versionen — agentens namn när
         * en agent skrev, annars användarens — och `heading` är avsnittets
         * rubrik över *History*-flikens vanliga rader. `changed` är märket på
         * en rad vars värde skiljer sig från itemets nuvarande; det är ett
         * ord och inte bara en nyans.
         *
         * `restore_body` säger att nuläget sparas först — återställningen går
         * att ångra — och `restored_skipped` räknar upp de fält som inte
         * längre fanns. `skipped.*` är API:ets `meta.skipped`-namn, med
         * samma understreck: `category`, `tags`, `cover`.
         */
        'version' => [
            'heading' => 'Earlier versions',
            'replaced_by' => 'Replaced by :name',
            'changed' => 'Changed',
            // The note's line comparison (ADR-0127 § 6). `t()` does not
            // pluralise, so `unchanged_lines_one` is the singular.
            'notes_removed' => 'Removed',
            'notes_added' => 'Added',
            'unchanged_lines' => ':count unchanged lines',
            'unchanged_lines_one' => '1 unchanged line',
            'show_whole' => 'Show the whole version',
            'show_changes' => 'Show the changes',
            'empty' => '—',
            'no_tags' => 'None',
            'icon' => 'Icon',
            'icon_none' => 'None',
            'cover' => 'Cover image',
            'cover_set' => 'An image is set',
            'cover_none' => 'No image',
            'restore' => 'Restore',
            'restore_heading' => 'Restore this version?',
            'restore_body' => 'The current values are saved as a new version first, so this can be undone.',
            'restored_skipped' => 'Restored, but these fields were left as they were: :fields.',
            'skipped' => [
                'category' => 'category',
                'tags' => 'tags',
                'cover' => 'cover image',
            ],
        ],

        /*
         * Serien på itemets vy, se [[ADR-0115 Seriefält]] § 11 och issue 620:
         * radens *Add value*, panelen med diagrammet och listan, och
         * dialogen som lägger till eller ändrar ett värde.
         *
         * `open_label` är radens tillgängliga namn — knappen visar det
         * senaste värdet, och skärmläsaren ska höra vilket fält panelen hör
         * till. `replace_warning` säger att en tidpunkt som redan finns
         * ersätts, och visas AV DIALOGEN innan den sparar.
         */
        'series' => [
            'heading' => 'Values',
            'open_label' => 'Open values for :label',
            'add' => 'Add value',
            'add_heading' => 'Add value',
            'edit_heading' => 'Edit value',
            'at' => 'Date and time',
            'value' => 'Value',
            'note' => 'Note',
            'save' => 'Save',
            'cancel' => 'Cancel',
            'edit' => 'Edit',
            'delete' => 'Delete',
            'delete_heading' => 'Delete this value?',
            'delete_body' => 'The value is removed from the series. It stays in the history.',
            'replace_warning' => 'A value already exists at that time. Saving replaces it.',
            'limit_reached' => 'The series has reached its limit of :limit values.',
            'list_heading' => 'Values',
            'loading' => 'Loading values…',
            'load_failed' => 'The values could not be loaded.',
            'empty' => 'No values yet.',
            'close' => 'Close',
            'show_more' => 'Show more',
        ],

        // The filter bar lives in resources/js/components/ItemFilterBar.vue
        // and the empty-result sentence in pages/Containers/Items/Index.vue,
        // see issue 59a decisions 4, 5, 6 and 8. `filter_empty` lists what the
        // user set THEMSELVES and nothing else: no number of rows the scope
        // kept back, no hint that the answer would be incomplete. A
        // scope-limited recipient therefore gets the same sentence as the
        // owner.
        //
        // The `filter_label_*` labels are built in
        // resources/js/components/itemFilter.js and used in two places: the
        // chips above the list and the sentence above. Tags have their own
        // form for the listing (`filter_label_tags`), so "the tags Motor,
        // Impeller" rather than "the tag Motor, the tag Impeller".
        'index' => [
            'title' => 'Items',
            'heading' => 'Items',
            'create' => 'New item',
            'created_hidden' => 'The item was added, but the current filter hides it.',
            'empty' => 'The container is empty.',

            // The status of a row, see issue 92 and
            // App\Support\Item\ItemStatus. `status_ok` says that nothing on
            // the item or below it has fallen due; `status_overdue` says that
            // something has — never WHAT or WHERE, because which descendant
            // carries it is the detail view's answer. The words are the
            // mockup's own, and they live here rather than in the .vue file.
            'status_ok' => 'OK',
            'status_overdue' => 'Overdue',

            'filter_heading' => 'Filter',
            'filter_q' => 'Search term',
            'filter_tags' => 'Tags',
            'filter_category' => 'Category',
            'filter_category_all' => '— all categories —',
            'filter_active' => 'Active filters',
            'filter_clear' => 'Clear all',
            'filter_remove' => 'Remove :filter',

            // A value in the link that is no longer in the recipient's scope —
            // a deleted tag, a category moved to another container. The row is
            // the whole answer: no 422, no redirect back to the same query
            // string (decision 3).
            'filter_dropped' => 'A filter in the link no longer exists and has been removed.',

            // The "filter, no rows" state. Without a filter `empty` says the
            // container is empty instead.
            'filter_empty' => 'No hits with these filters: :filters.',

            'filter_label_q' => 'the search term “:value”',
            'filter_label_tag' => 'the tag :name',
            'filter_label_tags' => 'the tags :names',
            'filter_label_category' => 'the category :name',

            // Custom fields (issue 424). One control per type: text is an
            // equals box, a number gets From/To, a date gets a range plus the
            // relative quick picks. The relative words are sent to the server
            // and counted in the user's day (ADR-0044); the .vue file never
            // computes a date itself.
            'filter_fields' => 'Fields',
            'filter_field_any' => 'Any date',
            'filter_field_boolean_any' => 'Any',
            'filter_field_today' => 'Today',
            'filter_field_within' => 'Within :days days',
            'filter_field_past' => 'Past :days days',
            'filter_field_min' => 'From',
            'filter_field_max' => 'To',
            'filter_sort' => 'Sort by',
            'filter_sort_name' => 'Name',
            'filter_direction' => 'Order',
            'filter_direction_asc' => 'Ascending',
            'filter_direction_desc' => 'Descending',

            // The chips above the list: one per field, with the operators the
            // user actually set.
            'filter_label_field_eq' => ':label: :value',
            'filter_label_field_range' => ':label: :min–:max',
            'filter_label_field_min' => ':label: from :value',
            'filter_label_field_max' => ':label: to :value',
        ],

        'show' => [
            // The words on this page follow the table in [[ADR-0068 Itemets sida
            // och skapandet]] § 1.
            //
            // The tab with no section of its own to borrow a word from, see
            // issue 102 · [[M17 Designsystemet]] § 102. The other six read the
            // heading of the section they carry — one surface, one word, and
            // no second place for *Relations* to drift from.
            //
            // `overview` is the item's own text and the resting tab: the cover
            // and every filled field in a grid, the description, the quick
            // actions, an open loan, the note's own box and the recent
            // activity ([[ADR-0068 Itemets sida och skapandet]] § 5).
            'overview' => 'Overview',

            // The quick actions on the overview, in this order. Each opens the
            // same form as the matching row of the plus menu.
            'add_document' => 'Add document',
            'add_task' => 'Add task',
            'add_cost' => 'Add cost',
            'add_relation' => 'Add relation',

            'description' => 'Description',
            // Issue 96. `description` says what the item IS, `notes` what the
            // user KNOWS about it — two fields, never one merged text. On the
            // overview tab the description stands above *Quick facts*, and
            // the note has its own box further down (M42 · issue 325 ·
            // [[ADR-0066 Itemets anteckning]] § 4), where this word is the
            // box's heading.
            'notes' => 'Notes',
            // The overview tab with nothing written in it at all — no
            // paragraph and no field. The tab is the first thing a reader
            // meets, and an empty panel there says the page is broken; this
            // line says the item is unwritten.
            'overview_empty' => 'Nothing is written about this item yet.',
            // The activity panel at the foot of the overview (issue 213): the
            // item's five most recent events. The same heading the container
            // overview carries (issue 172) and the same word — one panel, one
            // word.
            'activity' => 'Recent activity',
            // The link under the activity panel, to the History tab.
            'activity_all' => 'All history',
            'manufacturer' => 'Manufacturer',
            'model' => 'Model',
            'serial_number' => 'Serial number',
            'purchased_at' => 'Purchase date',
            'warranty_until' => 'Warranty until',
            'position_note' => 'Storage location',
            'category' => 'Category',
            'tags' => 'Tags',
            // The header's tag row with no tag on the item (issue 331). Tags
            // are set in the edit form, so `tags_add` leads there when the
            // reader may edit.
            'tags_empty' => 'This item has no tags yet.',
            'tags_add' => 'Add tags',

            // The paths from a root down to the item — the mockup's
            // *Förekomster i struktur*, see issue 95 and [[ADR-0041 Itemets
            // vy]]. The word is *placement*, and never *occurrence*:
            // `occurrence` is the system's word for `schedule_occurrence`
            // ([[ADR-0005 Schema och förekomst]]) and runs through a score of
            // keys about tasks above. One English word cannot mean both a
            // task's occurrence and a spot in the structure — that is what
            // [[ADR-0032 Produktens ord]] exists to prevent. *Location* is
            // taken as well: `position_note` above reads 'Storage location', and it
            // answers a different question.
            //
            // `placements` heads the list, and the list points at that heading
            // with `aria-labelledby` — so the list needs no `aria-label` of its
            // own. `breadcrumb` is the `aria-label` of the breadcrumb's <nav>.
            // `placement_current` is the VISIBLE marker on the current row: a
            // word and never a colour alone, with `aria-current` on the row
            // beside it. The label is not a counter — it says which of the
            // paths the recipient SEES is the current one, and nothing about
            // the ones she does not (issue 73 decision 6).
            //
            // `placement_go` is the LINK on every OTHER row — the mockup's
            // *Gå till* — and it is the row's only clickable surface, so the
            // breadcrumb above it stays text (issue 633).
            'placements' => 'Placements',
            'placement_current' => 'Current',
            'placement_go' => 'Go to',
            'breadcrumb' => 'Where this item sits',

            // The star in the item's head, see issue 105. The two strings are
            // the toggle's accessible name and never visible text: the star
            // itself is the surface, and `aria-pressed` carries the state
            // ([[ADR-0042 Designsystemet]] § Konsekvenser). The name says what
            // the press DOES, so it flips with the state — a button labelled
            // "Add to favourites" while it is already a favourite describes
            // the wrong action.
            'favorite_add' => 'Add to favourites',
            'favorite_remove' => 'Remove from favourites',
        ],

        // The card on the target of a link — M167 · issue 2486 · [[ADR-0127
        // Anteckningens verktyg]] § 5. No count: the list never says how many.
        'backlinks' => [
            'heading' => 'Linked from',
            'more' => 'More items link here.',
            'in_container' => 'in :container',
        ],

        /*
         * The note's own box on the overview, see M42 · issue 325 and
         * [[ADR-0066 Itemets anteckning]] § 5 and 6. The heading is
         * `item.show.notes` — the same word the paragraph carried before the
         * box — so the two never say different things. `placeholder` and
         * `markdown_supported` belong to the field, and the three status
         * words to the row beside the heading.
         */
        'notes' => [
            'placeholder' => 'Write a note…',
            'markdown_supported' => 'Markdown supported. Type [[ to link to another item.',
            'toolbar_hint' => 'Type [[ to link to another item.',
            'formatting_help' => 'Formatting help',
            'saving' => 'Saving…',
            'saved' => 'Saved',
            'not_saved' => 'Not saved',
            'try_again' => 'Try again',
            // The fullscreen layer — M167 · issue 2484 · [[ADR-0127
            // Anteckningens verktyg]] § 3. The layer's name says that it is
            // the same note in another mode, not a dialog.
            'fullscreen' => 'Full screen',
            'exit_fullscreen' => 'Exit full screen',
            'fullscreen_region' => 'Note, full screen',
            // The toolbar above the note field — M167 · issue 2483 ·
            // [[ADR-0127 Anteckningens verktyg]] § 2. `label` names the
            // toolbar; the rest name its buttons, in the order they stand.
            'toolbar' => [
                'label' => 'Formatting',
                'bold' => 'Bold',
                'italic' => 'Italic',
                'strikethrough' => 'Strikethrough',
                'heading' => 'Heading',
                'bullet_list' => 'Bulleted list',
                'numbered_list' => 'Numbered list',
                'checklist' => 'Checklist',
                'link' => 'Link',
                'item_link' => 'Link to item',
            ],
            // The list that opens on `[[` in the note field — M127 · issue 627
            // · [[ADR-0117 Länkar mellan items i anteckningen]] § 7. `empty`
            // is the answer when the query matches nothing; `hint` is the
            // answer when the list just opened and there is no search word
            // yet ([[ADR-0122 Relevans i sökningen]] § 5); `list` is the
            // listbox's accessible name, since the rows carry no heading.
            'link' => [
                'list' => 'Link to an item',
                'empty' => 'No items found',
                'hint' => 'Type to search your items',
            ],
        ],

        // The left-hand panel of the three-panel layout, see issue 103 and
        // [[M17 Designsystemet]] § 103. `heading` names the panel and `tree`
        // the foldable surface inside it: the structure is what the panel
        // shows, and the tree is the resolution from issue 94 drawn under it.
        // On a narrow screen the tree folds, and the disclosure needs a word
        // of its own — a `<summary>` with the panel's heading had said the
        // same thing twice on the same card.
        //
        // No word here counts anything. The tree never says how many items
        // were left out, and an empty tree is an answer and not a state: it
        // means she reaches nothing, or the container is empty, and the two
        // are deliberately indistinguishable (issue 73 decision 6).
        'structure' => [
            'heading' => 'Structure',
            'tree' => 'Tree',
            // The disclosure in the tree, and it is the ACTION and not the
            // node: an icon-only button needs a name that says what a press
            // does, and the node's own name is already on the row beside it
            // (issue 154 · [[ADR-0046 Containerns karta]]).
            'expand' => 'Expand :name',
            'collapse' => 'Collapse :name',
            // The side panel's own button from `lg:` (issue 335 · [[ADR-0068
            // Itemets sida och skapandet]] § 2): the panel folds into a thin
            // strip, and the strip unfolds it again. The names say what a
            // press does, since both buttons are icon-only.
            'panel_collapse' => 'Collapse the structure panel',
            'panel_expand' => 'Expand the structure panel',
            // The tree's own toggle (issue 592 · [[ADR-0068 Itemets sida och
            // skapandet]] § Tillägg 2026-12-02): on unfolds the whole tree,
            // off shows the roots and the way to the current item. The word
            // is the same in both states and `aria-pressed` carries the
            // state, so the label names the switch and not the action.
            'expand_all' => 'Expand all',
            // The panel's filter (issue 593 · [[ADR-0068 Itemets sida och
            // skapandet]] § Tillägg 2026-12-02). The field is icon-free and
            // has no visible label, so the same words name it for the eye
            // (`placeholder`) and for the screen reader (`aria-label`).
            'filter' => 'Filter items',
            // The empty result. The server never says how many items were
            // left out (issue 73 decision 6), but the filter only walks the
            // tree the user already sees, so this line reveals nothing they
            // could not count themselves.
            'no_matches' => 'No items match.',
        ],

        // The tree table in the item tab (issue 294 · [[ADR-0058 Trädet som
        // tabell]] § 1). The six column headings are the table's only visible
        // words of its own — names, category names and tag names come from
        // the domain, and `+N` beside the tags is a count and not a word.
        // *Category* is the mockup's *Type* under the name § 1 chose, and
        // *Tags* is the column the mockup lacked.
        //
        // `documents` and `tasks` head COUNTS and are plural because the
        // column holds a number per item, not one document. `last_updated`
        // is written as a phrase and not as `updated`: the column answers
        // when the item was last touched, and the date itself comes from
        // `useRelativeDate().eventDate()`.
        'tree' => [
            'name' => 'Name',
            'category' => 'Category',
            'tags' => 'Tags',
            'documents' => 'Documents',
            'tasks' => 'Tasks',
            'last_updated' => 'Last updated',
            // One button, and its text names the action a press performs:
            // *Expand all* while the tree is folded and *Collapse all* once
            // it is open, the same rule as the favorite button above. The
            // state is a temporary view and stays in the component, never in
            // the address (issue 295 · [[ADR-0058 Trädet som tabell]] § 6).
            'expand_all' => 'Expand all',
            'collapse_all' => 'Collapse all',
            // The plus on a row (issue 1164 · [[ADR-0074 Registrering i vyn]]
            // § 7): icon-only, so the label says what a press does and which
            // row it belongs to.
            'add_child' => 'Add an item under :name',
        ],

        // The switch on the container's item tab, see issue 154 and 157 ·
        // [[ADR-0046 Containerns karta]]. *List* is the tab's list as it was
        // and stays the default; *Tree* is the whole container drawn as the
        // structure tree; *Map* is the same structure drawn as nodes with one
        // open branch per level. *Map* is NOT the same word as `item.map.*`
        // below: that is the item's own focus map, a different surface with a
        // different question ([[ADR-0032 Produktens ord]] — one word, one
        // thing), and the two live in separate namespaces for that reason.
        //
        // `label` is the switch's accessible name and not a visible word: the
        // two modes name themselves, and a third row saying "View" above two
        // rows would be a heading over a two-word list. *Tree* and *Map* are
        // the product's words for the modes ([[ADR-0032 Produktens ord]]), and
        // `tree` deliberately reads the same word as the disclosure in the
        // structure panel: it is the same tree, seen as a whole surface. The
        // item tab's switch has two modes since issue 327 · [[ADR-0067
        // Itemfliken utan listläge]] § 1: *Tree* is the default and *Map* is
        // the other; *List* is gone.
        'view' => [
            'label' => 'Item view',
            'tree' => 'Tree',
            'map' => 'Map',
        ],

        // The zoom levels of the full map (issue 393 · [[ADR-0082 Kartan är
        // relationernas yta]] § 4 and 5). *Whole container* is issue 394.
        'depth' => [
            'label' => 'Map zoom level',
            'focus' => 'Focus',
            'neighbourhood' => 'Neighbourhood',
            'all' => 'Whole container',
        ],

        // The neighbourhood graph (issue 393). The status words are the two
        // `ItemStatus` values the map already gets.
        'graph' => [
            'label' => 'Every item linked to :name, drawn in rings by distance',
            'center' => 'centre',
            // The whole-container level (issue 394). `truncated` names no
            // count: nothing in the answer says how many items there are.
            'label_all' => 'Every item in this container and the relations between them',
            'zoom_in' => 'Zoom in',
            'zoom_out' => 'Zoom out',
            // *Fit to screen* (issue 575 · [[ADR-0111 Kartan i helskärm]]
            // § 5): shows the whole `viewBox` at once. It has no key of its
            // own — `0` still means back to the centre.
            'fit' => 'Fit to screen',
            'truncated' => 'This container is too large to draw as one map. Use Focus or Neighbourhood, or the tree.',
            'status' => [
                'ok' => 'On track',
                'overdue' => 'Overdue',
            ],
        ],

        // The preview on the map (issue 576 · [[ADR-0110 Kartans
        // förhandsvisning]] § 7, 9 och 13). The group words are
        // `todo.group.*`, the same words `/tasks` uses — the preview does not
        // own a second name for a group. `summary_group` and `summary` build
        // the ONE sentence the live region reads for the focused node;
        // `summary_none` is the same answer as `no_tasks`, written as a
        // sentence because it is read aloud. `loading` is announced only when
        // the fetch takes more than a second, and `error` is the short line in
        // the box, never a notification.
        //
        // `open_item`, `centre_here`, `close` and `sheet` belong to the touch
        // sheet and the interactive mode (issue 577 · [[ADR-0110 Kartans
        // förhandsvisning]] § 10–13): *Open item* is the item's own page and
        // *Centre here* is the node's existing address. `loaded` is the ONE
        // sentence the live region reads when the interactive mode was opened
        // before the answer arrived — never the summary on top of it.
        'preview' => [
            'no_tasks' => 'No scheduled tasks',
            'tasks_scope' => 'Counts cover this item and everything below it.',
            'attachments' => ':count attachments',
            'attachments_one' => '1 attachment',
            'transactions' => ':count transactions',
            'transactions_one' => '1 transaction',
            'updated' => 'Updated :date',
            'error' => 'Preview could not be loaded',
            'loading' => 'Loading preview…',
            'summary_group' => ':count :group',
            'summary' => ':counts in this item and below.',
            'summary_none' => 'No scheduled tasks.',
            'open_item' => 'Open item',
            'centre_here' => 'Centre here',
            'close' => 'Close',
            'sheet' => 'Item preview',
            'loaded' => 'Preview loaded',
        ],

        // The right-hand panel: the focus map (issue 156 · [[M23 Mobilen och
        // kartan]] § 156). The item sits in the middle, its parents above it,
        // its children below and the related items on the two sides, and the
        // nodes are App\Actions\Item\ListItemLinks' own answer — the map asks
        // no question of its own.
        //
        // The same namespace also carries the container's map (issue 297 ·
        // [[ADR-0059 Kartan med en mitt]] § 3–8): the item in the middle, its
        // parents above, its children below and the related items in two
        // columns. `kind` is the legend AND the word under each node, so the
        // legend and the node cannot drift apart. `legend` adds the group's
        // total to the three sorts and `same_item` explains ⇄; `placements` is
        // the only count a node carries (the child count left the card in
        // issue 305 · [[ADR-0061 Kartans kort och kanter]] § 4), written as a
        // sentence because a lone digit says nothing to a screen reader.
        // `open` is the open icon's accessible name — an icon says nothing on
        // its own — and `node_menu` is the plus on the centre node. `kind`
        // carries a fourth word for the container as centre: the card shows
        // `container` and *Container* where an item shows *Current item*.
        //
        // `heading` names the place and is the only word on the wide screen's
        // panel. The relations tab and its *List/Focus* switch are gone
        // (issue 1339 · [[ADR-0082 Kartan är relationernas yta]]); `collapse`
        // folds the expanded group list that *+N more* opens.
        'map' => [
            'heading' => 'Map',
            // The same pair for the map panel (issue 335).
            'panel_collapse' => 'Collapse the map panel',
            'panel_expand' => 'Expand the map panel',

            'kind' => [
                'parent' => 'Parent',
                'child' => 'Child',
                'related' => 'Related',
                'container' => 'Container',
            ],

            'legend' => ':kind (:count)',
            'same_item' => 'Same item',
            'path' => 'Path',
            'placements' => ':count placements',
            'open' => 'Open :name',
            'node_menu' => 'Create in :name',
            'more' => '+:count more',

            // The expanded group in the full map (issue 1339 · [[ADR-0082
            // Kartan är relationernas yta]] § 3): *+N more* unfolds the group
            // into a list, and this link folds it back.
            'collapse' => 'Show fewer',

            // The link under the legend in the narrow form (issue 313 ·
            // [[ADR-0063 Itemets karta i containerkartans form]] § 6). It
            // leads to the full map with the item as centre, where the
            // related stand on the sides and the lines are drawn.
            'open_full' => 'Open in map',

            // The hit list beside the map (issue 299 · [[ADR-0059 Kartan med
            // en mitt]] § 10). `hits` is the list's accessible name and not a
            // visible heading; `show_all` is the link to the tree mode and
            // carries the whole count, not the number drawn (issue 327 ·
            // [[ADR-0067 Itemfliken utan listläge]] § 7).
            'hits' => 'Hits',
            'show_all' => 'Show all :count in tree',

            // The fullscreen layer (issue 575 · [[ADR-0111 Kartan i
            // helskärm]] § 5 and 6). The button carries the same word as its
            // tooltip in both states, and the layer's accessible name says
            // that it is the same map in another mode, not a dialog.
            'fullscreen' => 'Full screen',
            'exit_fullscreen' => 'Exit full screen',
            'fullscreen_region' => 'Item map, full screen',
        ],

        // The form's field labels, see issue 57b decision 9. The product's
        // words and not the column names: *Purchase date* and *Warranty until* are
        // what the fields ask. Hence their own keys rather than reusing `show.*`.
        'form' => [
            'name' => 'Name',
            'description' => 'Description',
            // M147 · issue 686: the note stands under the description when an
            // item is created ([[ADR-0068 Itemets sida och skapandet]]
            // § Tillägg 2026-12-10). The edit form has no field — the note is
            // written in its own box on the item's overview.
            'notes' => 'Notes',
            // Issue 338. The heading of the collapsed section of the create
            // form that holds every field but name, place, category, tags and
            // icon. The note stands under the description at creation (M147).
            'more_details' => 'More details',
            'manufacturer' => 'Manufacturer',
            'model' => 'Model',
            'serial_number' => 'Serial number',
            'purchased_at' => 'Purchase date',
            'warranty_until' => 'Warranty until',
            'position_note' => 'Storage location',

            // An item sits in AT MOST one category ([[ADR-0004 Fria taggar
            // och kategorier]]). The top row of the selector is a choice, not
            // an empty field.
            'category' => 'Category',
            'category_none' => '— no category —',
            'categories_empty' => 'The container has no categories yet.',

            // The tags are chips in a searchable picker, one choice per tag in the
            // container. Issue 337: whoever may manage the container creates a
            // new tag from the picker, through the tags page's own endpoint.
            'tags' => 'Tags',
            'tags_empty' => 'The container has no tags yet.',

            // The picker for categories and tags (issue 336 · [[ADR-0068
            // Itemets sida och skapandet]] § 13). `taxonomy_remove` is the
            // accessible name of a chip, which removes the value on press.
            'taxonomy_search' => 'Search',
            'taxonomy_remove' => 'Remove :name',
            'taxonomy_no_matches' => 'No matches',

            // The row for a new tag or category (issue 337 · ADR-0068 § 14).
            'taxonomy_create' => 'Create ":name"',

            // The account the row is attributed to — the yard, not the
            // employee. Only on creation: who created the row is history
            // (decision 4).
            'account' => 'Account',

            /*
             * The placement row (issue 153 · [[ADR-0048 Mobilen och
             * plusknappen]] § 3). Where the item is created is a CHOICE now,
             * so the answer is a row and not a sentence: the container and
             * the parent, with a button that opens the picker. `location_root`
             * is the container itself — the item is created at the top level,
             * which is a place and not an empty field, the same way
             * `category_none` is a choice. `location_hint` is the line the
             * mockup writes under it ("created as a child of X"), and it
             * replaced the single sentence issue 58 decision 7 gave the link
             * ("Created under: X"): the row names the parent above it now, so
             * the line under it names the relationship instead.
             */
            'location' => 'Placement',
            'location_root' => 'Top level',
            'location_hint' => 'Created as a child of :name',
            'location_change' => 'Change',
            // Raden för barnet när formuläret öppnats med `?child` (issue 1298).
            'child_above' => 'Above: :name',
            'child_remove' => 'Remove',

            // Issue 340 · ADR-0068 § 10: the question when a changed form is
            // left without saving.
            'leave_heading' => 'Leave without saving?',
            'leave_body' => 'What you have entered will be lost.',
            'leave_confirm' => 'Leave',

            /*
             * The picker behind *Change*. `parent_heading` names what is
             * being chosen — an item, and one of the three relations
             * (ADR-0048 § 4) — and `parent_choose` confirms the highlighted
             * row, because a tap on a row in a tree that can be searched is
             * not necessarily a decision. `parent_empty` is about the tree
             * the user can see and says nothing about what was filtered away
             * (issue 73 decision 6).
             */
            'parent_heading' => 'Choose a parent item',
            'parent_search' => 'Search items',
            'parent_choose' => 'Choose here',
            'parent_cancel' => 'Cancel',
            'parent_empty' => 'No items match.',

            // The cover image (issue 93, [[ADR-0041 Itemets vy]]; a grid of
            // thumbnails since issue 342). One radio group over the item's own
            // images, and only in the edit form:
            // an item that does not exist yet has no attachments to choose
            // from. `cover_none` is the top row and it CLEARS the choice —
            // with no choice made, App\Actions\Item\ResolveItemCover falls
            // back to the item's oldest image, so the row says that no cover
            // has been CHOSEN and not that the item is left without one. The
            // name mirrors `category_none` above, the house's word for an
            // unmade choice.
            'cover' => 'Cover image',
            'cover_none' => 'No cover',

            /*
             * Itemets ikon (issue 302 · [[ADR-0060 Itemets ikon]] § 8). The
             * section is drawn only in the edit form — an item that does not
             * exist yet has nothing to show — and these are the words around
             * it: `icon` labels the section, `icon_heading` the sheet,
             * `icon_search` the search field's visible label, and the rest
             * the buttons. `icon_colors` holds the eight palette keys' own
             * names: the colours are the user's choice and not roles, which
             * is exactly the exception ADR-0060 § 5 makes to the role names.
             * The picker looks each key up by the palette's spelling, so a
             * key that changes in `itemIconPresentation.js` must change here
             * too — the test reads the list from that module.
             */
            'icon' => 'Icon',
            // Issue 341 · ADR-0068 § 11: the image taken at creation.
            'image' => 'Image',
            'image_only' => 'Choose an image file.',
            'icon_choose' => 'Choose icon',
            'icon_heading' => 'Choose an icon',
            'icon_search' => 'Search icons',
            'icon_show_more' => 'Show more',
            'icon_color' => 'Colour',
            'icon_colors' => [
                'slate' => 'Slate',
                'blue' => 'Blue',
                'sky' => 'Sky',
                'teal' => 'Teal',
                'green' => 'Green',
                'amber' => 'Amber',
                'orange' => 'Orange',
                'violet' => 'Violet',
            ],
            'icon_remove' => 'Remove icon',
            'icon_done' => 'Done',
        ],

        /*
         * The item's own fields, see M68 · issue 419 ·
         * [[ADR-0089 Egna fält på items]] § Riktning 2 and
         * resources/js/components/ItemForm.vue.
         *
         * **`label` and `type` are the form's own words, not the field's.**
         * A field's heading is the user's text and never comes from here;
         * these are the labels of the two inputs that CREATE one. The type's
         * three values live under `field.type.*`.
         *
         * `heading` — the section heading *Fields* — was removed in M69 fynd
         * 2026-11-21: with no own fields it ended up directly above *Category*
         * and *Tags* and read like their heading. The section and *Add field*
         * stay.
         *
         * `remove` and the three dialog keys ask before an own field is
         * deleted: the field and its values go to the trash and can be
         * restored within 30 days, like every other deletion in the
         * container.
         *
         * `limit_reached` is shown in place of the button when the item has
         * its ten own fields — the same number as
         * `fields.max_per_item`, which the server refuses past
         * (`field.limit_reached`).
         */
        'fields' => [
            'label' => 'Heading',
            'type' => 'Type',
            'add' => 'Add field',
            'add_cancel' => 'Cancel',
            'limit_reached' => 'The item has reached its limit of :limit own fields.',

            'remove' => 'Remove',
            'remove_heading' => 'Remove “:label”?',
            'remove_body' => 'The field and its values go to the trash. You can restore them within 30 days.',
            'remove_confirm' => 'Remove',
        ],

        /*
         * The target picker — the dialog that chooses an item to move
         * something TO, see issue 242 and
         * resources/js/components/ItemTargetPicker.vue.
         *
         * The list is every item the user may create in, across every
         * container she reaches (App\Actions\Item\ListCreatableItems), so
         * `search` searches both the item's and the container's name, and
         * `empty` is about a list that is genuinely empty — it says nothing
         * about what the scope filtered away (issue 73 decision 6).
         * `loading` is shown while the lazy `itemTargets` prop is fetched.
         *
         * The close button reuses `item.form.parent_cancel` rather than
         * gaining a fifth key: the two pickers are the same dialog with
         * different contents, and a second word for the same button would be
         * the second formulation the house avoids.
         */
        'target' => [
            'search' => 'Search items',
            'empty' => 'There is no item you can add to.',
            'loading' => 'Loading…',
            'choose' => 'Choose',
        ],

        'create' => [
            'title' => 'New item',
            'heading' => 'New item',
            'submit' => 'Create',
            // Issue 339 · ADR-0068 § 9: the buttons beside *Create* and the row
            // above the form after *Save and add another*.
            'submit_another' => 'Save and add another',
            'cancel' => 'Cancel',
            'created' => 'Created :name',
            // Issue 341 · ADR-0068 § 11: the item exists, the image did not
            // arrive. The server's own sentence follows on the next line.
            'image_failed' => 'The item was created, but the image could not be uploaded.',
        ],

        // `action` is the link on the detail view; `title`/`heading`/`submit`
        // are the page and the form.
        'edit' => [
            'action' => 'Edit',
            'title' => 'Edit item',
            'heading' => 'Edit item',
            'submit' => 'Save',
        ],

        // The ⋯ menu in the item's head, see issue 331 · [[ADR-0068 Itemets
        // sida och skapandet]] § 3. `label` names the button and the menu;
        // `trash` is the last row and only opens the confirmation dialog.
        'menu' => [
            'label' => 'More actions',
            'move' => 'Move',
            // Issue 447: only on a Pro account; it opens the order dialog.
            'pdf_binder' => 'Create PDF binder',
            'trash' => 'Move to trash',
        ],

        // The move picker, see issue 345 · [[ADR-0069 Flytta ett item inom
        // containern]] § 11. It is `ParentPicker` in its move mode, so the
        // search field and the cancel button are the creation picker's own
        // words (`item.form.parent_*`). `heading` names what is being done,
        // `choose` confirms the highlighted row, `current` marks the place the
        // item stands in now, and `placement_heading` is the step before the
        // tree when the item has more than one parent.
        'move' => [
            'heading' => 'Move :name to',
            'choose' => 'Move here',
            'current' => 'Current place',
            'placement_heading' => 'Which placement do you want to move?',
            'placement_back' => 'Back',

            // The warning before the move is made (issue 1402 · [[ADR-0069
            // Flytta ett item inom containern]] § Uppföljning 2026-11-18).
            // `named` is the owner's sentence, with the people who gain
            // access; `unnamed` is everyone else's — it says that more people
            // will see the item, never who or how many ([[ADR-0028 Åtkomst på
            // itemnivå]] § Deltagarlistan). `confirm` is the button that
            // sends the move after the question; Cancel reuses
            // `item.form.parent_cancel`.
            'audience' => [
                'named' => ':names will get access to :name and everything under it.',
                'unnamed' => 'More people will get access to :name and everything under it.',
                'confirm' => 'Move',
            ],
        ],

        // The deletion is SOFT ([[ADR-0008 Soft delete och papperskorg]]), and
        // `confirm` says so: the trash and the 30 days, never "deleted
        // permanently", which would be untrue (decision 8). Since issue 330 the
        // question is the app's own dialog: `confirm_heading` names the item
        // and `confirm_body` says that it moves to the trash for :days days.
        'destroy' => [
            'action' => 'Delete',
            'confirm_heading' => 'Delete :name?',
            'confirm_body' => ':name moves to the trash and stays there for :days days. You can restore it from there until then.',
        ],

        // The relation section, see issue 58 decisions 3, 4, 8, 9 and 10, and
        // issue 155. It lives in resources/js/components/ItemLinkForm.vue (the form; the tab itself is gone, issue 1339).
        //
        // `group` is the three headings and `relation` the labels in the
        // direction selector — both seen from the COUNTERPART's side
        // (decision 4), the same way the list from the server reads. A
        // counterpart outside the scope has no key at all: it is not drawn
        // (decision 3), and a line describing something hidden would be the
        // leak itself.
        //
        // `current` is the label on the item's OWN node in the figure (issue
        // 155): the section draws the parents, the item itself, the children
        // and the related items, and the node in the middle needs a word that
        // says it is the subject and not a counterpart. The relations are
        // three — parent, child and related — and the mockup's fourth group
        // is struck ([[ADR-0035 Relationen mellan objekt]],
        // [[ADR-0048 Mobilen och plusknappen]] § 4).
        'links' => [
            'heading' => 'Relations',
            'description' => 'What this item belongs to, and what belongs to it.',
            'current' => 'Current item',

            'group' => [
                'parent' => 'Parent items',
                'child' => 'Child items',
                'related' => 'Related items',
            ],

            'empty' => 'The item is not linked to anything.',
            'remove' => 'Unlink',
            'remove_heading' => 'Unlink :name?',
            'unlink_node' => 'Unlink :name',
            // Deleting a link is hard (issue 14 decision 10) and has no
            // trash — what disappears is the connection, never the items.
            'remove_confirm' => 'Only the link is removed. Both items remain. Continue?',

            // The way to the child item (decision 7).
            'create_child' => [
                'action' => 'New item under this one',
            ],

            'form_heading' => 'Link to another item',
            'counterpart' => 'Item',
            'counterpart_none' => '— choose an item —',
            'no_counterparts' => 'There are no other items to link to.',

            'relation' => [
                'label' => 'The counterpart is',
                'none' => '— choose a direction —',
                'parent' => 'A parent item',
                'child' => 'A child item',
                'related' => 'A related item',
            ],

            // Decision 8: what a direction does to the sharing, in one
            // sentence. No computation — no question about which grants
            // exist and no counter. That number belongs to the sharing view
            // (55a), and a second truth about the scope is one that can
            // drift apart.
            'relation_note' => 'Sharing a parent item also reaches its child items — related items share nothing.',

            'submit' => 'Link',
        ],

        // The attachment section on the detail view, see issue 60. It lives in
        // resources/js/components/ItemAttachmentSection.vue: it carries its own
        // form and its own errors, just as ItemLinkSection does for the
        // relations, so a quota error on a file does not colour the rest of
        // the page.
        //
        // The file's `kind` (`image` | `document` | `other`) is a domain value
        // and not text — the words below are its three values, the same keys
        // AttachmentResource carries for /api.
        //
        // `billing_note` says WHICH account pays before the file is chosen:
        // the quota is counted on the uploading account and not on the container
        // owner ([[Filer och lagring]] § attachment, AGENTS.md § Sådant som är
        // lätt att göra fel), and whoever uploads should know what it costs.
        //
        // `destroy_confirm` says the trash and the 30 days. The deletion is
        // soft (decision 7), and "deleted permanently" would be untrue.
        //
        // The queue's own keys came with issue 60b: `upload_heading` became
        // plural when one file became several (decision 1), `dropzone` is the
        // drop target's text — since issue 1999 the whole surface is a label
        // for the file field, and the words say so — `status` holds the queue's
        // four states, `summary` counts what arrived, `throttled` is the rate
        // limit's own sentence (decision 7 — the server answers a throttled
        // upload with the login sentence on `email`, which would be a lie
        // here), and `dismiss` closes a failed row (decision 4).
        'attachment' => [
            'heading' => 'Documents',
            'empty' => 'The item has no attachments.',

            'kind' => [
                'image' => 'Image',
                'document' => 'Document',
                'other' => 'Other',
            ],

            'download' => 'Download',
            'more' => 'More',
            'delete' => 'Delete',
            'destroy' => 'Remove',
            'destroy_confirm' => 'The attachment moves to the trash and can be restored within 30 days. Continue?',

            // Issue 243 · [[ADR-0053 Flytt och kopiering]] § 2: the row's two
            // new actions. *Move* is drawn behind `can.delete` on the item —
            // it takes something away from the source — while *Copy* stands
            // wherever the row is visible, because it does not. Both open the
            // target picker (issue 242), and each heading names what lands on
            // the chosen item: the dialog asks *where*, and the word after
            // *to* answers what the user is about to place there.
            'move' => 'Move…',
            'copy' => 'Copy…',
            'use_as_cover' => 'Use as cover',
            'move_heading' => 'Move to item',
            'copy_heading' => 'Copy to item',

            // Issue 1247 · [[ADR-0068 Itemets sida och skapandet]]
            // § Uppföljning 2026-11-14 punkt 1: the *Include child items*
            // switch on the documents tab. The label is the same words as on
            // *Tasks* and is shared through IncludeChildrenSwitch.vue; the
            // help line names the item the user stands on.
            'include_children' => 'Include child items',
            'children_help' => 'Shows documents from :item and its child items.',

            // Issue 61b decision 7: the four strings of the inline view. `alt`
            // is not among them — it is the filename and comes from the data.
            //
            // `file_icon` labels the neutral file icon drawn in place of a
            // thumbnail (decision 1): an attachment without derivatives, such
            // as a freshly uploaded image or a PDF, must never become a broken
            // image. It says what the reader sees, not what the file is — the
            // filename sits next to it.
            //
            // `pdf_fallback` stands under the PDF frame, now inside the viewer.
            // The view cannot know whether the browser has a reader of its
            // own, so the sentence is there the whole time and points at the
            // download link every row has anyway (decision 5).
            //
            // M24 (test findings 2026-10-02): `pdf_viewer_heading` is the
            // heading when the viewer shows a PDF instead of an image. The
            // file name opens the viewer since issue 372, so there is no
            // separate row button for it.
            'viewer_heading' => 'Image viewer',
            'pdf_viewer_heading' => 'PDF viewer',
            'viewer_close' => 'Close',
            'file_icon' => 'The file is shown as an icon',
            'pdf_fallback' => 'Cannot display the PDF? Download it instead.',

            // Issue 573 · [[ADR-0109 Bilagor på transaktioner]] § Riktning 12:
            // the heading over the transactions an attachment belongs to,
            // shown in the attachments tab, on the container's Documents page
            // and in the viewer. The rows themselves are the transaction's own
            // words and numbers, so this is the block's only string.
            'transactions_heading' => 'Transactions',

            'billing_note' => 'Storage is charged to the account below, not to the container owner.',
            'account' => 'The account that pays',
            'dropzone' => 'Drag files here, or click to choose.',
            'choose_item_first' => 'Choose an item first.',
            // Issue 2000 · [[M118 Släppytan som alltid syns]]: filerna ligger
            // redan i kön och väntar på att ett item ska väljas.
            'choose_item_for_files' => 'Choose the item the files belong to.',

            'status' => [
                'waiting' => 'Waiting',
                'uploading' => 'Uploading',
                'failed' => 'Failed',
            ],

            // Issue 726: the line under the queue while it is working.
            'progress' => 'Uploading :current of :total…',

            // "Files uploaded: 3 of 4" rather than "3 of 4 files were
            // uploaded" — the noun and the verb inflect in the singular, and
            // translate.js has no pluralisation by design (issue 52 § Beslut
            // 4). A single-file queue is the most common flow there is.
            'summary' => 'Files uploaded: :uploaded of :total.',
            'throttled' => 'Too many uploads. Wait a moment and continue.',
            'interrupted' => 'The connection dropped. Check the list and try again.',
            'dismiss' => 'Dismiss',

            'submit' => 'Upload',
        ],

        // The cost section on the detail view, see issue 168 decisions 3–5 and
        // [[ADR-0050 Desktopdesignen]] § 8. The section lives in
        // resources/js/components/ItemCostSection.vue: it carries its own form
        // and its own errors, just as ItemLoanSection does for the loans and
        // ItemAttachmentSection for the attachments, so a rejected amount does
        // not colour the rest of the page.
        //
        // The four fields are the API's own: `amount` is a string in major
        // units that App\Support\Transaction\MinorUnits parses, `currency` is
        // pre-filled from the container and may be overridden
        // ([[ADR-0037 Valutans arv]]), `supplier` is free text with
        // autocomplete from the container's own values, and `incurred_on` is
        // the cost's date and not the day it was registered. No sentence here
        // says the amount must be positive: a credit note is a row like any
        // other ([[ADR-0016 Kostnadsregistrering]]).
        //
        // `destroy_confirm` says the row disappears and promises no restore:
        // the deletion is soft, but the trash lists four types and `item_transaction`
        // is not one of them (issue 45a decision 9).
        'cost' => [
            // The tab's name since issue 1781 · [[ADR-0102 Transaktioner på
            // items]] § Riktning 6: the tab carries income as well. The tab
            // key (`?tab=costs`) is unchanged.
            'heading' => 'Finances',
            'description' => 'What the item has cost and brought in.',

            // Issue 1248 · [[ADR-0068 Itemets sida och skapandet]]
            // § Uppföljning 2026-11-14 punkt 1: the help line under the
            // *Include child items* switch on the costs tab. The switch label
            // itself is shared through IncludeChildrenSwitch.vue
            // (`item.attachment.include_children`); only the sentence naming
            // the item is this tab's own.
            'children_help' => 'Shows costs from :item and its child items.',

            'empty' => 'The item has no costs registered.',
            'edit' => 'Change',
            'cancel' => 'Cancel',

            'destroy' => 'Remove the row',
            'destroy_confirm' => 'The row is removed. Continue?',

            'form_incurred_on' => 'Date',
            // Issue 606 · ADR-0114 § 8: the date is optional, and the server
            // uses today when it is left empty.
            'form_incurred_on_hint' => 'Today if left empty',
            'form_amount' => 'Amount',
            'form_currency' => 'Currency',
            'form_description' => 'Description',
            'form_supplier' => 'Supplier',
            'form_submit' => 'Save',

            // Issue 1781 · ADR-0102 § Riktning 6: direction, quantity and the
            // counterparty's label, which follows the direction.
            'form_kind' => 'Type',
            'kind_expense' => 'Expense',
            'kind_income' => 'Income',
            'form_paid_to' => 'Paid to',
            'form_received_from' => 'Received from',
            'form_quantity' => 'Quantity',
            'row_income' => 'Income',
            'row_unit_price' => ':quantity × :price',
            'total_expenses' => 'Expenses',
            'total_income' => 'Income',
            'total_net' => 'Net',

            // Issue 572 · [[ADR-0109 Bilagor på transaktioner]] § Riktning 4
            // och 12: the *Documents* section in the transaction form. The
            // upload is an ordinary attachment on the item, so the kind words
            // are shared with the documents tab (`item.attachment.kind.*`);
            // only the form's own labels live here. `documents_selected` is
            // the picker's running count, worded for any number because
            // translate.js has no pluralisation (issue 52 § Beslut 4).
            'documents_heading' => 'Documents',
            'documents_upload' => 'Upload',
            'documents_upload_heading' => 'Upload documents',
            'documents_select' => 'Select existing',
            'documents_remove' => 'Remove',
            'documents_picker_heading' => 'Select documents',
            'documents_search' => 'Search by file name',
            'documents_selected' => ':count selected',
            'documents_done' => 'Done',
            'documents_picker_empty' => 'The item has no documents yet.',
            'documents_no_match' => 'No documents match the search.',
            'documents_none' => 'No documents are linked to this transaction.',
        ],

        // The loan section on the detail view, see issue 67a decisions 2–8. The
        // section lives in resources/js/components/ItemLoanSection.vue: it
        // carries its own form and its own errors, just as ItemLinkSection does
        // for the relations and ItemAttachmentSection for the attachments, so a
        // field error on a date does not colour the rest of the page.
        //
        // `borrowed_by`, `lent_at`, `due_at` and `returned_at` are whole
        // sentences built from a date and a name — the template joins them, and
        // the date is already formatted by formatDateOnly() (decisions 3, 5).
        'loan' => [
            'heading' => 'Loans',
            'description' => 'Who has the item, and when it is due back.',

            // Issue 1249 · [[ADR-0068 Itemets sida och skapandet]]
            // § Uppföljning 2026-11-14 punkt 1: the help line under the
            // *Include child items* switch on the loans tab, and the heading
            // over the descendants' open loans. The switch label itself is
            // shared through IncludeChildrenSwitch.vue
            // (`item.attachment.include_children`); only the sentence naming
            // the item and the heading over the descendant rows are this
            // tab's own.
            'children_help' => 'Shows loans of :item and its child items.',
            'children_heading' => 'Lent out in the structure',

            // The open loan sits on top and the history below (decision 2).
            // `returned_at IS NULL` is the open one, and which row that is
            // arrives pre-computed from the server.
            'not_lent' => 'The item is not lent out.',

            'borrowed_by' => 'Lent to :name',
            'lent_at' => 'Lent out :date',
            'due_at' => 'Due back :date',
            'no_due_at' => 'No return date set',

            // Overdue is derived on the server's date (decision 5). The view
            // never compares `due_at` against its own clock — it reads the
            // `openLoanOverdue` flag from the response.
            'overdue' => 'Overdue',

            // The address is a contact detail and never a recipient address
            // (decision 4, [[ADR-0017 Missbruksvektorer]] § 7). It is shown as text
            // with the option to copy, and `email_note` says why the field
            // exists: the system never emails the borrower, the reminder goes
            // to the lender. No `mailto:` link, no reminder button and no
            // sharing — the sentence is the whole answer to why the address is
            // there.
            'contact' => 'Contact details',
            'copy' => 'Copy the address',
            'copied' => 'The address is copied',
            'email_note' => 'The address is never used for mailings. The system does not email the borrower — the reminder goes to you.',

            // A return is a button and not a date field you have to
            // understand (decision 3). The button sets today's date — the
            // server's, from the `today` prop — and the custom date lives in
            // the form next to it. `after_or_equal:lent_at` applies to both
            // paths, so a date before the loan becomes a field error.
            'return_today' => 'Back today',
            'return_date' => 'Return date',
            'return_submit' => 'Register',

            'history_heading' => 'Earlier loans',
            'returned_at' => 'Back :date',

            // Removing the row is NOT returning (decision 7). One erases a
            // mistaken registration, the other records that the thing came
            // back — and `destroy_confirm` says both, so the two buttons cannot
            // be confused. The deletion is soft and the row does not enter the
            // trash (issue 76 decision 3), so the sentence promises no restore.
            'destroy' => 'Remove the row',
            'destroy_confirm' => 'The row is removed. This is not a return — the thing is still lent out, and the return is registered with the other button. Continue?',

            // The form. `lent_at` defaults to today's date (decision 3), and
            // the four dates are `<input type="date">`: the browser sends
            // `Y-m-d`, exactly what the `date` rule in the shared FormRequest
            // accepts — no date parsing of our own in JavaScript.
            'form_heading' => 'Lend out',
            'form_name' => 'Lent to',
            'form_email' => 'Email address',
            'form_lent_at' => 'Lent out',
            'form_due_at' => 'Due back',
            'form_returned_at' => 'Returned',
            'form_note' => 'Note',
            'form_submit' => 'Lend out',
        ],

        // The schedule as a rule — the section on the detail view and the two
        // form pages, see issue 63a decisions 2–8. The section lives in
        // resources/js/components/ScheduleListSection.vue and the form in
        // ScheduleForm.vue; the sentences come from this file and never from a
        // string in JavaScript.
        //
        // The recurrence is one sentence built from three columns (decision
        // 2). `t()` has no pluralisation (issue 52 decision 4), so every unit
        // has TWO keys — one for `1` and one for `:count` — and
        // resources/js/components/schedulePresentation.js picks by the number,
        // the same rule as the days in 62a.
        'schedule' => [
            'heading' => 'Tasks',
            'empty' => 'The item has no tasks.',
            'add' => 'New task',

            // M24 · issue 227: reglaget som avgör om förekomsterna på
            // ättlingarna räknas med på fliken. Samma två ord som växeln bär på
            // varje annan yta, se `todo.blocked` nedan och `TodoRow`.
            'include_children' => 'Include child items',

            // M28 · issue 785: rubrikkortets underrad och växelns hjälptext,
            // efter docs/Design/tasks-item.png. Underraden säger vad fliken
            // visar; hjälptexten namnger itemet man står på och bär namnet i
            // `:item`, samma mening som mockupen.
            'subtitle' => 'Tasks linked to this item, including child items when selected.',
            'children_help' => 'Shows tasks from :item and its child items.',

            'back' => 'Back to the item',
            'back_to_list' => 'Back',
            'back_to_task' => 'Back to the task',

            // The next due date is the date of the OPEN occurrence (decision
            // 1). A schedule without an open occurrence — a paused one, or a
            // one-off already done — says so instead of showing an empty
            // field.
            'next_due' => 'Next due: :date',
            'no_next_due' => 'No open occurrence.',

            'edit' => 'Edit',
            'pause' => 'Pause',
            'resume' => 'Resume',

            // Issue 612 (M123): de handlingar som ändrar uppgiften ligger i
            // en meny. `actions_menu` namnger menyytan; sedan issue 2324 är
            // `more` knappens synliga text.
            'actions_menu' => 'More actions',
            'more' => 'More',

            // The pause is reversible and visible (decision 6): the row stays
            // in the list, greyed out, with this sentence.
            'paused' => 'Paused',
            'paused_note' => 'The task opens no new occurrences while it is paused.',

            // The deletion is soft, but the trash lists four types and
            // `schedule` is not one of them (issue 20a decision 3). The text
            // therefore says what goes away and mentions neither 30 days nor
            // the trash — promising a way back that does not exist is worse
            // than promising none (decision 8).
            'destroy' => 'Delete',
            'destroy_confirm' => 'The task and its upcoming occurrences are removed. Continue?',

            // Issue 243 · [[ADR-0053 Flytt och kopiering]] § 1: a task is moved
            // but never copied — two tasks with the same history answer twice.
            // The button therefore has one label and one heading, and it is
            // drawn behind `can.delete` on the item, like the deletion beside
            // it (issue 226).
            'move' => 'Move…',
            'move_heading' => 'Move task to item',

            'recurrence' => [
                'none' => 'Once',

                'fixed' => [
                    'day' => 'Every day according to the calendar',
                    'day_count' => 'Every :count days according to the calendar',
                    'week' => 'Every week according to the calendar',
                    'week_count' => 'Every :count weeks according to the calendar',
                    'month' => 'Every month according to the calendar',
                    'month_count' => 'Every :count months according to the calendar',
                    'year' => 'Every year according to the calendar',
                    'year_count' => 'Every :count years according to the calendar',
                ],

                'interval' => [
                    'day' => 'Every day, counted from last done',
                    'day_count' => 'Every :count days, counted from last done',
                    'week' => 'Every week, counted from last done',
                    'week_count' => 'Every :count weeks, counted from last done',
                    'month' => 'Every month, counted from last done',
                    'month_count' => 'Every :count months, counted from last done',
                    'year' => 'Every year, counted from last done',
                    'year_count' => 'Every :count years, counted from last done',
                ],
            ],

            'form' => [
                // M123 · issue 616 § 2: formuläret är grupperat i tre delar
                // med var sin legend, och talfältet och enheten står på en
                // rad under *Repeat every* (§ 3). Orden är nya nycklar; inga
                // fält, villkor eller rutter ändras.
                'groups' => [
                    'details' => 'Details',
                    'repetition' => 'Repetition',
                    'lists' => 'Lists',
                ],

                'title' => 'Title',
                'notes' => 'Notes',
                'recurrence_type' => 'Repeats',

                'type' => [
                    'none' => 'Does not repeat',
                    'fixed' => 'According to calendar',
                    'interval' => 'After completion',
                ],

                'recurrence_none' => 'Done once. The task leaves your lists when you complete it.',
                'recurrence_fixed' => 'Follows the calendar, whenever you complete it. The insurance renews on 1 January even if you paid late.',
                'recurrence_interval' => 'Counted from the day you complete it. A service twelve months after the previous one.',

                // The units are singular: they combine with a count, and the
                // sentence above inflects the word by the number (decision 2).
                'unit' => 'Unit',
                'units' => [
                    'day' => 'day',
                    'week' => 'week',
                    'month' => 'month',
                    'year' => 'year',
                ],
                'units_many' => [
                    'day' => 'days',
                    'week' => 'weeks',
                    'month' => 'months',
                    'year' => 'years',
                ],
                'unit_none' => '— pick a unit —',
                'interval_count' => 'Count',
                // M123 · issue 616 § 3: *Count* och *Unit* står på samma rad
                // under den här etiketten. Etiketterna ovan finns kvar som
                // `sr-only`, så att varje fält har ett namn för skärmläsaren.
                'repeat_every' => 'Repeat every',

                // `anchor_date` is asked for ALL three types (decision 4):
                // StoreScheduleRequest requires it for `interval` and `none`
                // too, where it is the start of the series and the first due
                // date. Only the label changes — a required field that looks
                // optional is a 422 the user does not understand.
                //
                // M123 · issue 2044 § 3: the label follows BOTH the type and
                // the surface. `none` gets its own key because its date is
                // optional; `fixed` asks for the start of the series only when
                // editing, since the series starts on the first due date when
                // it is created. The existing keys keep their names and words.
                'anchor_date' => 'First due date',
                'anchor_date_fixed' => 'Start of the series',
                'anchor_date_next' => 'Next due date',
                'anchor_date_optional' => 'Due date (optional)',
                // Knappen som tömmer datumet (M26 · issue 236 § Beslut 1):
                // för `none` är datumet frivilligt, och ett fält som går att
                // lämna tomt behöver en väg tillbaka till tomt.
                'anchor_date_clear' => 'Clear the date',

                // Listan (M26 · issue 236 § Beslut 2, ADR-0052 § 2). Skapande
                // formuläret frågar efter listan den FÖRSTA förekomsten hamnar
                // i (`gtd_list`); redigeringsformuläret efter schemats förval
                // för nästa förekomst (`default_gtd_list`). Alternativen är
                // `todo.list.*` — samma fyra ord i båda formulären.
                'gtd_list' => 'List',
                // M123 · issue 2044 § 6: vid redigering ritas fältet bara för
                // en återkommande uppgift utanför inboxen, och ordet säger när
                // valet får verkan. Den gamla texten sa *occurrence*.
                'default_gtd_list' => 'List when it repeats',
                // M27 · issue 244 (ADR-0054 § 5): regeln som lärde in förvalet
                // när en uppgift lämnade Inbox är borta. Förvalet sätts när
                // uppgiften skapas eller bearbetas, och meningen säger det.
                'default_gtd_list_hint' => 'The default is set when the task is created, or when it is processed from the inbox.',

                // M123 · issue 2044 § 4: `lead_days` är påminnelsen och inte
                // listan (M24 · issue 698). Etiketten är *Remind me*, talet bär
                // sitt efterled bredvid fältet, och hjälptexten säger att
                // uppgiften syns i listorna ändå.
                'reminder' => 'Remind me',
                'lead_days' => 'days before due date',
                'lead_days_hint' => 'You get a notification this many days before the task is due. The task shows in your lists either way.',

                // M149 · issue 693 · [[ADR-0123 Ansvarig för en uppgift]] § 5:
                // the assignee selector. `assignee_none` is the first choice —
                // the field's `null`, an unmade choice and not an empty field.
                // `assignee_you` marks the logged-in person so that a
                // list of names is readable as *Name (you)*.
                'assignee' => 'Assigned to',
                'assignee_none' => 'No one',
                'assignee_you' => ':name (you)',

                // Sammanfattningen (§ 5). Regeln kommer ur
                // `item.schedule.recurrence.*` — samma mening som uppgiftens
                // sida visar — och raderna nedan säger vad typen gör med
                // missade datum och vilket datum formuläret visar.
                'summary_heading' => 'How it repeats',
                'summary_consequence_fixed' => 'Missed dates are skipped.',
                'summary_consequence_interval' => 'If you complete it late, the next due date moves with it.',
                'summary_first_due' => 'First due: :date',
                'summary_recalculated' => 'The next due date is recalculated when you save.',
            ],

            'create' => [
                'title' => 'New task',
                'heading' => 'New task',
                'submit' => 'Create',
            ],

            'update' => [
                'title' => 'Edit task',
                'heading' => 'Edit task',
                'submit' => 'Save',
            ],

            // The occurrence — the single time, see issue 63b decisions 2–10.
            // The sentences are used on BOTH surfaces: the section on the item
            // (resources/js/components/ScheduleListSection.vue) and the
            // schedule's own page
            // (resources/js/pages/Containers/Items/Schedules/Show.vue), which
            // share the form resources/js/components/OpenOccurrence.vue.
            //
            // Three dates in the right role (decision 2): `due` is the due
            // date, `visible_from` is when the task appeared, and `window` is
            // the time you have — the difference between them. All are DATE
            // columns and are formatted by formatDateOnly(), never converted
            // to another time zone.
            //
            // Overdue is a derived state (decision 3): the word below is drawn
            // only when the server's `overdue` is true.
            'occurrence' => [
                'heading' => 'Open occurrence',
                'none' => 'No open occurrence.',
                'done' => 'The task is done.',

                'view' => 'Occurrences',

                'due' => 'Due :date',
                // M24 · issue 702 § Beslut 1: the task shows up as soon as it
                // is created (issue 698), so `visible_from` is no longer the
                // day it became visible but the reminder day — and the row is
                // drawn only when it differs from the due date.
                'visible_from' => 'Reminder :date',
                'window' => ':days days to spare',
                'window_one' => '1 day to spare',

                'overdue' => 'Overdue',

                'account' => 'Account',
                'account_hint' => 'The account that goes in the log. The organisation, not the person.',

                'note' => 'Note',
                'note_hint' => 'Optional. Saved in the history.',

                'complete' => 'Check off',
                'skip' => 'Skip',

                'skip_confirm' => 'The task is closed as skipped, not as done, and the next occurrence opens just as it would after a check-off. Continue?',

                'history' => 'History',
                'history_empty' => 'No finished occurrences yet.',

                'status' => [
                    'open' => 'Open',
                    'completed' => 'Done',
                    'skipped' => 'Skipped',
                ],

                'completed_at' => 'Closed :date',
                'completed_by' => 'by :name',
            ],

            // The dependencies, see issue 63c decisions 2, 3, 4, 5, 7 and 9.
            // The sections live in
            // resources/js/components/ScheduleDependencySection.vue and are
            // drawn TWICE on the schedule's page, once per level. Since issue
            // 611 they sit in one <section> of their own, after the form:
            // `heading` is that shared section's heading, and `saved_directly`
            // is the sentence on the edit page that says the dependencies are
            // not part of the form's Save.
            //
            // Two levels, two headings (decision 2): `heading_schedule` is the
            // RULE inherited by every new occurrence, `heading_occurrence` is
            // the EXCEPTION that applies to this occurrence only ([[ADR-0005
            // Schema och förekomst]]). The difference is in the words, not in a
            // type column.
            //
            // `note_schedule` is the inheritance sentence: without it a rule
            // looks like a one-off choice.
            'dependency' => [
                'heading' => 'Dependencies',
                'saved_directly' => 'Changes here are saved right away. They are not part of Save above.',

                'heading_schedule' => 'Always waits for',
                'heading_occurrence' => 'Waits for, this time only',

                'note_schedule' => 'Every time this task comes up, it waits for the other task to be completed first.',
                'note_occurrence' => 'Applies to the current due date only. The next time starts without it.',

                'empty_schedule' => 'Doesn’t wait for anything.',
                'empty_occurrence' => 'Doesn’t wait for anything this time.',

                'counterpart' => 'Counterpart',
                'counterpart_none' => '— choose a task —',
                'no_counterparts' => 'There are no other tasks to wait for.',

                'submit' => 'Add',
                'remove' => 'Remove',
                'remove_confirm_schedule' => 'The dependency is removed. Both tasks remain. Continue?',
                'remove_confirm_occurrence' => 'The exception is removed. Both tasks remain. Continue?',

                'satisfied' => 'Done',
                'blocking' => 'Blocking',
            ],
        ],
    ],

    // The global search, see issue 59b decisions 4, 6, 7 and 8. The page lives
    // in resources/js/pages/Search.vue, the field in
    // resources/js/components/SearchField.vue — the field sits in the SHARED
    // layout and therefore shows on every signed-in page (decision 5).
    //
    // `empty` names the search term and stops there (decision 6): no number of
    // rows that existed, no hint that something was held back, no listing of
    // which containers were searched — which containers at all is information in
    // itself. A user with access to nothing gets word for word the same
    // sentence as a user whose term matches nothing, because the sentence
    // knows nothing about scope.
    //
    // `empty_hint` is static guidance and knows nothing about scope either, so
    // it does not change decision 6 in issue 59b: no count, and no word about
    // hidden, shared or unreachable hits. `clear` is the label of the link
    // that drops `q` and returns the page to its starting state.
    //
    // `intro` and `match_rule` are the starting state, i.e. the state where
    // no query ran at all (decisions 4 and 7). The last line says what the
    // query actually does: the driver formulates `LIKE '%term%'`, so a
    // substring in the middle of a word hits (issue 78 decision 5). It
    // therefore does NOT describe the FULLTEXT branch of [[ADR-0012 Sök]],
    // which is switched off until CI runs against MariaDB. No compensation is
    // built in the view in either direction — no stemming in JavaScript, no
    // second search on a truncated word. One line is the whole answer. The key
    // was named `whole_words` until issue 78: the name carried the claim, and
    // the claim was false.
    //
    // `in_container` is the prefix before the container name, and only the
    // prefix: the name is its own link to the container's front page (decision
    // 3), so the words cannot live in one string.
    'search' => [
        'title' => 'Search',
        'heading' => 'Search',

        'intro' => 'Searches name, description, manufacturer, model and serial number — in every container you can reach.',
        'match_rule' => 'The search matches part of a word: “battery” also finds “battery charger”.',
        'empty' => 'No hits for “:q”.',
        'empty_hint' => 'Nothing matches your search. Try another word or check the spelling.',
        'clear' => 'Clear search',
        'in_container' => 'in',
        'results' => 'Hits: :total',
        'show_more' => 'Show more',

        // The filter column, see M135 · issue 655 ·
        // [[ADR-0121 Sökningens omfång och filter]] § 1–4. The scope has three
        // values and none of them is a colour alone: each choice is a radio
        // button with its own word. `containers` is the group heading,
        // `filter_containers` the field that narrows the list in the browser
        // when there are more than eight. `summary_*` is the one line on the
        // collapsed panel below `lg:` and says what is selected.
        'filter' => [
            'heading' => 'Filter',
            'scope' => 'Scope',
            'scope_all' => 'All',
            'scope_owned' => 'Mine',
            'scope_shared' => 'Shared with me',
            'containers' => 'Containers',
            'filter_containers' => 'Filter containers',
            'filter_containers_placeholder' => 'Filter containers…',
            // Category and tags filter by NAME, not by ULID (issue 656 ·
            // [[ADR-0121 Sökningens omfång och filter]] § 5): the same word in
            // two containers is one choice here. `category_all` is the empty
            // choice, the way back to every category.
            'category' => 'Category',
            'category_all' => 'All categories',
            'tags' => 'Tags',
            'summary_all' => 'All containers',
            'summary_owned' => 'My containers',
            'summary_shared' => 'Shared with me',
            'summary_selected' => ':count containers selected',
            // The chips above the hit list and the link that clears the
            // saved choice (issue 2198 · [[ADR-0121 Sökningens omfång och
            // filter]] § 7). A container chip carries the container's own
            // name, so only the link needs a key here.
            'clear_filters' => 'Clear filters',
        ],

        'field' => [
            'label' => 'Search all containers',
            'placeholder' => 'Search term',
            'submit' => 'Search',
        ],
    ],

    // The getting started centre, see M130 · issue #2123 and
    // [[ADR-0118 Kom igång-centret]] § 7 and § 9.
    //
    // A top-level section and not `dashboard.*`: the centre is its own page,
    // `/getting-started`, and the dashboard only carries its card (§ 8). The
    // keys under `steps` follow `App\Support\GettingStarted\Steps::STEPS`
    // exactly — `title` and `intro` for all eleven, `cta` for the eight `do`
    // steps — and a key without a string here is a visible gap on the page.
    // TexternaTest looks every step up.
    //
    // The texts follow [[ADR-0033 Produktens omfång]] § Beslut: the examples
    // span the breadth (a home, a garage, a wardrobe, a set of tools) and no
    // text asks the user to add a boat. The page and the card that draw them
    // came with #2124.
    //
    // The old tips' words have moved into the Learn articles the steps point
    // at (§ 9); the information panel and its `tips.*` strings are gone.
    'getting_started' => [
        'title' => 'Getting started',
        'subtitle' => 'Learn Mimers step by step and see what you have already done.',
        'recommended' => [
            'heading' => 'Recommended next step',
        ],
        'progress' => ':done of :total steps done',
        'all_done' => 'Every step is done.',

        // The card on the dashboard has a cross, and the row it writes is the
        // same `dismissed_tip` the tips used (§ 9). `hide` is the cross's own
        // word; `show_on_dashboard` is the way back.
        'show_on_dashboard' => 'Show on the dashboard',
        'hide' => 'Hide from the dashboard',

        // The four states in § 4. `unverified` is shown with the same weight
        // as `incomplete` and is never read as done.
        'unverified' => "We couldn't check this right now.",
        'requires_pro' => 'Included in Pro and Pro+.',
        'upgrade' => 'See plans',
        'status' => [
            'complete' => 'Done',
            'incomplete' => 'Not done yet',
        ],

        'sections' => [
            'basics' => 'The basics',
            'first_workspace' => 'Your first workspace',
            'make_it_yours' => 'Make it yours',
            'advanced' => 'Advanced',
        ],

        'steps' => [
            'containers_and_items' => [
                'title' => 'What Mimers is built from',
                'intro' => 'A container gathers everything that belongs to one thing, and the items inside it are the things themselves. Together they give every document, note and task a place to live.',
            ],
            'structure' => [
                'title' => 'How to organise your items',
                'intro' => 'Place items inside other items to mirror how they belong together, and use categories, tags and relations to group them your own way. Mimers has no predefined structure, so the shape is yours.',
            ],
            'create_container' => [
                'title' => 'Create your first container',
                'intro' => 'A container is the place for everything that belongs to one thing you keep track of — your home, the garage, a wardrobe or a project. Create one, and everything else in Mimers has somewhere to live.',
                'cta' => 'Create a container',
            ],
            'add_item' => [
                'title' => 'Add your first item',
                'intro' => 'An item is a single thing inside a container: the boiler, the paint can, the contract or the spare key. Give it a name, and you can hang documents, notes, costs and tasks on it.',
                'cta' => 'Add an item',
            ],
            'upload_document' => [
                'title' => 'Upload a document',
                'intro' => 'Keep the manual, the receipt or the warranty with the item it belongs to, so you never have to search for it again. Documents are found from the item and count toward your storage.',
                'cta' => 'Upload a document',
            ],
            'create_task' => [
                'title' => 'Create a task',
                'intro' => 'A task reminds you before something needs doing: change the filter, renew the insurance or check the smoke detector. Set it on an item, and it turns up under Tasks in time for you to act on it.',
                'cta' => 'Create a task',
            ],
            'add_field' => [
                'title' => 'Add your own fields',
                'intro' => 'Every kind of thing keeps different details, so add the fields you need — a serial number, a purchase date or a service interval. Your own fields sit beside the built-in ones.',
                'cta' => 'Add a field',
            ],
            'costs' => [
                'title' => 'Track what things cost',
                'intro' => 'Record what you paid and what you spend over time, and every amount rolls up under Finances. The receipt and the running total stay in the same place.',
            ],
            'secure_account' => [
                'title' => 'Secure your account',
                'intro' => 'Turn on two-factor authentication so that a stolen password is not enough to get in. You can also add a passkey, which lets you sign in with your device in a way that cannot be phished.',
                'cta' => 'Open security settings',
            ],
            'share_container' => [
                'title' => 'Share a container',
                'intro' => 'Invite someone to a container when they need to see or change what is in it — a partner, a colleague or a supplier. You decide what each person may do.',
                'cta' => 'Share a container',
            ],
            'connect_agent' => [
                'title' => 'Connect an AI assistant',
                'intro' => 'Let an assistant such as Claude work with your containers through MCP, with the access you grant. It can read, write and search for you, and you can pause it at any time.',
                'cta' => 'Open agent settings',
            ],
        ],
    ],

    // The dashboard, see issue 122. The landing page after sign-in since 122:
    // the two pages were one until then, and `/dashboard` was the to-do view.
    //
    // `title` and `heading` are the page's own words and not `todo.*`: the
    // dashboard is the shell the panels hang in, and M19 gives it four more
    // panels (issues 124–128) that have nothing to do with the task list.
    //
    // The panel heading is the mockup's *Kommande uppgifter* — the same five
    // rows as `/tasks`, in the same order, cut on the server. `view_all` is
    // the mockup's *Visa alla* and is also drawn when the list is empty: it is
    // the way to the to-do view, not a button for the list.
    'dashboard' => [
        'title' => 'Dashboard',
        'heading' => 'Dashboard',

        // The hero, see issue 435 · [[ADR-0090 Dashboardens hjälte]] § 1.
        // The greeting carries the person's first name — the first word of
        // `user.name`, never a name of its own — and the subtitle is the
        // mockup's one sentence for the whole top row.
        'hero' => [
            'greeting' => 'Welcome back, :name',
            'subtitle' => 'Your containers, tasks and costs at a glance.',
        ],

        // The panel's own words, see issue 122.
        'tasks' => [
            'heading' => 'Tasks',
            'view_all' => 'View all',
            // The switch in the panel's heading row, see issue 2207 and
            // [[ADR-0052 Uppgifternas listor och uppgifter utan datum]]
            // § Uppföljning 2026-12-08 — dashboardens uppgiftspanel. The
            // label names the column (`user.show_read_only_tasks`): on shows
            // the rows she cannot check off too, off only the ones she can.
            'read_only_toggle' => 'Show tasks I can\'t complete',
        ],

        // The tiles, see issue 124. Two of the mockup's four: *Tasks* and
        // *Maintenance* are the same table. The cost tile left with issue 474,
        // when `HeroCosts` took over the month's amounts.
        // `overdue` is the sub-line under the task count and carries the rows
        // the server sorted into the overdue group — the client compares no
        // date, and a browser with a wrong clock cannot move a row into it.
        // No pluralisation (issue 52 decision 4), so the strings read the same
        // at one as at twelve.
        'stats' => [
            'containers' => 'Containers',
            // M24 · issue 702 § Beslut 2: same word as the container's tile
            // (`container.overview.todos`) — the count is overdue plus today
            // (issue 697). The sub-line stays *Overdue: :count*.
            'tasks' => 'Tasks due',
            'overdue' => 'Overdue: :count',
            // M146 · issue 2286: the tile's single sub-line when nothing is
            // overdue. Not pluralised — the count is a number and the line is
            // one line (issue 52, decision 4). The order is the view's:
            // overdue, then inbox, then next.
            'inbox' => ':count in inbox',
            'next' => ':count next',
        ],

        // The donut's centre label, see issue 125. The month is the server's
        // and not the reader's: the page takes no parameter, and a month that
        // could be chosen would be a question — and a question is Pro
        // ([[ADR-0038 Gränsen för Pro i kostnaderna]]). `month` therefore
        // states which period the numbers belong to. Since issue 474 the
        // dashboard's hero draws `hero.costs.month` instead; this string
        // survives as `TransactionDonut`'s default label for a caller that does not
        // pass one.
        //
        // There is no legend string: a slice is named by the container's own
        // name, which is the user's word and is printed verbatim, never looked
        // up here (the same rule as `containers.others` above).
        'costs' => [
            'month' => 'This month',
        ],

        // The container cards, see issue 124. `others` is the mockup's own
        // name for the heap: the containers whose kind does not hold two of
        // them ([[ADR-0036 Containerns art]]). A kind that does gets its own
        // heading, and that heading is the user's own string — the field is
        // free, so it is printed verbatim and never looked up here.
        'containers' => [
            'others' => 'My containers',
            'items' => 'Items: :count',
            'todos' => 'Open tasks: :count',
        ],

        // The activity panel, see issue 126. The heading is the mockup's own
        // name for it. The rows are the history log's, built by
        // resources/js/components/HistoryRow.vue from `audit.action.*` — so
        // there is exactly one string here that the panel itself owns.
        //
        // The empty sentence is the panel's own and not the history tab's
        // (`audit.history.empty`): that one says nothing has happened *here*,
        // which is true inside a container and false on a page that spans all
        // of them. A blank panel is not an option — an empty heading with
        // nothing under it reads as a rendering fault.
        'activity' => [
            'heading' => 'Recent activity',
            'empty' => 'Nothing has happened yet.',
        ],
    ],

    // The to-do view, see issue 64. Its own page on `/tasks` since issue 122,
    // when the landing page after sign-in became the dashboard.
    //
    // The two empty sentences differ on purpose (decision 6): one says the
    // user has no container at all and carries a link to create one, the other
    // that there is nothing to do. Neither mentions a number or hints that
    // anything was hidden — a scope-limited recipient with an empty list gets
    // the exact same sentence as an owner whose tasks are done. The dashboard's
    // task panel draws the same two sentences, so they live here and not under
    // `dashboard.*`.
    'todo' => [
        'title' => 'Tasks',
        'heading' => 'Tasks',

        'due' => 'Due :date',
        'complete' => 'Check off',
        'reopen' => 'Mark as not done',

        // M26 · issue 236: radens väljare för listan och dess märke. Orden är
        // samma fyra som `gtd_list`-kolumnens värden (ADR-0052 § 1) — ingen
        // egen uppräkning i vyn som kan glida ifrån serverns.
        'list' => [
            'label' => 'List',
            'inbox' => 'Inbox',
            'next' => 'Next',
            'waiting' => 'Waiting',
            'someday' => 'Someday',
        ],

        // M28 · issue 774: platsen på radens underrad. En uppgift i inboxen
        // visar platsen *Inbox* i stället för itemet och containern, som
        // användaren aldrig ser (ADR-0054 § 1 och § 7). Ordet är samma som
        // `todo.list.inbox` och `todo.create.inbox`, med flit: det är samma
        // plats, och två ord för den hade lärt användaren två begrepp.
        'location' => [
            'inbox' => 'Inbox',
        ],

        // M26 · issue 237: flikraden över listorna. `active` är frånvaron av
        // `?list=` — alla aktiva förekomster — och `calendar` och `done` är
        // härledda vyer (ADR-0052 § 1). Flikens namn för de tre lagrade
        // listorna är `todo.list.*`; bara de här orden är nya.
        // `label` är tablistens tillgängliga namn och behövs av `UiTabs`.
        //
        // M27 · issue 244: `in_progress` är den tredje härledda vyn
        // (ADR-0054 § 5), och *Inbox* — flikens namn är `todo.list.inbox`,
        // som förut. Fliken *Inbox* finns bara på `/tasks`: inboxen hör inte
        // till någon container.
        'tabs' => [
            'label' => 'Task lists',
            'active' => 'Active',
            'in_progress' => 'In progress',
            'calendar' => 'Calendar',
            'done' => 'Done',
        ],

        // Panelens rubrik (M26 · issue 237, Beslut 3). Raderna under den är
        // `todo.list.*` och flikorden ovan — panelen är samma listor som
        // flikraden bär, ritade som tal.
        'gtd_panel' => [
            'heading' => 'Lists',
        ],

        // *Quick overview* och *My containers* — de två panelerna ovanför och
        // under listpanelen i högerspalten (M28 · issue 783). Översiktens
        // rader är `todo.group.*` och `todo.tabs.done`, samma ord som
        // grupprubrikerna och fliken bär — det är samma grupper, och två ord
        // för en grupp hade lärt användaren två begrepp. `total` är etiketten
        // under mittens siffra, som är summan av de öppna grupperna.
        //
        // Containerkortets rader är containrarnas EGNA namn och har ingen
        // nyckel; bara rubriken är ett ord vi äger.
        'overview' => [
            'heading' => 'Quick overview',
            'total' => 'tasks',
        ],

        'containers' => [
            'heading' => 'My containers',
        ],

        // *Back to Inbox* (M27 · issue 244, ADR-0054 § 6): handlingen som
        // skickar tillbaka en uppgift eller en bilaga till den egna inkorgen
        // för att bearbetas igen. Den går alltid till användarens EGEN inbox
        // och är därför aldrig ett val i målväljaren.
        'back_to_inbox' => 'Back to Inbox',

        // Växeln på raden (issue 236): statusen `in_progress`, det frivilliga
        // mellantillståndet mellan `open` och avbockad (ADR-0052 § 1). Texten
        // växlar med tillståndet (issue 2281): när växeln är av bär knappen
        // `mark_in_progress` — vad ett tryck gör — och när den är på
        // `in_progress`, statusen den står i.
        'in_progress' => 'In progress',
        'mark_in_progress' => 'Mark in progress',

        // Radens `…`-meny (M28 · issue 784): det tillgängliga namnet på
        // menyknappen, samma ord som `inbox.page.row_menu`. Menyns enda rad är
        // `item.schedule.move` — flytten är uppgiftens sidas handling, och två
        // ord för samma handling hade lärt användaren två begrepp.
        'row_menu' => 'Actions',

        // Raden utan datum (issue 236 § Beslut 5, ADR-0052 § 3). Samma ord
        // som grupprubriken `todo.group.no_date`, men en egen nyckel: rubriken
        // namnger GRUPPEN, den här fyller DATUMETS plats i raden.
        'no_date' => 'No date',

        // M24 · issue 227: märket på en rad vars förekomst har ett öppet
        // beroende. Den blockerade raden står kvar i listan (till skillnad från
        // på `/tasks`, där `scopeTodoFor` sållar bort den) och märks i stället,
        // så en avbockning som nekas förklaras av ordet och inte av ett tyst
        // försvinnande.
        'blocked' => 'Blocked',

        // M149 · issue 693 · [[ADR-0123 Ansvarig för en uppgift]] § 10: the
        // assignee's own name on the row's sub-line, when it is the logged-in
        // person. TodoRow and the item's task list (ScheduleListSection)
        // read the same key.
        'assignee_you' => 'You',

        // M27 · issue 246: knappen som skapar en uppgift utanför ett item, och
        // formuläret den leder till. `todo.new` är knappens ord på alla tre
        // ytorna (itemets flik, containerns flik och `/tasks`); `todo.create.*`
        // är formulärets — platsen, de två valen i den och sidans titel.
        // *Inbox* är samma ord som `todo.list.inbox`, med flit: det är samma
        // plats, och två ord för den hade lärt användaren två begrepp.
        'new' => 'New task',
        'create' => [
            'title' => 'New task',
            'place' => 'Place',
            'inbox' => 'Inbox',
            // Ordet *To* före platsens namn i platsknappen på Tasks
            // (ADR-0074 § Tillägg 2026-12-10, punkt 6).
            'to' => 'To',
            'change' => 'Change…',
            // Sökningen i platsvalet på Tasks (ADR-0074 § Tillägg 2026-12-10,
            // punkt 3): raden som säger att sökningen inte gav någon träff.
            'no_match' => 'No item matches.',
        ],

        // The section headings. The key is the group's name, the same words
        // the controller sorts the rows into — no separate list in
        // JavaScript that could drift from the server's.
        'group' => [
            'overdue' => 'Overdue',
            'today' => 'Today',
            'this_week' => 'This week',
            'upcoming' => 'Upcoming',
            // M26 · issue 234: the last group among the open ones, for an
            // occurrence without a `due_at` (ADR-0052 § 3). The heading is
            // drawn by the same loop as the four above — the views iterate
            // `groups` — so the word is the only thing that follows the key.
            'no_date' => 'No date',
        ],

        // Antalet vid grupprubriken, se M24 · issue 231 (GitHub #729) och
        // resources/js/components/TaskGroup.vue. Två nycklar av samma skäl som
        // `date.overdue_one`/`date.overdue`: `t()` pluraliserar inte, så ental
        // har sin egen mening. Talet är listans längd som servern gav den.
        'group_count' => ':count tasks',
        'group_count_one' => '1 task',

        // Växeln för framtida uppgifter, se issue 134. Etiketten namnger
        // kolumnen (`user.show_upcoming_tasks`): på visar listan allt synligt
        // — dagens beteende — och av bara det som är aktuellt nu. Samma ord
        // på `/tasks` och i dashboardens panel, för det är samma växel.
        'toggle' => 'Show upcoming tasks',

        'empty' => [
            'no_containers' => 'You have no containers yet.',
            'create' => 'Create a container',
            'nothing' => 'Nothing to do right now.',
        ],

        // The page links, see issue 123. The list is paginated over
        // `(due_at, ulid)` with fifty rows per page, and the addresses come
        // ready-made from the server — the words here are all the view owns.
        'pagination' => [
            'previous' => 'Previous',
            'next' => 'Next',
        ],

        // The filter row above the list, see M28 · issue 782 and
        // resources/js/components/TaskFilterBar.vue. The values are column
        // values, never invented names: `next`, `waiting` and `someday` are
        // `todo.list.*` — the same words the tabs carry, because it is the
        // same list — and `open`/`in_progress` are `ScheduleOccurrence`'s
        // statuses. *In progress* is `todo.tabs.in_progress`, borrowed rather
        // than repeated.
        //
        // The arrows belong to the VALUE and not to the view: ↑ and ↓ are the
        // same sentence with two directions, and the view never assembles an
        // arrow and a word itself.
        'filters' => [
            'label' => 'Task filters',
            'container' => 'Container',
            'all_containers' => 'All containers',
            'list' => 'List',
            'all_lists' => 'All lists',
            'status' => 'Status',
            'all_statuses' => 'All statuses',
            'status_open' => 'Open',
            // M149 · issue 693 · [[ADR-0123 Ansvarig för en uppgift]] § 11:
            // the fourth filter. The values are stable codes (`me`, `none`);
            // an empty choice means no filter, like *All lists* above.
            'assignee' => 'Assignee',
            'assignee_anyone' => 'Anyone',
            'assignee_me' => 'Mine',
            'assignee_none' => 'Unassigned',
            'sort' => 'Sort',
            'sort_due_asc' => 'Due date ↑',
            'sort_due_desc' => 'Due date ↓',
            'clear' => 'Clear filters',
        ],
    ],

    // The sharing page, see issue 55a. Two sections with different audiences
    // (decision 3), and the texts follow that split.
    // The container's export page, see issue 67c decisions 1, 5, 6, 7 and 8,
    // and issue 564 · [[M109 Återkopplingen i exportflödet]].
    //
    // **`status` holds the column values from App\Models\Export::STATUSES**,
    // never invented names of our own — same rule as attachment.kind. The
    // words replace the ones from issue 67c: `pending` and `running` share
    // *Generating* because to someone waiting they are the same thing, and the
    // job passes through both on its way to `ready`. `expired` is also carried
    // by a `ready` row whose `expires_at` has passed before the purge has set
    // the column, see exportStatus() in resources/js/components/
    // exportPresentation.js.
    'export' => [
        'title' => 'Export',
        'heading' => 'Export',

        // What the bag contains, BEFORE it is ordered (decision 7). The
        // sentence says what the export covers and what it is NOT — a bag you
        // fetch, not an archive you keep (config/files.php) — so that whoever
        // hoped for something else does not wait in vain. That it is free on
        // every plan is stated here and not only in a plan overview: it is the
        // product promise, and whoever looks for a gate should see that there
        // is none.
        'intro' => 'The export gathers the whole container in a ZIP file: items with categories, tags and notes, their costs and income, earlier versions, the event log — who did what, and when — and the attachments. It is free on every plan, and the file is a bag you fetch — not an archive you keep.',
        'create' => 'Order an export',

        // Issue 2264: genvägen bredvid knappen, till listan längre ner.
        'available_exports' => 'Available exports',

        'list_heading' => 'Ordered exports',
        'empty' => 'No export has been ordered yet.',

        // `:date` is formatted on the client with eventDate() (the date rule,
        // issue 564), so it carries the time of day — *Ordered Yesterday
        // 09:14*. The words around it live here.
        'created_at' => 'Ordered :date',

        // Issue 564: a row that is being generated says so under the status.
        // The spinner beside it is decorative and hidden from screen readers.
        'generating_hint' => 'Your export is being generated.',

        // Issue 564: a ready row says when the file disappears, with the date
        // and time in the user's timezone. The date rule writes `:date`.
        'available_until' => 'Available until :date',

        // `:size` is formatted on the client (formatByteSize, which mirrors the
        // server's Number::fileSize()) and the row is not drawn at all when
        // `byte_size` is null — never as "0 B" (decision 6).
        'size' => 'Size: :size',

        'download' => 'Download',

        // Issue 1564: every row that is not being packed can be deleted. An
        // active export takes its file with it; there is no trash, and the
        // question says so. An expired or failed row only leaves the list.
        'delete' => 'Delete',
        'delete_heading' => 'Delete the export?',
        'delete_body_active' => 'The file is deleted right away and cannot be restored. You can order a new export at any time.',
        'delete_body_inactive' => 'The row is removed from the list.',

        // Issue 446: the list shows both kinds, labelled. The keys carry
        // `pdf_binder` because SprakTest keeps the word out of every other line.
        'kind' => [
            'zip' => 'ZIP export',
            'pdf_binder' => 'PDF binder',
            // Issue 447: the one-item variant carries the item's name.
            'pdf_binder_item' => 'PDF binder · :item',
            // Issue 1932: the row on the profile uses the same words.
            'account' => 'Account export',
        ],

        // The dialog on the item page (issue 447).
        'pdf_binder_item_heading' => 'Create PDF binder',
        'pdf_binder_item_intro' => 'This item as a PDF document with a cover and page numbers. Choose what goes in.',
        'pdf_binder_item_created' => 'Your binder is being created',
        'pdf_binder_item_where' => 'You find it, and a link to download it, on the export page.',
        'pdf_binder_item_link' => 'Go to the export page',
        'pdf_binder_item_close' => 'Close',

        // The section under the export. The user-facing word sits on lines whose
        // key says `pdf_binder` (SprakTest).
        'pdf_binder_heading' => 'PDF binder',
        'pdf_binder_intro' => 'The whole container as one PDF document with a cover, a table of contents and page numbers. Choose what goes in.',
        'pdf_binder_free' => 'The PDF binder is included in Pro.',
        'pdf_binder_plans' => 'See the plans',
        'pdf_binder_create' => 'Create PDF binder',
        'pdf_binder_sections' => 'Sections',
        'pdf_binder_attachments' => 'Attachments',
        'pdf_binder_mode_link' => 'Add as links',
        'pdf_binder_mode_merge' => 'Merge into the binder',
        'pdf_binder_pick' => 'Choose attachments per item',
        'pdf_binder_none' => 'No item has attachments.',
        'pdf_binder_select_all' => 'Select all',
        'pdf_binder_error_attachments' => 'Too many attachments chosen. Choose at most 1000 and try again.',
        'pdf_binder_error_sections' => 'Choose at least the sections the binder should contain.',
        'pdf_binder_error_mode' => 'Choose how the attachments are added.',
        'pdf_binder_select_all_for' => 'Select all attachments on :item',
        'section' => [
            'items' => 'Items',
            'relations' => 'Relations',
            'schedules' => 'Tasks and maintenance',
            'history' => 'History',
            'costs' => 'Finances',
        ],

        // Issue 564 · [[M109 Återkopplingen i exportflödet]]: the status words
        // replace the ones from issue 67c. `pending` and `running` are the
        // same word on purpose — the export is being generated — and the hint
        // under the status says the same thing in a sentence.
        'status' => [
            'pending' => 'Generating',
            'running' => 'Generating',
            'ready' => 'Ready',
            'failed' => 'Failed',
            'expired' => 'Expired',
        ],
    ],

    'sharing' => [
        'title' => 'Sharing',
        'heading' => 'Sharing',

        /*
         * Issue 2268: the cards under *People with access* and *Invitations*
         * are folded from the start, and the button names what a press DOES —
         * *Expand all* while the cards are folded, *Collapse all* when every
         * card is open. Same rule as the tree's button (issue 295).
         */
        'expand_all' => 'Expand all',
        'collapse_all' => 'Collapse all',

        'role' => [
            'owner' => 'Owner',
            'member' => 'Member',
            'managed' => 'Organisation',
            'guest' => 'Guest',
        ],

        'accesses' => [
            /*
             * Issue 1250: ONE list, *People with access*. The participants
             * list and the access list said the same thing twice, and the
             * level selector — the thing the owner came here to use — was at
             * the bottom in small rows. The owner account is the first row
             * and carries no controls; every valid access has its own row
             * with the name in body size and the scope underneath.
             */
            'people_heading' => 'People with access',

            // No level may delete the container, manage accesses or start a
            // transfer of ownership. Stated once on the page, not per row.
            'limits' => 'No access grants the right to delete the container, manage accesses or start a transfer of ownership. That is always the owner account.',

            // Issue 439: the legend asks the owner's question, not the
            // system's field name. The four levels are equal choices.
            'level' => 'What can this person do?',

            // The recipient and the granter are shown by NAME, never by ULID.
            // Neither `User` nor `Account` uses SoftDeletes, so a row can in
            // fact be gone: then it is this sentence and not the ULID. Never
            // an email address ([[Konton och åtkomst]] § Behörighetsregler,
            // last paragraph).
            'grantee_unknown' => 'Removed recipient',
            'granted_by_unknown' => 'Removed user',

            // The expiry field is rendered on every valid access (M153 ·
            // issue 709): a member and a managed relation may keep a date
            // until further notice, and only a guest lacks the way to remove
            // it. `expires_help` explains the empty field; `expires_clear`
            // is the button that sends `expires_at: null` on a member or
            // managed row. `expires_fixed` stays for the guest.
            'expires_at' => 'Access ends on',
            'expires_fixed' => 'The expiry can be moved forward but not removed. A guest that should become permanent is revoked and invited again as a member.',

            // M153 · issue 709 — the web side of the end date.
            'expires_help' => 'Leave empty to keep the access until you withdraw it.',
            'expires_clear' => 'Remove end date',

            // Issue 1250: a selector saves at once, text is saved with a
            // button. The row says what happened instead of showing a *Save*
            // it does not have.
            'updated' => 'Access updated',
            'remove' => 'Remove access',
            'remove_heading' => 'Remove this access?',
            'remove_body' => 'The person loses access immediately. Access can be granted again only through a new invitation.',
        ],

        // The invitations section, see issue 55b decision 5, and since issue
        // 1250 the section directly after the one list. The list shows the
        // address — that is the whole difference from the access list above,
        // and it is the sender's own list of what she has sent. The gate is
        // the same (`viewAccesses()`), and `invitations` is `null` for anyone
        // who may not see it.
        'invitations' => [
            'heading' => 'Invitations',
            'description' => 'Addresses that have been invited but have not answered yet. An invitation grants no access until it is accepted.',

            'email' => 'Email',
            // Issue 439: the scope question is asked in the person's terms.
            // The help text below the selector follows the choice.
            'item' => 'What can this person access?',
            'item_container' => 'The whole container',
            'item_container_hint' => 'All items and information in this container.',
            'item_hint' => 'The item and everything under it.',

            'submit' => 'Invite',
            'revoke' => 'Withdraw',
            // Issue 430: a waiting invitation can be edited, and the edit is
            // its own small form with a button on each side. The level
            // selector lives inside resources/js/components/InvitationRow.vue.
            'edit' => 'Edit',
            'save' => 'Save',
            'cancel' => 'Cancel',
            'expires' => 'Expires :date',
            'invited_by' => 'Invited by',
            'empty' => 'No invitations yet.',

            // M153 · issue 709 — the optional end date of the access the
            // invitation gives. It is not the invitation's own expiry above.
            'access_expires_at' => 'Access ends on (optional)',
            'access_expires_help' => 'Leave empty to share until you withdraw the access.',
            'access_ends' => 'Access ends :date',

            // The status comes from App\Http\Resources\InvitationResource and
            // is never read from the column: a `pending` row past its
            // `expires_at` is reported as `expired` without the row changing
            // (issue 10a decision 7).
            'status' => [
                'pending' => 'Waiting for an answer',
                'expired' => 'Expired',
                'accepted' => 'Accepted',
                'rejected' => 'Declined',
                'revoked' => 'Withdrawn',
            ],
        ],

        'history' => [
            // Issue 1250 § 3: the section moved last and folds, and its
            // heading says what is in it rather than just *History* — the
            // page has a second history-shaped idea (the invitations), and
            // the old word could have meant either.
            'heading' => 'Revoked and expired access',
            'revoked' => 'Revoked :date',
            'expired' => 'Expired :date',
        ],

        'scope' => [
            'container' => 'The whole container',
            'item' => ':item reaches :reach items',
        ],

        'kind' => [
            'member' => 'A person — a partner or a co-owner.',
            'managed' => 'An organisation with a service relationship — a workshop, a contractor or an agent. It does not own the container, and what it creates is attributed to the organisation.',
            'guest' => 'Temporary access with an expiry date.',
        ],

        // Issue 439: the four steps of the ladder read as four actions, and
        // each description says what the RECIPIENT may do — never what the
        // system does. The values (`read`, `create`, `write`, `delete`) and
        // the steps between them are unchanged.
        'level' => [
            'read' => [
                'label' => 'Read',
                'description' => 'Can view everything that is shared. Cannot make changes.',
            ],
            'create' => [
                'label' => 'Add',
                'description' => 'Can add new items, attachments, tasks and costs. Cannot change or remove existing information.',
            ],
            'write' => [
                'label' => 'Edit',
                'description' => 'Can add new information and edit existing content. Cannot delete anything.',
            ],
            'delete' => [
                'label' => 'Delete',
                'description' => 'Can also delete existing information and restore deleted content.',
            ],
            'recommended' => 'Recommended',
        ],

        // Issue 450 · [[ADR-0092 Tvåfaktor som krav för delade containrar]].
        'two_factor' => [
            'account_label' => 'Require two-factor authentication or a passkey for everyone I share with',
            'account_needs_own' => 'Turn on two-factor authentication or add a passkey for yourself first — then you can require it from the people you share with.',
            'container_label' => 'Require two-factor authentication or a passkey to open this container',
            'container_needs_own' => 'Turn on two-factor authentication or add a passkey for yourself first (Settings → Security). A passkey counts only in a session you signed in to with a passkey.',
            'required_for_all' => 'Required for all your containers',
            'confirm_heading' => 'Require two-factor authentication?',
            'confirm_body' => 'These people have no two-factor authentication and lose access right away:',
            'confirm_action' => 'Require two-factor',
            'lacking' => 'No two-factor or passkey — can\'t open',
            'invite_note' => 'The person you invite needs two-factor authentication or a passkey to open this container.',
        ],

        'frozen' => 'The account is frozen and cannot change levels. Revoking an access still works.',

        // Issue 1529 (M75): a recipient leaves the container herself.
        'leave' => [
            'button' => 'Leave container',
            'heading' => 'Leave this container?',
            'body' => 'You will lose access to ":container". Only the owner can give it back.',
            'error' => 'Could not leave the container. Try again.',
        ],
    ],

    // The landing page of the email, see issue 55b decisions 2, 3 and 4.
    // App\Http\Controllers\InvitationResponseController renders exactly one of
    // five states, and the texts below are one of the means of keeping them
    // apart. `mismatch` and `unavailable` must be WORDED differently but
    // INFORM equally little: `unavailable` never says whether the token
    // exists, and `mismatch` never reveals which address the invitation is
    // for.
    'invitation' => [
        'title' => 'Invitation',
        'heading' => 'Invitation',

        // The container's name and the inviter's name are shown to a guest too.
        // That is not new information: InvitationNotification prints the
        // container's name in both the subject line and the body, and whoever has
        // the link has received the email. The address the invitation is for
        // is never shown.
        'intro' => ':inviter has invited you to the container :container.',
        'level' => 'Level: :level',

        // Issue 142: the inviter's column is nullable since ADR-0045 § Beslut 2,
        // and a nulled author has no row to fetch a name from. The sentence
        // around the name stays — `intro` and the clock's
        // `inbox.invitation.received` both interpolate `:inviter` — so the
        // placeholder gets a phrase instead of going empty. Same words as
        // `sharing.accesses.granted_by_unknown`, and for the same reason: the
        // sender is gone, the invitation is not.
        'removed_inviter' => 'Removed user',

        // A guest has no address to compare with and therefore no form to
        // answer in — the way goes through signing in or registering, and the
        // token stays in the session until then.
        'guest' => 'Sign in or create an account with the address the invitation is for. Then you can answer.',

        'mismatch' => 'This invitation is for a different email address than the one you are signed in with.',
        'unavailable' => 'This invitation can no longer be used.',

        // Issue 131: the list a signed-in, VERIFIED recipient meets when no
        // token sits in the session. The same words as the ownership transfer's
        // inbox (ui.transfer.inbox) and for the same reason — the recipient
        // finds these by identity and not by a link, so the page has to say
        // that the email does not have to be around. The empty state is an
        // answer and not a fault: no waiting invitations is the ordinary state
        // for almost every user.
        'pending' => [
            'title' => 'Invitations to you',
            'heading' => 'Invitations to you',
            'empty' => 'No invitations are waiting for you.',
        ],

        'accept' => 'Accept',
        'reject' => 'Decline',
        'home' => 'Go to the home page',
    ],

    // The ownership transfer, see issue 67b decisions 1–9 and [[Konton och
    // åtkomst]] § ownership_transfer. A branch of its own on the top level
    // rather than under `container`: the recipient's inbox sits OUTSIDE the
    // container — she does not have it yet — and the sender's page is the other
    // half of the same conversation. Same reason that makes `sharing` and
    // `trash` branches of their own.
    //
    // Two pages in one branch: `form`/`excluded`/`retain`/`row`/`status`
    // belong to the container's page, `inbox`/`card` to the recipient's.
    // `accept` and `reject` are shared and sit outermost.
    'transfer' => [
        'title' => 'Ownership transfer',
        'heading' => 'Ownership transfer',
        'intro' => 'The whole container changes accounts. It covers the same thing whether a workshop hands over to a customer, an agency to a new owner, or something you own is sold on.',

        // The link sits beside the plan box and not inside the sentence: the
        // string is also delivered by the /api error envelope, and markup in a
        // translation string becomes escaped text or `v-html` somewhere.
        'plan_link' => 'Read about the plans',

        'form' => [
            'heading' => 'Hand over the container',

            // What the transfer covers, before it is sent (decision 2). Four
            // things in one sentence, and they are the four that actually
            // happen.
            'notice' => 'All items follow along except the ones you exclude below. The space the container uses moves to the recipient\'s account, accesses and open invitations are revoked — the new owner invites whomever she wants. A recipient who doesn\'t have an account yet gets twelve months of Pro, if you pay for Pro yourself — up to two transfers a year.',

            // Two paths, exactly one to be filled in. The rule is tried by
            // `prohibits` in StoreOwnershipTransferRequest and is not
            // reworded here.
            'recipient_heading' => 'Recipient',
            'recipient_help' => 'Fill in one of the fields: the recipient\'s account ULID, or the address she has or creates an account with.',
            'account' => 'Account ULID',
            'email' => 'Email address',

            'retain' => 'Your access afterwards',
            'submit' => 'Send the transfer',
        ],

        // The exclusions are exceptions, not a selection of what is sent
        // (decision 2). `following` writes out what actually happens as the
        // user ticks — "everything else follows along" is a rule, ":following
        // of :total follow along" is the answer.
        'excluded' => [
            'heading' => 'What you keep',
            'help' => 'Tick what you want to keep — the purchase price, the insurance letter. Everything else follows along to the recipient.',
            'following' => ':following of :total follow along, :excluded excluded.',
        ],

        // The levels the request allows are `read` and `write`; the names come
        // from `sharing.level.*`, the same ladder and the same words. The key
        // here is the third choice: no access at all.
        'retain' => [
            'none' => 'No access',
        ],

        'open' => [
            'heading' => 'In progress',
            'empty' => 'No transfer is waiting for an answer.',
        ],

        'history' => [
            'heading' => 'Earlier',
        ],

        // The sender's list of pending transfers: shown only when the
        // transfer grants the bonus (`grants_bonus`).
        'outgoing' => [
            'pro' => 'The recipient gets twelve months of Pro.',
        ],

        'row' => [
            'created' => 'Sent :date',
            'expires' => 'Expires :date',
            'accepted' => 'Accepted :date',

            'excluded' => ':count items excluded',
            'excluded_none' => 'No excluded items',

            'retain' => 'The sender keeps access: :level',
            'retain_none' => 'The sender keeps no access',

            'revoke' => 'Withdraw',
        ],

        // The status comes from App\Http\Resources\OwnershipTransferResource
        // and is never read from the column: a `pending` row that has passed
        // its lifetime is reported as `expired` without the row changing (39a
        // decision 10). The keys are the column values from
        // App\Models\OwnershipTransfer::STATUSES.
        'status' => [
            'pending' => 'Waiting for an answer',
            'expired' => 'Expired',
            'accepted' => 'Accepted',
            'rejected' => 'Declined',
            'revoked' => 'Withdrawn',
        ],

        // The recipient's inbox. The heading says whose they are — the page
        // lists only her own, by identity and never by a link (decision 5).
        'inbox' => [
            'title' => 'Ownership transfers to you',
            'heading' => 'Ownership transfers to you',
            'empty' => 'No ownership transfers are waiting for you.',
        ],

        // The consequences stand before the button (decision 6): which container,
        // from which account, how many items follow along and are excluded,
        // which access the sender keeps, and the twelve months of Pro.
        'card' => [
            'container' => 'The container :container',
            'from' => 'From the account :account',
            'items' => ':following of :total follow along, :excluded excluded.',
            'retain' => 'The sender keeps access: :level.',
            'retain_none' => 'The sender keeps no access.',
            'pro' => 'Twelve months of Pro are included.',

            // What happens to the space afterwards, and who owns it: whoever
            // receives the container takes over the usage too, and it is her
            // quota that applies from then on.
            'quota' => 'The space the container uses moves to your account, and it is your quota that applies afterwards.',

            'account' => 'Which account is taking over?',

            // Both decisions are final (decision 7), and it is said before the
            // buttons and once more in the confirmation dialog.
            'final' => 'The decision cannot be undone. If you change your mind the sender must send a new transfer.',
            'accept_confirm' => 'Take over the container? The decision cannot be undone.',
            'reject_confirm' => 'Decline? The decision cannot be undone.',
        ],

        'accept' => 'Accept',
        'reject' => 'Decline',
    ],

    // The container's trash, see issue 62a decisions 4, 5 and 9 and [[ADR-0008
    // Soft delete och papperskorg]] § Retentionstiden i MVP. A branch of its
    // own on the top level rather than under `container`: the trash is its own
    // surface with its own vocabulary, like `sharing`.
    //
    // **Three keys for the remaining time, not one.** `t()` has no
    // pluralisation (issue 52 decision 4), so the view picks on the number:
    // the last day says `expires.today` and never "0 days", one day left says
    // `expires.day` in the singular, and the rest `expires.days`.
    //
    // **`empty` says the trash is empty and nothing else** (decision 5, issue
    // 74 decision 1 and issue 73 decision 6): no row counts rows, and a
    // scope-restricted recipient gets exactly the same sentence as the owner.
    // Expired content does not exist either — the view never says something
    // disappeared.
    'trash' => [
        'title' => 'Trash',
        'heading' => 'Trash',
        'description' => 'What has been deleted in the container. After 30 days it is removed for good.',
        'empty' => 'The trash is empty.',
        'empty_action' => 'Empty trash',
        'empty_confirm_title' => 'Empty the trash?',
        'empty_confirm_body' => 'Everything in the trash of this container is removed for good. This cannot be undone.',
        'empty_confirm_submit' => 'Empty trash',

        // `:date` is formatted on the client (formatDate), the words around it
        // here.
        'deleted_at' => 'Deleted :date',

        // The keys are the `type` values from RestoreRequest::TYPES, never
        // invented names of our own — same rule as attachment.kind.
        'type' => [
            'item' => 'Item',
            'attachment' => 'Attachment',
            'category' => 'Category',
            'tag' => 'Tag',
            // Came with issue 62b: a deleted container carries the same key out
            // of TrashEntryResource, and the row is the same component in both
            // lists.
            'container' => 'Container',
            // ADR-0097: a removed link between two items.
            'link' => 'Relation',
        ],

        // The relation seen from the `from` item, in the label of a link row:
        // "Regulator — parent of — Manual" (ADR-0097 § 1).
        'link' => [
            'parent' => 'parent of',
            'related' => 'related to',
        ],

        'expires' => [
            'today' => 'Disappears today',
            'day' => '1 day left',
            'days' => ':days days left',
        ],

        // Issue 150: a category is deleted with its whole subtree and the
        // trash lists only the top row, so the row says how many subcategories
        // followed it. Two keys and not one, for the same reason as `expires`
        // above: `t()` has no pluralisation (issue 52 decision 4). Zero gets
        // no line at all — the emptiness is the answer, and the choice lives
        // in resources/js/components/trashPresentation.js.
        'subcategories' => [
            'one' => '1 subcategory was deleted with it',
            'many' => ':count subcategories were deleted with it',
        ],

        'restore' => 'Restore',

        /*
         * The unified trash, see issue 319 ·
         * [[ADR-0065 Den samlade papperskorgen]] § 4, 6, 7 and 9.
         *
         * `description` is separate from the container's `trash.description`:
         * this surface lists everything the user reaches, in all containers
         * and in the inbox, not only what was deleted in one container.
         *
         * `empty_filtered` is a sentence of its own, separate from
         * `trash.empty` above: an empty trash and a filter with no hits are
         * two different answers to two different questions, and someone who
         * searched for a word should not be told the trash is empty.
         *
         * `deleted_by` carries `:user` from the latest `*.deleted` event;
         * `deleted_by_former` is the same sentence when the lookup has no
         * name — a job or a deleted user. Same word as the history
         * ([[ADR-0043 Tre loggar]], [[ADR-0065 Den samlade papperskorgen]]
         * § 5).
         */
        'overview' => [
            'description' => 'Everything you have deleted, in all your containers and in your inbox. After 30 days it is removed for good.',
            'search' => [
                'label' => 'Search the trash',
                'placeholder' => 'Search by name',
            ],
            'filter' => [
                'label' => 'Show',
                'all' => 'All',
                'item' => 'Items',
                'attachment' => 'Attachments',
                'container' => 'Containers',
                'link' => 'Relations',
            ],
            'empty_filtered' => 'Nothing in the trash matches your search.',
            'empty_confirm_body' => 'Everything in the trash of your own containers and your inbox is removed for good, including deleted containers, categories and tags. Things deleted in containers others have shared with you stay. This cannot be undone.',
            'load_more' => 'Load more',
            'in_container' => 'In :container',
            'in_item' => 'On :item in :container',
            'deleted_by' => 'Deleted :date by :user',
            'deleted_by_former' => 'Deleted :date by a former user',
            // Issue 406 § 3: a row an agent deleted names the agent instead.
            // The agent may have been disconnected since, in which case the
            // server sends no name and the row falls back to the user from
            // the history.
            'deleted_by_agent' => 'Deleted :date by :agent',
            // One action for the whole occasion: every row sharing the batch,
            // behind the app's confirmation dialog (ADR-0068 § 6).
            'restore_agent_batch' => 'Restore everything the agent deleted',
            'restore_agent_batch_title' => 'Restore everything?',
            'restore_agent_batch_body' => 'Everything the agent deleted at this occasion is restored from the trash in one action. Nothing else is touched.',
            'restore_agent_batch_submit' => 'Restore everything',
            // Issue 406 § 3: a row in the batch can depend on something that
            // is still in the trash (for example an attachment whose item is
            // in another batch). The rest is restored; the count says how
            // many rows stayed, so the answer is never silently partial
            // (review finding 4).
            'agent_batch_skipped' => 'Could not restore :count of the rows, because something they depend on is still in the trash.',
        ],

        // The row under the container list, see issue 62b decision 8 and issue
        // 319: the link leads to the unified trash since [[ADR-0065 Den
        // samlade papperskorgen]] § 9. The text is constant and counts
        // nothing — a number would be a query per page load.
        'containers' => [
            'link' => 'Trash',
        ],
    ],

    /*
     * Issue 202 · Informationssidorna — /about, /privacy, /terms och /help.
     *
     * Rubriken per sida och EN platshållare för brödtexten, som är densamma på
     * alla fyra tills de riktiga texterna skrivs. Sidan
     * resources/js/pages/Info.vue slår upp `info.<sida>.title`, så en femte
     * sida är en ny nyckel här och en ny rad i ruttlistan — inte en ny fil.
     * Nycklarna följer adresserna i routes/web.php.
     */
    'changelog' => [
        'title' => "What's new",
        'description' => 'What has changed in each release of Mimers.',
        'empty' => 'No releases have been published yet.',
        'quiet' => 'Maintenance and behind-the-scenes improvements.',
    ],

    'info' => [
        'about' => [
            'title' => 'About Mimers',
            'description' => 'What Mimers is, why it exists and who builds it.',
        ],
        'privacy' => [
            'title' => 'Privacy policy',
            'description' => 'How Manjo Consulting AB processes personal data in Mimers.',
        ],
        'terms' => [
            'title' => 'Terms of use',
            'description' => 'The terms for using Mimers.',
        ],
        'subprocessors' => [
            'title' => 'Subprocessors',
            'description' => 'The service providers that process personal data on behalf of Mimers.',
        ],
        'dpa' => [
            'title' => 'Data Processing Agreement',
            'description' => 'The data processing agreement under GDPR Article 28 between Mimers and its customers.',
        ],
        'security' => [
            'title' => 'Security',
            'description' => 'How Mimers protects your information, who can access it and how to report a vulnerability.',
        ],
        'refund-policy' => [
            'title' => 'Refund policy',
            'description' => 'How to get your money back for Mimers Pro and Pro+.',
        ],
        'help' => [
            'title' => 'Help',
            'subtitle' => 'Answers to common questions about Mimers.',
            'contents' => 'Contents',
        ],
        'placeholder' => 'This page is coming soon.',
        'english_only' => 'This page is only available in English.',
    ],

    /*
     * M89 · Kontaktformuläret — /contact, se
     * [[ADR-0096 Kontaktformuläret]] § 1–3 och resources/js/pages/Contact.vue.
     *
     * **Ingen engelsk copy i vyn.** Etiketterna, hjälptexterna,
     * bekräftelsen och felen står här, och vyn ritar dem med `t()`. Det
     * gäller också kategorierna: nycklarna kommer ur
     * App\Support\Contact\ContactCategory, etiketterna ur
     * `contact.categories.<nyckel>`.
     *
     * `sent` är bekräftelsen för BÅDE ett riktigt ärende och en skräpträff —
     * servern svarar likadant, så vyn behöver ingen egen gren.
     *
     * `errors.*` översätter felkoderna ur API-höljet: `validation.required`
     * och de andra valideringskoderna, plus `auth.too_many_attempts` från
     * begränsaren. `invalid` är reserven och visar aldrig en rå kod.
     */
    'contact' => [
        'title' => 'Contact us',
        'intro' => 'Send us a message and we will get back to you by email.',
        'category' => 'Category',
        'category_placeholder' => 'Choose a category',
        'name' => 'Name',
        'email' => 'Email address',
        'message' => 'Message',
        'message_help' => 'Tell us what you need help with. Do not include passwords or other secrets.',
        'signed_in_as' => 'We will reply to :name at :email.',
        'submit' => 'Send message',
        'sent' => 'Thanks — your message has been sent. We will reply to you by email.',
        'send_failed' => 'Your message could not be sent. Please try again in a moment.',
        'categories' => [
            'general' => 'General Inquiry',
            'technical' => 'Technical Support',
            'account' => 'Account & Access',
            'billing' => 'Billing & Subscription',
            'privacy' => 'Data & Privacy',
            'features' => 'Features & Suggestions',
            'sharing' => 'Sharing & Permissions',
            'agents' => 'AI Agents',
            'business' => 'Business & Partnerships',
            'deceased' => 'Death of an Account Holder',
            'security' => 'Security & Vulnerabilities',
            'other' => 'Other',
        ],
        'errors' => [
            'required' => 'This field is required.',
            'email' => 'Enter a valid email address.',
            'max' => 'Use at most :max characters.',
            'category' => 'Choose one of the categories.',
            'too_many' => 'Too many messages. Wait a moment and try again.',
            'invalid' => 'Check the form and try again.',
        ],
    ],

    /*
     * M80 · issue 462 — kategorisidan och de gamla ankarna.
     *
     * `breadcrumb.home` är första ledet i brödsmulan och samma ord som
     * `info.help.title`, men det står här: `info.help.*` är sidans rubrik och
     * ingress, och brödsmulan är en egen yta.
     *
     * `questions_count` är Laravels tvågrenade form — `:count question` för
     * ett, `:count questions` för övriga. `t()` i frontenden pluraliserar
     * inte, så Help.vue delar strängen på `|` och väljer gren; formen står
     * ändå som en nyckel så att singular och plural bor på ett ställe.
     */
    'help' => [
        // Startsidans egna ord — M80 · issue 465. Rubriken och raden under
        // den är hjälpcentrets framsida; `popular` är rubriken över listan
        // med `featured`-artiklarna. `info.help.title` är kvar som sidans
        // `<title>`, för det är dokumentets namn och inte rubriken.
        'home' => [
            'title' => 'How can we help?',
            'subtitle' => 'Search the help or pick a topic.',
            'popular' => 'Popular articles',
        ],
        /*
         * Sökrutan och träfflistan — M81 · issue 467, ADR-0094 § 5.
         *
         * `label` är fältets tillgängliga namn, `placeholder` det som står i
         * den tomma rutan. `all` är sista raden i förslagslistan, `clear`
         * länkar tillbaka till startsidan från träfflistan, och `home` är
         * länken i läget utan träffar. `count` är Laravels tvågrenade form
         * som `questions_count`: `t()` pluraliserar inte, så HelpSearchBox
         * delar strängen på `|` och väljer gren. `title` är dokumentets namn
         * på `/help?q=…`.
         */
        'search' => [
            'label' => 'Search help',
            'placeholder' => 'Search for an answer…',
            'all' => 'See all results',
            'loading' => 'Searching…',
            'empty' => 'No results for “:query”. Try fewer or different words.',
            'error' => 'The search could not be completed. Try again.',
            'count' => ':count result|:count results',
            'home' => 'Go to the help home',
            'results_for' => 'Results for “:query”',
            'clear' => 'Clear search',
            'title' => 'Search: :query',
        ],
        'breadcrumb' => [
            'home' => 'Help',
        ],
        /*
         * Hjälplänken i en vy — M81 · issue 468, ADR-0094 § 6.
         *
         * `default` är etiketten när vyn inte sänder en egen, och `new_tab`
         * är länkens tillgängliga namn: det säger både vad länken heter och
         * att den öppnas i en ny flik, så att den som står mitt i en dialog
         * inte tappar den. `:label` byts mot etiketten.
         */
        'link' => [
            'default' => 'Help',
            'new_tab' => ':label (opens in a new tab)',
        ],
        'copy_link' => 'Link to this question',
        'link_copied' => 'Link copied',
        'questions_count' => ':count question|:count questions',
        // Frågans egen sida — M80 · issue 464. Länken står bredvid
        // kopieringsknappen och leder till /help/articles/{id}.
        'open_page' => 'Open as a page',
        // Artikelsidans ord — M80 · issue 464, ADR-0094 § 3 och § 4.
        // `types` är artikelns typ som etikett; nyckeln byggs ur front
        // matterns `type`, så en ny typ är en ny rad här.
        'types' => [
            'faq' => 'Question',
            'guide' => 'Guide',
            'reference' => 'Reference',
            'troubleshooting' => 'Troubleshooting',
        ],
        'updated' => 'Updated :date',
        'contents' => 'On this page',
        'related' => 'Related',
        'previous' => 'Previous',
        'next' => 'Next',
        // Faktarutornas rubriker — M80 · issue 463, ADR-0094 § 4. Ordet står
        // här och inte i markdownen, så att `> [!NOTE]` ritar samma rubrik i
        // varje artikel och kan översättas på ett ställe.
        'callout' => [
            'note' => 'Note',
            'tip' => 'Tip',
            'warning' => 'Warning',
        ],
        /*
         * Återkopplingen på artikelsidan — M82 · issue 471, ADR-0094 § 7.
         *
         * `reasons` nycklas med orsakskoden, samma värden som
         * App\Models\HelpFeedback::REASONS, så en ny orsak är en ny rad här.
         * `error` nycklas med felkoden ur API-höljet, utom `generic` som är
         * reserven: komponenten översätter koden och visar aldrig den råa.
         * `privacy` säger att kommentaren sparas i 90 dagar — samma frist som
         * config/help.php § feedback_retention_days.
         */
        'feedback' => [
            'question' => 'Was this helpful?',
            'yes' => 'Yes',
            'no' => 'No',
            'thanks' => 'Thanks for letting us know.',
            'reasons' => [
                'unclear' => 'Hard to understand',
                'incomplete' => 'Something is missing',
                'outdated' => "It's out of date",
                'incorrect' => "It's wrong",
                'missing' => "I couldn't find what I was looking for",
            ],
            'comment_label' => 'Anything we should add or fix? (optional)',
            'save' => 'Save',
            'saved' => 'Saved',
            'privacy' => 'Your comment is stored for 90 days.',
            'login_to_comment' => 'Log in to add a comment',
            'error' => [
                'generic' => 'Could not save your feedback. Try again.',
                'invalid' => 'Check your answer and try again.',
                'too_many' => 'Too many attempts. Wait a moment and try again.',
                'comment_requires_login' => 'Log in to add a comment.',
                'not_negative' => 'The reason and comment only apply to a No.',
            ],
        ],
    ],

    /*
     * Issue 546 · `owners:notify` — meddelandet till kontots ägare om nya
     * underbiträden, ett intrång eller en tjänst som läggs ned eller säljs
     * ([[ADR-0104 Säkerhetslöften]] § 6, § 5, § 8–9). Ämnet kommer ur
     * `kind`, aldrig ur filen. Meddelandena är rättsliga och har ingen
     * avregistreringslänk.
     */
    'owners_notice' => [
        'subject' => [
            'subprocessor' => 'Changes to Mimers subprocessors',
            'incident' => 'Security notice from Mimers',
            'service' => 'Important information about Mimers',
        ],
        'effective' => 'The change takes effect on :date.',
        'subprocessors_link' => 'Current subprocessors',
        'dpa_link' => 'Data processing agreement',
        'footer' => 'This is an important account and security notice. It is sent to every account owner and cannot be turned off.',
    ],
];
