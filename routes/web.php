<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AttachmentDownloadController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\MagicLinkLoginController;
use App\Http\Controllers\Auth\MagicLinkRequestController;
use App\Http\Controllers\Auth\PasskeyLoginController;
use App\Http\Controllers\Auth\RecoveryCodeController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\RegistrationConfirmationController;
use App\Http\Controllers\Auth\TotpController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\BinderController;
use App\Http\Controllers\CalendarFeedController;
use App\Http\Controllers\CalendarFeedDownloadController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ChangelogController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ContainerAccessController;
use App\Http\Controllers\ContainerAgentController;
use App\Http\Controllers\ContainerController;
use App\Http\Controllers\ContainerCostController;
use App\Http\Controllers\ContainerCoverController;
use App\Http\Controllers\ContainerCurrencyController;
use App\Http\Controllers\ContainerDocumentController;
use App\Http\Controllers\ContainerHistoryController;
use App\Http\Controllers\ContainerInvitationController;
use App\Http\Controllers\ContainerLeaveController;
use App\Http\Controllers\ContainerSharingController;
use App\Http\Controllers\ContainerTaskController;
use App\Http\Controllers\ContainerTemplateController;
use App\Http\Controllers\ContainerTrashController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DismissedTipController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EstateObjectionController;
use App\Http\Controllers\EstateReportCancelController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ExportDownloadController;
use App\Http\Controllers\FamilyInvitationController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\FileDeliveryController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\GettingStartedController;
use App\Http\Controllers\HeartbeatController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\HelpFeedbackController;
use App\Http\Controllers\HelpSearchController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\InvitationResponseController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\ItemFieldController;
use App\Http\Controllers\ItemFieldPointController;
use App\Http\Controllers\ItemLinkController;
use App\Http\Controllers\ItemLookupController;
use App\Http\Controllers\ItemMoveController;
use App\Http\Controllers\ItemPreviewController;
use App\Http\Controllers\ItemTransactionController;
use App\Http\Controllers\ItemVersionController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\MailLanguageController;
use App\Http\Controllers\Mcp\DisconnectAgentController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NotificationInboxController;
use App\Http\Controllers\OccurrenceDependencyController;
use App\Http\Controllers\OverviewLayoutController;
use App\Http\Controllers\OwnershipTransferController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\ScheduleDependencyController;
use App\Http\Controllers\ScheduleOccurrenceController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SecurityTxtController;
use App\Http\Controllers\Settings\AccountExportController;
use App\Http\Controllers\Settings\AgentController;
use App\Http\Controllers\Settings\EmailChangeController;
use App\Http\Controllers\Settings\FamilyController;
use App\Http\Controllers\Settings\NotificationSettingsController;
use App\Http\Controllers\Settings\PasskeyController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\PlanController;
use App\Http\Controllers\Settings\ProfileAvatarController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\ProfileHeroController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\SessionController;
use App\Http\Controllers\Settings\StorageController;
use App\Http\Controllers\Settings\TaskPreferenceController;
use App\Http\Controllers\Settings\TemplateController as SettingsTemplateController;
use App\Http\Controllers\Settings\TrustedContactController;
use App\Http\Controllers\Settings\UserDeletionController;
use App\Http\Controllers\StartController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TaskCreateController;
use App\Http\Controllers\TodoController;
use App\Http\Controllers\TrashController;
use App\Http\Controllers\TrashOverviewController;
use App\Http\Controllers\TrustedContactDecisionController;
use App\Http\Controllers\UnsubscribeController;
use App\Http\Controllers\WebhookEndpointController;
use App\Http\Middleware\CountRouteView;
use App\Http\Middleware\EnsureAccountNotClosed;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\ThrottleWrites;
use App\Http\Middleware\UpdateLastActiveAt;
use App\Support\Api\ApiError;
use App\Support\Auth\BindsMagicLinkCodeThrottleToPendingLogin;
use App\Support\Auth\BindsPasswordChangeThrottleToUser;
use App\Support\Auth\LoginRateLimiter;
use App\Support\Files\FileOrigin;
use App\Support\InfoPage;
use App\Support\Plan\PlanSummary;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Inertia\Inertia;

/*
 * Issue 51 · Frontendskalet (M10). Rutten renderar Inertia-komponenten
 * med samma namn som filen under resources/js/pages/ — `Welcome` här,
 * `Auth/Login` för en nästlad sida — och ingenting annat. Sidnamnet är
 * kontraktet: app.js löser upp det mot import.meta.glob över pages/, så en
 * omdöpning bryter varje Inertia::render() som pekar på det.
 *
 * **Startsidan är dashboarden sedan issue 122**, se
 * App\Http\Controllers\DashboardController. Closuren som issue 51 lämnade
 * efter sig — avsiktligt tom, med en kommentar om att issue 64 ersätter den —
 * blev todo-vyn i issue 64 och panelerna i M19. URL:en och ruttnamnet är
 * oförändrade: den heter `dashboard`, och ramverket skickar en nyinloggad
 * användare hit (issue 64 § Beslut 1). Att byta namn på adressen hade tvingat
 * varje omdirigering i inloggningen, registreringen och magic link att följa
 * med, och en bokmärkt adress hade blivit en 404.
 *
 * **Todo-vyn fick sin egen adress i samma issue**, `GET /tasks` med ruttnamnet
 * `tasks`, se App\Http\Controllers\TodoController. Den låg på `/dashboard`
 * fram till dess, men det var startsidan som var dess hemvist och inte
 * uppgifterna: två sidor i samma URL är samma sorts hopblandning som två
 * URL:er för samma sida. Panelen på dashboarden visar de fem första raderna ur
 * samma urval och länkar hit.
 */
Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware('auth')
    ->name('dashboard');

/*
 * M190 · issue 875 · [[ADR-0137 Vägen in]] § 4: den första containern, steg
 * tre i registreringen. Bekräftelsen leder hit; den som redan når en
 * container skickas vidare till dashboarden av kontrollern.
 */
Route::get('/start', StartController::class)
    ->middleware('auth')
    ->name('start');

/*
 * M130 · issue #2124 · kom igång-centret, se
 * App\Http\Controllers\GettingStartedController och [[ADR-0118
 * Kom igång-centret]] § 5 och § 8.
 *
 * **Sidan kräver inloggning**, som dashboarden: stegen prövas mot personens
 * egen data och kortets kryss hör till henne. Ingen post i huvudnavigeringen —
 * vägen dit är dashboardens kort och länken överst i `/help` (§ 8).
 *
 * **`go` är en GET som bara skickar vidare.** Stegens `target` är ett namn i
 * appen och inte en adress (App\Support\GettingStarted\Steps), och
 * översättningen till en rutt bor i kontrollern. De två adresserna kan inte
 * kollidera — `/getting-started` är ett segment och `go/{key}` är tre.
 */
Route::get('/getting-started/go/{key}', [GettingStartedController::class, 'go'])
    ->middleware('auth')
    ->name('getting-started.go');

Route::get('/getting-started', [GettingStartedController::class, 'show'])
    ->middleware('auth')
    ->name('getting-started.show');

Route::get('/tasks', [TodoController::class, 'index'])
    ->middleware('auth')
    ->name('tasks');

/*
 * Issue 246 (M27) · Formuläret för en ny uppgift, se
 * App\Http\Controllers\TaskCreateController och [[ADR-0054 Inboxen]] § 5 och
 * § 8.
 *
 * **En egen adress och ingen ny skrivregel.** `?item=<ulid>` är frivilligt:
 * med det förväljer sidan itemet, utan det är platsen inboxen. Formuläret
 * postar till itemets BEFINTLIGA rutt (`containers.items.schedules.store`)
 * eller till `POST /inbox/tasks` (issue 245) — den här rutten renderar bara.
 *
 * **Sökvägen kolliderar med ingenting.** `/tasks` är ett fast segment och
 * `/tasks/create` ett annat, och det finns ingen `/tasks/{parameter}` som kan
 * fånga det senare.
 */
Route::get('/tasks/create', [TaskCreateController::class, 'create'])
    ->middleware('auth')
    ->name('tasks.create');

/*
 * Issue 245 (M27) · Sidan `/inbox` och dess tre fångst- och
 * bearbetningsrutter, se App\Http\Controllers\InboxController och
 * [[ADR-0054 Inboxen]] § 4, 6, 7 och 8.
 *
 * **Sidan skapar ingen inbox.** `GET /inbox` läser användarens inbox-item och
 * visar tomma listor när den saknas; containern skapas först när något fångas
 * (`ResolveInbox::handle()` i de två fångstrutterna, ADR-0054 § 1).
 *
 * **Ingen container i adressen.** Inboxen hör inte till någon container, och
 * det finns ingen `{container}`-parameter att scope-binda mot — varken sidan
 * eller handlingarna. Uppgifterna och bilagorna är användarens EGNA, och
 * åtkomsten prövas av `inbox_user_id` (ADR-0054 § 2) i kontrollern och i
 * actionerna.
 *
 * Svaren är `back()`: formulären står på `/inbox`, och sidan ritas om ur
 * serverns svar. Ett domänfel blir ett fältfel — på `files`, `attachments`
 * eller `schedule` — och ritas över listan.
 */
Route::get('/inbox', [InboxController::class, 'index'])
    ->middleware('auth')
    ->name('inbox');

Route::post('/inbox/tasks', [InboxController::class, 'storeTask'])
    ->middleware('auth')
    ->name('inbox.tasks.store');

Route::post('/inbox/attachments', [InboxController::class, 'storeAttachments'])
    ->middleware('auth')
    ->name('inbox.attachments.store');

Route::post('/inbox/attachments/process', [InboxController::class, 'processAttachments'])
    ->middleware('auth')
    ->name('inbox.attachments.process');

/*
 * Issue 244 (M27) · Bearbetningen av en uppgift i inboxen, se
 * App\Http\Controllers\InboxController och App\Actions\Inbox\ProcessInboxTask,
 * [[ADR-0054 Inboxen]] § 6.
 *
 * **Ingen container i adressen.** Uppgiften ligger på användarens inbox-item,
 * och `{schedule}` binds globalt på ULID — det finns ingen container att
 * scope-binda mot, och ett schema i någon annans inbox ska ge 403 ur grinden
 * och inte 404. Målet står i KROPPEN (`target`, ett item-ULID) och kan ligga i
 * vilken container som helst där användaren har `create`; uppslaget görs av
 * App\Http\Requests\Inbox\ProcessInboxTaskRequest.
 *
 * Svaret är `back()`: formuläret står på `/inbox` (issue 245), och nästa
 * uppgift ligger överst. Ett domänfel blir ett fältfel på `schedule`.
 */
Route::post('/inbox/tasks/{schedule}/process', [InboxController::class, 'process'])
    ->middleware('auth')
    ->name('inbox.tasks.process');

/*
 * M28 · issue 775 · Raderingen i inboxen, se
 * App\Http\Controllers\InboxController och [[ADR-0054 Inboxen]] § 2 och § 6.
 *
 * **Inga nya raderingsregler** (Beslut 1): en uppgift raderas med
 * `DeleteSchedule` och en fil med `TrashAttachment` — samma actioner som
 * uppgiftens sida respektive bilagans väg använder. Rutterna prövar grinden
 * (`delete` på inboxens item) och var objektet ligger; reglerna bor kvar i
 * actionerna.
 *
 * **Samma adressform som bearbetningen**, utan container: uppgiften binds
 * globalt på ULID (`{schedule}`) och bilagan likaså (`{attachment}`), precis
 * som `inbox.tasks.process`. En ULID i någon annans inbox nekas av grinden
 * (403), och en uppgift eller fil som ligger utanför den EGNA inboxen nekas med
 * 422 `*.not_in_inbox` — samma svar som bearbetningen ger.
 *
 * **Den flerfaldiga raderingen tar samma kropp som bearbetningen**
 * (`attachments[]`), men ingen `target`: bilagorna försvinner ur inboxen och
 * ska inte till någon annan plats. Svaret är `back()`.
 */
Route::delete('/inbox/tasks/{schedule}', [InboxController::class, 'destroyTask'])
    ->middleware('auth')
    ->name('inbox.tasks.destroy');

Route::delete('/inbox/attachments/{attachment}', [InboxController::class, 'destroyAttachment'])
    ->middleware('auth')
    ->name('inbox.attachments.destroy');

Route::post('/inbox/attachments/delete', [InboxController::class, 'destroyAttachments'])
    ->middleware('auth')
    ->name('inbox.attachments.destroy-many');

/*
 * M28 (testarnas fynd 2026-10-07) · Den globala dokumentlistan, se
 * App\Http\Controllers\DocumentController och App\Actions\Attachment\
 * ListAccessibleAttachments.
 *
 * **Sidan är containerns dokumentflik över hela kontot.** Fliken (issue 178)
 * visar en containers filer; här ser användaren samma sak i varje container
 * hon når OCH i sin egen inbox, på ett ställe. Serverns halva är den här
 * rutten; sidans design kommer i #780 (issue 255).
 *
 * **Ingen container i adressen.** Urvalet är användarens EGNA — det hon når
 * plus hennes inbox ([[ADR-0054 Inboxen]] § 2) — och det finns ingen
 * `{container}`-parameter att scope-binda mot. Filtren står i querysträngen
 * (`container[]`, `kind[]` och `sort`) och en handredigerad adress ger listan
 * och inte ett fel; `?page=` räknas av ramverket.
 *
 * **Sökvägen kolliderar med ingenting.** `/documents` är ett fast segment på
 * toppnivå, som `/inbox` och `/tasks` — containerns flik ligger under
 * `/containers/{container}/documents` och är en annan rutt.
 */
Route::get('/documents', DocumentController::class)
    ->middleware('auth')
    ->name('documents');

/*
 * Issue 1806 · Finances över hela kontot, se App\Http\Controllers\FinanceController
 * och [[ADR-0103 Finances över hela kontot]] Riktning 1: containerns flik
 * *Finances* över varje container användaren når. Bara `auth`, som
 * `/documents`.
 */
Route::get('/finances', FinanceController::class)
    ->middleware('auth')
    ->name('finances');

/*
 * M30 (testarnas fynd 2026-10-09) · Den globala historiken, se
 * App\Http\Controllers\HistoryController och [[ADR-0043 Tre loggar]]
 * § Händelseloggen.
 *
 * **Sidan är containerns historikflik över hela kontot.** Fliken (issue 116)
 * visar en containers händelser; här ser användaren samma lista, samma filter
 * och samma tre diagram över varje container hon når OCH över
 * kontohändelserna utan container. Serverns halva är den här rutten; sidans
 * design kommer i #822 (issue 272).
 *
 * **Ingen container i adressen, och ingen grind.** Urvalet är användarens EGNA
 * — det hon når — och det finns ingen `{container}`-parameter att pröva en
 * grind mot. Regeln för vilka rader hon sedan får läsa bor i
 * App\Actions\Audit\ListAuditEvents och är densamma som flikens (issue 108);
 * kontrollern filtrerar ingenting själv. Filtren står i querysträngen
 * (`container`, `type`, `user`, `item`, `from` och `to`) och en handredigerad
 * adress ger valideringsfel på fältet, inte en krasch.
 *
 * **Sökvägen kolliderar med ingenting.** `/history` är ett fast segment på
 * toppnivå, som `/documents` och `/inbox` — containerns flik ligger under
 * `/containers/{container}/history` och är en annan rutt.
 */
Route::get('/history', HistoryController::class)
    ->middleware('auth')
    ->name('history');

/*
 * M130 · issue #2124 · kom igång-kortet, se
 * App\Http\Controllers\DismissedTipController och [[ADR-0118
 * Kom igång-centret]] § 9.
 *
 * **Två skrivningar och ingen sida.** Kortet på dashboarden kryssas bort med
 * `POST /tips/{key}/dismiss` och visas igen med `DELETE /tips/{key}/dismiss`.
 * Knappen som visar det igen står på `/getting-started` och går samma väg.
 * Båda ligger utanför containerfamiljen, för `back()` ska svara på frågan
 * *var kryssade hon*.
 *
 * **Samma adress, olika metod.** DELETE-rutten har samma mönster som POST:en;
 * metoden skiljer dem, så ordningen här är läsordning och inte en grind.
 *
 * **Nyckeln binds inte till en modell.** Det finns ingen rad att hämta —
 * listan bor i App\Support\Tips — så en okänd nyckel är ingenting routen kan
 * lösa upp, och 404:an kommer ur kontrollern efter `Tips::knows()`. Ingen
 * ruttmodellbindning, ingen FormRequest.
 *
 * Bakom `auth` som resten av webben: en utloggad besökare skickas till
 * /login och når aldrig skrivningen.
 */
Route::post('/tips/{key}/dismiss', [DismissedTipController::class, 'store'])
    ->middleware('auth')
    ->name('tips.dismiss');

Route::delete('/tips/{key}/dismiss', [DismissedTipController::class, 'destroy'])
    ->middleware('auth')
    ->name('tips.restore');

/*
 * Personens layout för översiktens fria rutnät, se
 * [[ADR-0126 Översiktens fria rutnät]] § 11 och 14. Bakom `auth`; ingen rutt
 * tar ett person-id.
 */
Route::put('/settings/overview-layout', [OverviewLayoutController::class, 'update'])
    ->middleware('auth')
    ->name('settings.overview-layout.update');

Route::delete('/settings/overview-layout', [OverviewLayoutController::class, 'destroy'])
    ->middleware('auth')
    ->name('settings.overview-layout.destroy');

/*
 * M131 · issue #2135: startsidan, `/` — [[ADR-0119 Startsidan och prissidan]]
 * § 2, § 7 och § 9.
 *
 * **En gäst får `Welcome`, en inloggad skickas till dashboarden.** Den
 * inloggade går inte via `/login`, som `guest`-middlewaren ändå hade skickat
 * vidare henne ifrån — ett hopp i onödan. Omdirigeringen svarar 302, aldrig
 * 301: en cachad omdirigering hade hindrat sidan från att ta över adressen.
 *
 * **Ruttnamnet `welcome` står kvar.** `route('welcome')` används av
 * utloggningen, verifieringsmejlet, inbjudningarnas svar och
 * personraderingen, och en bokmärkt `/` ska fortsätta fungera.
 *
 * **Planöversikten har samma källa som prissidan.** `PlanSummary` läser
 * priserna och gränserna ur tabellen `plan`, så startsidan kan inte säga
 * något annat än `/pricing` (§ 7). Ingen siffra skrivs i rutten eller i vyn.
 *
 * **Flaggan** (§ 11, M132 · issue #2179): utan `pricing.landing_enabled` beter
 * sig `/` som före M131. En gäst skickas med 302 till `/login` och en inloggad
 * till dashboarden. Kontrollen ligger i rutten och inte vid registreringen, så
 * att den följer konfigurationen även när rutterna är cachade.
 */
Route::get('/', function (PlanSummary $summary) {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    if (! config('pricing.landing_enabled')) {
        return redirect()->route('login');
    }

    return Inertia::render('Welcome', [
        'plans' => $summary->plans(),
        'founder_until' => $summary->founderUntil(),
    ])->withViewData(['meta' => [
        'title' => (string) __('ui.landing.meta.title'),
        'description' => (string) __('ui.landing.meta.description'),
        'canonical' => route('welcome'),
        'image' => asset('images/landing/share.png'),
        'image_alt' => (string) __('ui.landing.meta.image_alt'),
    ]]);
})->name('welcome');

/*
 * Issue 202 · Informationssidorna — /about, /privacy, /terms, /subprocessors och
 * /refund-policy, plus /help. Inloggningssidans nya design länkar hit (issue 203).
 *
 * **Fem rutter, en sida.** Adresserna skiljer sig åt men formen är densamma.
 * Sidan `Info` får sin adress som prop och slår upp `info.<sida>.title` i
 * lang/{locale}/ui.php, så en fjärde sida är en rad i listan och en nyckel i
 * katalogen, inte en ny .vue-fil.
 *
 * **`body` är sidans text** (M85 · issue 478): `App\Support\InfoPage` läser
 * `lang/{locale}/pages/{sida}.md` med engelskan som reserv och ritar den med
 * `HelpMarkdown`, [[ADR-0094 Hjälpcentret]] § 4. Saknas filen blir `body`
 * `null`, och då ritar sidan platshållaren som förut — det är därför `/terms`
 * ritar platshållaren medan `/about`, `/privacy` och `/subprocessors` bär sin
 * text i var sin fil (M86 · issue 479 och 480). Listan, adresserna och
 * ruttnamnen ändras inte av det.
 *
 * **Utanför `auth` och `guest`.** En informationssida ska nås av både en gäst
 * och en inloggad, och en plats i någon av grupperna hade skickat den ena
 * parten vidare. Samma form som `welcome` ovan.
 */
foreach (['about', 'privacy', 'terms', 'subprocessors', 'dpa', 'security', 'refund-policy'] as $infoPage) {
    Route::get('/'.$infoPage, function (InfoPage $pages) use ($infoPage) {
        $rendered = $pages->rendered($infoPage);

        return Inertia::render('Info', [
            'page' => $infoPage,
            'body' => $rendered['html'] ?? null,
            'headings' => $rendered['headings'] ?? [],
        ]);
    })->name('info.'.$infoPage);
}

