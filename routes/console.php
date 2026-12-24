<?php

use App\Actions\LegalHold\LiftLegalHold;
use App\Actions\LegalHold\MarkLegalHoldConfidential;
use App\Actions\LegalHold\PlaceLegalHold;
use App\Actions\Notification\CreatesAgentDeletionNotifications;
use App\Console\AdvancesAccountLifecycle;
use App\Console\AggregatesUsageMetrics;
use App\Console\DeletesDeceasedAccounts;
use App\Console\DeletesDormantAccounts;
use App\Console\DeliversNotifications;
use App\Console\DeliversWebhooks;
use App\Console\EndsLapsedFamilies;
use App\Console\EnforcesDowngrades;
use App\Console\ExecutesTrustedContactRequests;
use App\Console\GeneratesDowngradeWarnings;
use App\Console\GeneratesLoanNotifications;
use App\Console\GeneratesQuotaWarnings;
use App\Console\GeneratesTaskNotifications;
use App\Console\NotifiesDormantContainers;
use App\Console\NotifiesSubscriptionRenewals;
use App\Console\ProcessesPaddleCancellations;
use App\Console\ProcessesPaddleEvents;
use App\Console\PrunesExpiredAccountChanges;
use App\Console\PrunesExpiredApiTokens;
use App\Console\PrunesExpiredMagicLinkTokens;
use App\Console\PrunesExpiredPendingRegistrations;
use App\Console\PrunesExpiredSessions;
use App\Console\PrunesHelpData;
use App\Console\PrunesHelpFeedback;
use App\Console\PrunesInAppNotifications;
use App\Console\PrunesLogs;
use App\Console\PrunesPrivacyRequests;
use App\Console\PrunesRegistrationIps;
use App\Console\PurgesExpiredExports;
use App\Console\PurgesExpiredStoredFiles;
use App\Console\PurgesExpiredTrash;
use App\Console\ReconcilesPaddleSubscriptions;
use App\Console\ReconcilesUsageCounters;
use App\Console\ReleasesUnreachableAssignees;
use App\Console\ReportsAbuseSignals;
use App\Console\ReportsHelpUsage;
use App\Console\SendsWeeklyDigest;
use App\Console\StartsDowngradeForLapsedPlans;
use App\Console\SummarizesPerformance;
use App\Console\TransfersOrphanedBilling;
use App\Console\WatchesDeliveryQueues;
use App\Models\Account;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Issue 5 · Magic link, uppföljning efter granskning av PR #34.
 * magic_link_token växer annars obegränsat — en rad per begärd länk, för
 * alltid, även efter förbrukning eller förfall. Gallringslogiken bor i
 * App\Console\PrunesExpiredMagicLinkTokens (testad direkt, se
 * tests/Feature/Auth/GallraMagicLinkTokensTest.php); det här är bara
 * schemaläggningen.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön. En closure körs i stället i samma PHP-process som
 * schemaläggningskörningen (`schedule:run`, som i sin tur triggas av en
 * riktig cron-rad hos inleed — se [[Pipeline]] för hur, rört inte här).
 */
Schedule::call(fn () => app(PrunesExpiredMagicLinkTokens::class)->handle())
    ->daily()
    ->name('prune-magic-link-tokens');

// M190 · ADR-0137 § 2: en väntande registrering lever högst en timme.
Schedule::call(fn () => app(PrunesExpiredPendingRegistrations::class)->handle())
    ->hourly()
    ->name('prune-pending-registrations');

/*
 * Issue 17b · Fysisk radering av stored_file: tar bort bytena och raden när
 * reference_count har stått på noll i 30 dagar — se
 * App\Console\PurgesExpiredStoredFiles, [[Filer och lagring]] § Radering och
 * [[ADR-0008 Soft delete och papperskorg]]. Logiken bor i en vanlig klass,
 * testad direkt i tests/Feature/Attachment/FysiskRaderingTest.php; det här
 * är bara schemaläggningen.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan.
 */
Schedule::call(fn () => app(PurgesExpiredStoredFiles::class)->handle())
    ->daily()
    ->name('purge-expired-stored-files');

/*
 * Issue 20b · Gallringen av utgånget papperskorgsinnehåll: mjukraderade rader
 * vars deleted_at passerat retentionen tas bort på riktigt — se
 * App\Console\PurgesExpiredTrash, [[ADR-0008 Soft delete och papperskorg]] §
 * Retentionstiden i MVP och config/files.php § trash_retention_days. Logiken
 * bor i en vanlig klass, testad direkt i
 * tests/Feature/Trash/GallringTest.php; det här är bara schemaläggningen.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan. Kör gärna i
 * samma nattliga fönster som purge-expired-stored-files (17b), men det finns
 * inget beroende mellan dem: bilagor som gallras i natt markerar bytes som
 * får en egen 30-dagarsfrist ändå.
 */
Schedule::call(fn () => app(PurgesExpiredTrash::class)->handle())
    ->daily()
    ->name('purge-expired-trash');

/*
 * Issue 41b · Gallringen av färdiga exportartefakter: bytena tas bort och
 * raden sätts till `expired` när retentionen passerat — se
 * App\Console\PurgesExpiredExports, config/files.php § export_retention_days
 * och [[Backlog]] M6 § 41. Jobbet tar också hand om `failed`-rader äldre än
 * retentionen och föräldralösa `.part`-filer. Logiken bor i en vanlig klass,
 * testad direkt i tests/Feature/Export/ExportNedladdningTest.php; det här är
 * bara schemaläggningen.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan. Körs i samma
 * nattliga fönster som purge-expired-stored-files (17b) och
 * purge-expired-trash (20b).
 *
 * Issue 1701 · Varje timme och inte nattligen: en kontoexport (ADR-0098 § 9)
 * har `expires_at` 24 timmar fram och bär personens uppgifter, så filen ska
 * inte ligga kvar ett dygn för länge. Gallringen går på `expires_at`, så
 * containerexportens sju dagar är oförändrade.
 */
