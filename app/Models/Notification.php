<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Database\Factories\NotificationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Utboksraden — "vad som hänt, till vem", se [[Notiser]] § notification och
 * [[ADR-0010 Notisarkitektur]] § Beslut. En notis skapas som en rad och
 * levereras sedan av kön, aldrig synkront i ett request; den här modellen är
 * systemets bokföring, inte ett meddelande som skickas.
 *
 * Den ENDA vägen in är App\Actions\Notification\CreateNotification (issue 30
 * § Beslut 7) — allt är därför UTESLUTET ur `#[Fillable]`, sätts explicit av
 * Actionen och aldrig via massilldelning, samma resonemang som
 * App\Models\ScheduleOccurrence.
 *
 * Ingen `deleted_at` (issue 30 § Beslut 2): en notis är systemgenererad
 * bokföring, inte användarskapat innehåll. Raderas den raderas den hårt av
 * kontots/containerpapperskorgens städning (Beslut 8).
 *
 * `payload` bär data, aldrig text (Beslut 5): den renderas per kanal och
 * språk vid leverans (32a). `type` är ett ÖPPET namnrum (Beslut 4) — listan i
 * [[Notiser]] räknar upp sex kända värden men fler kan komma, så det finns
 * ingen `TYPES`-lista här, bara konstanterna så att generatorerna (34b)
 * aldrig stavar en sträng.
 *
 * OBS: namnet kolliderar med `Illuminate\Notifications\Notification`.
 * Importera aldrig den blint i en fil som också använder den här klassen —
 * felet ser ut som ett stavfel och är det inte (issue 30 § Att se upp med).
 */
#[Fillable([])]
class Notification extends Model
{
    /** @use HasFactory<NotificationFactory> */
    use HasFactory, HasUlid;

    /**
     * Tabellen heter `notification`, inte Eloquents standardplural
     * `notifications`.
     */
    protected $table = 'notification';

    public const TYPE_TASK_DUE = 'task.due';

    public const TYPE_TASK_OVERDUE = 'task.overdue';

    /**
     * Någon gjorde en person ansvarig för en uppgift, se [[ADR-0123 Ansvarig
     * för en uppgift]] § 13 och App\Actions\Notification\NotifyTaskAssigned.
     *
     * Går till den ansvarige i appen och som mejl direkt; båda kanalerna är
     * påslagna som förval och har en växel på inställningssidan
     * (App\Support\Notification\NotificationPreferences). Ingen rad skapas
     * när man tilldelar sig själv eller när ansvaret tas bort. `subject` är
     * schemat, och `payload` bär titel, item, container och `assigned_by` —
     * aldrig en e-postadress.
     */
    public const TYPE_TASK_ASSIGNED = 'task.assigned';

    public const TYPE_LOAN_DUE = 'loan.due';

    public const TYPE_QUOTA_WARNING = 'quota.warning';

    public const TYPE_TRANSFER_REQUESTED = 'transfer.requested';

    public const TYPE_ACCOUNT_INACTIVE = 'account.inactive';

    public const TYPE_CONTAINER_DELETED = 'container.deleted';

    /**
     * Ägaren av en container varnas innan ett nedgraderat konto lämnar sitt
     * innehåll där (issue 1304 · ADR-0081 § 6a). Ingen webhooktyp.
     */
    public const TYPE_CONTENT_MOVING = 'container.content_moving';

    /**
     * En ny agent anslöts, se [[ADR-0087 MCP-server för agenter]] Riktning 14
     * och issue 400 § 5. Går bara som mejl, kan inte stängas av i
     * App\Support\Notification\NotificationPreferences och samlas aldrig i
     * veckosammanfattningen.
     *
     * **Ingen `in_app`-kanal.** Klockan i appen visar inte anslutningar; ett
     * nytt godkännande är något användaren själv just gjorde, och den enda
     * ytan som behöver säga det är mejlet — som också bär den signerade
     * bortkopplingslänken.
     */
    public const TYPE_AGENT_CONNECTED = 'agent.connected';

    /**
     * En agent raderade innehåll, se [[ADR-0087 MCP-server för agenter]]
     * Riktning 8, 9 och 14 och issue 406.
     *
     * En notis per tillfälle och mottagare, skapad 15 minuter efter den sista
     * raderingen. Den går till agentens användare, och till containerns ägare
     * när det är någon annan. **Kanalen `in_app` kan inte stängas av** —
     * läsningen av notisen är det som släpper raderingstaket (Riktning 13) —
     * men mejlet kan stängas av, se
     * App\Support\Notification\NotificationPreferences.
     */
    public const TYPE_AGENT_DELETED = 'agent.deleted';