/*
 * M131 · issue #2134: prissidan, `/pricing` — [[ADR-0119 Startsidan och
 * prissidan]] § 2–8.
 *
 * **Utanför `auth` och `guest`**, som informationssidorna ovan: en gäst och
 * en inloggad ska båda nå den, och en plats i någon av grupperna hade skickat
 * den ena parten vidare. Planinformationen byggs av
 * App\Support\Plan\PlanSummary, samma klass som startsidan använder.
 *
 * **Flaggan** (§ 11, M132 · issue #2179) prövas i kontrollern: utan
 * `pricing.landing_enabled` svarar sidan 404 för både gäst och inloggad.
 */
Route::get('/pricing', [PricingController::class, 'index'])->name('pricing');

/*
 * M89 · Kontaktformuläret, se App\Http\Controllers\ContactController och
 * [[ADR-0096 Kontaktformuläret]] § 1–6.
 *
 * **Utanför `auth` och `guest`**, som informationssidorna ovan: /about och
 * /privacy länkar hit, och både en gäst och en inloggad ska nå sidan. En
 * plats i någon av grupperna hade skickat den ena parten vidare.
 *
 * **Två rutter, och bara POST bär begränsaren.** Sidan är en läsning;
 * inskickningen är 5 i timmen per IP för en gäst och 10 per person för en
 * inloggad (`throttle:contact` i App\Providers\AppServiceProvider). Rutten
 * svarar JSON, så begränsaren ger API-höljet och inte den inbyggda
 * omdirigeringen till ett formulär.
 */
/*
 * security.txt (RFC 9116), see App\Http\Controllers\SecurityTxtController.
 * Served by a route because `Expires` must move with the clock. Outside
 * `auth` and `guest`.
 */
Route::get('/.well-known/security.txt', SecurityTxtController::class)
    ->name('security-txt');

Route::get('/contact', [ContactController::class, 'create'])
    ->name('contact');

Route::post('/contact', [ContactController::class, 'store'])
    ->middleware('throttle:contact')
    ->name('contact.store');

// M78 · issue 458: hjälpsidan har egna texter (lang/{locale}/help/*.md) och en
// egen controller. Ruttnamnet står kvar, för Login.vue länkar till /help.
Route::get('/help', [HelpController::class, 'index'])->name('info.help');

// M105: ändringsloggen, What's new (ADR-0106). Utanför `auth` och `guest` som /help.
Route::get('/changelog', [ChangelogController::class, 'index'])->name('info.changelog');

// M81 · issue 466: sökningen, /help/search?q=…, som JSON (ADR-0094 § 5).
// Rutten ligger utanför `auth` och `guest` som /help, så en besökare utan
// konto kan söka. `throttle:help-search` är 60 sökningar i minuten per IP —
// samma tak som issue 466 anger — men som en namngiven begränsare, eftersom
// den ger 429 med API-höljet i stället för webbrutternas omdirigering till
// ett formulär (App\Providers\AppServiceProvider). Rutten måste ligga
// OVANFÖR `/help/{category}` nedan, annars fångar kategoriruttens enskilda
// segment `search`.
Route::get('/help/search', HelpSearchController::class)
    ->middleware('throttle:help-search')
    ->name('help.search');

// M80 · issue 464: artikelsidan, /help/articles/{id}. Rutten ligger utanför
// `auth` och `guest` som /help, och mönstret tar bara gemener, siffror och
// bindestreck — ett artikel-id ur front mattern (ADR-0094 § 3). Den registreras
// före kategorisidan: ordningen är den ADR-0094 § 3 listar adresserna i, och
// nya /help/-rutter läggs alltid ovanför `{category}` (se kommentaren nedan).
Route::get('/help/articles/{article}', [HelpController::class, 'article'])
    ->name('help.article')
    ->where('article', '[a-z0-9-]+');

// M81 · issue 468: hjälpen i sammanhanget, /help/context/{sammanhang}
// (ADR-0094 § 6). Vyn länkar med sammanhanget i stället för med en
// artikeladress, och servern skickar vidare till artikeln som bär det —
// `#ankaret` när sammanhanget har ett. Rutten ligger utanför `auth` och
// `guest` som /help, och mönstret är sammanhangets form ur front matterns
// `context`: gemener, `_` och `.`, minst två tecken. Ankaret hör till
// front matterns värde och aldrig till adressen. Den registreras ovanför
// `{category}`, som de andra /help/-rutterna.
Route::get('/help/context/{context}', [HelpController::class, 'context'])
    ->name('help.context')
    ->where('context', '[a-z][a-z_.]*[a-z]');

// M82 · issue 471: återkopplingen, *Was this helpful?* (ADR-0094 § 7).
// Rutterna ligger utanför `auth` och `guest` som de andra /help-sidorna: en
// gäst svarar Ja eller Nej lika väl som en inloggad, och bara kommentaren
// kräver ett konto — den regeln bor i kontrollern och inte i en grind.
//
// `throttle:help-feedback` är 20 i timmen per IP för en gäst och 60 i timmen
// per person för en inloggad (App\Providers\AppServiceProvider). En egen
// begränsare och inte den inbyggda formen `throttle:60,1`: rutterna svarar
// JSON, och den inbyggda 429-renderingen omdirigerar till ett formulär som
// inte finns här. `ThrottleWrites` hoppar över rutter som redan har en
// `throttle:`-middleware, så anropet räknas en gång.
//
// POST-rutten ligger ovanför `{category}` som varje annan /help/-rutt.
Route::post('/help/articles/{article}/feedback', [HelpFeedbackController::class, 'store'])
    ->middleware('throttle:help-feedback')
    ->name('help.feedback.store')
    ->where('article', '[a-z0-9-]+');

Route::patch('/help/feedback/{ulid}', [HelpFeedbackController::class, 'update'])
    ->middleware('throttle:help-feedback')
    ->name('help.feedback.update');

// M80 · issue 462: kategorisidan, /help/{kategori}. Rutten ligger utanför
// `auth` och `guest` som /help, och dess mönster tar bara gemener, siffror och
// bindestreck — ett kategori-id ur categories.yaml.
//
// **Rutten måste ligga EFTER varje annan /help/…-rutt.** `{category}` matchar
// ett enskilt segment, så en senare `/help/search` eller `/help/articles/{id}`
// som registreras nedanför hade aldrig nåtts: den här rutten hade fångat den
// först och gett 404. Nya /help/-rutter läggs alltså ovanför den här raden.
Route::get('/help/{category}', [HelpController::class, 'category'])
    ->name('help.category')
    ->where('category', '[a-z0-9-]+');

/*
 * Issue 4 · Autentisering med lösenord. Webben kör på Laravels
 * sessionsguard med CSRF, inte Sanctums cookie-läge — se
 * [[ADR-0011 Autentisering]] och [[ADR-0021 Frontendteknik]]. Motsvarande
 * API-endpoints ligger i routes/api.php och delar FormRequests med de här
 * rutterna, se App\Http\Controllers\Api\Auth.
 *
 * `RegisterRequest` och `LoginRequest` (validering + FormRequests) är det
 * som testas i den här gruppen. GET-rutterna som renderar Inertia-formulären
 * kom med M10 (issue 51) och ligger där de hör hemma: inloggningssidan i
 * den här gruppen, eftersom bara en utloggad besökare ska se den.
 */