Schedule::call(fn () => app(PurgesExpiredExports::class)->handle())
    ->hourly()
    ->name('purge-expired-exports');

/*
 * Issue 50a · Gallringen av registrerings-IP:t: account.registration_ip nollas
 * på konton äldre än fristen i config/konton.php § registration_ip_retention_days
 * — se App\Console\PrunesRegistrationIps, [[Registerförteckning]] och
 * [[ADR-0017 Missbruksvektorer]] § Konsekvenser. Jobbet nollar en kolumn, det
 * raderar aldrig ett konto; det gör delete-dormant-accounts (29b) nedan, och
 * de två jobben har ingenting med varandra att göra. Logiken bor i en vanlig
 * klass, testad direkt i tests/Feature/Missbruk/RegistreringsIpTest.php; det
 * här är bara schemaläggningen. Kör i samma nattliga fönster som de andra
 * gallringsjobben.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan.
 */
Schedule::call(fn () => app(PrunesRegistrationIps::class)->handle())
    ->daily()
    ->name('prune-registration-ips');

/*
 * Issue 1305 · Betalarbytet för utgångna åtkomster — se
 * App\Console\TransfersOrphanedBilling och [[ADR-0081 All lagrad data räknas
 * mot kvoten]] § 4. Före avstämningen, så att den inte rapporterar en drift
 * som flytten ändå rättar. `Schedule::call`, aldrig `Schedule::command`.
 */
Schedule::call(fn () => app(TransfersOrphanedBilling::class)->handle())
    ->daily()
    ->name('transfer-orphaned-billing');

/*
 * Issue 26b · Den nattliga avstämningen av usage_counter: räknar om
 * summorna, rättar det som glidit och larmar — se
 * App\Console\ReconcilesUsageCounters, [[Planer och kvoter]] § usage_counter
 * och issue 26a § Beslut 2. Logiken bor i en vanlig klass, testad direkt i
 * tests/Feature/Kvot/AvstamningTest.php; det här är bara schemaläggningen.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan. Kör i samma
 * nattliga fönster som gallringsjobben: en drift ska vara lagad innan
 * kontrollpunkterna (27a/27b) läser räknaren nästa dag.
 */
Schedule::call(fn () => app(ReconcilesUsageCounters::class)->handle())
    ->daily()
    ->name('reconcile-usage-counters');

/*
 * Issue 50b (M9) · Den nattliga missbruksrapporten: räknar fram åtta
 * mätvärden om hur gratisnivån används och skriver dem till loggen — se
 * App\Console\ReportsAbuseSignals och [[ADR-0017 Missbruksvektorer]]
 * § Mätningen. Rapporten larmar inte, spärrar ingenting och skriver ingenting
 * i databasen; den är underlag för att sätta trösklar som idag är gissningar.
 * Logiken bor i en vanlig klass, testad direkt i
 * tests/Feature/Missbruk/MissbruksrapportTest.php; det här är bara
 * schemaläggningen.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan.
 *
 * `->dailyAt('01:00')`, inte `->daily()`: avstämningen ovan (26b) körs 00:00,
 * och den här rapporten läser den räknare avstämningen just rättat. En rapport
 * som läser en räknare tio minuter innan den rättas rapporterar drift som
 * missbruk. Fönstret för de tidsbundna talen är de senaste sju dygnen
 * (config/missbruk.php § window_days) — jobbet körs varje natt, talen är
 * rullande.
 */
Schedule::call(fn () => app(ReportsAbuseSignals::class)->handle())
    ->dailyAt('01:00')
    ->name('report-abuse-signals');

/*
 * Issue 34b · Uppgiftsnotiserna: förekomster som blivit synliga eller
 * förfallit skapar en task.due/task.overdue per mottagare — se
 * App\Console\GeneratesTaskNotifications och [[Notiser]] § Kön. Logiken bor
 * i en vanlig klass, testad direkt i tests/Feature/Notis/UppgiftsnotisTest.php;
 * det här är bara schemaläggningen. Var 15:e minut, enligt tabellen i
 * [[Notiser]] § Kön.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan.
 */
Schedule::call(fn () => app(GeneratesTaskNotifications::class)->handle())
    ->everyFifteenMinutes()
    ->name('generate-task-notifications');

/*
 * Issue 2309 · M149 · Svepet över ansvariga som tappat `write` — se
 * App\Console\ReleasesUnreachableAssignees och [[ADR-0123 Ansvarig för en
 * uppgift]] § 8. De actions som tar bort någons åtkomst nollställer
 * ansvaret direkt i sin egen transaktion; det här svepet fångar det ingen
 * action ser, främst en gästrad vars `expires_at` passerats. En utgången
 * gäst kan alltså vara ansvarig i högst en timme, och under den tiden får
 * hon ingen påminnelse eftersom nivågrinden i § 7 stoppar henne.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan.
 */
Schedule::call(fn () => app(ReleasesUnreachableAssignees::class)->handle())
    ->hourly()
    ->name('release-unreachable-assignees');

/*
 * Issue 34b · Kvotvarningarna: konton som passerat 80 % eller 100 % av
 * lagringsgränsen får en notis per ägare och administratör — se
 * App\Console\GeneratesQuotaWarnings och [[Notiser]] § Kön. Logiken bor i en
 * vanlig klass, testad direkt i tests/Feature/Notis/KvotvarningTest.php; det
 * här är bara schemaläggningen. Körs efter avstämningen ovan (26b) i samma
 * nattliga fönster, så varningen bygger på ett rättat tal (Beslut 2).
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan.
 */