    /**
     * Ägaren av en container gick till Gratis och användarens agenter tappade
     * åtkomsten dit, se [[ADR-0087 MCP-server för agenter]] Riktning 11 och 14
     * och issue 409. En notis per användare och ägare, inte per container.
     * Går i appen och som mejl, och ingen av kanalerna kan stängas av — se
     * App\Support\Notification\NotificationPreferences.
     */
    public const TYPE_AGENT_ACCESS_LOST = 'agent.access_lost';

    /**
     * En version fick inte plats i containerns ägares kvot, se [[ADR-0088
     * Versionshistorik för items]] Riktning 3 och issue 412. Går till
     * ägarkontot i appen, en gång per container och dygn: skrivningen som
     * utlöste den gick igenom ändå, och notisen säger bara att lagringen är
     * full. **Bara i appen** — typen är ingen mejltyp och har ingen
     * inställning (se App\Support\Notification\NotificationPreferences).
     */
    public const TYPE_VERSIONING_SKIPPED = 'versioning.skipped';

    /**
     * En mottagare lämnade containern, se issue 1529 (M75). Går till
     * ägarkontots ägare, bara i appen. `payload` bär `container` och
     * `person` (`user.name`, aldrig en e-postadress). En rad per container,
     * person och dygn. Ingen mejltyp och ingen inställning (se
     * App\Support\Notification\NotificationPreferences).
     */
    public const TYPE_ACCESS_LEFT = 'access.left';

    /**
     * Kontot är nedgraderat och det egna innehållet kan raderas i steg 4, se
     * [[Planer och kvoter]] § Nedgradering och issue 1457 (uppföljningen av
     * issue 409). Skickas till kontots ägare och administratörer vid steg 1
     * och sedan en månad och en vecka före `grace_until`;
     * `payload['stage']` bär vilket tillfälle raden gäller.
     *
     * Går i appen och som mejl, och ingen av kanalerna kan stängas av — den
     * varnar för radering, se
     * App\Support\Notification\NotificationPreferences.
     */
    public const TYPE_ACCOUNT_DOWNGRADE_WARNING = 'account.downgrade_warning';

    /**
     * PDF-pärmen är klar, se [[ADR-0091 PDF-pärmen]] och issue 1518. Skapas av
     * App\Jobs\BuildContainerExport när en `binder`-rad blir `ready`, till
     * beställaren. `payload` bär `container`, `item` (bara för en
     * itempärm, annars `null`) och `export` (exportens ulid). **Bara i
     * appen** — typen är ingen mejltyp och har ingen inställning (se
     * App\Support\Notification\NotificationPreferences). Ingen
     * `binder.failed`: en misslyckad pärm syns på exportsidan.
     */
    public const TYPE_BINDER_READY = 'binder.ready';

    /**
     * Kontoexporten är klar, se [[ADR-0098 Kontoexporten]] § 8 och issue
     * 1701. Skapas av App\Jobs\BuildAccountExport när en `account`-rad blir
     * `ready`, till beställaren, i appen och som mejl enligt personens
     * notisval. `payload` bär bara `export` (exportens ulid): en
     * kontoexport har ingen container att nämna.
     */
    public const TYPE_ACCOUNT_EXPORT_READY = 'account_export.ready';

    /**
     * En ny version med en post i `/changelog` är utrullad, se [[ADR-0106
     * Ändringsloggen]] § Tillägg 2026-11-30. Skapas av `changelog:announce`
     * till varje aktiv användare, bara i appen. `payload` bär `version`.
     */
    public const TYPE_RELEASE_PUBLISHED = 'release.published';

    /**
     * En betrodd kontakt har begärt åtkomst, se [[ADR-0112 Konto efter
     * dödsfall]] § 3 och issue 589.
     *
     * Går till kontots ägare i appen och som mejl enligt personens notisval:
     * båda kanalerna är påslagna som förval och `digest` är av
     * (App\Support\Notification\NotificationPreferences). Skapas av
     * App\Actions\Notification\NotifyTrustedContactRequested både när
     * begäran görs och när påminnelserna går ut — samma typ, med `payload
     * ['stage']` som skiljer tillfällena.
     *
     * **Ingen webhooktyp.** WebhookEndpoint::EVENT_TYPES räknar upp de typer
     * en endpoint kan prenumerera på, och den här finns inte där: en begäran
     * om ett helt hem hör till personen, inte till en integration.
     */
    public const TYPE_TRUSTED_CONTACT_REQUESTED = 'trusted_contact.requested';