Route::middleware('guest')->group(function () {
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:register')
        ->name('register');

    /*
     * Issue 53a · registreringsformuläret. Samma grupp och samma skäl som
     * `login.create` nedan: bara en utloggad besökare ska se det, och en
     * inloggad skickas till /dashboard av `guest`-middlewaren.
     */
    Route::get('/register', [RegisteredUserController::class, 'create'])
        ->name('register.create');

    /*
     * M190 · Vägen in, [[ADR-0137 Vägen in]] § 2 och 3. Webbens registrering
     * skapar ingen användare; kontot skapas när adressen är bekräftad. Alla
     * rutterna ligger i `guest`, och de tre POST-rutterna delar en egen
     * begränsare, `register-confirm`. `/register/confirm/resend` måste stå
     * före rutterna med `{token}`.
     */
    Route::get('/register/confirm', [RegistrationConfirmationController::class, 'show'])
        ->name('register.confirm');
    Route::post('/register/confirm', [RegistrationConfirmationController::class, 'code'])
        ->middleware('throttle:register-confirm')
        ->name('register.confirm.code');
    Route::post('/register/confirm/resend', [RegistrationConfirmationController::class, 'resend'])
        ->middleware('throttle:register-confirm')
        ->name('register.confirm.resend');
    Route::get('/register/confirm/{token}', [RegistrationConfirmationController::class, 'link'])
        ->name('register.confirm.link');
    Route::post('/register/confirm/{token}', [RegistrationConfirmationController::class, 'confirmLink'])
        ->middleware('throttle:register-confirm')
        ->name('register.confirm.token');

    // throttle:login · issue 7 · Rate limiting och felkodsformat. Se
    // App\Providers\AppServiceProvider::configureLoginRateLimiting().
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:'.LoginRateLimiter::NAME)
        ->name('login');

    /*
     * Issue 51 § Beslut 10 · GET /login. Rutten heter `login.create` och
     * inte `login`: namnet `login` är taget av POST-rutten ovan, som
     * `auth`-middlewaren skickar en utloggad besökare till
     * (route('login')), och att byta namn på den bryter varje
     * route('login') i ramverket. Före den här rutten svarade en sådan
     * omdirigering 405.
     */
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])
        ->name('login.create');

    /*
     * Issue 550 · Inloggning med passkey, se [[ADR-0105 Passkeys]] § 2 och
     * App\Http\Controllers\Auth\PasskeyLoginController. Alternativen utan
     * `allowCredentials`, sedan svaret. Takgränsen räknas i controllern mot
     * lösenordsinloggningens IP-nyckel: `throttle:login` nycklar på e-posten,
     * som svaret inte bär.
     */
    Route::post('/login/passkey/options', [PasskeyLoginController::class, 'options'])
        ->name('login.passkey.options');
    Route::post('/login/passkey', [PasskeyLoginController::class, 'store'])
        ->name('login.passkey');

    /*
     * Issue 5 · Magic link. throttle:login återanvänds rakt av på
     * begäranrutten — se AppServiceProvider::configureLoginRateLimiting(),
     * som uttryckligen namnger magic link som en tilltänkt återanvändare,
     * och issue #18 § Beslut som redan är fattade punkt 4. Konsumtionsrutten
     * (mejllänken, App\Support\Auth\MagicLinkBroker::url()) begränsas inte
     * separat — se App\Support\Auth\MagicLinkBroker § Beslut 4 för
     * resonemanget om entropi i stället för en gräns.
     */
    Route::post('/login/magic-link', [MagicLinkRequestController::class, 'store'])
        ->middleware('throttle:'.LoginRateLimiter::NAME)
        ->name('magic-link.request');

    /*
     * Issue 53a · formuläret som begär länken. `back()` i store() ovan
     * landar här, så flashkoden `magic-link-sent` renderas på samma sida
     * som formuläret — se App\Http\Controllers\Auth\MagicLinkRequestController.
     */
    Route::get('/login/magic-link', [MagicLinkRequestController::class, 'create'])
        ->name('magic-link.create');

    /*
     * Issue 1054 · Mejllänken visar bara en sida med en knapp; tokenet
     * förbrukas först av POST till `magic-link.confirm`, så att en
     * länkförhandsgranskare inte använder upp det. Se
     * App\Http\Controllers\Auth\MagicLinkLoginController.
     */
    Route::get('/login/magic-link/consume', [MagicLinkLoginController::class, 'show'])
        ->name('magic-link.consume');

    Route::post('/login/magic-link/confirm', [MagicLinkLoginController::class, 'confirm'])
        ->middleware('throttle:'.LoginRateLimiter::NAME)
        ->name('magic-link.confirm');

    Route::get('/login/magic-link/code', [MagicLinkLoginController::class, 'code'])
        ->name('magic-link.code');

    /*
     * Issue 80 · Steg två: engångskoden (eller återställningskoden) för det
     * konto som väntar i sessionen, se
     * App\Http\Controllers\Auth\MagicLinkLoginController::store() och
     * App\Support\Auth\PendingMagicLinkLogin.
     *
     * Samma sökväg som GET-rutten och skilda åt av metoden — steg två är
     * samma försök, inte en andra rutt att hålla i takt. Rutten ligger kvar
     * i `guest`-gruppen: den som redan loggat in ska inte kunna byta konto
     * genom att skriva en kod.
     *
     * `BindsMagicLinkCodeThrottleToPendingLogin` i stället för
     * `throttle:login` rakt av — kodförsöken bär samma takgräns som
     * inloggningen (issue 80 § Beslut 2), men begränsaren nycklas på det
     * konto som väntar i sessionen och inte på ett `email`-fält ur kroppen,
     * som den som har ett väntetillstånd hade kunnat byta ut mot en ny hink
     * för varje försök. Middlewaret anropar samma begränsare; se dess
     * docblock.
     */
    Route::post('/login/magic-link/consume', [MagicLinkLoginController::class, 'store'])
        ->middleware(BindsMagicLinkCodeThrottleToPendingLogin::class)
        ->name('magic-link.consume.code');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    /*
     * Issue 59b · Den globala sökningen, se
     * App\Http\Controllers\SearchController.
     *
     * EN rutt och EN sida (Beslut 1). Den ligger på TOPPNIVÅ och inte under
     * en container — det är hela poängen med den globala frågan: "var la jag den
     * där?" är en fråga över allt användaren har åtkomst till, inte inom en
     * container hon redan valt (issue 15b § Beslut 5).
     *
     * `GET` och inte `POST`: frågan är en querysträng, så en sökning går att
     * spara, dela och backa ur — samma skäl som 59a § Beslut 1. Filtren
     * (tagg, kategori) hör till en container och finns bara i containerns lista;
     * den här rutten tar bara `q` (Beslut 1 och 4).
     *
     * Ingen `throttle`. Sökningen är en vanlig läsning av inloggade
     * användarens eget innehåll, och ett tak hade gått ut över den som
     * söker — [[ADR-0012 Sök]] väljer databasdrivrutinen för att den klarar
     * plattformen, inte för att ytan ska begränsas per användare.
     */
    Route::get('/search', [SearchController::class, 'index'])
        ->name('search');

    /*
     * M127 · issue 627 · Itemuppslaget bakom `[[` i anteckningen, se
     * App\Http\Controllers\ItemLookupController och [[ADR-0117 Länkar mellan
     * items i anteckningen]] § 7.
     *
     * **Samma urval som `/search`, ett annat svar.** Rutten frågar
     * App\Actions\Item\SearchAccessibleItems och svarar med högst åtta
     * träffar som JSON — listan under fältet behöver itemets namn och
     * containerns namn, inte hela ItemResource.
     *
     * **`throttle:60,1`** står i § 7: listan frågar medan man skriver, och
     * taket hindrar en klient från att hamra sökningen. `fetch` ber om JSON
     * med `Accept: application/json`, så ett 429 får API-höljet.
     */
    Route::get('/items/lookup', ItemLookupController::class)
        ->middleware('throttle:60,1')
        ->name('items.lookup');

    /*
     * M60 · issue 384 · Notislistan i appen på webben — sidan, panelens
     * hämtning och de två markeringarna, se
     * App\Http\Controllers\NotificationController och [[ADR-0077
     * Notislistan i appen]] § 2, 3 och 8.
     *
     * **Sidan och panelen är två svar på samma fråga.** `/notifications` ritar
     * listan med första sidan och en markör; `/notifications/panel` svarar
     * JSON med de tio senaste och antalet olästa, eftersom panelen hämtas
     * först när klockan öppnas (385) och listan inte ska bäras på varje
     * sidladdning.
     *
     * **Markeringen är en POST mot handlingen, inte mot samlingen.**
     * `/notifications/read` bär `ulids[]` och rör bara anroparens egna rader;
     * `/notifications/read-all` markerar alla. Ingen `throttle`: skrivningarna
     * rör personens egen rad och kostar ingenting någon annan kan råka ut
     * för — att hamra dem är att sätta sina egna rader till lästa, om och om
     * igen.
     *
     * **`read` behåller klockans gamla skrivning när kroppen saknar
     * `ulids`.** Issue 127/647:s klocka
     * (resources/js/components/NotificationBell.vue) postar samma rutt utan
     * kropp, och den grenen ligger i kontrollern tills 385 ersätter klockan.
     * `/notifications/clear` stannar hos
     * App\Http\Controllers\NotificationInboxController — den hör till den
     * gamla panelen och försvinner med den.
     *
     * **Alla fyra bär `verified`, enligt § 3.** Issuen säger att allt kräver
     * inloggning och verifierad adress, och det gäller även klockans gamla
     * anrop (`read` utan `ulids`): en overifierad adress skickas till
     * `/email/verify` när klockan öppnas. Den gamla klockan
     * (resources/js/components/NotificationBell.vue) ersätts i 385, och
     * `verified` gäller tills dess. API:ets tre rutter (§ 2) bär det inte —
     * kravet står i § 3, som är webbens avsnitt.
     */
    Route::get('/notifications', [NotificationController::class, 'index'])
        ->middleware('verified')
        ->name('notifications.index');

    Route::get('/notifications/panel', [NotificationController::class, 'panel'])
        ->middleware('verified')
        ->name('notifications.panel');

    Route::post('/notifications/read', [NotificationController::class, 'read'])
        ->middleware('verified')
        ->name('notifications.read');

    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])
        ->middleware('verified')
        ->name('notifications.read-all');

    Route::post('/notifications/clear', [NotificationInboxController::class, 'clear'])
        ->name('notifications.clear');

    /*
     * Issue 53a · Verifieringssidan. Namnet `verification.notice` är inte
     * fritt valt: Laravels `verified`-middleware skickar en overifierad
     * användare till just route('verification.notice'), och utan den här
     * rutten kraschar ramverket den dag någon sätter `verified` på en rutt.
     * Notisrutterna ovan är den enda ytan som bär `verified` (M60 · issue
     * 384 § 3); i övrigt gäller kravet att ta emot delning, inte att använda
     * appen (routes/api.php).
     */
    Route::get('/email/verify', [VerifyEmailController::class, 'create'])
        ->name('verification.notice');

    Route::get('/email/verify/{id}/{hash}', VerifyEmailController::class)
        ->middleware('signed')
        ->name('verification.verify');

    Route::post('/email/verification-notification', EmailVerificationNotificationController::class)
        ->name('verification.send');

    /*
     * Issue #19 · TOTP-hemlighet: aktivering och verifiering. Se
     * App\Http\Controllers\Auth\TotpController och
     * App\Support\Auth\TotpBroker. Inloggningskravet (en bekräftad TOTP
     * måste anges vid inloggning) är issue 6b (#31) och rörs inte här.
     */
    Route::post('/totp', [TotpController::class, 'store'])
        ->name('totp.setup');

    Route::post('/totp/confirm', [TotpController::class, 'confirm'])
        ->name('totp.confirm');

    Route::delete('/totp', [TotpController::class, 'destroy'])
        ->name('totp.destroy');

    /*
     * Issue 6c · Återställningskoder. Se
     * App\Http\Controllers\Auth\RecoveryCodeController och
     * App\Support\Auth\RecoveryCodeBroker. Ingen egen bekräftelsekod krävs
     * — se RecoveryCodeBroker § Beslut 4.
     */
    Route::post('/totp/recovery-codes', [RecoveryCodeController::class, 'store'])
        ->name('totp.recovery-codes.store');

    /*
     * Issue 53b · Säkerhetssidan — tvåfaktorns aktivering, avstängning och
     * återställningskoder. Den ENDA rutt den här issuen lägger till, och
     * den enda den får lägga till: en GET som renderar. Formulären i vyn
     * postar till de fyra rutter som redan ligger i den här gruppen ovan.
     *
     * Ingen rutt för /settings utan underväg. Den som går dit får 404 —
     * med flit, se issue 53b § Beslut 2: en tom mellansida ingen sedan tar
     * bort är sämre än en ärlig 404, och issue 53c gör profilen till
     * inställningarnas förstasida.
     */
    Route::get('/settings/security', SecurityController::class)
        ->name('settings.security');

    // ADR-0104 § 2 · logga ut en annan webbsession. Nyckeln är sessions-id:ts
    // SHA-256, aldrig id:t självt.
    Route::delete('/settings/security/sessions/{hash}', [SessionController::class, 'destroy'])
        ->name('settings.security.sessions.destroy');

    // M126 · 623 · *Sign out everywhere else*, se [[ADR-0116 Känd webbläsare
    // och Kom ihåg mig]] § 7. Samma grupp och samma skydd som raden ovan; den
    // tar bort alla andra sessioner och gör remember-kakorna ogiltiga.
    Route::delete('/settings/security/sessions', [SessionController::class, 'destroyOthers'])
        ->name('settings.security.sessions.destroy-others');

    // Issue 450 · tvåfaktorkravet på kontot, sparat direkt (ADR-0092).
    Route::patch('/settings/security/require-two-factor', [SecurityController::class, 'updateRequireTwoFactor'])
        ->name('settings.security.require-two-factor');

    /*
     * M119 · Betrodda kontakter (issue 588 · GitHub #2013). Se
     * App\Http\Controllers\Settings\TrustedContactController och
     * [[ADR-0112 Konto efter dödsfall]] § 2.
     *
     * Tre skrivrutter under säkerhetssidan — lägg till, ändra, ta bort —
     * och de kräver att personen äger kontot samt en nyligen bekräftad
     * inloggning. Ägandet och färskheten prövas i kontrollern; rutterna
     * ligger i `auth`-gruppen och har ingen egen middleware.
     *
     * Mejlets två svar ligger i samma grupp: sidan kräver inloggning, enligt
     * issuen. Den enda rutt som ligger utanför `auth` är `open()` längre ned
     * i filen — den lägger tokenet i sessionen och omdirigerar hit.
     */
    Route::post('/settings/security/trusted-contacts', [TrustedContactController::class, 'store'])
        ->name('settings.security.trusted-contacts.store');
    Route::patch('/settings/security/trusted-contacts/{trustedContact}', [TrustedContactController::class, 'update'])
        ->name('settings.security.trusted-contacts.update');
    Route::delete('/settings/security/trusted-contacts/{trustedContact}', [TrustedContactController::class, 'destroy'])
        ->name('settings.security.trusted-contacts.destroy');

    /*
     * M119 · Begäran och verkställigheten (issue 589 · GitHub #2014). Se
     * App\Http\Controllers\Settings\TrustedContactController och
     * App\Http\Controllers\TrustedContactDecisionController samt
     * [[ADR-0112 Konto efter dödsfall]] § 3–5.
     *
     * Kontakten begär från sin egen säkerhetssida, och försöker igen när
     * kvoten strypt begäran. Ägaren svarar från säkerhetssidan; mejlets
     * signerade väg ligger längre ned i filen, utanför `auth`.
     */
    Route::post('/settings/security/trusted-contacts/{trustedContact}/request', [TrustedContactController::class, 'requestAccess'])
        ->name('settings.security.trusted-contacts.request');
    Route::post('/settings/security/trusted-contact-requests/{trustedContactRequest}/retry', [TrustedContactController::class, 'retry'])
        ->name('settings.security.trusted-contact-requests.retry');
    Route::post('/settings/security/trusted-contact-requests/{trustedContactRequest}/{decision}', [TrustedContactDecisionController::class, 'decide'])
        ->name('settings.security.trusted-contact-requests.decide');

    Route::get('/trusted-contacts/invitations', [TrustedContactController::class, 'show'])
        ->name('trusted-contacts.invitations.show');
    Route::post('/trusted-contacts/invitations/accept', [TrustedContactController::class, 'acceptInvitation'])
        ->name('trusted-contacts.invitations.accept');
    Route::post('/trusted-contacts/invitations/decline', [TrustedContactController::class, 'declineInvitation'])
        ->name('trusted-contacts.invitations.decline');

    /*
     * M177 · Pro+ Familj (issue 794 · GitHub #2559, sidan i issue 796). Se
     * App\Http\Controllers\Settings\FamilyController och
     * App\Http\Controllers\FamilyInvitationController samt [[ADR-0128 Pro+
     * Familj]] § Utformat av Claude.
     *
     * `GET /settings/family` leder vidare till familjeavsnittet på
     * `/settings/plan` (issue 862). Betalarens och medlemmens handlingar
     * omdirigerar direkt till plansidan. Mejlets länk ligger i samma `auth`-grupp
     * eftersom accepten kräver inloggad, bekräftad e-post — en utloggad
     * mottagare skickas till inloggningen och tillbaka till länken.
     */
    Route::get('/settings/family', [FamilyController::class, 'index'])
        ->name('settings.family');
    Route::post('/settings/family/invitations', [FamilyController::class, 'storeInvitation'])
        ->name('settings.family.invitations.store');
    Route::delete('/settings/family/invitations/{invitation}', [FamilyController::class, 'destroyInvitation'])
        ->name('settings.family.invitations.destroy');
    Route::patch('/settings/family/members/{member}', [FamilyController::class, 'updateMember'])
        ->name('settings.family.members.update');
    Route::delete('/settings/family/members/{member}', [FamilyController::class, 'destroyMember'])
        ->name('settings.family.members.destroy');
    Route::delete('/settings/family/membership', [FamilyController::class, 'leave'])
        ->name('settings.family.membership.destroy');

    Route::get('/family/invitations/{token}', [FamilyInvitationController::class, 'show'])
        ->name('family.invitations.show');
    Route::post('/family/invitations/accept', [FamilyInvitationController::class, 'acceptInvitation'])
        ->name('family.invitations.accept');
    Route::post('/family/invitations/decline', [FamilyInvitationController::class, 'declineInvitation'])
        ->name('family.invitations.decline');

    /*
     * Issue 549 · Passkeys, se App\Http\Controllers\Settings\PasskeyController
     * och [[ADR-0105 Passkeys]]. Två steg för att lägga till (alternativen,
     * sedan svaret; alternativen bakom inloggningens begränsare, för koden är
     * ett gissningsbart värde), och ta bort och byta namn på personens egna rader. En
     * annans `ulid` ger 404. Inloggningen med passkey är issue 550.
     */
    Route::post('/settings/security/passkeys/options', [PasskeyController::class, 'options'])
        ->middleware(BindsPasswordChangeThrottleToUser::class)
        ->name('settings.security.passkeys.options');
    Route::post('/settings/security/passkeys', [PasskeyController::class, 'store'])
        ->name('settings.security.passkeys.store');
    Route::patch('/settings/security/passkeys/{ulid}', [PasskeyController::class, 'update'])
        ->name('settings.security.passkeys.update');
    Route::delete('/settings/security/passkeys/{ulid}', [PasskeyController::class, 'destroy'])
        ->name('settings.security.passkeys.destroy');

    /*
     * Issue 129 · Lösenordsbytet, se App\Http\Controllers\Settings\
     * PasswordController och [[M20 Kontot]] § 129.
     *
     * **PUT, för det är samma lösenord som skrivs om** — kroppen bär det nya
     * lösenordet och ingenting annat av resursen, och en POST hade sagt
     * "skapa" om en kolumn som redan finns. Sökvägen ligger under
     * säkerhetssidan och inte på en egen yta: formuläret står där, och en
     * användare som ska byta lösenord letar på samma sida som hon slår på
     * tvåfaktorn.
     *
     * **Inloggningens egen begränsare** (issue 129,
     * App\Support\Auth\LoginRateLimiter). Formuläret prövar ett lösenord och
     * en engångskod, alltså samma två gissningsbara värden som inloggningen,
     * och ska mötas av samma tak. Namnet och inte en egen begränsare: en
     * andra hink med samma trösklar hade varit samma regel på två ställen.
     *
     * **`BindsPasswordChangeThrottleToUser` i stället för `throttle:login`
     * rakt av.** Begränsaren bygger sin kontonyckel av
     * `$request->string('email')`, och den här kroppen bär ingen adress —
     * användaren kommer ur sessionen. Rakt på hade nyckeln varit tom och
     * blivit en hink hela installationen delade. Middlewaret sätter `email`
     * till användarens adress och anropar samma begränsare; se dess
     * docblock, och App\Support\Auth\BindsMagicLinkCodeThrottleToPendingLogin
     * för samma form på magic link-steget.
     *
     * Grinden är `auth`-gruppen ovan: en utloggad besökare har inget konto
     * att byta lösenordet på.
     */
    Route::put('/settings/security/password', [PasswordController::class, 'update'])
        ->middleware(BindsPasswordChangeThrottleToUser::class)
        ->name('settings.security.password');

    /*
     * Issue 140 · Lösenordsbytet bekräftas via mejl, se
     * App\Http\Controllers\Settings\PasswordController::confirm() och
     * [[M20 Kontot]] § 140.
     *
     * **Två rutter, för lösenordet byts aldrig i samma steg som det begärs.**
     * PUT ovan skickar mejlet och lämnar `user.password_hash` orörd; den här
     * GET:en är länken i mejlet och den enda väg som skriver kolumnen. Fram
     * till issue 140 krävdes det nuvarande lösenordet i stället, vilket
     * stängde vägen ut för den som glömt sitt; nu kan den som sitter i en
     * kapad session begära bytet, men bara den som når brevlådan genomföra det
     * ([[ADR-0011 Autentisering]] § Uppföljning 2026-09-26).
     *
     * **GET har ingen takgräns**, som magic link-inlösen och
     * /settings/profile/email/{token}: tokenet är 64 tecken ur ett
     * 62-teckensalfabet och går inte att gissa, och en begränsare hade fällt
     * den som klickar en gammal länk två gånger.
     *
     * Namnet följer `settings.profile.email.confirm`: sidan, handlingen,
     * undantaget.
     */
    Route::get('/settings/security/password/{token}', [PasswordController::class, 'confirm'])
        ->name('settings.security.password.confirm');

    /*
     * Issue 145 · Personraderingen — begäran, se App\Http\Controllers\
     * Settings\UserDeletionController::store() och [[M22 Redo för testare]]
     * § 145.
     *
     * **Begäran ligger bakom `auth`, och stannar där.** Bara den som sitter i
     * en session kan be om en radering, och objektet är hon själv: ingen
     * ruttparameter och ingen policy. De två rutter som FÖLJER av begäran —
     * länken i mejlet — ligger utanför gruppen, se längre ned i filen och
     * [[ADR-0045 Radering av konto och person]] § Uppföljning 2026-09-28.
     *
     * **Sökvägen ligger direkt under /settings och inte under /settings/
     * security**, till skillnad från lösenordsbytets rutter: adressen står i
     * ett mejl och ska gå att läsa upp och skriva av. Att radera sig själv är
     * dessutom inte en säkerhetsinställning bland de andra — det är den sista
     * handlingen i kontot. Formuläret står fortfarande på säkerhetssidan.
     *
     * **Inloggningens egen begränsare** (issue 129, App\Support\Auth\
     * LoginRateLimiter), av samma skäl som på lösenordsbytets PUT: kroppen
     * prövar en engångskod, alltså samma gissningsbara värde som inloggningen,
     * och ska mötas av samma tak. Av flödets tre rutter är det bara den här
     * som prövar något som går att gissa — de två andra bär ett
     * 64-teckenstoken ur ett 62-teckensalfabet och har därför ingen takgräns,
     * som magic link-inlösen och /settings/profile/email/{token}.
     *
     * Namnet följer `settings.profile.email.confirm`: handlingen, sedan
     * undantaget — men i singular och utan `request`, eftersom sökvägen är
     * densamma för båda och det bara finns en begäran att göra.
     */
    Route::post('/settings/delete-user', [UserDeletionController::class, 'store'])
        ->middleware(BindsPasswordChangeThrottleToUser::class)
        ->name('settings.delete-user');

    /*
     * Issue 53c · Kontoinställningarna — profilen, se
     * App\Http\Controllers\Settings\ProfileController. Kontosidan
     * (`/settings/accounts`) togs bort i issue 398 ([[ADR-0085 Profilen bär
     * personkontot]]), utan omdirigering: adressen är fri åt en framtida flik
     * för organisationskonton.
     *
     * Här får /settings äntligen ett hem. 53b lämnade den som en ärlig 404
     * med flit (issue 53b § Beslut 2) och utlovade att 53c gör profilen till
     * inställningarnas förstasida. Omdirigeringen är en egen rutt och inte en
     * sida, så /settings aldrig renderar något eget — den som bokmärkt
     * adressen hamnar rätt, och en tom mellansida uppstår aldrig.
     *
     * En ny inställningssida får också en egen rad i
     * resources/js/layouts/settingsSections.js — navigationen renderas ur den
     * listan, och en sida ingen kan navigera till är en sida ingen hittar.
     */
    Route::redirect('/settings', '/settings/profile')->name('settings');

    Route::get('/settings/profile', [ProfileController::class, 'edit'])
        ->name('settings.profile');

    Route::patch('/settings/profile', [ProfileController::class, 'update'])
        ->name('settings.profile.update');

    /*
     * Issue 1702 · Kontoexporten på profilen, se App\Http\Controllers\Settings\
     * AccountExportController och [[ADR-0098 Kontoexporten]]. Objektet är
     * personen själv — ingen kontoparameter. POST bär `account-export`
     * (tre per dygn); nedladdningen är `/exports/{export}/download`.
     */
    Route::post('/settings/account-export', [AccountExportController::class, 'store'])
        ->middleware('throttle:account-export')
        ->name('settings.account-export.store');

    Route::delete('/settings/account-exports/{export}', [AccountExportController::class, 'destroy'])
        ->name('settings.account-exports.destroy');

    /*
     * Issue 380 · Profilbilden, se App\Http\Controllers\Settings\
     * ProfileAvatarController och [[ADR-0076 Profilbilden]] § 2, 3 och 6.
     *
     * Två skrivrutter och ingen sida: bilden kommer med personens egen prop
     * ur App\Http\Resources\AuthUserResource (`avatar`), och en andra väg till
     * samma läsning hade varit en andra sanning om vilken bild som är satt.
     * Namnen följer `settings.profile.*`: sidan, sedan handlingen — samma
     * form som `settings.profile.update`.
     *
     * Båda svarar `back()` med en flash-kod; `avatar-updated` och
     * `avatar-removed` står i lang/en/ui.php.
     */
    Route::post('/settings/profile/avatar', [ProfileAvatarController::class, 'store'])
        ->name('settings.profile.avatar.store');

    Route::delete('/settings/profile/avatar', [ProfileAvatarController::class, 'destroy'])
        ->name('settings.profile.avatar.destroy');

    /*
     * Issue 382 · Utsnittet, se App\Http\Controllers\Settings\
     * ProfileAvatarController::crop och [[ADR-0076 Profilbilden]] § 7.
     *
     * **Egen rutt under bilden**, som containerns `/cover/focus` (issue 682):
     * punkten och zoomen hör till bilden och inte till profilen, och en
     * PATCH mot `/settings/profile` hade blandat dem med namn, språk och
     * tidszon. Svaret är `back()` med flash-koden `avatar-cropped`.
     */
    Route::patch('/settings/profile/avatar/crop', [ProfileAvatarController::class, 'crop'])
        ->name('settings.profile.avatar.crop');

    /*
     * Issue 434 · Hjältebilden, se App\Http\Controllers\Settings\
     * ProfileHeroController och [[ADR-0090 Dashboardens hjälte]] § 2.
     *
     * Samma tre rutter som profilbilden, under `/settings/profile/hero`: den
     * egna bildens uppladdning, borttagning och utsnitt. Bilden kommer med
     * personens egen prop ur App\Http\Resources\AuthUserResource (`hero`), och
     * en andra väg till samma läsning hade varit en andra sanning om vilken
     * bild som är satt. Namnen följer `settings.profile.*` — sidan, sedan
     * handlingen, som för profilbilden.
     *
     * Alla tre svarar `back()` med en flash-kod; `hero-updated`,
     * `hero-removed` och `hero-cropped` står i lang/en/ui.php.
     */
    Route::post('/settings/profile/hero', [ProfileHeroController::class, 'store'])
        ->name('settings.profile.hero.store');

    Route::delete('/settings/profile/hero', [ProfileHeroController::class, 'destroy'])
        ->name('settings.profile.hero.destroy');

    Route::patch('/settings/profile/hero/crop', [ProfileHeroController::class, 'crop'])
        ->name('settings.profile.hero.crop');

    /*
     * Issue 130 · E-postadressen går att byta, se
     * App\Http\Controllers\Settings\EmailChangeController och
     * [[M20 Kontot]] § 130.
     *
     * **Två rutter, för adressen byts aldrig i samma steg som den begärs.**
     * POST skickar mejlen och lämnar `user.email` orörd; GET är länken i
     * mejlet till den NYA adressen och den enda väg som skriver kolumnen.
     *
     * **POST ligger bakom inloggningens takgräns**, av samma skäl som
     * lösenordsbytet: kroppen prövar ett lösenord och en engångskod, alltså
     * inloggningens två gissningsbara värden, och ska mötas av samma tak.
     * `BindsPasswordChangeThrottleToUser` och inte `throttle:login` rakt av:
     * begränsaren bygger sin kontonyckel av `$request->string('email')`, och
     * kroppen bär den nya adressen under namnet `new_email` — se
     * App\Http\Requests\Settings\RequestEmailChangeRequest. Middlewaret
     * sätter `email` till användarens EGEN adress ur sessionen, så hinken är
     * kontots och kan inte bytas genom att byta måladdress.
     *
     * **GET har ingen takgräns**, som magic link-inlösen: tokenet är 64
     * tecken ur ett 62-teckensalfabet och går inte att gissa, och en
     * begränsare hade fällt den som klickar en gammal länk två gånger.
     *
     * Namnen följer `settings.profile.*`: sidan, sedan handlingen, sedan
     * undantaget — samma form som `settings.profile.update`.
     */
    Route::post('/settings/profile/email', [EmailChangeController::class, 'store'])
        ->middleware(BindsPasswordChangeThrottleToUser::class)
        ->name('settings.profile.email.request');

    Route::get('/settings/profile/email/{token}', [EmailChangeController::class, 'confirm'])
        ->name('settings.profile.email.confirm');

    /*
     * Issue 66a · Plansidan — det valda kontots plan, förbrukningen mot
     * gränserna och nedgraderingens pris, se
     * App\Http\Controllers\Settings\PlanController.
     *
     * **EN rutt, ett konto i taget** (Beslut 1). Ingen `{account}` i sökvägen:
     * kontot väljs i sidans väljare och följer med som `?account=`, precis som
     * webhookarnas fyra rutter gör (65b § Beslut 1). Grinden
     * `viewStorage` prövas mot det VALDA kontot — aldrig mot användarens
     * första — och ett konto hon inte är medlem i ger 403.
     *
     * **Ingen `{account}`-parameter och ingen skrivrutin.** Sidan läser bara:
     * nedgraderingen startas av ett betalflöde som inte finns i MVP (28
     * § Beslut 1), och 66b bygger städningsytan som förhandsvisningen pekar
     * på. Att lägga en POST här hade varit att bygga elfte steget först.
     *
     * **Ingen ny `/api`-rutt** (Beslut 1 och omfångsrutan): det finns ingen
     * läsyta för plan och förbrukning i `/api`, och den här issuen bygger
     * ingen. Webben läser genom App\Actions\Plan\ReadPlanUsage.
     *
     * Sidan får en egen rad i resources/js/layouts/settingsSections.js —
     * navigationen renderas ur listan, och en sida ingen kan navigera till är
     * en sida ingen hittar.
     */
    Route::get('/settings/plan', [PlanController::class, 'index'])
        ->name('settings.plan');
    Route::post('/settings/plan/active-container', [PlanController::class, 'chooseActiveContainer'])
        ->name('settings.plan.active-container');

    /*
     * Issue 2812 · Köpet genom Paddle ([[ADR-0139 Betalningen genom Paddle]]
     * § Köpet). Rutten finns bara när betalningen är på: CreateCheckoutRequest
     * svarar 404 annars. Högst 10 anrop i timmen per konto.
     */
    Route::post('/settings/plan/checkout', [PlanController::class, 'checkout'])
        ->middleware('throttle:paddle-checkout')
        ->name('settings.plan.checkout');

    /*
     * Issue 2813 · Portalen, uppsägningen och bytet Pro till Pro+
     * ([[ADR-0139 Betalningen genom Paddle]] § Byten och avslut). Samma
     * 404 som köpet när betalningen är av.
     */
    Route::post('/settings/plan/portal', [PlanController::class, 'portal'])
        ->name('settings.plan.portal');
    Route::post('/settings/plan/change/preview', [PlanController::class, 'previewChange'])
        ->name('settings.plan.change.preview');
    Route::post('/settings/plan/change', [PlanController::class, 'change'])
        ->name('settings.plan.change');

    /*
     * Issue 66b · Lagringsytan — nedgraderingens steg 2: bilagorna sorterade
     * på storlek och valet användaren gör själv, se
     * App\Http\Controllers\Settings\StorageController och
     * [[Planer och kvoter]] § Nedgradering.
     *
     * **Två rutter, och kontot i rutten på den skrivande.** Listningen väljer
     * konto i sidan och följer med som `?account=`, precis som plansidan
     * (66a § Beslut 1). Rensningen har kontot i SÖKVÄGEN och inte i kroppen
     * därför att App\Http\Requests\Account\RemoveStorageRequest delas rakt av
     * med `/api` och läser kontot ur `$this->route('account')` — den ligger
     * utanför omfångsrutan, och en ny FormRequest vore en andra sanning om
     * samma regler (taket på 100 ULID:er inräknat). Att objektet kommer ur
     * rutten är regeln i den här appen, se `/settings/accounts/{account}`
     * (53c § Beslut 1).
     *
     * **Ingen ny `/api`-rutt** (omfångsrutan): storage-ytan finns i API:et
     * sedan issue 29a, och den här issuen lägger ingen andra väg till samma
     * data. Ingen POST och ingen automatisk radering: steg 4 är ett jobb, inte
     * en knapp, och den fysiska raderingen sker i papperskorgens gallring
     * ([[ADR-0008 Soft delete och papperskorg]]).
     *
     * Sidan får en egen rad i resources/js/layouts/settingsSections.js —
     * navigationen renderas ur listan, och en sida ingen kan navigera till är
     * en sida ingen hittar.
     */
    Route::get('/settings/storage', [StorageController::class, 'index'])
        ->name('settings.storage');

    Route::delete('/settings/storage/{account}', [StorageController::class, 'destroy'])
        ->name('settings.storage.destroy');

    /*
     * Issue 411 · Kontots tak för versionshistoriken, se
     * App\Http\Controllers\Settings\StorageController::updateVersioning(),
     * [[ADR-0088 Versionshistorik för items]] Riktning 1 och
     * App\Http\Requests\Settings\UpdateStorageVersioningRequest.
     *
     * **PATCH och inget `{account}`-led.** Rutten ligger under samma sida som
     * rensningen men väljer konto ur kroppen: lagringsytans väljare byter
     * konto med `?account=`, och en rutt som krävde kontot i sökvägen hade
     * blivit en andra adress till samma inställning. Valet sparas direkt
     * (Tonys regel 2026-11-14, #1245) — ingen Save-knapp.
     */
    Route::patch('/settings/storage/versioning', [StorageController::class, 'updateVersioning'])
        ->name('settings.storage.versioning');

    /*
     * Issue 65a · Notisinställningarna — personens kanalval, veckosammanfattning
     * och tysta timmar, se
     * App\Http\Controllers\Settings\NotificationSettingsController.
     *
     * Tre rutter, EN sida (Beslut 1). Preferenserna och de tysta timmarna är
     * två olika skrivningar mot två olika `/api`-rutter (PUT
     * /api/me/notification-preferences och PATCH /api/me/quiet-hours) och
     * behåller den uppdelningen här: ett gemensamt formulär hade behövt slå
     * ihop två requests och två felmängder. De ligger på samma SIDA eftersom
     * de besvarar samma fråga — "när och hur vill jag bli störd?".
     *
     * **Två skrivrutter och inte en.** En PATCH på /settings/notifications med
     * två olika kroppar hade varit två rutter som ruttabellen inte kan skilja
     * åt; de tysta timmarna får därför en egen sökväg. Namnen följer
     * `settings.profile.update`: sidan, sedan skrivningen, sedan undantaget.
     *
     * **Ingenting av `/api` byggs om.** UpdateNotificationPreferencesRequest
     * och UpdateQuietHoursRequest delas rakt av, och skrivningen är de rader
     * kontrollern gör — samma väg som `/api` går, utan en ny Action. Ingen ny
     * FormRequest: den här sidan har inget eget fält att validera.
     *
     * Båda skrivningarna svarar `back()` med en flash-kod — mönstret från
     * issue 51 § Beslut 5, `status` och ingenting annat — och ett
     * valideringsfel hamnar på sitt eget fält, så en felaktig tid inte
     * nollställer preferenserna på samma sida (Beslut 6).
     *
     * Sidan får en egen rad i resources/js/layouts/settingsSections.js.
     * Navigationen renderas ur listan, och en sida ingen kan navigera till är
     * en sida ingen hittar.
     *
     * 65b lägger kalenderlänken per container och webhookarna per konto — ingendera
     * hör hit: de svarar inte på frågan om när och hur HON vill bli störd.
     */
    Route::get('/settings/notifications', [NotificationSettingsController::class, 'edit'])
        ->name('settings.notifications');

    Route::put('/settings/notifications', [NotificationSettingsController::class, 'update'])
        ->name('settings.notifications.update');

    Route::patch('/settings/notifications/quiet-hours', [NotificationSettingsController::class, 'updateQuietHours'])
        ->name('settings.notifications.quiet-hours');

    /*
     * Issue 134 · Växeln för framtida uppgifter, se
     * App\Http\Controllers\Settings\TaskPreferenceController och
     * [[M21 Uppgifterna i vardagen]] § 134.
     *
     * **EN skrivning och ingen sida.** Växeln står i rubrikraden på `/tasks`
     * och på dashboardens uppgiftspanel, och båda ritar samma komponent
     * (resources/js/components/UpcomingTasksToggle.vue). En egen GET hade
     * varit en sida ingen letar på — frågan "vilka uppgifter ska listan
     * visa?" ställs där listan står.
     *
     * **PUT, för det är samma flagga som skrivs om.** Kroppen bär ett fält
     * och ingenting annat av resursen, och en POST hade sagt "skapa" om en
     * kolumn som redan finns. Sökvägen ligger bland inställningarna för att
     * flaggan hör till personen och inte till en container eller ett item —
     * den följer henne mellan webbläsare (issuens krav).
     *
     * Bakom `auth` som resten av webben: en utloggad besökare har ingen rad
     * att skriva på och skickas till /login. Ingen FormRequest och ingen ny
     * Action: rutten har ett fält att validera, och skrivningen är de rader
     * kontrollern gör.
     */
    Route::put('/settings/tasks', [TaskPreferenceController::class, 'update'])
        ->name('settings.tasks.update');

    /*
     * Issue 65b § Beslut 1 · Webhookarna — kontots utgång till egna system, se
     * App\Http\Controllers\WebhookEndpointController.
     *
     * **Här och inte i containern.** En webhook hör till KONTOT: kontot äger
     * URL:en, betalar för funktionen och är det vars plan grinden läser. Den
     * ligger därför bland inställningarna, med en egen rad i
     * resources/js/layouts/settingsSections.js.
     *
     * **Ingen `{account}` i sökvägen.** `/api` tar kontot ur rutten
     * (`/accounts/{account}/webhooks`); webben har en kontoväljare på sidan och
     * skickar kontot som fältet `account`, eftersom en sida som byter konto
     * inte ska behöva byta URL. Grinden `manageWebhooks` prövas mot DET kontot
     * i kontrollern — aldrig mot användarens första.
     *
     * **`{webhook}` binds på ULID och prövas mot kontot i kontrollern.**
     * `scopeBindings()` kan inte göra sitt jobb utan en `{account}`-parameter i
     * rutten, så kontrollern jämför `account_id` och svarar 404 för en endpoint
     * från ett annat konto — samma svar som `/api`:s nästlade bindning ger.
     *
     * **Ingen ny FormRequest** (omfångsrutan): StoreWebhookEndpointRequest och
     * UpdateWebhookEndpointRequest delas rakt av, och plangrinden blir ett
     * fältfel i kontrollern i stället för en rå JSON-kropp (Beslut 5).
     *
     * Fyra rutter, en sida. Namnen följer `settings.notifications`: sidan,
     * sedan skrivningarna.
     */
    Route::get('/settings/webhooks', [WebhookEndpointController::class, 'index'])
        ->name('settings.webhooks');

    Route::post('/settings/webhooks', [WebhookEndpointController::class, 'store'])
        ->name('settings.webhooks.store');

    Route::patch('/settings/webhooks/{webhook}', [WebhookEndpointController::class, 'update'])
        ->name('settings.webhooks.update');

    Route::delete('/settings/webhooks/{webhook}', [WebhookEndpointController::class, 'destroy'])
        ->name('settings.webhooks.destroy');

    /*
     * Issue 407 · Sidan för anslutna agenter, se [[ADR-0087 MCP-server för
     * agenter]] Riktning 12 och App\Http\Controllers\Settings\AgentController.
     * Pro eller Pro+ och `mcp.enabled` krävs, annars 404. `{agent}` binds på
     * ULID och prövas mot inloggad användare i kontrollern.
     */
    Route::get('/settings/agents', [AgentController::class, 'index'])
        ->name('settings.agents');

    // [[ADR-0100 Agentregler]] · användarens regler. Före `{agent}`-rutterna.
    Route::put('/settings/agents/rules', [AgentController::class, 'rules'])
        ->name('settings.agents.rules');

    Route::get('/settings/agents/{agent}', [AgentController::class, 'show'])
        ->name('settings.agents.show');

    Route::patch('/settings/agents/{agent}', [AgentController::class, 'update'])
        ->name('settings.agents.update');

    Route::put('/settings/agents/{agent}/grants', [AgentController::class, 'grants'])
        ->name('settings.agents.grants');

    Route::put('/settings/agents/{agent}/inbox', [AgentController::class, 'inbox'])
        ->name('settings.agents.inbox');

    Route::put('/settings/agents/{agent}/pause', [AgentController::class, 'pause'])
        ->name('settings.agents.pause');

    Route::delete('/settings/agents/{agent}', [AgentController::class, 'destroy'])
        ->name('settings.agents.destroy');

    /*
     * Issue 422 · Kontots mallar — en containers kategorier och fält sparade
     * för att användas igen, se [[ADR-0089 Egna fält på items]]
     * § Riktning 6 och App\Http\Controllers\Settings\TemplateController.
     *
     * Fyra rutter, en sida. Namnen följer `settings.webhooks`: sidan, sedan
     * skrivningarna. Parametern heter `{containerTemplate}` och inte
     * `{template}`: `routes/api.php` registrerar en global bindning för
     * `{template}` (medlemskap i kontot), och den bindningen gäller varje
     * rutt i appen. Här står uppslaget i kontrollern i stället — samma fråga
     * och samma 404 — så sidans rutter inte ärver en bindning de inte äger.
     */
    Route::get('/settings/templates', [SettingsTemplateController::class, 'index'])
        ->name('settings.templates');

    Route::patch('/settings/templates/{containerTemplate}', [SettingsTemplateController::class, 'update'])
        ->name('settings.templates.update');

    Route::delete('/settings/templates/{containerTemplate}', [SettingsTemplateController::class, 'destroy'])
        ->name('settings.templates.destroy');

    /*
     * Issue 54 · Containerytan — listan, skapandet och redigeringen, se
     * App\Http\Controllers\ContainerController.
     *
     * Sex rutter, och den första webbytan mot en domänresurs `/api` redan
     * äger. Ingenting av API:et byggs om: StoreContainerRequest,
     * UpdateContainerRequest och ContainerResource delas rakt av, och
     * skapandet går genom App\Actions\Container\CreateContainer — samma
     * action som Api\ContainerController::store() anropar (Beslut 3).
     * Vägen till `/api` är alltså inte kopierad hit, den är delad.
     *
     * `{container}` binds på ULID via #[RouteKey('ulid')] på
     * App\Models\Container, som överallt annars.
     *
     * **DELETE kom med issue 62b § Beslut 4.** Raderingen står på containerns
     * INSTÄLLNINGSSIDA och aldrig i listan: en raderingsknapp i en lista där
     * man byter container är en felklickning från att containern försvinner.
     * Vägen tillbaka — papperskorgen på `/trash/containers` — byggdes i samma
     * issue, för en raderingsknapp utan en väg tillbaka är en fälla.
     *
     * `/containers/create` ligger före `/containers/{container}/edit` i
     * filen för läsbarhetens skull — `create` är ett fast segment och
     * `{container}` en parameter, så de kan inte kollidera.
     */
    Route::get('/containers', [ContainerController::class, 'index'])
        ->name('containers.index');

    Route::get('/containers/create', [ContainerController::class, 'create'])
        ->name('containers.create');

    /*
     * Issue 89 · Containerns översikt — `GET /containers/{container}` svarar med
     * översikten och itemlistan flyttar till `GET /containers/{container}/items`,
     * se [[ADR-0039 Containerns översikt]] och
     * App\Http\Controllers\ContainerController::show().
     *
     * **Ruttnamnet `containers.show` följer med översikten.** Det var
     * containerns sida hela tiden, och det är den fortfarande — det som byter
     * plats är vad som ritas på den. Itemlistan får ett eget namn,
     * `containers.items.index`, och ligger kvar i samma familj som
     * `containers.items.create` och `containers.items.show` nedan.
     *
     * **`GET /containers/{container}` sätter den aktiva containern** (issue 83):
     * att öppna en container är den handling som gör den till sessionens
     * kontext. Anropet bor i ContainerController::show() och — för den som
     * kommer in via en bokmärkt lista — i ItemController::index(). Den gamla
     * rutten för hand, `PUT /containers/{container}/active`, togs bort i issue
     * 83 och kommer inte tillbaka.
     *
     * **`GET /containers/{container}` måste registreras EFTER
     * `GET /containers/create`** — annars matchar `{container}` strängen
     * `create` och formuläret blir en 404. Det är hela skälet att raden har
     * en plats och inte bara en rutt.
     */
    Route::get('/containers/{container}', [ContainerController::class, 'show'])
        ->name('containers.show');

    /*
     * Issue 57a · Itemsidorna — itemlistan och detaljvyn, se
     * App\Http\Controllers\ItemController. Listan låg på containerns egen URL
     * fram till issue 89, som flyttade den hit och satte översikten där.
     *
     * **`scopeBindings()` på `{item}`**, av exakt samma skäl som
     * `routes/api.php` gör det (issue 13a § Beslut 1, issue 9b § Beslut 1):
     * utan det löser en item-ULID från en annan container upp här, och ett item i
     * container B går att nå via container A:s rutt. Den blir 404.
     *
     * `{container}` och `{item}` binds båda på ULID via `#[RouteKey('ulid')]`
     * på App\Models\Container respektive App\Models\Item.
     *
     * **Filtren är querysträng på just den här rutten** — issue 59a § Beslut 1.
     * `GET /containers/{container}/items?q=…&tags[]=…&category=…` är samma sida
     * i ett filtrerat läge, och en filtrerad URL går att spara, dela och backa
     * ur. Ingen egen sökväg: en andra lista att hålla i takt med den första är
     * precis vad den här raden undviker, och en ny rutt hade varit den andra
     * listan. Filtrens semantik bor i App\Http\Controllers\ItemController::
     * index() och `filter()`; `routes/api.php` är orörd.
     */
    Route::get('/containers/{container}/items', [ItemController::class, 'index'])
        ->name('containers.items.index');

    /*
     * Issue 57b · Skrivytorna — skapa, redigera och radera ett item, se
     * App\Http\Controllers\ItemController.
     *
     * Fem rutter (Beslut 1). Ingenting av `/api` byggs om: `StoreItemRequest`,
     * `UpdateItemRequest`, `ItemResource`, `CategoryResource` och
     * `TagResource` delas rakt av, och skrivningen är några rader i
     * kontrollern — samma väg som App\Http\Controllers\Api\ItemController
     * går, utan en ny Action.
     *
     * **`/items/create` ligger FÖRE `/items/{item}` i filen**, av exakt samma
     * skäl som issue 57a § Beslut 1: annars binder `{item}` strängen `create`,
     * och formuläret blir en 404.
     *
     * **`scopeBindings()` på de rutter som bär `{item}`**, av samma skäl som
     * routes/api.php sätter det på sin grupp (issue 13a § Beslut 1): utan det
     * löser en item-ULID från en annan container upp här, och ett item i container B går
     * att ändra eller radera via container A:s rutt. En ULID från en annan container
     * blir 404.
     *
     * `{container}` och `{item}` binds båda på ULID via `#[RouteKey('ulid')]`
     * på App\Models\Container respektive App\Models\Item.
     *
     * Skrivningarna svarar 302 med en flash-kod — mönstret från issue 51
     * § Beslut 5, `status` och ingenting annat. Efter skapande och ändring
     * bär svaret det nya itemets detaljvy; efter radering containerns förstasida.
     */
    Route::get('/containers/{container}/items/create', [ItemController::class, 'create'])
        ->name('containers.items.create');

    Route::get('/containers/{container}/items/{item}/edit', [ItemController::class, 'edit'])
        ->scopeBindings()
        ->name('containers.items.edit');

    Route::post('/containers/{container}/items', [ItemController::class, 'store'])
        ->name('containers.items.store');

    Route::patch('/containers/{container}/items/{item}', [ItemController::class, 'update'])
        ->scopeBindings()
        ->name('containers.items.update');

    /*
     * Issue 413 · Återställningen av en version, se
     * App\Http\Controllers\ItemVersionController och [[ADR-0088
     * Versionshistorik för items]] Riktning 5.
     *
     * **En POST och ingen GET.** Versionerna läses i *History*-fliken och
     * kommer med detaljvyns props; den här rutten är den enda skrivningen.
     * Grinden är itemets `update` — den som bara får se itemet får 403 här.
     *
     * **`{version}` binds som en sträng**, inte som en modell:
     * kontrollern hämtar den genom `$item->versions()`, så en version från ett
     * annat item blir 404. `scopeBindings()` gäller `{container}` och
     * `{item}`, som vanligt.
     *
     * Svaret är en 302 tillbaka till *History*-fliken med en flash-kod och de
     * hoppade fälten, som varje annan skrivyta i webben.
     */
    Route::post('/containers/{container}/items/{item}/versions/{version}/restore', [ItemVersionController::class, 'restore'])
        ->scopeBindings()
        ->name('containers.items.versions.restore');

    /*
     * M42 · issue 324 — anteckningens egen rutt, se [[ADR-0066 Itemets
     * anteckning]] § 6. Bara `notes` skrivs, och svaret är JSON med den
     * ritade HTML:en, så autosparningen inte laddar om sidan.
     *
     * `scopeBindings()` av samma skäl som itemets övriga rutter: en
     * item-ULID från en annan container blir 404 innan kontrollern körs.
     */
    Route::patch('/containers/{container}/items/{item}/notes', [ItemController::class, 'updateNotes'])
        ->scopeBindings()
        ->name('containers.items.notes.update');

    // M167 · issue 2485 — en kryssruta i anteckningen sätts på servern (ADR-0127 § 4).
    Route::patch('/containers/{container}/items/{item}/notes/tasks', [ItemController::class, 'updateNoteTask'])
        ->scopeBindings()
        ->name('containers.items.notes.tasks.update');

    Route::delete('/containers/{container}/items/{item}', [ItemController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.items.destroy');

    Route::get('/containers/{container}/items/{item}', [ItemController::class, 'show'])
        ->scopeBindings()
        ->name('containers.items.show');

    /*
     * M115 · issue 574 — kartans förhandsvisning, se
     * App\Http\Controllers\ItemPreviewController och [[ADR-0110 Kartans
     * förhandsvisning]] § 1.
     *
     * **Samma grupp, samma middleware och samma `scopeBindings()` som
     * itemets sida ovan.** Grinden är `ItemPolicy::view` och ingenting annat,
     * så förhandsvisningen kan aldrig visa mer än detaljvyn. Ett item i en
     * annan container eller i papperskorgen blir 404 redan i bindningen.
     *
     * **`missing()` ger 404 i API-höljet.** Kartan hämtar svaret med `fetch`
     * och översätter koden själv; utan callbacken hade bindningsfelet blivit
     * Laravels vanliga JSON-svar med `message`, och klienten hade behövt
     * hantera två felformat på samma yta (AGENTS.md § Felformat i API:et).
     */
    Route::get('/containers/{container}/items/{item}/preview', ItemPreviewController::class)
        ->scopeBindings()
        ->missing(fn () => ApiError::response('resource.not_found', [], 404))
        ->name('containers.items.preview');

    /*
     * Issue 105 · Favoritmarkeringen — stjärnan i itemets huvud, se
     * App\Http\Controllers\FavoriteController och [[ADR-0042 Designsystemet]]
     * § Konsekvenser.
     *
     * **Två rutter och ingen sida.** Stjärnan sitter i itemets huvud på
     * detaljvyn, och markeringen är en växling: POST märker, DELETE
     * tar bort. Ingen GET — listan är issue 106 och ligger i skalet, och
     * ingen resurs ändras: `ItemResource` har inget fält för markeringen,
     * för en favorit är ett faktum om relationen mellan en användare och ett
     * item och inte om itemet.
     *
     * **Samma sökväg och samma singular.** En användare har högst EN
     * markering per item, så resursen är itemets egen `favorite` och inte en
     * samling — samma form som `/calendar` och `/export`, och motsatsen
     * till `loans` och `links`, som är listor. Sökvägen är därför identisk på
     * båda rutterna och metoderna skiljer dem åt.
     *
     * **`scopeBindings()` på båda**, av exakt samma skäl som itemets övriga
     * rutter (issue 9b § Beslut 1): `{item}` löses genom containerns
     * `items()`, så en item-ULID från en annan container blir 404 i stället
     * för märkt.
     *
     * Grinden är `view` på itemet — markeringen speglar åtkomsten, den ger
     * den inte ([[ADR-0028 Åtkomst på itemnivå]] § Beslut). Ingen ny
     * åtkomstregel och ingen ändring i App\Actions\Access\ResolveItemScope.
     *
     * Båda svarar `back()` med en flash-kod — mönstret från issue 51
     * § Beslut 5, `status` och ingenting annat — och inte en omdirigering
     * till itemets rutt: sidan bär `?tab=` och `?path=`, och de två hade
     * tappats på vägen.
     */
    Route::post('/containers/{container}/items/{item}/favorite', [FavoriteController::class, 'store'])
        ->scopeBindings()
        ->name('containers.items.favorite.store');

    Route::delete('/containers/{container}/items/{item}/favorite', [FavoriteController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.items.favorite.destroy');

    /*
     * Issue 67a · Utlåningen — markera utlånat, ändra och registrera
     * återlämning, se App\Http\Controllers\LoanController.
     *
     * **Tre rutter och ingen sida** (Beslut 1). Listan — den öppna utlåningen
     * och historiken — kommer med detaljvyns props, precis som bilagorna
     * (issue 60 § Beslut 2), relationerna (issue 58 § Beslut 1) och schemana
     * (issue 63a § Beslut 1). En egen GET hade varit en andra väg till samma
     * läsning och en andra sanning om sorteringen.
     *
     * **`scopeBindings()` på alla tre**, av samma skäl som varje annan nästlad
     * skrivning i filen (issue 9b § Beslut 1): `{item}` löses genom
     * containerns `items()` och `{loan}` genom App\Models\Item::loans(), så en
     * item-ULID ur en annan container — eller ett lån på ett annat item — blir 404
     * i stället för ändrad. Det är hela skyddet, och samma form som
     * routes/api.php ger samma tre rutter (issue 76 § Beslut 5).
     *
     * **Ingenting av `/api` byggs om.** `StoreLoanRequest` och
     * `UpdateLoanRequest` delas rakt av, inklusive `after_or_equal:lent_at`,
     * och `LoanResource` är samma resurs detaljvyns props byggs ur. Ingen ny
     * FormRequest: den här ytan har inget eget fält.
     *
     * Grindarna är ITEMETS, en pinne per handling (Beslut 6): `view` för
     * listan (i ItemController::show()), `create` för POST, `update` för PATCH
     * och `delete` för DELETE. En `write`-mottagare registrerar en
     * återlämning men tar inte bort raden.
     *
     * Skrivningarna svarar 302 till itemets detaljvy med en flash-kod —
     * mönstret från issue 51 § Beslut 5, `status` och ingenting annat.
     */
    Route::post('/containers/{container}/items/{item}/loans', [LoanController::class, 'store'])
        ->scopeBindings()
        ->name('containers.items.loans.store');

    Route::patch('/containers/{container}/items/{item}/loans/{loan}', [LoanController::class, 'update'])
        ->scopeBindings()
        ->name('containers.items.loans.update');

    Route::delete('/containers/{container}/items/{item}/loans/{loan}', [LoanController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.items.loans.destroy');

    /*
     * Issue 168 · Kostnadsraderna i webben — lägg till, ändra och ta bort en
     * rad på itemet, se App\Http\Controllers\ItemTransactionController och
     * [[ADR-0050 Desktopdesignen]] § 8.
     *
     * **Tre rutter och ingen sida** (Beslut 2). Listan — raderna och
     * leverantörerna — kommer med itemvyns props, precis som utlåningen
     * (issue 67a § Beslut 1), bilagorna (issue 60 § Beslut 2) och relationerna
     * (issue 58 § Beslut 1) gjorde det. En egen GET hade varit en andra väg
     * till samma läsning och en andra sanning om sorteringen.
     *
     * **`scopeBindings()` på alla tre**, av samma skäl som varje annan nästlad
     * skrivning i filen (issue 9b § Beslut 1): `{item}` löses genom
     * containerns `items()` och `{transaction}` genom App\Models\Item::transactions(), så en
     * item-ULID ur en annan container — eller en kostnad på ett annat item —
     * blir 404 i stället för ändrad. Det är hela skyddet, och samma form som
     * routes/api.php ger samma tre rutter (issue 45a § Beslut 7).
     *
     * **Ingenting av `/api` byggs om.** `StoreItemTransactionRequest` och
     * `UpdateItemTransactionRequest` delas rakt av, och `ItemTransactionResource` är
     * samma resurs itemvyns props byggs ur. Logiken bor i App\Actions\Transaction
     * sedan issue 168, så de två ytorna skriver bevisligen samma rad.
     *
     * Grindarna är ITEMETS, en pinne per handling: `view` för listan (i
     * ItemController::show()), `create` för POST, `update` för PATCH och
     * `delete` för DELETE. En `write`-mottagare ändrar en rad men tar inte
     * bort den.
     *
     * Skrivningarna svarar 302 till itemvyns kostnadsflik — `?tab=costs`, så
     * läsaren stannar där hon var — med en flash-kod, mönstret från issue 51
     * § Beslut 5.
     */
    Route::post('/containers/{container}/items/{item}/costs', [ItemTransactionController::class, 'store'])
        ->scopeBindings()
        ->name('containers.items.costs.store');

    Route::patch('/containers/{container}/items/{item}/costs/{transaction}', [ItemTransactionController::class, 'update'])
        ->scopeBindings()
        ->name('containers.items.costs.update');

    Route::delete('/containers/{container}/items/{item}/costs/{transaction}', [ItemTransactionController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.items.costs.destroy');

    /*
     * Issue 58 · Relationerna — knyta och knyta upp, se
     * App\Http\Controllers\ItemLinkController.
     *
     * Två rutter och ingenting annat (Beslut 1). Listningen ritas på
     * detaljvyn ur App\Actions\Item\ListItemLinks och har ingen egen rutt:
     * samma Action bär `/api`:s `GET .../links`, och en andra väg till samma
     * läsning hade varit en andra sanning om omfånget.
     *
     * `{other}` binds INTE av scopeBindings() (issue 14 § Beslut 1 och 7):
     * motparten är en strängparameter och slås upp inom containern i
     * destroy(), så en ULID från en annan container blir 404. `{container}` och
     * `{item}` binds båda på ULID via #[RouteKey('ulid')] och löses genom
     * containerns items()-relation, som alla andra itemrutter här.
     *
     * Barn-itemets väg till formuläret är ingen ny rutt: `parent` går som
     * query-sträng till `containers.items.create` ovan (Beslut 1 och 7).
     *
     * Båda svaren är 302 tillbaka till itemets detaljvy med en flash-kod —
     * mönstret från issue 51 § Beslut 5, `status` och ingenting annat.
     */
    Route::post('/containers/{container}/items/{item}/links', [ItemLinkController::class, 'store'])
        ->scopeBindings()
        ->name('containers.items.links.store');

    Route::delete('/containers/{container}/items/{item}/links/{other}', [ItemLinkController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.items.links.destroy');

    /*
     * Issue 344 · Flytten på servern, se App\Http\Controllers\ItemMoveController
     * och [[ADR-0069 Flytta ett item inom containern]] § 9. `scopeBindings()`
     * som itemets övriga rutter. 302 tillbaka till itemets sida med `status`
     * `item-moved`, eller tillbaka med felet på `to_parent`.
     */
    Route::post('/containers/{container}/items/{item}/move', [ItemMoveController::class, 'store'])
        ->scopeBindings()
        ->name('containers.items.move');

    /*
     * Issue 1402 · Flyttvarningen, se App\Http\Controllers\ItemMoveController::
     * audience och [[ADR-0069 Flytta ett item inom containern]]
     * § Uppföljning 2026-11-18. Väljaren frågar FÖRE POST:en vilka som får
     * åtkomst; rutten flyttar ingenting och bär samma behörighet som
     * `move` ovan. `to_parent` skickas alltid (`?to_parent=` = toppnivån).
     */
    Route::get('/containers/{container}/items/{item}/move/audience', [ItemMoveController::class, 'audience'])
        ->scopeBindings()
        ->name('containers.items.move.audience');

    /*
     * Issue 60 · Bilagorna på itemets detaljvy — uppladdning och mjuk
     * radering, se App\Http\Controllers\AttachmentController.
     *
     * Två rutter och ingen sida (Beslut 1). Listningen har ingen egen rutt:
     * bilagorna kommer med detaljvyns props ur
     * App\Http\Controllers\ItemController::show(), av samma skäl som 58
     * § Beslut 1 gav relationerna samma behandling — en andra väg till samma
     * läsning är en andra sanning om sorteringen och om vad resursen bär
     * (Beslut 2).
     *
     * **`scopeBindings()` på båda**, av samma skäl som varje annan nästlad
     * skrivning i filen (issue 9b § Beslut 1): utan det löser `{item}` upp en
     * item-ULID från en annan container, och `{attachment}` en bilaga på ett annat
     * item — den senare blir 404 i stället för raderad. `{item}` binds genom
     * containerns `items()`, `{attachment}` genom
     * App\Models\Item::attachments(). Det sätts per rutt och inte på gruppen
     * — containerrutterna ovan har bara ett rutt-parameter var, och en grupp
     * hade flyttat dem också.
     *
     * **`throttle:uploads` på POST:en** — samma begränsare som `/api` redan
     * använder (App\Providers\AppServiceProvider::configureUploadRateLimiting()),
     * och den är nycklad på användaren och inte på rutten, så webben och
     * API:et delar tak (Beslut 1).
     *
     * Båda svarar `back()` med en flash-kod — mönstret från issue 51
     * § Beslut 5, `status` och ingenting annat — och ett kvot- eller
     * storleksfel som ett fältfel på `file`, aldrig som en JSON-kropp
     * (Beslut 5). Nedladdningen är `/files/{attachment}` från issue 19a.
     */
    Route::post('/containers/{container}/items/{item}/attachments', [AttachmentController::class, 'store'])
        ->middleware('throttle:uploads')
        ->scopeBindings()
        ->name('containers.items.attachments.store');

    Route::delete('/containers/{container}/items/{item}/attachments/{attachment}', [AttachmentController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.items.attachments.destroy');

    /*
     * Issue 242 · Flytten och kopian — se App\Http\Controllers\
     * AttachmentController::move()/copy() och [[ADR-0053 Flytt och
     * kopiering]].
     *
     * Två rutter och SAMMA `scopeBindings()` som `destroy` ovan: `{attachment}`
     * binds genom App\Models\Item::attachments(), så en bilaga på ett annat
     * item ger 404. Målet står däremot i KROPPEN (`target`, ett item-ULID) och
     * kan ligga i en annan container — det går inte att scope-binda, och
     * App\Http\Requests\TargetItemRequest slår upp det globalt (404 för en
     * ULID som saknas eller är mjukraderad).
     *
     * Båda svarar `back()` med en flash-kod, som uppladdningen och raderingen
     * (issue 60 § Beslut 5), och ett kvotfel blir ett fältfel på `attachment`
     * i stället för en JSON-kropp.
     */
    Route::post('/containers/{container}/items/{item}/attachments/{attachment}/move', [AttachmentController::class, 'move'])
        ->scopeBindings()
        ->name('containers.items.attachments.move');

    Route::post('/containers/{container}/items/{item}/attachments/{attachment}/copy', [AttachmentController::class, 'copy'])
        ->scopeBindings()
        ->name('containers.items.attachments.copy');

    /*
     * Issue 244 (M27) · *Back to Inbox* för en bilaga, se
     * App\Actions\Inbox\SendToInbox och [[ADR-0054 Inboxen]] § 6.
     *
     * SAMMA `scopeBindings()` som `move` och `copy` ovan: `{attachment}` binds
     * genom App\Models\Item::attachments(), så en bilaga på ett annat item ger
     * 404. Målet står INTE i kroppen — det är användarens egen inbox och inget
     * hon väljer; väljaren (issue 242) visar den aldrig.
     *
     * Grinden är `delete` på källans item, som för en flytt (ADR-0053 § 2), och
     * svaret är `back()` med en flash-kod. Ett kvotfel — den nya ägaren är
     * personkontot (ADR-0053 § 3) — blir ett fältfel på `attachment`.
     */
    Route::post('/containers/{container}/items/{item}/attachments/{attachment}/inbox', [AttachmentController::class, 'toInbox'])
        ->scopeBindings()
        ->name('containers.items.attachments.inbox');

    /*
     * Issue 63a · Schemat som regel — formulären, pausen och raderingen, se
     * App\Http\Controllers\ScheduleController.
     *
     * Fem rutter och ingen sida för listan (Beslut 1): listan bor på itemets
     * detaljvy och kommer med dess props, precis som bilagorna (issue 60
     * § Beslut 2) och relationerna (issue 58 § Beslut 1). Formulären har
     * däremot egna sidor — ett schema har åtta fält och två beroende par, och
     * det ryms inte i en rad som expanderar.
     *
     * **Ingenting av `/api` byggs om.** `StoreScheduleRequest` och
     * `UpdateScheduleRequest` delas rakt av, och `OpenNextOccurrence` öppnar
     * den första förekomsten i samma transaktion som schemat (issue 22
     * § Beslut 3 och 9).
     *
     * **`/schedules/create` ligger FÖRE `/schedules/{schedule}/edit` i
     * filen**, av samma skäl som `/items/create` gör det ovan: `create` är
     * ett fast segment och `{schedule}` en parameter, men regeln är billigare
     * att följa än att komma ihåg vilka par som kolliderar.
     *
     * **`scopeBindings()` på alla fem**, av samma skäl som itemrutterna ovan
     * och routes/api.php (issue 9b § Beslut 1): `{item}` löses genom
     * containerns `items()` och `{schedule}` genom App\Models\Item::
     * schedules(), så en ULID ur en annan container — eller ett schema på ett
     * annat item — blir 404 i stället för rättad eller raderad.
     *
     * `{container}` binds på ULID via `#[RouteKey('ulid')]` på
     * App\Models\Container, `{item}` genom App\Models\Item och `{schedule}`
     * genom App\Models\Schedule.
     *
     * Skrivningarna svarar 302 till itemets detaljvy med en flash-kod —
     * mönstret från issue 51 § Beslut 5, `status` och ingenting annat.
     * Pausen går genom `update` och inte genom en egen rutt: en `PATCH` som
     * bär bara `is_active` är samma skrivning som en ändrad titel (Beslut 6).
     */
    Route::get('/containers/{container}/items/{item}/schedules/create', [ScheduleController::class, 'create'])
        ->scopeBindings()
        ->name('containers.items.schedules.create');

    Route::get('/containers/{container}/items/{item}/schedules/{schedule}/edit', [ScheduleController::class, 'edit'])
        ->scopeBindings()
        ->name('containers.items.schedules.edit');

    Route::post('/containers/{container}/items/{item}/schedules', [ScheduleController::class, 'store'])
        ->scopeBindings()
        ->name('containers.items.schedules.store');

    Route::patch('/containers/{container}/items/{item}/schedules/{schedule}', [ScheduleController::class, 'update'])
        ->scopeBindings()
        ->name('containers.items.schedules.update');

    Route::delete('/containers/{container}/items/{item}/schedules/{schedule}', [ScheduleController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.items.schedules.destroy');

    /*
     * Issue 240 · Flytten av en uppgift — se
     * App\Http\Controllers\ScheduleController::move() och
     * App\Actions\Schedule\MoveSchedule, [[ADR-0053 Flytt och kopiering]] § 6
     * och § 7.
     *
     * SAMMA `scopeBindings()` som de fem ovan: `{schedule}` binds genom
     * App\Models\Item::schedules(), så ett schema på ett annat item — eller i
     * en annan container — ger 404. Målet står i KROPPEN (`target`, ett
     * item-ULID) och kan ligga i en annan container; det går inte att
     * scope-binda, och App\Http\Requests\TargetItemRequest slår upp det
     * globalt (404 för en ULID som saknas eller är mjukraderad).
     *
     * Svaret är en redirect till schemats sida på det NYA itemet — uppgiften
     * ligger inte kvar på källan — med flashkoden `schedule-moved`, och ett
     * domänfel blir ett fältfel på `schedule` i stället för en JSON-kropp.
     */
    Route::post('/containers/{container}/items/{item}/schedules/{schedule}/move', [ScheduleController::class, 'move'])
        ->scopeBindings()
        ->name('containers.items.schedules.move');

    /*
     * Issue 244 (M27) · *Back to Inbox* för en uppgift, se
     * App\Actions\Inbox\SendToInbox och [[ADR-0054 Inboxen]] § 6.
     *
     * SAMMA `scopeBindings()` som `move` ovan. Målet står inte i kroppen: det
     * är användarens EGEN inbox, och handlingen är just därför inte ett val i
     * väljaren (issue 242). Grinden är `delete` på KÄLLANS item (ADR-0053 § 2),
     * och svaret är en redirect till `/inbox` — uppgiften finns inte kvar på
     * källan, så `back()` hade landat på en sida som inte längre bär den.
     */
    Route::post('/containers/{container}/items/{item}/schedules/{schedule}/inbox', [ScheduleController::class, 'toInbox'])
        ->scopeBindings()
        ->name('containers.items.schedules.inbox');

    /*
     * Issue 63b · Förekomsten — den öppna uppgiften, avbockningen, historiken
     * och det härledda försenat, se
     * App\Http\Controllers\ScheduleOccurrenceController.
     *
     * Tre rutter och en sida (Beslut 1). 63a byggde regeln; de här svarar på
     * den enskilda gången: schemats sida bär historiken, och avbockningen
     * finns både där och i sektionen på itemet — det är produktens vanligaste
     * skrivning och ska kosta minst.
     *
     * **Sidan ritas sedan issue 63c av App\Http\Controllers\ScheduleController
     * ::show()**, eftersom beroendena kommer med samma svar (issue 63c
     * § Beslut 1). Rutten nedan pekar därför dit, och den anropar `show()` här
     * oförändrad: basen — regeln, förekomsterna och historiken — är fortfarande
     * den här kontrollerns.
     *
     * **`CloseOccurrence` rörs inte.** Den äger transaktionen — spärren mot
     * öppna beroenden, stängningen, beräkningen av nästa `due_at` och
     * avbrottet av oskickade notiser — och webben anropar den genom samma
     * `CompleteOccurrenceRequest` som `/api` (issue 22b). Att sätta en avbockad
     * förekomst tillbaka till `open` är en EGEN handling med egna regler
     * (issue 1120): `reopen`, App\Actions\Schedule\ReopenOccurrence. PATCH-
     * rutten nedan (issue 235) tar fortfarande bara `open` och `in_progress`
     * på en aktiv förekomst, och att STÄNGA går genom `complete` och `skip`.
     *
     * **`/schedules/{schedule}` ligger EFTER `/schedules/create` i filen**, av
     * samma skäl som `/items/create` gör det ovan: `create` är ett fast
     * segment och `{schedule}` en parameter, och den först registrerade
     * rutten vinner uppslaget.
     *
     * **`scopeBindings()` på alla tre**, av samma skäl som 63a:s fem: `{item}`
     * löses genom containerns `items()`, `{schedule}` genom App\Models\Item::
     * schedules() och `{occurrence}` genom App\Models\Schedule::occurrences().
     * En förekomst i ett annat schema — eller ett schema på ett annat item —
     * blir 404 i stället för stängd, och det är hela skyddet mot en främmande
     * ULID (issue 22 § Beslut 1).
     *
     * Skrivningarna svarar `back()` med en flash-kod — mönstret från issue 51
     * § Beslut 5, `status` och ingenting annat — och ett domänfel ur
     * avslutsflödet som ett formulärfel, aldrig som en JSON-kropp: se
     * App\Http\Controllers\ScheduleOccurrenceController::occurrenceMessage()
     * och Beslut 6 om varför `occurrence.blocked` hanteras särskilt.
     */
    Route::get('/containers/{container}/items/{item}/schedules/{schedule}', [ScheduleController::class, 'show'])
        ->scopeBindings()
        ->name('containers.items.schedules.show');

    Route::post('/containers/{container}/items/{item}/schedules/{schedule}/occurrences/{occurrence}/complete', [ScheduleOccurrenceController::class, 'complete'])
        ->scopeBindings()
        ->name('containers.items.schedules.occurrences.complete');

    Route::post('/containers/{container}/items/{item}/schedules/{schedule}/occurrences/{occurrence}/skip', [ScheduleOccurrenceController::class, 'skip'])
        ->scopeBindings()
        ->name('containers.items.schedules.occurrences.skip');

    Route::post('/containers/{container}/items/{item}/schedules/{schedule}/occurrences/{occurrence}/reopen', [ScheduleOccurrenceController::class, 'reopen'])
        ->scopeBindings()
        ->name('containers.items.schedules.occurrences.reopen');

    /*
     * Listan och statusen på förekomsten (M26 · issue 235 § Beslut 5).
     * Rutten har ingen egen FormRequest förrän nu: `complete` och `skip` delar
     * `CompleteOccurrenceRequest`, men en PATCH bär andra fält och en annan
     * regel — `UpdateOccurrenceRequest` fordrar minst ett av `gtd_list` och
     * `status`. Flödet är App\Actions\Schedule\ChangeOccurrence, som `complete`
     * är CloseOccurrence. Grinden är ITEMETS `update`, som grannarna, och
     * `scopeBindings()` binder `{occurrence}` genom samma relation.
     */
    Route::patch('/containers/{container}/items/{item}/schedules/{schedule}/occurrences/{occurrence}', [ScheduleOccurrenceController::class, 'update'])
        ->scopeBindings()
        ->name('containers.items.schedules.occurrences.update');

    /*
     * Issue 63c · Beroendena på båda nivåerna, se
     * App\Http\Controllers\ScheduleDependencyController och
     * App\Http\Controllers\OccurrenceDependencyController.
     *
     * **Fyra rutter och ingen GET** (Beslut 1). Båda listorna kommer med
     * schemats sida som props — de byggs i
     * App\Http\Controllers\ScheduleController::show() — av samma
     * skäl som bilagorna (issue 60 § Beslut 2) och relationerna (issue 58
     * § Beslut 1): en sida, ett svar, och ingen andra väg till samma läsning.
     *
     * **Två nivåer, två kontrollrar.** Ett schemaberoende är en regel som ärvs
     * av varje ny förekomst; ett förekomstberoende är ett undantag för den
     * här gången ([[ADR-0005 Schema och förekomst]]). Rutterna är nästlade
     * under `{schedule}` respektive `{occurrence}` — den BEROENDE sidan är
     * alltid den som väntar, exakt som i routes/api.php (issue 23 § Beslut 3,
     * issue 23b § Beslut 3).
     *
     * **Ingenting av `/api` byggs om.** `StoreScheduleDependencyRequest` och
     * `StoreOccurrenceDependencyRequest` delas rakt av, och reglerna —
     * cykelkontrollen, arvet, de sex felkoderna — ligger orörda i
     * App\Actions\Schedule\DependSchedule och DependOccurrence.
     *
     * **`{other}` binds INTE av `scopeBindings()`** (issue 23 § Beslut 3):
     * motparten är en strängparameter och slås upp inom containern i destroy(),
     * så en ULID ur en annan container blir 404. `{container}`, `{item}`,
     * `{schedule}` och `{occurrence}` binds som i 63a och 63b.
     *
     * Båda svaren är 302 tillbaka med en flash-kod — mönstret från issue 51
     * § Beslut 5 — och ett domänfel blir ett fältfel på `depends_on`, aldrig
     * en JSON-kropp (Beslut 6).
     */
    Route::post('/containers/{container}/items/{item}/schedules/{schedule}/dependencies', [ScheduleDependencyController::class, 'store'])
        ->scopeBindings()
        ->name('containers.items.schedules.dependencies.store');

    Route::delete('/containers/{container}/items/{item}/schedules/{schedule}/dependencies/{other}', [ScheduleDependencyController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.items.schedules.dependencies.destroy');

    Route::post('/containers/{container}/items/{item}/schedules/{schedule}/occurrences/{occurrence}/dependencies', [OccurrenceDependencyController::class, 'store'])
        ->scopeBindings()
        ->name('containers.items.schedules.occurrences.dependencies.store');

    Route::delete('/containers/{container}/items/{item}/schedules/{schedule}/occurrences/{occurrence}/dependencies/{other}', [OccurrenceDependencyController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.items.schedules.occurrences.dependencies.destroy');

    Route::post('/containers', [ContainerController::class, 'store'])
        ->name('containers.store');

    Route::get('/containers/{container}/edit', [ContainerController::class, 'edit'])
        ->name('containers.edit');

    Route::patch('/containers/{container}', [ContainerController::class, 'update'])
        ->name('containers.update');

    /*
     * Issue 422 · *Save as template* i containerns
     * inställningar, se App\Http\Controllers\ContainerTemplateController och
     * [[ADR-0089 Egna fält på items]] § Riktning 6.
     *
     * Båda delar sina FormRequests med `/api`, och skrivningarna går genom
     * samma Actions: `/api` svarar JSON, webben svarar `back()` med en
     * flash-kod. `{container}` binds på ULID som överallt annars.
     *
     * **Spara** kräver `view` i containern och medlemskap i dess konto —
     * en gäst med läsrätt äger ingen del av kontots mallar. **Tillämpa**
     * kräver `update`, för det lägger till kategorier och fält. Ett inbyggt
     * förslag skickas som `template_content` och sparas aldrig på servern.
     */
    Route::post('/containers/{container}/templates', [ContainerTemplateController::class, 'store'])
        ->name('containers.templates.store');

    /*
     * Issue 1254 · Containerns valutor för kostnader, se
     * App\Http\Controllers\ContainerCurrencyController och [[ADR-0078
     * Valutor ur ISO 4217]] § 4.
     *
     * **Egen rutt och inte ett fält i PATCH ovan**, därför att valet sparas
     * DIREKT (Tonys regel 2026-11-14, #1245): varje chip som läggs till
     * eller tas bort skickar hela listan, och formulärets osparade text
     * ligger kvar orörd. En `PUT` på en egen sökväg gör de två skrivningarna
     * åtskilda, precis som ikonens egen `PATCH` (issue 315).
     *
     * Grinden är `ContainerPolicy::update`, samma pinne som namnet och
     * ikonen. `back()` med statuskoden `container-currencies-updated` —
     * ytan ligger i inställningarna, och svaret ska landa där läsaren står.
     */
    Route::put('/containers/{container}/currencies', [ContainerCurrencyController::class, 'update'])
        ->name('containers.currencies.update');

    /*
     * Issue 411 · Containerns tak för versionshistoriken, se
     * App\Http\Controllers\ContainerController::updateVersioning() och
     * [[ADR-0088 Versionshistorik för items]] Riktning 1.
     *
     * **Egen rutt och inte ett fält i PATCH ovan**, av samma skäl som
     * valutan och ikonen: valet sparas DIREKT (Tonys regel 2026-11-14,
     * #1245), och formulärets osparade text ligger kvar orörd. Grinden är
     * `ContainerPolicy::delete` — bara ägarkontots egna medlemmar får röra
     * taket.
     */
    Route::patch('/containers/{container}/versioning', [ContainerController::class, 'updateVersioning'])
        ->name('containers.versioning.update');

    /*
     * Issue 62b § Beslut 4 · Raderingen. Mjuk, utan kaskad (issue 8), och bär
     * ingen bekräftelseruta på servern: `window.confirm` i
     * resources/js/pages/Containers/Edit.vue är klientens svar på "är du
     * säker". Grinden är `ContainerPolicy::delete()` — bara ägarkontots egna
     * medlemmar, aldrig ett fryst konto och aldrig en delegerad åtkomst, hur
     * hög nivå den än har.
     */
    Route::delete('/containers/{container}', [ContainerController::class, 'destroy'])
        ->name('containers.destroy');

    /*
     * Issue 159 · Containerns bild i gränssnittet, se [[ADR-0047 Containerns
     * bild]] § Beslut och App\Http\Controllers\ContainerCoverController.
     *
     * Två rutter och ingen sida: bilden kommer med containerns egen prop ur
     * App\Http\Resources\ContainerResource, och en egen läsrutt hade varit en
     * andra väg till samma svar. Den här rutten är den enda klienten —
     * `/api` får ingen bildyta, eftersom webben är den enda klienten och
     * actionen bakom (SetContainerCover) redan är byggd och prövad i 158.
     *
     * **`throttle:uploads` på POST:en** — samma begränsare som
     * itemuppladdningen och `/api` använder
     * (App\Providers\AppServiceProvider::configureUploadRateLimiting()), och
     * den är nycklad på användaren och inte på rutten, så webben och API:et
     * delar tak (issue 60 § Beslut 1).
     *
     * Båda svarar `back()` med en flash-kod, och ett kvot-, storleks- eller
     * slagfel blir ett fältfel på `file` — aldrig en JSON-kropp (issue 60
     * § Beslut 5).
     *
     * Ingen `scopeBindings()`: rutterna har bara ett rutt-parameter, som
     * containerrutterna ovan.
     */
    Route::post('/containers/{container}/cover', [ContainerCoverController::class, 'store'])
        ->middleware('throttle:uploads')
        ->name('containers.cover.store');

    Route::delete('/containers/{container}/cover', [ContainerCoverController::class, 'destroy'])
        ->name('containers.cover.destroy');

    /*
     * Issue 682 · Fokuspunkten på containerns bild, se [[ADR-0047 Containerns
     * bild]] och App\Http\Controllers\ContainerCoverController::focus().
     *
     * **PATCH, för det är samma bilds visning som skrivs om.** Kroppen bär
     * punkten (`x`, `y` i procent) och ingenting annat av resursen, och en
     * POST hade sagt "skapa" om en egenskap som redan finns. Sökvägen ligger
     * under bilden — `/cover/focus` — för punkten hör till bilden och inte
     * till containern som helhet.
     *
     * **Ingen `throttle`.** Skrivningen rör containerns egen rad och kostar
     * ingenting någon annan kan råka ut för; att hamra den är att sätta sin
     * egen punkt om och om igen.
     *
     * **`/api` får ingen**, av samma skäl som de två bildrutterna ovan:
     * webben är den enda klienten, och `focus` i `cover`-proppen bär
     * läsningen (App\Http\Resources\ContainerResource::cover()).
     *
     * Ingen `scopeBindings()`: rutten har bara ett rutt-parameter, som
     * grannarna.
     */
    Route::patch('/containers/{container}/cover/focus', [ContainerCoverController::class, 'focus'])
        ->name('containers.cover.focus');

    /*
     * Issue 65b § Beslut 1 och 2 · Containerns kalenderlänk, se
     * App\Http\Controllers\CalendarFeedController.
     *
     * **Feeden bor i containern och inte i inställningarna.** Den visar containerns
     * uppgifter — för den inloggade användaren, för feeden visar bara det hon
     * får se — och den som ska skapa en ny är redan i containern. Sidan får en rad
     * i resources/js/layouts/containerSections.js.
     *
     * **`scopeBindings()` på raderingen**, som varje annan nästlad
     * containerrutt: `{calendar_feed}` binds genom
     * App\Models\Container::calendarFeeds(), så en ULID från en annan container
     * löser aldrig upp här (36a § Beslut 3).
     *
     * **Sökvägen `/kalender/{token}.ics` rörs inte** — den ligger längre ner i
     * den här filen och ägs av App\Http\Controllers\
     * CalendarFeedDownloadController. Den är ett kontrakt i någons
     * kalenderapp (36a § Beslut 6); det som byggs här är ytan som SKAPAR och
     * ÅTERKALLAR tokenet.
     *
     * Grinden är `view` på alla tre — samma som `/api`, se kontrollerns
     * docblock. Ingen ny FormRequest: POST har ingen kropp.
     */
    Route::get('/containers/{container}/calendar', [CalendarFeedController::class, 'index'])
        ->name('containers.calendar');

    Route::post('/containers/{container}/calendar', [CalendarFeedController::class, 'store'])
        ->name('containers.calendar.store');

    Route::delete('/containers/{container}/calendar/{calendar_feed}', [CalendarFeedController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.calendar.destroy');

    /*
     * Issue 55a · Delningsytan — deltagarlistan och förvaltningen av
     * åtkomsterna, se App\Http\Controllers\ContainerSharingController och
     * App\Http\Controllers\ContainerAccessController.
     *
     * EN rutt för sidan och TVÅ för skrivningarna (Beslut 1). Sidan är en
     * GET som renderar; nivån och återkallandet är de enda skrivningarna.
     *
     * **Ingen POST.** Webben beviljar aldrig en åtkomst direkt (Beslut 2):
     * `POST /api/containers/{container}/accesses` tar en mottagar-ULID, och
     * vägen från en e-postadress till en ULID är ett uppslag "har adressen
     * ett konto?" — en kontoenumerering, precis den sortens yta
     * [[ADR-0017 Missbruksvektorer]] finns till för att inte bygga av
     * slarv. All ny delning i webben går genom en inbjudan, som fungerar
     * både för den som har konto och den som inte har, och som ger samma
     * `container_access`-rad. Inbjudningsytan är 55b.
     *
     * **`scopeBindings()` på de två skrivningarna**, av exakt samma skäl som
     * `routes/api.php` gör det på gruppen där (issue 9b § Beslut 1): utan det
     * löser `{access}` upp en ULID ur vilken container som helst, och en
     * åtkomst i container B går att återkalla via container A:s rutt. Här sätts det per
     * rutt i stället för på gruppen — de övriga containerrutterna ovan har
     * bara ett rutt-parameter var, och en grupp hade flyttat dem också.
     *
     * `{container}` och `{access}` binds båda på ULID via `#[RouteKey('ulid')]`
     * på App\Models\Container respektive App\Models\ContainerAccess.
     *
     * De två skrivningarna svarar `back()` med en flash-kod — mönstret från
     * issue 51 § Beslut 5, `status` och ingenting annat. Texten formuleras på
     * servern ur lang/{locale}/ui.php som all annan text i M10.
     */
    Route::get('/containers/{container}/sharing', [ContainerSharingController::class, 'show'])
        ->name('containers.sharing');

    // Issue 450 · tvåfaktorkravet på containern, sparat direkt (ADR-0092).
    Route::patch('/containers/{container}/sharing/require-two-factor', [ContainerSharingController::class, 'updateRequireTwoFactor'])
        ->name('containers.sharing.require-two-factor');

    Route::patch('/containers/{container}/accesses/{access}', [ContainerAccessController::class, 'update'])
        ->scopeBindings()
        ->name('containers.accesses.update');

    // Issue 408 · ägarens tak för medlemmens agenter, sparat direkt.
    Route::patch('/containers/{container}/accesses/{access}/agent-level', [ContainerAccessController::class, 'agentLevel'])
        ->scopeBindings()
        ->name('containers.accesses.agent-level');

    // Issue 408 · avsnittet *Agents* i containerns inställningar. Pro hos
    // både användaren och ägarkontot och `mcp.enabled` krävs, annars 404.
    //
    // Issue 1483 · avsnittet har en egen sida sedan dess, med en egen rad i
    // containerns inställningsmeny — samma mönster som kontots
    // `/settings/agents`. Sidan svarar 404 när `section()` är `null`, så en
    // menyrad som inte ritas och en adress som inte finns säger samma sak.
    Route::get('/containers/{container}/agents', [ContainerAgentController::class, 'index'])
        ->name('containers.agents');

    // [[ADR-0100 Agentregler]] · containerns regler, bara ägarkontots medlem.
    Route::put('/containers/{container}/agent-rules', [ContainerAgentController::class, 'rules'])
        ->name('containers.agent-rules');

    Route::put('/containers/{container}/agents/{agent}', [ContainerAgentController::class, 'update'])
        ->name('containers.agents.update');

    Route::delete('/containers/{container}/agents/{agent}', [ContainerAgentController::class, 'destroy'])
        ->name('containers.agents.destroy');

    // Issue 1529 (M75): mottagaren lämnar containern själv.
    Route::post('/containers/{container}/leave', [ContainerLeaveController::class, 'store'])
        ->name('containers.leave');

    Route::delete('/containers/{container}/accesses/{access}', [ContainerAccessController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.accesses.destroy');

    /*
     * Issue 55b · Inbjudningarna — vägen in, se
     * App\Http\Controllers\ContainerInvitationController och
     * App\Http\Controllers\InvitationResponseController.
     *
     * Fyra av de sex rutterna ligger i den här gruppen (Beslut 1): de två
     * skrivningarna mot containern, och mottagarens accept och avvisande.
     * Issue 430 lade den tredje skrivningen mot containern här — ändringen av
     * nivån på en väntande inbjudan.
     *
     * `{invitation}` nästlas under `{container}` med `->scopeBindings()`, av
     * exakt samma skäl som routes/api.php gör det (issue 9b § Beslut 1) — utan
     * det går en inbjudan i container B att dra tillbaka via container A:s rutt, och
     * acceptensen är en behörighet. `{invitation}` binds på ULID via
     * `#[RouteKey('ulid')]` på App\Models\Invitation.
     *
     * `manageAccess()` avgör alla tre, som i `/api` (issue 10a § Beslut 10):
     * att bjuda in ÄR att hantera åtkomster, och en pending inbjudan är en
     * åtkomst med fördröjning — regel 4:s undantag för återkallandet gäller en
     * BEFINTLIG relation och inte den här.
     *
     * Alla svarar `back()` med en flash-kod (issue 51 § Beslut 5) och ett
     * domänfel som ett formulärfel, aldrig som en JSON-kropp — samma mönster
     * som 55a:s två skrivningar.
     */
    Route::post('/containers/{container}/invitations', [ContainerInvitationController::class, 'store'])
        ->name('containers.invitations.store');

    // Issue 430 · nivån på en inbjudan som ännu inte besvarats. Samma grind
    // (`manageAccess()`), samma nästling och samma svar som de två andra
    // skrivningarna; adressen och omfånget går inte att ändra.
    Route::patch('/containers/{container}/invitations/{invitation}', [ContainerInvitationController::class, 'update'])
        ->scopeBindings()
        ->name('containers.invitations.update');

    Route::delete('/containers/{container}/invitations/{invitation}', [ContainerInvitationController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.invitations.destroy');

    Route::post('/invitations/accept', [InvitationResponseController::class, 'accept'])
        ->name('invitations.accept');

    Route::post('/invitations/reject', [InvitationResponseController::class, 'reject'])
        ->name('invitations.reject');

    /*
     * Issue 131 · Svar på en inbjudan ur listan, se
     * App\Http\Controllers\InvitationResponseController § acceptPending och
     * `GET /invitations` utan token.
     *
     * **ULID:n i sökvägen i stället för tokenet i kroppen.** Den som svarar
     * här kom från listan och har inget token — hon hittade inbjudan på sin
     * VERIFIERADE adress, och adressen är hela beviset
     * (App\Support\Invitation\PendingInvitation). `{invitation}` binds på
     * `ulid` via #[RouteKey('ulid')] på App\Models\Invitation, så ett okänt
     * ulid blir 404 redan i uppslaget.
     *
     * **Ingen `scopeBindings()` och ingen grind**, av samma skäl som
     * ägarbytets mottagarrutter: urvalet — är raden hennes, obesvarad och
     * giltig — prövas i kontrollern, och en rad som inte pekar på henne ger
     * 404 och aldrig 403. Att auktorisera mot raden vore att svara olika på
     * "finns inte" och "är inte din", och det svaret bekräftar att raden
     * finns.
     *
     * Namnen får `.pending` och inte ett eget ord: de två rutterna gör samma
     * sak som `invitations.accept` och `invitations.reject` ovan, med ett
     * annat uppslag, och ett namn som ljög om det hade varit värre än en
     * olikhet.
     */
    Route::post('/invitations/{invitation:ulid}/accept', [InvitationResponseController::class, 'acceptPending'])
        ->name('invitations.accept.pending');

    Route::post('/invitations/{invitation:ulid}/reject', [InvitationResponseController::class, 'rejectPending'])
        ->name('invitations.reject.pending');

    /*
     * Issue 67b · Ägarbytet — avsändarens sida i containern och mottagarens
     * inkorg, se App\Http\Controllers\OwnershipTransferController.
     *
     * **Två nivåer, och det är hela skillnaden mot inbjudningarna.** De tre
     * första rutterna ligger UNDER containern: avsändaren står i den. Mottagarens
     * tre ligger på TOPPNIVÅ, för hon har inte containern ännu — den är inte
     * hennes att navigera i, och en sida under `{container}` hade krävt att
     * hon först fick den.
     *
     * **Ingen `{token}`, ingen session och ingen mellanlandning.** 55b löser
     * inbjudan med ett token i en URL som läggs i sessionen och glöms
     * (InvitationResponseController § Beslut 2). Här finns ingen motsvarande
     * rutt med flit: en inbjudan ger läsrätt till en container, ett ägarbyte
     * överlåter hela containern, och en bärartoken i ett mejl till en overifierad
     * adress vore en kapabilitet att ta emot någon annans container. Mejlet
     * (App\Notifications\OwnershipTransferNotification) pekar på den statiska
     * sökvägen `/transfers`, och mottagaren hittar sin begäran på identitet —
     * sitt konto, eller sin verifierade adress — prövad i kontrollern.
     *
     * **`scopeBindings()` på den nästlade skrivningen**, av exakt samma skäl
     * som varje annan nästlad containerrutt i filen (issue 9b § Beslut 1):
     * `{transfer}` löses genom App\Models\Container::transfers(), så en
     * transfer-ULID från en annan container blir 404 i stället för tillbakadragen.
     * `{container}` och `{transfer}` binds båda på ULID via #[RouteKey('ulid')]
     * på App\Models\Container respektive App\Models\OwnershipTransfer.
     *
     * De tre mottagarrutterna har **ingen scopeBindings och ingen grind**:
     * urvalet — vilka rader som ÄR den inloggade användarens — prövas i
     * kontrollern, och en rad som inte pekar på henne ger 404, aldrig 403
     * (Beslut 8). Att auktorisera mot raden vore att svara olika på "finns
     * inte" och "är inte din", och det svaret bekräftar att raden finns.
     *
     * **Ingen ny FormRequest** (omfångsrutan): StoreOwnershipTransferRequest
     * och AcceptOwnershipTransferRequest delas rakt av med `/api`, inklusive
     * `prohibits` mellan de två mottagarvägarna och de två tillåtna nivåerna i
     * `retain_access_level`. Den senare har olika regler beroende på om raden
     * bär `to_account_id` eller `to_email`, och den logiken är dess.
     *
     * Skrivningarna svarar med en omdirigering och en flash-kod — mönstret
     * från issue 51 § Beslut 5, `status` och ingenting annat — och ett
     * domänfel blir ett formulärfel, aldrig en JSON-kropp (Beslut 9).
     *
     * Sidan får en egen rad i resources/js/layouts/containerSections.js,
     * SIST: ett ägarbyte är inte något man gör ofta.
     */
    Route::get('/containers/{container}/transfer', [OwnershipTransferController::class, 'show'])
        ->name('containers.transfer');

    Route::post('/containers/{container}/transfer', [OwnershipTransferController::class, 'store'])
        ->name('containers.transfer.store');

    Route::delete('/containers/{container}/transfer/{transfer}', [OwnershipTransferController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.transfer.destroy');

    Route::get('/transfers', [OwnershipTransferController::class, 'incoming'])
        ->name('transfers.index');

    Route::post('/transfers/{transfer}/accept', [OwnershipTransferController::class, 'accept'])
        ->name('transfers.accept');

    Route::post('/transfers/{transfer}/reject', [OwnershipTransferController::class, 'reject'])
        ->name('transfers.reject');

    /*
     * Issue 67c · Exporten — knappen, väntan, nedladdningen och de sju
     * dagarna, se App\Http\Controllers\ExportController.
     *
     * **Två rutter och en sida** (Beslut 1). Listan är en GET, beställningen
     * en POST utan kropp, och båda grindas av `view` på containern — ingen
     * ExportPolicy, ingen ny policymetod och ingen plangrind. Exporten är fri
     * på alla nivåer med flit: den som får läsa containern får ta ut den, för en
     * export bär exakt det innehåll en view-innehavare redan kan hämta bilaga
     * för bilaga ([[Planer och kvoter]] § Gränserna i MVP, [[ADR-0014
     * Prismodell]]).
     *
     * **Nedladdningen har ingen rutt här.** Den går till den befintliga
     * `/exports/{export}/download` (41b) — ingen ny leveransrutt och ingen
     * kopia av App\Http\Controllers\ExportDownloadController.
     *
     * **Ingenting av `/api` byggs om.** `ExportResource` delas rakt av, och
     * `BuildContainerExport` rörs inte: jobbet packar påsen och sätter
     * `expires_at`, och den här ytan köar det och läser raden.
     *
     * Sidan får en egen rad i resources/js/layouts/containerSections.js —
     * navigationen renderas ur listan, och en yta ingen hittar är samma sak
     * som en yta som inte finns (Beslut 2).
     *
     * Beställningen svarar en omdirigering med en flash-kod — mönstret från
     * issue 51 § Beslut 5, `status` och ingenting annat — och ett domänfel
     * (`export.already_running`) blir ett formulärfel på nyckeln `export`,
     * aldrig en JSON-kropp (Beslut 4).
     */
    Route::get('/containers/{container}/export', [ExportController::class, 'index'])
        ->name('containers.export');

    Route::post('/containers/{container}/export', [ExportController::class, 'store'])
        ->name('containers.export.store');

    /*
     * Issue 1564 · Radera en export ur listan. En aktiv export tar filen med
     * sig och loggas i historiken; en utgången eller misslyckad försvinner
     * bara. Ingen papperskorg (ADR-0008 § Uppföljning 2026-09-26). Grinden är
     * `view` plus att raden är anroparens egen. `scopeBindings()` binder
     * `{export}` genom Container::exports(), så en ULID från en annan
     * container ger 404.
     */
    Route::delete('/containers/{container}/exports/{export}', [ExportController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.exports.destroy');

    /*
     * Issue 446 · PDF-pärmen på exportsidan: en POST som beställer en
     * export med `kind = binder`, se App\Http\Controllers\BinderController.
     * Grinden är `view` som för ZIP:en plus planens `pdf_binder`;
     * nedladdningen är den befintliga `/exports/{export}/download`.
     */
    Route::post('/containers/{container}/binders', [BinderController::class, 'store'])
        ->name('containers.binders.store');

    /*
     * Issue 447 · pärmen om ett enda item, beställd från itemets meny.
     * Grinden är `view` på itemet plus planens `pdf_binder`.
     * `scopeBindings()` av samma skäl som övriga `{item}`-rutter.
     */
    Route::post('/containers/{container}/items/{item}/binders', [BinderController::class, 'storeForItem'])
        ->scopeBindings()
        ->name('containers.items.binders.store');

    /*
     * Issue 56a · Kategoriträdet och tagglistan — den fria strukturen, se
     * App\Http\Controllers\CategoryController och
     * App\Http\Controllers\TagController.
     *
     * Åtta rutter, två sidor (Beslut 1). Ingenting av `/api` byggs om:
     * `StoreCategoryRequest`, `UpdateCategoryRequest`, `StoreTagRequest`,
     * `UpdateTagRequest` och resurserna delas rakt av, och läsningen och
     * skapandet går genom App\Actions\Category\ListCategories/CreateCategory
     * och App\Actions\Tag\ListTags/CreateTag — samma Actions som
     * App\Http\Controllers\Api\CategoryController och Api\TagController
     * anropar (Beslut 7).
     *
     * **`scopeBindings()` på de fyra nästlade skrivningarna**, av exakt samma
     * skäl som routes/api.php gör det (issue 11 § Beslut 1, issue 9b
     * § Beslut 1): utan det löser en kategori-ULID från en annan container upp här,
     * och en kategori i container B går att flytta eller radera via container A:s rutt.
     * En ULID från en annan container blir 404. Det sätts per rutt och inte på
     * gruppen — de övriga containerrutterna ovan har bara ett rutt-parameter
     * var, och en grupp hade flyttat dem också.
     *
     * `{container}`, `{category}` och `{tag}` binds alla på ULID via
     * `#[RouteKey('ulid')]` på App\Models\Container, Category respektive Tag.
     *
     * **Sidorna har ingen `destroy()` på containern.** Raderingen ligger på
     * containerns inställningssida sedan issue 62b § Beslut 4 — inte här, för det
     * här är kategoriernas och taggarnas yta. Itemvyn kom med issue 57a och
     * ligger i sin egen grupp ovan.
     *
     * Skrivningarna svarar `back()` med en flash-kod — mönstret från issue 51
     * § Beslut 5, `status` och ingenting annat — och ett domänfel som ett
     * formulärfel, aldrig som en JSON-kropp (Beslut 4).
     */
    Route::get('/containers/{container}/categories', [CategoryController::class, 'index'])
        ->name('containers.categories');

    Route::post('/containers/{container}/categories', [CategoryController::class, 'store'])
        ->name('containers.categories.store');

    Route::patch('/containers/{container}/categories/{category}', [CategoryController::class, 'update'])
        ->scopeBindings()
        ->name('containers.categories.update');

    Route::delete('/containers/{container}/categories/{category}', [CategoryController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.categories.destroy');

    Route::get('/containers/{container}/tags', [TagController::class, 'index'])
        ->name('containers.tags');

    Route::post('/containers/{container}/tags', [TagController::class, 'store'])
        ->name('containers.tags.store');

    Route::patch('/containers/{container}/tags/{tag}', [TagController::class, 'update'])
        ->scopeBindings()
        ->name('containers.tags.update');

    Route::delete('/containers/{container}/tags/{tag}', [TagController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.tags.destroy');

    /*
     * Issue 417 · Egna fält — webbens motstycke till `/api`:s tio rutter, se
     * App\Http\Controllers\ItemFieldController. `index`, `store`, `update`,
     * `destroy` och en PATCH för ordningen, både under containern och under
     * itemet. **Ingen sida byggs här** — avsnittet *Fields* i containerns
     * inställningar och knappen *Add field* i itemets formulär är issue 419;
     * rutterna finns så att ytorna kan byggas mot dem utan en andra
     * omgång rutter.
     *
     * Skrivningarna svarar `back()` med en flash-kod, och ett domänfel blir
     * ett formulärfel på nyckeln `field` — mönstret från issue 54 § Beslut 4
     * och App\Http\Controllers\CategoryController, aldrig en JSON-kropp
     * ([[ADR-0020 Plattformsidentitet och frontendgräns]] § Konsekvenser).
     *
     * `scopeBindings()` på de fyra nästlade skrivningarna av samma skäl som
     * kategorierna: `{field}` löses genom App\Models\Container::fields(),
     * `{ownField}` genom App\Models\Item::ownFields(), och en ULID från en
     * annan container eller ett annat item blir 404. `fields/order` ligger
     * FÖRE `fields/{field}` — annars binds "order" som en fält-ULID.
     */
    Route::get('/containers/{container}/fields', [ItemFieldController::class, 'index'])
        ->name('containers.fields');

    Route::post('/containers/{container}/fields', [ItemFieldController::class, 'store'])
        ->name('containers.fields.store');

    Route::patch('/containers/{container}/fields/order', [ItemFieldController::class, 'reorder'])
        ->name('containers.fields.order');

    Route::patch('/containers/{container}/fields/{field}', [ItemFieldController::class, 'update'])
        ->scopeBindings()
        ->name('containers.fields.update');

    Route::delete('/containers/{container}/fields/{field}', [ItemFieldController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.fields.destroy');

    Route::get('/containers/{container}/items/{item}/fields', [ItemFieldController::class, 'indexForItem'])
        ->scopeBindings()
        ->name('containers.items.fields');

    Route::post('/containers/{container}/items/{item}/fields', [ItemFieldController::class, 'storeForItem'])
        ->scopeBindings()
        ->name('containers.items.fields.store');

    Route::patch('/containers/{container}/items/{item}/fields/order', [ItemFieldController::class, 'reorderForItem'])
        ->scopeBindings()
        ->name('containers.items.fields.order');

    Route::patch('/containers/{container}/items/{item}/fields/{ownField}', [ItemFieldController::class, 'updateForItem'])
        ->scopeBindings()
        ->name('containers.items.fields.update');

    Route::delete('/containers/{container}/items/{item}/fields/{ownField}', [ItemFieldController::class, 'destroyForItem'])
        ->scopeBindings()
        ->name('containers.items.fields.destroy');

    /*
     * Issue 620 · Seriens värden i webben — panelen och dialogen, se
     * App\Http\Controllers\ItemFieldPointController och [[ADR-0115 Seriefält]]
     * § 11.
     *
     * **Samma fyra rutter som `/api`**, bredvid itemets fältrutter: listan
     * svarar JSON när panelen öppnas, och skrivningarna svarar `back()` med en
     * flash-kod. De anropar issue 618:s actions rakt av — ingen regel bor här.
     *
     * `{field}` är containerns fält ELLER itemets eget, så det binds INTE av
     * `scopeBindings()` — kontrollern slår upp det med samma mängd som
     * actionerna skriver mot. `{point}` binds genom fältet och itemet, så en
     * ULID från en annan serie blir 404. Grindarna är itemets `view` (GET) och
     * `update` (POST/PATCH/DELETE), som för itemets egna fält.
     */
    Route::get('/containers/{container}/items/{item}/fields/{field}/points', [ItemFieldPointController::class, 'index'])
        ->scopeBindings()
        ->name('containers.items.fields.points');

    Route::post('/containers/{container}/items/{item}/fields/{field}/points', [ItemFieldPointController::class, 'store'])
        ->scopeBindings()
        ->name('containers.items.fields.points.store');

    Route::patch('/containers/{container}/items/{item}/fields/{field}/points/{point}', [ItemFieldPointController::class, 'update'])
        ->scopeBindings()
        ->name('containers.items.fields.points.update');

    Route::delete('/containers/{container}/items/{item}/fields/{field}/points/{point}', [ItemFieldPointController::class, 'destroy'])
        ->scopeBindings()
        ->name('containers.items.fields.points.destroy');

    /*
     * Issue 116 · Containerns historikflik, se App\Http\Controllers\
     * ContainerHistoryController och [[ADR-0043 Tre loggar]] § Händelseloggen.
     *
     * **En egen sida på en egen rutt, som de andra flikarna i
     * `containerTabs`.** Översikten, items och inställningssidan har var sin
     * adress (issue 89, 57a och 54); historiken är containerns fjärde flik och
     * hade varit den enda utan. Fliken fyller den plats issue 101 lämnade tom
     * med flit — därför att historiken inte rittades ännu — och raden ligger i
     * resources/js/layouts/containerSections.js som varje annan sektion.
     *
     * **Containern OCH dess items i samma lista.** Containerns egna rader och
     * raderna för det som hänger på den möts här; det är samma läsyta som
     * `GET /api/containers/{container}/audit-log` svarar med, och samma
     * läsregel (issue 108) — en gäst ser sina egna rader och ägaren allas. Att
     * lägga historiken på itemnivå hade delat en regel i två ytor.
     *
     * `{container}` binds på ULID via #[RouteKey('ulid')] på
     * App\Models\Container, som överallt annars. Ingen `scopeBindings()`
     * behövs: rutten bär bara containern.
     */
    Route::get('/containers/{container}/history', [ContainerHistoryController::class, 'index'])
        ->name('containers.history');

    /*
     * Issue 174 · Containerns uppgiftsflik, se App\Http\Controllers\
     * ContainerTaskController och [[ADR-0050 Desktopdesignen]] § 4 och 16.
     *
     * **En egen sida på en egen rutt, som de andra flikarna i
     * `containerTabs`.** Tavlan är containerns uppgifter avgränsade till
     * containern — `/tasks` är kvar för hela listan över alla containrar —
     * och fliken ligger i resources/js/layouts/containerSections.js på
     * platsen ADR-0050 § 4 anger: efter items, före historiken. *Dokument*
     * och *Kostnader* hoppas över så länge de inte finns (175 och 178).
     *
     * **Rutten är invokable** (`__invoke`, Beslut 1): fliken har en enda
     * metod, och en `index()` hade varit ett namn utan en syster att skilja
     * sig från.
     *
     * **Ingen `scopeBindings()`.** Rutten bär bara containern, precis som
     * historiken; itemet och schemat ligger i raderna, inte i adressen.
     *
     * `{container}` binds på ULID via #[RouteKey('ulid')] på
     * App\Models\Container, som överallt annars.
     */
    Route::get('/containers/{container}/tasks', ContainerTaskController::class)
        ->name('containers.tasks');

    /*
     * Issue 175 · Containerns kostnadsflik, se App\Http\Controllers\
     * ContainerCostController och [[ADR-0050 Desktopdesignen]] § 9.
     *
     * **En egen sida på en egen rutt, som de andra flikarna i
     * `containerTabs`.** Fliken ligger i resources/js/layouts/
     * containerSections.js på platsen ADR-0050 § 4 anger — efter uppgifterna,
     * före historiken — och den fyller *Kostnader* i den uppräkning som 174
     * sköt på framtiden. *Dokument* väntar fortfarande (178).
     *
     * **Rutten tar ingen parameter.** Den fria delen av kostnaderna är den
     * fasta summeringen och raderna: ingen period, inget filter och ingen
     * gruppering att byta ([[ADR-0038 Gränsen för Pro i kostnaderna]]
     * § Beslut). En period i querysträngen är därför ett värde ingen läser —
     * den parametriserade rapporten ligger kvar i
     * `GET /api/containers/{container}/costs`, med sin grind orörd, och
     * Pro-delen av den här ytan är issue 176.
     *
     * **Rutten är invokable** (`__invoke`, Beslut 1): fliken har en enda
     * metod, som uppgiftsfliken.
     *
     * **Ingen `scopeBindings()`.** Rutten bär bara containern; itemet ligger
     * i raderna och i länkarna, inte i adressen.
     *
     * `{container}` binds på ULID via #[RouteKey('ulid')] på
     * App\Models\Container, som överallt annars.
     */
    Route::get('/containers/{container}/costs', ContainerCostController::class)
        ->name('containers.costs');

    /*
     * Issue 178 · Containerns dokumentflik, se
     * App\Http\Controllers\ContainerDocumentController och
     * [[ADR-0050 Desktopdesignen]] § 12–15.
     *
     * **En egen sida på en egen rutt, som de andra flikarna i
     * `containerTabs`.** Fliken ligger i resources/js/layouts/
     * containerSections.js på platsen ADR-0050 § 4 anger — efter items, före
     * uppgifterna — och den fyller *Dokument* i den uppräkning som 174 och 175
     * sköt på framtiden.
     *
     * **Filtren står i querysträngen och ingen sidstorlek följer med.** `kind`,
     * `item`, `uploader`, `from`, `to` och `sort` läses av kontrollern — en
     * handredigerad adress ger listan och inte ett fel — och `?page=` räknas av
     * ramverket. `?view=grid` är däremot INGEN parameter här: läget mellan lista
     * och rutnät är en klientfråga om hur raderna ritas, och servern äger bara
     * det som ändrar svaret.
     *
     * **Rutten är invokable** (`__invoke`, Beslut 1): fliken har en enda metod,
     * som de andra containertabbarna.
     *
     * **Ingen `scopeBindings()`.** Rutten bär bara containern; itemet ligger i
     * raderna och i länkarna, inte i adressen.
     *
     * `{container}` binds på ULID via #[RouteKey('ulid')] på
     * App\Models\Container, som överallt annars.
     */
    Route::get('/containers/{container}/documents', ContainerDocumentController::class)
        ->name('containers.documents');

    /*
     * Issue 62a · Containerns papperskorg — det mjukraderade innehållet,
     * den återstående tiden och återställningen, se
     * App\Http\Controllers\TrashController.
     *
     * Två rutter (Beslut 1), samma form som `/api`: LISTAN är en GET, och
     * återställningen tar `type` och `ulid` i KROPPEN och inte i URL:en,
     * eftersom fyra typer delar en lista (issue 20a § Beslut 1). En rutt per
     * typ hade blivit fyra rutter mot samma skrivning.
     *
     * **Ingen `scopeBindings()`.** Rutterna bär bara `{container}`: ULID:n
     * som ska återställas ligger i kroppen och `RestoreRequest` bevisar att
     * den finns i DEN HÄR containern — en ULID ur en annan container är ett
     * valideringsfel. Att flytta den till URL:en hade gett `scopeBindings()`
     * något att binda, men också fyra rutter och en andra form än `/api`:s.
     *
     * **Ingen DELETE och ingen tömning.** Gallringen är schemalagd (20b) och
     * lever vid sidan av den här ytan i båda ändar. Papperskorgen för raderade
     * CONTAINERS är 62b och ligger på toppnivå — se den egna gruppen nedan.
     *
     * Återställningen svarar `back()` med en flash-kod — mönstret från issue
     * 51 § Beslut 5, `status` och ingenting annat — och ett domänfel som ett
     * formulärfel, aldrig som en JSON-kropp (Beslut 7).
     */
    Route::get('/containers/{container}/trash', [TrashController::class, 'index'])
        ->name('containers.trash');

    Route::post('/containers/{container}/trash/restore', [TrashController::class, 'restore'])
        ->name('containers.trash.restore');

    Route::delete('/containers/{container}/trash', [TrashController::class, 'destroy'])
        ->name('containers.trash.empty');

    /*
     * M39 · issue 319 — den samlade papperskorgen, se
     * App\Http\Controllers\TrashOverviewController och
     * [[ADR-0065 Den samlade papperskorgen]] § 2–9.
     *
     * Två rutter, samma form som de två befintliga papperskorgarna: LISTAN är
     * en GET med filtret i querysträngen (`?q=…&type=…`), och
     * återställningen tar `type` och `ulid` i KROPPEN eftersom tre slag delar
     * en lista. `type` i kroppen är radens slag; `type` i querysträngen är
     * filtret. De två krockar inte: `RestoreAnyRequest` läser kroppen och
     * kontrollern läser querysträngen för att kunna leda tillbaka till samma
     * vy.
     *
     * **En rutt per slag hade gett tre rutter mot samma skrivning**, och
     * `POST /trash/containers/restore` står kvar oförändrad för `/api`-paret
     * och för äldre klienter. Den nya återställningen prövar samma grindar
     * som de befintliga — se TrashOverviewController.
     *
     * `GET /trash/containers` ligger kvar i 62b-gruppen nedanför och leder
     * sedan issue 319 vidare hit med containerväxeln förvald (§ 9).
     */
    Route::get('/trash', [TrashOverviewController::class, 'index'])
        ->name('trash.index');

    Route::post('/trash/restore', [TrashOverviewController::class, 'restore'])
        ->name('trash.restore');

    Route::delete('/trash', [TrashOverviewController::class, 'destroy'])
        ->name('trash.empty');

    /*
     * Issue 406 § 3 · Hela tillfället av agentraderingar i ett svep, se
     * App\Http\Controllers\TrashController::restoreBatch och [[ADR-0087
     * MCP-server för agenter]] Riktning 8. Batchens ULID ligger i kroppen som
     * `ulid` i de andra återställningarna: den kommer ur en rad i listan, inte
     * ur adressen. Rutten bor hos TrashController och inte hos den samlade
     * papperskorgens kontroller, eftersom det är papperskorgens
     * återställningsgrind som prövas per rad.
     */
    Route::post('/trash/batches/restore', [TrashController::class, 'restoreBatch'])
        ->name('trash.batch.restore');

    /*
     * Issue 62b § Beslut 1, 2 och 3 · Papperskorgen för raderade CONTAINERS,
     * se App\Http\Controllers\ContainerTrashController.
     *
     * Sedan issue 319 är LISTAN en omdirigering till `/trash?type=container`
     * ([[ADR-0065 Den samlade papperskorgen]] § 9); återställningen nedan
     * står oförändrad och svarar fortfarande på samma adress.
     *
     * Två rutter (Beslut 1), samma form som `/api` (issue 20c § Beslut 1):
     * LISTAN är en GET, och återställningen tar ULID:en i KROPPEN och inte i
     * URL:en. Skälet är bindande — en raderad container löses inte upp av
     * ruttbindningen, för `{container}` ser bara levande rader. Att nästla
     * rutterna under en container som inte finns går alltså inte, och därför ligger
     * de på TOPPNIVÅ.
     *
     * **Ingen `scopeBindings()`** och ingen `{container}`-parameter: det finns
     * ingenting att scope-binda mot. `RestoreContainerRequest` bevisar att
     * ULID:en finns i `container`-tabellen OCH är mjukraderad — en ULID ur en
     * annan användares konto passerar valideringen men faller på grinden, som
     * prövar `ContainerPolicy::delete()` mot radens ägarkonto.
     *
     * **På toppnivå även i NAVIGERINGEN**: `/trash/containers` nås ur
     * containerlistan (Beslut 8), inte ur containerns egen navigation — den som står i
     * en raderad container har ingen container att navigera i. Länken på `/containers`
     * är alltid synlig och räknar ingenting: en räknare hade varit en fråga
     * per sidladdning.
     *
     * Återställningen svarar en omdirigering med en flash-kod — mönstret från
     * issue 51 § Beslut 5, `status` och ingenting annat — och raderingen
     * `container-trashed` på samma sätt, mot containerlistan.
     */
    Route::get('/trash/containers', [ContainerTrashController::class, 'index'])
        ->name('trash.containers');

    Route::post('/trash/containers/restore', [ContainerTrashController::class, 'restore'])
        ->name('trash.containers.restore');
});

/*
 * Issue 145 · Personraderingen — länken i mejlet, se
 * App\Http\Controllers\Settings\UserDeletionController::confirm() och
 * ::destroy(), [[M22 Redo för testare]] § 145 och [[ADR-0045 Radering av
 * konto och person]] § Uppföljning 2026-09-28.
 *
 * **Utanför `auth`-gruppen, och det är rättelsen av bugg #577.** Tokenet är
 * beviset: den som når brevlådan får genomföra raderingen, vare sig hon är
 * inloggad, är inloggad som någon annan, eller öppnar länken på en annan
 * enhet (ADR-0045 § Uppföljning 2026-09-28, beslut 1). Låg de kvar bakom
 * `auth` möttes en testare som öppnade mejlet i sin mejlklients inbyggda
 * webbläsare av /login, och loggade hon in med en magic link i ännu en
 * webbläsare tappades `url.intended` och raderingen kördes aldrig.
 *
 * **Rutterna stannar i `web`.** Sessionen behövs: CSRF-skyddet på POST:en
 * hänger på den, och kvittot efter en genomförd radering ligger i flash.
 * Formuläret på bekräftelsesidan postar till POST:en, och GET:en är den enda
 * väg som leder dit — det är den som ger en gäst en CSRF-skyddad sida att
 * utgå ifrån.
 *
 * **Två rutter, för en GET får inte radera.** GET:en renderar vad en radering
 * skulle göra och en knapp; POST:en raderar. En mejlskanner som
 * förhandshämtar länkar gör en GET, och en GET som raderade hade låtit en
 * skanner radera ett konto (beslut 2). Samma form som
 * `notifications.unsubscribe.confirm` och `notifications.unsubscribe`.
 *
 * **Spärrarna prövas igen på POST:en**, av App\Actions\User\DeleteUser — en
 * spärr som uppstått mellan begäran och länken stoppar raderingen, och svaret
 * blir tillbaka till GET-sidan för samma token med `user-deletion-blocked`
 * (beslut 3).
 *
 * **Ingen takgräns på någon av dem.** Tokenet är 64 tecken ur ett
 * 62-teckensalfabet och går inte att gissa; en begränsare hade fällt den som
 * klickar en gammal länk två gånger, och hade dessutom lagt en räknare på en
 * yta en gäst når. Samma resonemang som för /settings/profile/email/{token}
 * och magic link-inlösen.
 */
Route::get('/settings/delete-user/{token}', [UserDeletionController::class, 'confirm'])
    ->name('settings.delete-user.confirm');

Route::post('/settings/delete-user/{token}', [UserDeletionController::class, 'destroy'])
    ->name('settings.delete-user.destroy');

/*
 * Issue 2837 · Sidan efter raderingen. Utanför `auth`: den raderade är en gäst.
 * Utan underlag i sessionen går man vidare till `/`.
 */
Route::get('/account-deleted', [UserDeletionController::class, 'deleted'])
    ->name('account-deleted');

/*
 * Issue 55b § Beslut 1 och 2 · Mejlets landningssida, och den ENDA ytan i M10
 * där en utloggad besökare ska mötas av något annat än inloggningssidan.
 * Rutterna ligger därför medvetet UTANFÖR `auth`-gruppen — också den som
 * renderar, för en gäst ska se vad inbjudan gäller och sedan logga in eller
 * skapa konto.
 *
 * `GET /invitations/{token}` renderar INGENTING: den lägger tokenet i
 * sessionen och omdirigerar till `/invitations` (Beslut 2). Ett token i en URL
 * hamnar i webbläsarhistoriken, i `Referer` och i varje åtkomstlogg på vägen —
 * mejlets länk kan inte undvika det, men sidan behöver inte behålla det. Ingen
 * `throttle`: tokenet är 64 tecken ur `random_bytes()`, och entropin ÄR
 * skyddet, samma avvägning som App\Support\Auth\MagicLinkBroker § Beslut 4 gör
 * för mejllänken.
 *
 * Ingen `where()`-begränsning på `{token}`: formen kontrolleras i
 * App\Http\Controllers\InvitationResponseController::open() i stället, av ett
 * skäl som står där — en GET på `/invitations/accept` matchar den här rutten,
 * och den får inte skriva över en inbjudan sessionen redan bär.
 *
 * **`/invitations` renderar två olika sidor sedan issue 131.** Ligger ett
 * token i sessionen gäller allt ovan oförändrat; ligger inget där visar
 * App\Http\Controllers\InvitationResponseController::waiting() i stället
 * användarens väntande inbjudningar, uppslagna på hennes verifierade adress.
 * Rutten ligger kvar utanför `auth`-gruppen: en utloggad besökare ska mötas av
 * det neutrala beskedet och inte av inloggningssidan, och en inloggad når
 * listan utan att gå via ett mejl.
 */
Route::get('/invitations', [InvitationResponseController::class, 'show'])
    ->name('invitations.show');

Route::get('/invitations/{token}', [InvitationResponseController::class, 'open'])
    ->name('invitations.open');

/*
 * M119 · Länken i mejlet till en betrodd kontakt (issue 588 · GitHub #2013).
 * Rutten ligger utanför `auth` med flit och renderar ingenting: den lägger
 * tokenet i sessionen och omdirigerar till `/trusted-contacts/invitations`,
 * som kräver inloggning. Ligger den inloggade sidan bakom `auth` utan den här
 * rutten hade en utloggad mottagare mötts av inloggningssidan innan tokenet
 * hunnit sparas — samma skäl och samma form som `/invitations/{token}` ovan.
 *
 * Ingen takgräns: tokenet är 64 tecken ur ett 62-teckensalfabet och går inte
 * att gissa, och en begränsare hade fällt den som klickar en gammal länk två
 * gånger.
 */
Route::get('/trusted-contacts/invitations/{token}', [TrustedContactController::class, 'open'])
    ->name('trusted-contacts.invitations.open');

/*
 * M119 · Mejlets beslutsväg för en betrodd kontakt (issue 589 · GitHub #2014).
 * Se App\Http\Controllers\TrustedContactDecisionController och
 * [[ADR-0112 Konto efter dödsfall]] § 3.
 *
 * **Signerad, inte inloggad.** Den som får beskedet kanske inte är inloggad;
 * signaturen är beviset, och den gäller bara den begäran ULID:n pekar på.
 * GET ritar sidan och POST skriver svaret — en GET får aldrig skriva, samma
 * form som `/estate/{estateCase}/objection` ovan.
 */
Route::get('/trusted-contact-requests/{trustedContactRequest}/decide', [TrustedContactDecisionController::class, 'show'])
    ->middleware('signed')
    ->name('trusted-contact-requests.decide');

Route::post('/trusted-contact-requests/{trustedContactRequest}/decide', [TrustedContactDecisionController::class, 'store'])
    ->middleware('signed')
    ->name('trusted-contact-requests.decide.store');

/*
 * Issue 61a · Leveransen på filoriginet, se
 * App\Http\Controllers\FileDeliveryController och [[ADR-0019 Filleverans]]
 * § Uppföljning 2026-09-15.
 *
 * **Rutten finns bara när filoriginet finns.** Är `config('files.url')` osatt
 * registreras den inte alls, och `files.download` nedan levererar bytena själv
 * precis som förut (Beslut 2). Den är därför villkorad och inte bara
 * middleware-skyddad: en rutt som finns men aldrig får användas är en yta
 * någon till slut använder.
 *
 * **Registratorformen `Route::domain(...)->get(...)` är inte en stilfråga.**
 * De två rutterna delar metod och sökväg och skiljs bara av värdnamnet. En
 * rutt läggs i ruttabellens uppslag när den SKAPAS, så sätter man domänen
 * efteråt (`Route::get(...)->domain(...)`) ligger den kvar under samma nyckel
 * som `files.download` och skrivs tyst över av den — rutten finns då inte,
 * och felet syns först som en 404 på filoriginet. Med registratorformen är
 * domänen satt innan rutten skapas, och routern prövar de domänbundna
 * rutterna före de värdnamnsoberoende.
 *
 * Samma skäl gör att rutten inte kan registreras med appens eget värdnamn:
 * då hade den skuggat `files.download` helt.
 *
 * **`signed` är hela autentiseringen** (Beslut 1). Sessionskakan gäller appens
 * värdnamn och följer inte med hit; signaturen säger vilken fil länken gäller
 * och aldrig vem som bad om den (Beslut 4). Länken präglas av
 * `files.download` efter behörighetsprövning och lever
 * `config('files.signed_url_ttl_minutes')`.
 *
 * `{attachment}` binds på bilagans ULID via #[RouteKey('ulid')], som på
 * appdomänen.
 */
if (($filorigin = FileOrigin::host()) !== null) {
    Route::domain($filorigin)
        ->get('/files/{attachment}', FileDeliveryController::class)
        ->middleware('signed')
        ->name('files.deliver');
}

/*
 * Issue 19a · Nedladdning av bilagor, se
 * App\Http\Controllers\AttachmentDownloadController och [[ADR-0019
 * Filleverans]]. En rutt på appdomänen utanför /api (Beslut 1) — den klickas
 * i en webbläsare, behöver sessionen och lämnar inga JSON-fel. Guarden är
 * auth:sanctum (Beslut 2): samma rutt autentiserar en inloggad webbsession
 * och en Authorization: Bearer-token, så en kommande mobilapp får inte en
 * andra väg till samma bytes. `{attachment}` binds på bilagans ULID via
 * #[RouteKey('ulid')] — ingen nästling under container och item.
 *
 * Sedan issue 61a är rutten appdomänens INGÅNG till leveransen och inte
 * nödvändigtvis leverantören: är filoriginet på svarar den 302 till en
 * signerad URL på `files.deliver` i stället för att skicka bytena själv.
 */
Route::get('/files/{attachment}', AttachmentDownloadController::class)
    ->middleware('auth:sanctum')
    ->name('files.download');

/*
 * Issue 41b · Nedladdning av en färdig export, se
 * App\Http\Controllers\ExportDownloadController och [[Backlog]] M6 § 41.
 * Samma placering och middleware som /files/{attachment}, av samma skäl
 * (Beslut 1): den klickas i en webbläsare och ska inte svara med JSON-fel.
 * `{export}` binds på exportens ULID via #[RouteKey('ulid')].
 */
Route::get('/exports/{export}/download', ExportDownloadController::class)
    ->middleware('auth:sanctum')
    ->name('exports.download');

/*
 * Issue 32b · Avanmälan från en notistyp utan inloggning, se
 * App\Http\Controllers\UnsubscribeController och
 * App\Support\Notification\UnsubscribeLink. Rutterna är signerade och ligger
 * medvetet utanför `auth`-gruppen — mottagaren klickar i en mejlklient och har
 * ingen session (Beslut 1).
 *
 * CSRF är avstängt på POST:en (PreventRequestForgery): List-Unsubscribe
 * One-Click (RFC 8058) skickar en POST utan användarmedverkan och utan någon
 * session, och den signerade URL:en är hela skyddet (Beslut 1, riskklassen
 * bygger på det). `{user}` binds på `ulid`, `{type}` valideras i kontrollern.
 */
Route::get('/notifications/unsubscribe/{user}/{type}', [UnsubscribeController::class, 'confirm'])
    ->middleware('signed')
    ->name('notifications.unsubscribe.confirm');

Route::post('/notifications/unsubscribe/{user}/{type}', [UnsubscribeController::class, 'store'])
    ->middleware('signed')
    ->withoutMiddleware(PreventRequestForgery::class)
    ->name('notifications.unsubscribe');

/*
 * Issue 845 · Samma mejl på det andra språket, se
 * App\Http\Controllers\MailLanguageController och [[ADR-0133 Svenska som
 * andra språk]] § 7. Signaturen är hela skyddet och länken gäller i 30 dagar.
 *
 * **Sidan ändrar ingenting.** Sessionen, kakorna, aktivitetsstämpeln och
 * sidvisningsräknaren tas bort ur webbgruppen: var och en hade skrivit i
 * databasen av att någon läste ett mejl. `throttle:60,1` som på
 * `/drift/heartbeat`.
 */
Route::get('/emails/{notification}', MailLanguageController::class)
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
        EnsureAccountNotClosed::class,
        SetLocale::class,
        HandleInertiaRequests::class,
        UpdateLastActiveAt::class,
        CountRouteView::class,
        ThrottleWrites::class,
    ])
    ->middleware(['throttle:60,1', 'signed'])
    ->name('mail.other-language');

/*
 * Issue 400 · Bortkoppling av en agent ur mejlet, se
 * App\Http\Controllers\Mcp\DisconnectAgentController och
 * [[ADR-0087 MCP-server för agenter]] Riktning 12.
 *
 * **Utanför `auth`-gruppen med flit**, som avanmälan ovan: länken finns för
 * att en kapad session ska kunna stängas av, och den som får mejlet är inte
 * nödvändigtvis inloggad. Signaturen är hela skyddet — den gäller i sju dagar
 * och bara för den agenten, och en ändrad eller utgången URL avvisas av
 * `signed` innan någon rad rörs. `{agent}` binds på ULID via
 * #[RouteKey('ulid')] på App\Models\Agent.
 *
 * **GET visar bara bekräftelsen; POST kopplar bort.** Mejlskannrar och
 * länkförhandsvisningar hämtar länkar automatiskt, så en GET som raderade
 * hade låtit dem stänga av en legitim agent. POST:en går till samma
 * signerade URL och bär därför samma skydd; CSRF är avstängt av samma skäl
 * som på avanmälan — den som klickar i mejlet har ingen session att skicka
 * en token ur, och signaturen är hela skyddet (Beslut 1).
 */
Route::get('/agents/disconnect/{agent}', [DisconnectAgentController::class, 'confirm'])
    ->middleware('signed')
    ->name('mcp.agents.disconnect');

Route::post('/agents/disconnect/{agent}', [DisconnectAgentController::class, 'store'])
    ->middleware('signed')
    ->withoutMiddleware(PreventRequestForgery::class)
    ->name('mcp.agents.disconnect.store');

/*
 * M119 · issue 585 · Länken i mejlet som avbryter en anmälan om dödsfall, se
 * App\Http\Controllers\EstateReportCancelController och [[ADR-0112 Konto
 * efter dödsfall]] § 9.
 *
 * **Utanför `auth`-gruppen med flit:** den som får mejlet är inte
 * nödvändigtvis inloggad, och adressen i sig — en slumpad ULID — är beviset.
 * Det finns ingen annan webbdel i ärendet; det sköts annars med `estate:*`
 * över SSH.
 *
 * **GET bekräftar, POST avbryter.** Mejlskannrar och länkförhandsvisningar
 * hämtar länkar automatiskt; en GET som nollställde anmälan hade kunnat
 * avbryta en riktig anmälan innan någon hann läsa mejlet. POST:en går till
 * samma adress och samma ULID, så en använd eller okänd länk ger 404 på båda
 * metoderna.
 */
Route::get('/estate/{estateCase}/cancel', [EstateReportCancelController::class, 'confirm'])
    ->name('estate.report.cancel');

Route::post('/estate/{estateCase}/cancel', [EstateReportCancelController::class, 'store'])
    ->name('estate.report.cancel.store');

/*
 * M119 · issue 586 · Länken i mejlet vid ett bekräftat dödsfall, se
 * App\Http\Controllers\EstateObjectionController och [[ADR-0112 Konto efter
 * dödsfall]] § 9.
 *
 * **Samma form som avbrottet ovan och av samma skäl:** länken ligger utanför
 * `auth` — mottagaren är inte nödvändigtvis inloggad — och en GET får inte
 * skriva, eftersom mejlskannrar hämtar länkar automatiskt. POST:en skriver
 * `objection` i ärendet och häver ingenting själv. En länk som inte längre
 * hör till ett bekräftat konto ger 404 på båda metoderna.
 */
Route::get('/estate/{estateCase}/objection', [EstateObjectionController::class, 'confirm'])
    ->name('estate.objection');

Route::post('/estate/{estateCase}/objection', [EstateObjectionController::class, 'store'])
    ->name('estate.objection.store');

/*
 * Issue 36b · ICS-kalenderfeed, se App\Http\Controllers\CalendarFeedDownloadController,
 * App\Support\Notification\IcsDocument och [[Notiser]] § ICS-kalenderfeed.
 * Rutten ligger medvetet utanför `auth`-gruppen: kalenderklienten har varken
 * session eller cookie och hämtar i bakgrunden — tokenet i URL:en är
 * autentiseringen (Beslut 1). Sökvägen `/kalender/{token}.ics` är kontraktet
 * 36a § Beslut 6 utlovade och får inte ändras — en URL som redan ligger i
 * någons kalenderapp går inte att döpa om.
 *
 * `where('token', '[A-Za-z0-9]{64}')` gör en manipulerad URL till en 404
 * från routern, utan databasfråga. `throttle:calendar` är taket mot den som
 * gissar token i loop, se
 * App\Providers\AppServiceProvider::configureCalendarFeedRateLimiting().
 */
Route::get('/kalender/{token}.ics', CalendarFeedDownloadController::class)
    ->middleware('throttle:'.'calendar')
    ->where('token', '[A-Za-z0-9]{64}')
    ->name('calendar.feed');

/*
 * Issue 43 · Dead man's switch-ytan, se
 * App\Http\Controllers\HeartbeatController och issue 43 § Beslut 6. Rutten
 * ligger medvetet utanför `auth`-gruppen: vakten på VPS:en har varken session
 * eller cookie — den delade hemligheten i X-Drift-Token är autentiseringen
 * (Beslut 1). Kontrollern avvisar med 404 när headern saknas, är fel, eller
 * när config('drift.token') är osatt.
 *
 * `throttle:60,1` är en spärr mot den som hamrar ytan i gissningssyfte —
 * inline-formen nycklar på IP:n, vilket räcker här: den enda tänkta
 * anroparen (vakten, en gång i timmen) delar inte utgående IP med någon.
 */
Route::get('/drift/heartbeat', HeartbeatController::class)
    ->middleware('throttle:60,1');

/*
 * Issue 51 § Beslut 6 · Felsidan kräver en matchad rutt.
 *
 * `web`-middlewaregruppen hänger på rutter, inte på routerns väg för "ingen
 * träff" (ApplicationBuilder::buildRoutingCallback() registrerar
 * routes/web.php med Route::middleware('web')->group(...)). En URL som inte
 * matchar någon rutt alls når därför aldrig HandleInertiaRequests, och
 * respond()-closuren i bootstrap/app.php skulle rendera Error utan `auth` —
 * en krasch i klienten
 * (`props.auth.user` är undefined) för precis det scenario felsidan finns
 * till. Fallback-rutten ligger i samma grupp, så de delade propsen hinner
 * delas innan 404:an kastas och fångas.
 *
 * `(?!api/)` håller /api utanför: en oregistrerad /api-URL ska svara 404
 * eller 405 ur routern, precis som förut — annars skuggas
 * MethodNotAllowed-uppslaget (GET-fallbacken matchar då en POST-väg och
 * 405 blir 404, eller tvärtom) och felkodshöljets tester faller.
 */
Route::fallback(fn () => abort(404))
    ->where('fallbackPlaceholder', '(?!api/).*');