Schedule::call(fn () => app(GeneratesQuotaWarnings::class)->handle())
    ->daily()
    ->name('generate-quota-warnings');

/*
 * Issue 76 · Utlåningsnotiserna: öppna utlåningar vars förfallodatum närmar
 * sig skapar en loan.due per mottagare — se App\Console\GeneratesLoanNotifications
 * och [[Notiser]] § Kön. Logiken bor i en vanlig klass, testad direkt i
 * tests/Feature/Utlaning/UtlaningsnotisTest.php; det här är bara
 * schemaläggningen. Dagligen, enligt tabellen i [[Notiser]] § Kön, i samma
 * nattliga fönster som kvotvarningarna ovan.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan.
 */
Schedule::call(fn () => app(GeneratesLoanNotifications::class)->handle())
    ->daily()
    ->name('generate-loan-notifications');

/*
 * Issue 406 · Notisen `agent.deleted`: ett tillfälle är raderingar från samma
 * agent med högst 15 minuter emellan, och notisen skapas när tillfället varit
 * stängt i 15 minuter — se App\Actions\Notification\CreatesAgentDeletionNotifications
 * och [[ADR-0087 MCP-server för agenter]] Riktning 8 och 14. Logiken bor i en
 * vanlig action, testad direkt i tests/Feature/Mcp/RaderingTest.php; det här
 * är bara schemaläggningen. Varje minut, eftersom notisen ska komma så nära
 * 15-minutersgränsen som möjligt. `dedupe_key` gör omkörningar ofarliga.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — se AGENTS.md § Subprocesser i driftmiljön.
 */
Schedule::call(fn () => app(CreatesAgentDeletionNotifications::class)->handle())
    ->everyMinute()
    ->name('create-agent-deletion-notifications');

/*
 * Issue 28b · Verkställandet av nedgraderingen: konton vars frist gått ut får
 * bilagor raderade, nyast först, tills kontot ligger under gratisplanens gräns
 * och återgår till active — se App\Console\EnforcesDowngrades, [[Planer och
 * kvoter]] § Nedgradering och [[ADR-0009 Kvoter och livscykel]]. Logiken bor i
 * en vanlig klass, testad direkt i
 * tests/Feature/Kvot/NedgraderingsraderingTest.php; det här är bara
 * schemaläggningen.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan. Kör i samma
 * nattliga fönster som gallringsjobben: en nedgradering ska vara klar innan
 * kontrollpunkterna (27a/27b) läser räknaren nästa dag.
 */
Schedule::call(fn () => app(EnforcesDowngrades::class)->handle())
    ->daily()
    ->name('enforce-downgrades');

/*
 * Issue 1457 · Varningarna en månad och en vecka före steg 4, se
 * App\Console\GeneratesDowngradeWarnings och [[Planer och kvoter]]
 * § Nedgradering. Steg 1-varningen skapas av StartDowngrade; det här jobbet
 * tar de två senare tillfällena. Kör i samma nattliga fönster som
 * nedgraderingen, och efter den: ett konto vars frist passerat ägs av
 * EnforcesDowngrades och ska inte varnas igen. `dedupe_key` gör omkörningar
 * ofarliga. Logiken bor i en vanlig klass, testad direkt i
 * tests/Feature/Plan/NedgraderingsvarningTest.php.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — se AGENTS.md § Subprocesser i driftmiljön.
 */
Schedule::call(fn () => app(GeneratesDowngradeWarnings::class)->handle())
    ->daily()
    ->name('generate-downgrade-warnings');

/*
 * Issue 882 · M191: beskeden när containrar börjar vila och varningen sju
 * dagar innan en tidsbegränsad Pro tar slut, se
 * App\Console\NotifiesDormantContainers och [[ADR-0138 Vilande containrar]]
 * § 7. `Schedule::call(...)`, aldrig `Schedule::command(...)` — se
 * AGENTS.md § Subprocesser i driftmiljön.
 */
Schedule::call(fn () => app(NotifiesDormantContainers::class)->handle())
    ->daily()
    ->name('notify-dormant-containers');

/*
 * Issue 2815 · M192: mejlet minst en månad före förnyelsen, se
 * App\Console\NotifiesSubscriptionRenewals och [[ADR-0139 Betalningen genom
 * Paddle]]. Efter avstämningen mot Paddle (02:30).
 */
Schedule::call(fn () => app(NotifiesSubscriptionRenewals::class)->handle())
    ->dailyAt('04:30')
    ->name('notify-subscription-renewals');

/*
 * Issue 795 · Pro+ Familj: familjen upphör med betalarens plan. Betalare vars
 * egna plan inte längre har `family_members` över 0 får varje medlem avslutad
 * med `plan_ended`, och obesvarade inbjudningar återkallade — se
 * App\Console\EndsLapsedFamilies, [[ADR-0128 Pro+ Familj]] § Utformat av
 * Claude och [[Planer och kvoter]] § family_member. Logiken bor i en vanlig
 * klass, testad direkt i tests/Feature/Familj/FamiljUpphorTest.php; det här är
 * bara schemaläggningen.
 *
 * Körs före kontolivscykeln: en medlem vars betalare har tappat familjen ska
 * vara ute ur familjen innan livscykeln prövar om hen ska stängas. Under
 * `past_due` består familjen ändå, eftersom prenumerationen bär sin plan.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — se AGENTS.md § Subprocesser i driftmiljön.
 */
Schedule::call(fn () => app(EndsLapsedFamilies::class)->handle())
    ->daily()
    ->name('end-lapsed-families');