    /**
     * Ett familjemedlemskap upphörde — medlemmen lämnade, betalaren tog bort
     * hen, eller betalarens plan upphörde, se [[ADR-0128 Pro+ Familj]]
     * § Utformat av Claude och issue 794.
     *
     * Går till medlemmens konto i appen och som mejl enligt personens
     * notisval: båda kanalerna är påslagna som förval och `digest` är av
     * (App\Support\Notification\NotificationPreferences). `payload` bär
     * `account` (betalarkontots namn) och `reason` (`left`, `removed` eller
     * `plan_ended`); ett konto som raderas får ingen notis.
     */
    public const TYPE_FAMILY_MEMBERSHIP_ENDED = 'family.membership_ended';

    /**
     * Ägarkontots ägare och administratörer får veta att containrar har
     * börjat vila ([[ADR-0138 Vilande containrar]] § 7, issue 882). `payload`
     * bär `containers` (namnen), `active` (den aktiva containerns namn),
     * `has_choice` (har kontot redan valt) och högst fem `tasks`. Går i appen
     * och som mejl, och ingen av kanalerna kan stängas av, som
     * `account.downgrade_warning`.
     */
    public const TYPE_ACCOUNT_CONTAINERS_PAUSED = 'account.containers_paused';

    /**
     * Sju dagar innan en tidsbegränsad Pro (`voucher` eller `transfer_bonus`)
     * tar slut och kontot skulle få vilande containrar på Free. `payload`
     * bär `ends_on`. Samma kanaler och samma obligatoriska läge som
     * `account.containers_paused`.
     */
    public const TYPE_ACCOUNT_CONTAINERS_PAUSING = 'account.containers_pausing';

    /**
     * Mejlet om förnyelsen ([[ADR-0139 Betalningen genom Paddle]], issue 2815)
     * till ägarkontots ägare och administratörer, minst en månad före varje
     * förnyelse (Villkoren § 7). `payload` bär `plan` (namnet), `renews_on`
     * (DATE), `total` (minsta valutaenhet, inklusive moms) och `currency`.
     * Går i appen och som mejl och kan inte stängas av.
     */
    public const TYPE_SUBSCRIPTION_RENEWING = 'subscription.renewing';

    /**
     * Betalningen gick inte igenom: synken satte abonnemanget till
     * `past_due`. Samma mottagare och kanaler som `subscription.renewing`;
     * `payload` bär `plan`.
     */
    public const TYPE_SUBSCRIPTION_PAYMENT_FAILED = 'subscription.payment_failed';

    /**
     * De som delar en container får veta att den börjat vila. `payload` bär
     * bara `container` (namnet): inget om ägarens plan eller betalning. Följer
     * mottagarens inställningar.
     */
    public const TYPE_CONTAINER_PAUSED = 'container.paused';

    /**
     * Get the attributes that should be cast.
     *
     * `payload` är JSON (i sqlite en TEXT-kolumn) och castas till array —
     * utan castet vore den en sträng och varje jämförelse ser rätt ut på fel
     * sätt (issue 30 § Att se upp med). `available_at` är en tidsstämpel.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'available_at' => 'datetime',
        ];
    }

    /**
     * Leveransraderna för notisen — en per kanal. Det är här idempotensen
     * bor: unik `(notification_id, channel)` ([[Notiser]] §
     * notification_delivery).
     *
     * @return HasMany<NotificationDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class);
    }

    /**
     * Mottagaren — NULL för rena webhook-händelser till ett konto
     * ([[Notiser]] § notification).
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Kontot notisen hör till — alltid satt; även en webhook-händelse har ett
     * konto.
     *
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * Containern händelsen gäller, när den gäller en — NULL för kontonivå-
     * händelser som `account.inactive`.
     *
     * @return BelongsTo<Container, $this>
     */
    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class);
    }

    /**
     * Vad notisen handlar om — oftast en `schedule_occurrence`
     * ([[Notiser]] § notification). Polymorf, så att samma tabell kan peka på
     * vilken modell som helst utan nya kolumner.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