/*
 * Issue 29a · Kontolivscykeln: påminnelsen vid 12 månader och stängningen
 * vid 15, plus återöppningen när en medlem återvänder — se
 * App\Console\AdvancesAccountLifecycle, [[Planer och kvoter]] §
 * Kontolivscykel och [[ADR-0009 Kvoter och livscykel]]. Tidsgränserna bor i
 * config/konton.php. Logiken bor i en vanlig klass, testad direkt i
 * tests/Feature/Konto/LivscykelTest.php; det här är bara schemaläggningen.
 * Kör i samma nattliga fönster som gallrings- och nedgraderingsjobben.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan.
 */
Schedule::call(fn () => app(AdvancesAccountLifecycle::class)->handle())
    ->daily()
    ->name('advance-account-lifecycle');

/*
 * Issue 29b · Kontolivscykelns sista steg: raderingen vid 18 månader — se
 * App\Console\DeletesDormantAccounts, [[Planer och kvoter]] § Kontolivscykel
 * och [[ADR-0009 Kvoter och livscykel]]. Jobbet körs efter 29a:s steg i
 * routes/console.php — stängningen (15 månader) måste ha hunnit före
 * raderingen (18), och återöppningen ska ha fått öppna konton vars medlemmar
 * återvänt. Logiken bor i en vanlig klass, testad direkt i
 * tests/Feature/Konto/KontoraderingTest.php; det här är bara schemaläggningen.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan. Kör i samma
 * nattliga fönster som 29a och de andra jobben.
 */
Schedule::call(fn () => app(DeletesDormantAccounts::class)->handle())
    ->daily()
    ->name('delete-dormant-accounts');

/*
 * M119 · Taket efter ett bekräftat dödsfall — medlemmarna får besked tre
 * månader efter bekräftelsen och kontot raderas sex månader efter den, se
 * App\Console\DeletesDeceasedAccounts, [[ADR-0112 Konto efter dödsfall]] § 9
 * och [[Konton och åtkomst]] § Konto efter dödsfall. En rättslig spärr eller
 * en öppen invändning stoppar raderingen; båda prövas om under radlås.
 * Logiken bor i en vanlig klass, testad direkt i
 * tests/Feature/Dodsfall/DodsboetsValTest.php; det här är bara
 * schemaläggningen.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — se AGENTS.md § Subprocesser i driftmiljön. Kör i
 * samma nattliga fönster som de andra gallringsjobben.
 */
Schedule::call(fn () => app(DeletesDeceasedAccounts::class)->handle())
    ->daily()
    ->name('delete-deceased-accounts');

/*
 * Issue 34a · Leveransloopen: plockar `pending`-leveranser vars `available_at`
 * passerats, kör dem genom e-postkanalen och bokför utfallet — se
 * App\Console\DeliversNotifications, [[Notiser]] § Kön och config/notiser.php
 * § delivery. Logiken bor i en vanlig klass, testad direkt i
 * tests/Feature/Notis/LeveransloopTest.php; det här är bara schemaläggningen.
 * Körs varje minut, utan överlappning (Beslut 1): cachelåset i
 * `withoutOverlapping()` gör att en långsam körning som fortfarande skickar
 * när nästa minut slår till inte läser samma `pending`-rader en gång till.
 *
 * Låset har en livslängd på 10 minuter, inte förvalet 1440: en körning som dör
 * utan att `finally` hinner släppa det (2026-11-25 08:41, 24 timmar utan
 * leverans, MIMERS-PHP-B) ska bara stoppa posten i högst tio minuter. Tio
 * minuter är lika långt som CLAIM_TIMEOUT_MINUTES, så två körningar kan ändå
 * inte skicka samma rad. Se kommentaren vid `drain-queue` för samma resonemang.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan.
 */
Schedule::call(fn () => app(DeliversNotifications::class)->handle())
    ->everyMinute()
    ->name('deliver-notifications')
    ->withoutOverlapping(10);

/*
 * Issue 37b · Webhook-leveransloopen: anropar kontons endpoints för de
 * `pending`-rader vars `next_attempt_at` passerats och bokför utfallet — se
 * App\Console\DeliversWebhooks, [[Notiser]] § Webhooks och config/notiser.php
 * § webhook. Logiken bor i en vanlig klass, testad direkt i
 * tests/Feature/Notis/WebhookleveransTest.php; det här är bara schemaläggningen.
 * Körs varje minut, utan överlappning (Beslut 5): cachelåset i
 * `withoutOverlapping()` gör att en långsam körning som fortfarande anropar
 * när nästa minut slår till inte läser samma `pending`-rader en gång till.
 *
 * Låset har en livslängd på 10 minuter, inte förvalet 1440: en körning som dör
 * utan att `finally` hinner släppa det (2026-11-25 08:41, 24 timmar utan
 * leverans, MIMERS-PHP-B) ska bara stoppa posten i högst tio minuter. Tio
 * minuter är lika långt som CLAIM_TIMEOUT_MINUTES, så två körningar kan ändå
 * inte skicka samma rad. Se kommentaren vid `drain-queue` för samma resonemang.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan.
 */
Schedule::call(fn () => app(DeliversWebhooks::class)->handle())
    ->everyMinute()
    ->name('deliver-webhooks')
    ->withoutOverlapping(10);

/*
 * Issue 35 · Veckosammanfattningen: samlar `digest`-markerade leveranser till
 * ett mejl per mottagare — se App\Console\SendsWeeklyDigest, [[Notiser]] §
 * notification_preference och config/notiser.php § digest. Logiken bor i en
 * vanlig klass, testad direkt i
 * tests/Feature/Notis/VeckosammanfattningTest.php; det här är bara
 * schemaläggningen.
 *
 * Måndagar 06:00 UTC — 07:00 eller 08:00 i Sverige, före arbetsdagen och
 * efter natten. `available_at` och tysta timmar läses INTE av jobbet (Beslut
 * 6): fönstret finns för att ingen ska väckas klockan tre, och ett veckobrev
 * som skickas en bestämd morgon väcker ingen. Att skjuta varje mottagares
 * sammanfattning till hens lokala morgon vore ett andra köschema för en enda
 * mejltyp.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan.
 */
Schedule::call(fn () => app(SendsWeeklyDigest::class)->handle())
    ->weeklyOn(1, '06:00')
    ->name('send-weekly-digest');

/*
 * Issue 114 · Mätningen: räknar ihop loggarnas rader till anonyma summor i
 * `usage_metric` — antal per dag, källa, handling och plan — se
 * App\Console\AggregatesUsageMetrics och [[ADR-0043 Tre loggar]] § Mätningen.
 * Logiken bor i en vanlig klass, testad direkt i
 * tests/Feature/Revision/MatningTest.php; det här är bara schemaläggningen.
 *
 * Posten ligger FÖRE gallringen av loggarna (issue 115) och före `drain-queue`
 * med flit: mätningen läser de rader gallringen tar, och det som gallras innan
 * det räknats är borta ur mätningen för alltid. `drain-queue` ska fortsätta
 * ligga sist — se tests/Feature/Drift/KoarbetareTest.php.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan. Kör i samma
 * nattliga fönster som de andra jobben.
 */
Schedule::call(fn () => app(AggregatesUsageMetrics::class)->handle())
    ->daily()
    ->name('aggregate-usage-metrics');

/*
 * Issue 115 · Gallringen av loggarna: händelseloggen tolv månader efter
 * containerns `container.purged` eller kontots `account.deleted`, och
 * säkerhetsloggen tolv månader efter radens eget `created_at` — se
 * App\Console\PrunesLogs, config/loggar.php och [[ADR-0043 Tre loggar]]
 * § Beslut. Den rättsliga spärren (issue 112) går före båda stegen. Logiken
 * bor i en vanlig klass, testad direkt i
 * tests/Feature/Revision/LoggallringTest.php; det här är bara
 * schemaläggningen.
 *
 * Posten ligger EFTER mätningen (issue 114) och FÖRE `drain-queue` med flit:
 * mätningen läser de rader gallringen tar, och det som gallras innan det
 * räknats är borta ur mätningen för alltid. `drain-queue` ska fortsätta ligga
 * sist — se tests/Feature/Drift/KoarbetareTest.php.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan. Kör i samma
 * nattliga fönster som de andra gallringsjobben.
 */
Schedule::call(fn () => app(PrunesLogs::class)->handle())
    ->daily()
    ->name('prune-logs');

/*
 * Issue 1053 · Gallringen av utgångna API-tokens: en personal access token
 * gäller i `sanctum.expiration` minuter (90 dagar som förval) och raderas
 * här när tiden gått ut — se App\Console\PrunesExpiredApiTokens och
 * [[ADR-0011 Autentisering]]. Logiken bor i en vanlig klass, testad direkt i
 * tests/Feature/Auth/TokenutgangTest.php; det här är bara schemaläggningen.
 *
 * `Schedule::call(...)`, ALDRIG Sanctums egna gallringskommando eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan. Posten ligger
 * före `drain-queue`, som ska fortsätta ligga sist i filen.
 */
Schedule::call(fn () => app(PrunesExpiredApiTokens::class)->handle())
    ->daily()
    ->name('prune-expired-api-tokens');

/*
 * Issue 473 (M83) · Gallringen av kontoändringarna: `email_change` och
 * `password_change` blir obrukbara efter en timme eller när de bekräftats,
 * men raden låg annars kvar till personen raderas av DeleteUser — och
 * `email_change` bär den nya adressen i klartext. Här tas de bort, se
 * App\Console\PrunesExpiredAccountChanges, [[Registerförteckning]] och
 * [[Konton och åtkomst]] § email_change och § password_change. Logiken bor i
 * en vanlig klass, testad direkt i
 * tests/Feature/Auth/GallraKontoandringarTest.php; det här är bara
 * schemaläggningen. Kör i samma nattliga fönster som de andra gallringsjobben.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan.
 */
Schedule::call(fn () => app(PrunesExpiredAccountChanges::class)->handle())
    ->daily()
    ->name('prune-account-changes');

/*
 * Issue 473 (M83) · Gallringen av utgångna inloggningssessioner: `sessions`
 * bär `ip_address` och `user_agent`, och Laravel raderar en utgången session
 * bara när sessionslotteriet slår till. Här tas varje rad bort vars
 * `last_activity` är äldre än `session.lifetime`, så att
 * [[Registerförteckning]] kan ange en fast frist. Se
 * App\Console\PrunesExpiredSessions. Logiken bor i en vanlig klass, testad
 * direkt i tests/Feature/Auth/GallraSessionerTest.php; det här är bara
 * schemaläggningen. Lotteriet i config/session.php står kvar. Kör i samma
 * nattliga fönster som de andra gallringsjobben.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön och kommentaren för magic link-gallringen ovan.
 */
Schedule::call(fn () => app(PrunesExpiredSessions::class)->handle())
    ->daily()
    ->name('prune-sessions');

/*
 * Issue 383 · Gallringen av `in_app`-rader: listan i appen visar 90 dagar,
 * lästa eller inte, och raderna tas bort här — se
 * App\Console\PrunesInAppNotifications, [[ADR-0077 Notislistan i appen]] § 5
 * och [[Notiser]] § notification_delivery. Notisraden står kvar om den har
 * andra leveranser och tas bort när den inte har några. Logiken bor i en
 * vanlig klass, testad direkt i tests/Feature/Notis/InAppKanalTest.php; det
 * här är bara schemaläggningen. Kör i samma nattliga fönster som de andra
 * gallringsjobben.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön. Posten ligger före `drain-queue`, som ska fortsätta ligga
 * sist i filen.
 */
Schedule::call(fn () => app(PrunesInAppNotifications::class)->handle())
    ->daily()
    ->name('prune-in-app-notifications');

/*
 * Issue 389 · Vakten för leveranskörna, var 15:e minut. Se
 * [[ADR-0079 Övervakning]] § 2 och App\Console\WatchesDeliveryQueues: larmar
 * Sentry när en e-post- eller webhookleverans väntat i mer än 60 minuter.
 *
 * Schemaläggs med `Schedule::call`, aldrig `Schedule::command(...)` eller
 * `->runInBackground()` — se AGENTS.md § Subprocesser i driftmiljön. Vakten
 * har ett eget hjärtslag, så att Sentry larmar om den själv slutar köra.
 */
Schedule::call(fn () => app(WatchesDeliveryQueues::class)->handle())
    ->everyFifteenMinutes()
    ->name('watch-delivery-queues')
    ->sentryMonitor('watches-delivery-queues');

/*
 * Issue 390 · Veckosammanställningen av prestandaloggen, måndagar 06:00.
 * Se [[ADR-0079 Övervakning]] § 3 och App\Console\SummarizesPerformance: utan
 * OPS_EMAIL, eller utan rader, skickas inget.
 *
 * `Schedule::call`, aldrig `Schedule::command` — se AGENTS.md § Subprocesser
 * i driftmiljön. Posten ligger före hjärtslagsloopen och `drain-queue`, som
 * ska fortsätta ligga sist i filen.
 *
 * Återanropet får inte returnera `handle()`s `bool`: Laravel sätter exitCode 1
 * när ett `call`-återanrop returnerar `false`, och schedule:run kastar då
 * "Scheduled command [] failed". Att inte skicka (inget OPS_EMAIL, inga rader)
 * är ingen miss.
 */
Schedule::call(function (): void {
    app(SummarizesPerformance::class)->handle();
})
    ->weeklyOn(1, '6:00')
    ->name('summarize-performance');

/*
 * Issue 470 · Gallringen av hjälpens mätning: sökfrågorna utan träff sparas i
 * 90 dagar och händelserna i 400 — se App\Console\PrunesHelpData,
 * config/help.php § search_gap_retention_days och § event_retention_days, och
 * [[ADR-0094 Hjälpcentret]] § 8. Logiken bor i en vanlig klass, testad direkt
 * i tests/Feature/Hjalp/HjalpgallringenTest.php; det här är bara
 * schemaläggningen. Kör i samma nattliga fönster som de andra gallringsjobben.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön. Posten ligger före `drain-queue`, som ska fortsätta ligga sist
 * i filen.
 */
Schedule::call(fn () => app(PrunesHelpData::class)->handle())
    ->daily()
    ->name('prune-help-data');

/*
 * Issue 471 · Gallringen av hjälpens återkoppling: en rad *Was this helpful?*
 * sparas i 90 dagar — se App\Console\PrunesHelpFeedback,
 * config/help.php § feedback_retention_days och [[ADR-0094 Hjälpcentret]]
 * § 7. Logiken bor i en vanlig klass, testad direkt i
 * tests/Feature/Hjalp/AterkopplingTest.php; det här är bara
 * schemaläggningen. Kör i samma nattliga fönster som de andra
 * gallringsjobben, före hjärtslagsloopen och `drain-queue` som ska ligga
 * sist i filen.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön.
 */
Schedule::call(fn () => app(PrunesHelpFeedback::class)->handle())
    ->daily()
    ->name('prune-help-feedback');

/*
 * Issue 472 · Den nattliga hjälprapporten: läser hjälpens anonyma mätning och
 * återkoppling och skriver en enda loggrad `help.report` — se
 * App\Console\ReportsHelpUsage, config/help.php § report_* och
 * [[ADR-0094 Hjälpcentret]] § 9. Ingen adminsida, ingen skrivning i
 * databasen, inget larm. Logiken bor i en vanlig klass, testad direkt i
 * tests/Feature/Hjalp/HjalprapportenTest.php; det här är bara
 * schemaläggningen.
 *
 * `->dailyAt('00:30')`, inte `->daily()`: de två hjälpgallringarna ovan kör
 * 00:00, och rapporten ska läsa efter dem. Den ligger också efter dem i
 * filen och före hjärtslagsloopen och `drain-queue`, som ska fortsätta ligga
 * sist.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön.
 */
Schedule::call(fn () => app(ReportsHelpUsage::class)->handle())
    ->dailyAt('00:30')
    ->name('report-help-usage');

/*
 * Issue 487 (M87) · Gallringen av integritetsärendena: ett avslutat ärende
 * sparas i 36 kalendermånader efter `closed_at` och tas sedan bort med
 * filer, bilagor och händelser — se App\Console\PrunesPrivacyRequests,
 * config/privacy.php § retention_months och [[ADR-0095 Integritetsbegäranden]]
 * § 11. Den rättsliga spärren går före, och ett öppet ärende gallras aldrig.
 * Logiken bor i en vanlig klass, testad direkt i
 * tests/Feature/Integritet/GallringTest.php; det här är bara schemaläggningen.
 * Kör i samma nattliga fönster som de andra gallringsjobben.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — båda går via Symfony Process/proc_open, som bara
 * används där en ADR beslutat det, se AGENTS.md § Subprocesser i
 * driftmiljön. Posten ligger före `drain-queue`, som ska fortsätta ligga sist
 * i filen.
 */
Schedule::call(fn () => app(PrunesPrivacyRequests::class)->handle())
    ->daily()
    ->name('prune-privacy-requests');

/*
 * M119 · Betrodda kontakters begäranden (issue 589 · GitHub #2014): en
 * `pending` begäran vars `due_at` passerats verkställs — om användaren inte
 * varit aktiv sedan begäran, och om ingen invändning är öppen — och
 * påminnelserna går ut var sjunde dag och ett dygn före `due_at`. Se
 * App\Console\ExecutesTrustedContactRequests och [[ADR-0112 Konto efter
 * dödsfall]] § 3–4. Logiken bor i en vanlig klass, testad direkt i
 * tests/Feature/BetroddKontakt/BegaranOchVerkstallighetTest.php; det här är
 * bara schemaläggningen.
 *
 * **Timvis, inte nattligt.** Den sista påminnelsen ska gå ett dygn före
 * `due_at`; en daglig körning kunde lägga den allt från ett dygn till några
 * minuter före, beroende på när på dygnet `due_at` inföll. Timvis gör fönstret
 * en timme brett, och veckopåminnelsen landar på dag sju i stället för att
 * glida till dag åtta på grund av sekunder.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — se AGENTS.md § Subprocesser i driftmiljön.
 */
Schedule::call(fn () => app(ExecutesTrustedContactRequests::class)->handle())
    ->hourly()
    ->name('execute-trusted-contact-requests');

/*
 * Issue 389 · Hjärtslag till Sentrys cron-övervakning, [[ADR-0079 Övervakning]]
 * § 2. Listan (postnamn => slug, i prioritetsordning) bor i
 * config/sentry.php § crons, så att den kan kortas utan att den här filen
 * skrivs om. Står loopen efter alla poster den ska bevaka, men före
 * köarbetaren, som ska ligga sist. Schemat skickas med så att Sentry vet när
 * nästa incheckning väntas. Utan DSN är `sentryMonitor` verkningslös.
 */
foreach ((array) config('sentry.crons.monitors', []) as $name => $slug) {
    foreach (Schedule::events() as $event) {
        if ($event->description === $name) {
            $event->sentryMonitor($slug, schedule: $event->expression);
        }
    }
}

/*
 * Issue 2811 · Betalningen genom Paddle ([[ADR-0139 Betalningen genom
 * Paddle]]). Tre jobb och en gallring, alla i vanliga klasser testade direkt i
 * tests/Feature/Betalning/; det här är bara schemaläggningen.
 *
 * - Varje minut: händelser från Paddle som inte blev behandlade.
 * - Varje natt: avstämning av varje betalt abonnemang, och konton som blivit
 *   utan plan och ligger över Free:s utrymme.
 *
 * `Schedule::call(...)`, ALDRIG `Schedule::command(...)` eller
 * `->runInBackground()` — se AGENTS.md § Subprocesser i driftmiljön.
 */
Schedule::call(fn () => app(ProcessesPaddleEvents::class)->handle())
    ->everyMinute()
    ->name('process-paddle-events')
    ->withoutOverlapping(10);

Schedule::call(fn () => app(ProcessesPaddleEvents::class)->prune())
    ->daily()
    ->name('prune-paddle-events');

// Uppsägningar Mimers själv gör (issue 2814): varje minut, gallring dagligen.
Schedule::call(fn () => app(ProcessesPaddleCancellations::class)->handle())
    ->everyMinute()
    ->name('process-paddle-cancellations')
    ->withoutOverlapping(10);

Schedule::call(fn () => app(ProcessesPaddleCancellations::class)->prune())
    ->daily()
    ->name('prune-paddle-cancellations');

Schedule::call(fn () => app(ReconcilesPaddleSubscriptions::class)->handle())
    ->dailyAt('02:30')
    ->name('reconcile-paddle-subscriptions');

Schedule::call(fn () => app(StartsDowngradeForLapsedPlans::class)->handle())
    ->dailyAt('03:00')
    ->name('start-downgrade-for-lapsed-plans');

/*
 * Issue 237, omskriven i issue 347 · Köarbetaren: tömmer `jobs`-tabellen varje
 * minut. Inget annat startar en arbetare — `QUEUE_CONNECTION=database` står i
 * båda miljöernas shared/.env, och varken deploy.sh eller crontabben kör
 * queue:work. Se [[ADR-0070 Subprocesser hos inleed]] § Beslut 4–5, som
 * ersätter [[ADR-0031 Köarbetaren körs av schemaläggaren]] § Beslut.
 *
 * Posten registreras på ett av två sätt, valt när schemat laddas:
 *
 * - `proc_open` finns: `Schedule::command('queue:work', ...)->runInBackground()`.
 *   Arbetaren blir en egen process; en jobbtimeout dödar bara den, och kön får
 *   eget minnestak. Det är den enda användningen av `proc_open` som en ADR
 *   har beslutat, se AGENTS.md § Subprocesser i driftmiljön.
 * - `proc_open` saknas (inleed kan stänga den igen vid en PHP-version eller en
 *   återställning av kontot): ADR-0031:s väg, `Artisan::call` i en
 *   `Schedule::call`, med en `Log::warning` varje gång den körs. Kön töms
 *   fortfarande; det som går förlorat är isoleringen. Kör arbetaren i
 *   schemaläggarens process slår en jobbtimeout (`Worker::kill()` följt av
 *   `exit()`) ut resten av körningen, vilket är därför posten i det läget
 *   ligger kvar sist i filen. Flytta den inte.
 *
 * Båda vägarna heter `drain-queue`, har samma fem flaggor och låset
 * `withoutOverlapping(10)` — inte förvalet 1440 minuter. En arbetare som dör i
 * `exit()` hoppar över mutex-städningen, så låset måste löpa ut av sig självt;
 * tio minuter ligger över den lagliga maxkörningen (`--max-time` 50 s plus en
 * sista jobbtimeout på 300 s ≈ 5,8 min). Båda hoppar över när `queue.default`
 * är `sync` (ADR-0031 Beslut 4): sync-drivern kan inte poppas ifrån, och
 * testsviten kör med den.
 *
 * Sömmen för proven: finns bindningen `drain-queue.proc-open` i behållaren
 * används dess värde i stället för `function_exists('proc_open')`. Bara
 * tests/Feature/Drift/KoarbetareTest.php binder den; `proc_open` stängs aldrig
 * av på riktigt.
 *
 * `--stop-when-empty` står som positionell post: `Schedule::command` skriver
 * `true` som `--stop-when-empty='1'`, vilket inte är en flagga.
 */
$hasProcOpen = app()->bound('drain-queue.proc-open')
    ? (bool) app('drain-queue.proc-open')
    : function_exists('proc_open');

if ($hasProcOpen) {
    Schedule::command('queue:work', [
        '--stop-when-empty',
        '--max-time' => 50,
        '--timeout' => 300,
        '--memory' => 96,
        '--tries' => 1,
    ])
        ->runInBackground()
        ->everyMinute()
        ->name('drain-queue')
        ->withoutOverlapping(10)
        ->skip(fn () => config('queue.default') === 'sync');
} else {
    Schedule::call(function () {
        if (config('queue.default') === 'sync') {
            return;
        }

        Log::warning('drain-queue: proc_open saknas, köarbetaren körs i schemaläggarens process.');

        Artisan::call('queue:work', [
            '--stop-when-empty' => true,
            '--max-time' => 50,
            '--timeout' => 300,
            '--memory' => 96,
            '--tries' => 1,
        ]);
    })->everyMinute()->name('drain-queue')->withoutOverlapping(10);
}

/*
 * Issue 112 · Den rättsliga spärren — sätts och hävs bara härifrån. Se
 * [[ADR-0043 Tre loggar]] § Den rättsliga spärren, App\Models\LegalHold,
 * App\Actions\LegalHold\PlaceLegalHold och [[Registerförteckning]].
 *
 * **Ingen yta i webben och inget API.** Den som kan sätta spärren ska inte
 * kunna göra det av misstag, och en spärr som syns i en vy kunde varna den
 * som är föremål för en utredning. Kontot anges med sin ULID — löpnumret
 * lämnar aldrig servern (AGENTS.md § Databaskonventioner).
 *
 * Båda kommandona skriver en rad i säkerhetsloggen (issue 113). Raden skrivs
 * av respektive action (App\Actions\LegalHold\PlaceLegalHold och
 * LiftLegalHold), inte här: actionen är den enda vägen in i tabellen, och den
 * som sätter en spärr ska inte kunna göra det förbi loggen. Fram till issue
 * 113 skrev kommandot till applikationsloggen; den raden är borta, inte
 * dubblerad.
 *
 * **Kommandona schemaläggs inte.** De är handgrepp för den som utreder, inte
 * nattjobb, och `drain-queue` ska fortsätta ligga sist i schemat — se
 * tests/Feature/Drift/KoarbetareTest.php.
 */
Artisan::command('legal-hold:place {account : Kontots ULID} {case : Ärendenumret} {reason : Varför spärren sätts} {--confidential : En myndighet har ålagt oss tystnad om spärren}', function (string $account, string $case, string $reason): int {
    $target = Account::query()->where('ulid', $account)->first();

    if ($target === null) {
        $this->error("Inget konto med ULID {$account}.");

        return 1;
    }

    $confidential = (bool) $this->option('confidential');

    app(PlaceLegalHold::class)->handle($target, $case, $reason, $confidential);

    $this->info("Rättslig spärr satt på {$target->ulid}, ärende {$case}.");
    $this->line($confidential
        ? 'Confidential: the hold will not be disclosed in a reply under art. 15.'
        : 'Not confidential: the hold will be disclosed in a reply under art. 15.');

    return 0;
})->purpose('Sätter en rättslig spärr på ett konto');

Artisan::command('legal-hold:confidential {account : Kontots ULID} {case : Ärendenumret}', function (string $account, string $case): int {
    $target = Account::query()->where('ulid', $account)->first();

    if ($target === null) {
        $this->error("Inget konto med ULID {$account}.");

        return 1;
    }

    if (app(MarkLegalHoldConfidential::class)->handle($target, $case) === 0) {
        $this->error("Kontot {$target->ulid} har ingen spärr med ärende {$case}.");

        return 1;
    }

    $this->info("Spärren för ärende {$case} på {$target->ulid} är tystnadsbelagd.");

    return 0;
})->purpose('Markerar en rättslig spärr som tystnadsbelagd (myndighetens åläggande)');

Artisan::command('legal-hold:lift {account : Kontots ULID}', function (string $account): int {
    $target = Account::query()->where('ulid', $account)->first();

    if ($target === null) {
        $this->error("Inget konto med ULID {$account}.");

        return 1;
    }

    $lifted = app(LiftLegalHold::class)->handle($target);

    if ($lifted === 0) {
        $this->error("Kontot {$target->ulid} har ingen gällande spärr.");

        return 1;
    }

    $this->info("Rättslig spärr hävd på {$target->ulid}.");

    return 0;
})->purpose('Häver en rättslig spärr på ett konto');
