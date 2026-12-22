<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use App\Support\Notification\LocaleResolver;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * En person, se [[Konton och åtkomst]] § user. Tillhör ett eller flera
 * konton via `account_user` (många-till-många). `name` tillagt i issue 3b
 * (#51) — obligatoriskt, precis som `email`. Inget soft delete —
 * dokumentet har inget.
 *
 * `locale`, `timezone` och `unit_system` åsidosätter kontots värden för den
 * här personen när de är satta.
 *
 * `format_locale` kom med issue 2033 ([[ADR-0114 Format för tal och datum]]
 * § 1) och är personens format för tal och datum, skilt från språket.
 * `NULL` betyder "följ webbläsaren" (§ 2); formatet har inget konto som
 * reserv, och servern läser det aldrig för att tolka indata.
 *
 * `MustVerifyEmail` tillagt i issue 4 — e-postverifiering krävs innan en
 * användare kan ta emot delning, se [[ADR-0011 Autentisering]] §
 * Konsekvenser. `HasApiTokens` (Sanctum) ger personal access tokens för
 * B2B och mobilappar, se [[ADR-0011 Autentisering]].
 *
 * `HasLocalePreference` tillagt i issue 5 (uppföljning efter granskning av
 * PR #34) — se [[ADR-0013 Språk och i18n]] § Konsekvenser: serverrenderat
 * innehåll (mejl, ICS, PDF) väljer språk från mottagarens `locale`, inte
 * requestens, och användarens `locale` åsidosätter kontots. Laravel
 * plockar upp kontraktet självt vid rendering av mejl och notifikationer —
 * se `preferredLocale()`, som svarar med språkkatalogen. Den sparade
 * locale-strängen läses ur `chosenLocale()`.
 *
 * `notifications_read_at` kom med issue 127. Det är klockans "oläst": en
 * TIDSSTÄMPEL på personen och ingen kolumn per notisrad, se
 * [[M19 Dashboarden]] § 127 och migrationen. Är den NULL räknas varje rad
 * användaren har som oläst. Den sätts av
 * App\Http\Controllers\NotificationInboxController och läses av
 * App\Http\Middleware\HandleInertiaRequests — ingen annan rör den, och den
 * ligger därför utanför `#[Fillable]` som resten av tidsstämplarna.
 *
 * `notifications_cleared_at` kom med issue 647. Det är klockans RENSNING:
 * samma slags tidsstämpel och samma skäl, men den styr LISTAN och inte
 * siffran — är den NULL visas varje rad, annars bara de skapade efter den.
 * Den sätts av samma kontroller (`clear()` sätter båda) och läses av
 * `HandleInertiaRequests::notifications()`. Ingenting raderas ur
 * `notification`: outboxen är ett register över vad som hänt
 * ([[ADR-0010 Notisarkitektur]] § Beslut). Ligger utanför `#[Fillable]` av
 * samma skäl som grannen.
 *
 * `totp_secret` castas `encrypted` sedan issue #19 (TOTP-hemlighet:
 * aktivering och verifiering) — se [[Konton och åtkomst]] § user:
 * "Krypterad", och App\Support\Auth\TotpBroker § Beslut 1, som sätter och
 * läser kolumnen men inte vet något om krypteringen själv. Redan dold i
 * serialisering sedan issue 3 (`#[Hidden]` nedan) — det ändras inte här.
 *
 * `search_filter` kom med issue 2198 ([[ADR-0121 Sökningens omfång och
 * filter]] § 7): sökningens sparade omfång och containerurval, i formen
 * `{"scope": "all"|"owned"|"shared", "containers": [ULID, …]}` och `NULL` när
 * inget är sparat. Den är en personlig inställning som `show_upcoming_tasks`,
 * men ligger utanför `#[Fillable]` med flit: bara
 * App\Http\Controllers\SearchController skriver den, och den skrivs av en GET
 * som just visade valet — ingen formulärkropp får sätta den.
 *
 * `show_upcoming_tasks` kom med issue 134 — växeln som avgör om todo-listan
 * visar alla synliga uppgifter eller bara det som är aktuellt nu. Den är en
 * personlig inställning som `locale` och `timezone` och ligger därför inom
 * `#[Fillable]`: App\Http\Controllers\Settings\TaskPreferenceController
 * skriver den, och regeln om vem som får skriva den är rutten (`auth`), inte
 * en lista i modellen. Standardvärdet `true` speglar kolumnens `DEFAULT` — se
 * `$attributes` nedan.
 *
 * `show_read_only_tasks` kom med issue 2207 — växeln i dashboardens
 * uppgiftspanel som döljer rader användaren inte kan bocka av. Den är samma
 * sorts personliga inställning som sin granne och gör därför samma resa: inom
 * `#[Fillable]`, ett `$attributes`-värde som speglar kolumnens `DEFAULT`, och
 * en `boolean`-cast.
 *
 * **Passports `HasApiTokens` används INTE här, av design** (issue 400 ·
 * [[ADR-0087 MCP-server för agenter]] Riktning 5). Passport och Sanctum har
 * båda en trait med samma namn, och båda definierar `tokens()`,
 * `createToken()`, `tokenCan()` och `withAccessToken()` — men med olika
 * betydelse. Befintlig kod bygger på Sanctums: `ConfirmPasswordChange` tar
 * bort `$user->tokens()`, och API:et skapar tokens med
 * `$user->createToken('api')`. Att byta trait hade tyst bytt tabell bakom de
 * anropen.
 *
 * Guarden `mcp` behöver bara EN av Passports metoder: `withAccessToken()`,
 * som fäster den validerade token på användaren. Sanctums trait har redan en
 * sådan med samma signatur (den fäster Sanctums token på samma sätt), så
 * Passport-guarden fungerar mot den orörda modellen. Passports tokens nås i
 * stället genom `App\Models\Agent::accessTokens()` och
 * `App\Actions\Agent\RevokeAgentTokens` — aldrig genom `$user->tokens()`.
 */
#[Fillable(['name', 'email', 'password_hash', 'locale', 'timezone', 'unit_system', 'format_locale', 'quiet_hours_start', 'quiet_hours_end', 'show_upcoming_tasks', 'show_read_only_tasks'])]
#[Hidden(['password_hash', 'totp_secret', 'remember_token'])]
#[RouteKey('ulid')]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUlid, MustVerifyEmailTrait, Notifiable;

    /**
     * Tabellen heter `user`, inte Eloquents standardplural `users` — den
     * senare droppas i samma issue, se drop_users_table-migrationen.
     */
    protected $table = 'user';

    /**
     * Modellens standardvärden, speglar kolumnernas DEFAULT i migrationen.
     *
     * En ny modell som skapas utan `show_upcoming_tasks` i kroppen bär
     * standardvärdet direkt — annars läser en osparad eller nyinläst instans
     * null ur attributet trots att databasen skulle ha satt `true`, och
     * App\Actions\Schedule\ListTodo hade filtrerat listan för en användare som
     * aldrig rört växeln. Samma grepp och samma skäl som `$attributes` på
     * App\Models\Schedule.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'show_upcoming_tasks' => true,
        'show_read_only_tasks' => true,
    ];

    /**
     * Har användaren en BEKRÄFTAD tvåfaktor? `totp_confirmed_at` är satt först
     * när koden verifierats (TotpBroker); en påbörjad men obekräftad
     * uppsättning räknas inte. Underlag för tvåfaktorkravet, se [[ADR-0092
     * Tvåfaktor som krav för delade containrar]].
     */
    public function hasConfirmedTwoFactor(): bool
    {
        return $this->totp_confirmed_at !== null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'totp_secret' => 'encrypted',
            'totp_confirmed_at' => 'datetime',
            'last_active_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'notifications_read_at' => 'datetime',
            'notifications_cleared_at' => 'datetime',
            'show_upcoming_tasks' => 'boolean',
            'show_read_only_tasks' => 'boolean',
            'search_filter' => 'array',
            'password_hash' => 'hashed',
            // Beskärningen av profilbilden, se [[ADR-0076 Profilbilden]] § 7
            // och migrationen 2026_11_15_000000. Kolumnerna är heltal och
            // ligger utanför #[Fillable], som containerns cover_focus_x/y:
            // bara App\Actions\User\SetUserAvatarCrop skriver dem.
            'avatar_focus_x' => 'integer',
            'avatar_focus_y' => 'integer',
            'avatar_zoom' => 'integer',
            // Hjältebildens utsnitt, se [[ADR-0090 Dashboardens hjälte]] § 2
            // och migrationen 2026_11_22_000000. Samma form som profilbildens:
            // utanför #[Fillable], bara App\Actions\User\SetUserHeroCrop
            // skriver dem.
            'hero_focus_x' => 'integer',
            'hero_focus_y' => 'integer',
            'hero_zoom' => 'integer',
        ];
    }

    /**
     * Lösenordskolumnen heter `password_hash`, inte Laravels standard
     * `password`. Får vara NULL — en användare kan logga in enbart via
     * magic link, se issue 5.
     */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /**
     * Konton den här personen är medlem i. Rollen (`owner` | `admin` |
     * `member`) lagras på kopplingstabellen `account_user`, se
     * [[Konton och åtkomst]] § account_user.
     *
     * @return BelongsToMany<Account, $this>
     */
    public function accounts(): BelongsToMany
    {
        return $this->belongsToMany(Account::class, 'account_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Personens inbox — containern som bär `inbox_user_id = hennes id`, se
     * [[ADR-0054 Inboxen]] § 1 och issue 243.
     *
     * **Högst en per person**, och det är det unika indexet på
     * `container.inbox_user_id` som upprätthåller det — inte den här
     * relationen. Relationen är en `hasOne` för att frågan ska kunna ställas
     * som vilken annan som helst; den som SKAPAR inboxen är
     * App\Actions\Inbox\ResolveInbox, som skriver raden direkt och låter
     * indexet skydda mot dubbletter.
     *
     * Relationen bär ingen åtkomst: att läsa den säger att inboxen finns,
     * inte att anroparen får se den. Grinden är
     * App\Policies\ContainerPolicy::view(), som för en inbox bara släpper
     * igenom `inbox_user_id` själv (ADR-0054 § 2).
     *
     * @return HasOne<Container, $this>
     */
    public function inboxContainer(): HasOne
    {
        return $this->hasOne(Container::class, 'inbox_user_id');
    }

    /**
     * Kontorsrader där personen är den betrodda kontakten, se
     * [[ADR-0112 Konto efter dödsfall]] § 2 (issue 588). Kontakten ser dem på
     * sin egen säkerhetssida och kan avböja därifrån.
     *
     * Relationen bär både levande och återkallade rader; vyn filtrerar på
     * `revoked_at`.
     *
     * @return HasMany<TrustedContact, $this>
     */
    public function trustedContactRoles(): HasMany
    {
        return $this->hasMany(TrustedContact::class, 'contact_user_id');
    }

    /**
     * Personens profilbild — en pekare till en av personens EGNA bilagor, se
     * [[ADR-0076 Profilbilden]] § 1 och [[Filer och lagring]] § attachment.
     * Nullbar och frivillig, som containerns bild: den som inte väljer någon
     * bild får initialerna i stället.
     *
     * Pekaren är en PREFERENS och inte data. Att bilagan verkligen är
     * personens egen — `attachment.user_id = hennes id` — kan ett
     * CHECK-villkor inte uttrycka, så det upprätthålls i den action som sätter
     * pekaren (issue 380), precis som för containern.
     *
     * @return BelongsTo<Attachment, $this>
     */
    public function avatarAttachment(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'avatar_attachment_id');
    }

    /**
     * Personens hjältebild för dashboarden — en pekare till en av personens
     * EGNA bilagor, se [[ADR-0090 Dashboardens hjälte]] § 2 och
     * [[Konton och åtkomst]] § user. Nullbar som profilbilden: den som inte
     * väljer någon bild får den inbyggda standardbilden i dashboarden.
     *
     * Pekaren är en PREFERENS och inte data. Att bilagan verkligen är
     * personens egen upprätthålls i App\Actions\User\SetUserHero, som för
     * profilbilden (ADR-0076 § 1).
     *
     * @return BelongsTo<Attachment, $this>
     */
    public function heroAttachment(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'hero_attachment_id');
    }

    /**
     * Bilagorna som hör till personen — profilbilden, hjältebilden och det
     * som en framtida yta lägger här — se [[ADR-0076 Profilbilden]] § 1 och
     * [[ADR-0090 Dashboardens hjälte]] § 2.
     *
     * Relationen bär ingen åtkomst: den säger vilka bilagor som är personens,
     * inte vem som får se dem. Synligheten är App\Policies\UserPolicy::
     * viewAvatar() för profilbilden, viewHero() för hjältebilden och
     * leveransen, och de andra läsarna (exporten, papperskorgen, lagringsvyn)
     * väljer personbilagor bort.
     *
     * @return HasMany<Attachment, $this>
     */
    public function avatarAttachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /**
     * Personens favoritmarkeringar — en rad per item hon märkt, se
     * [[ADR-0042 Designsystemet]] § Konsekvenser och [[M17 Designsystemet]]
     * § 105.
     *
     * **Per användare och inte per item**, och därför en egen relation och
     * ingen kolumn på `item`: markeringen är personens bokmärke, och två
     * personer som ser samma item ska kunna märka det oberoende av varandra.
     *
     * Relationen bär ingen åtkomst. Den säger vad användaren har märkt, inte
     * vad hon får se — App\Http\Controllers\FavoriteController prövar
     * App\Policies\ItemPolicy::view() innan något skrivs hit, och issue 106
     * filtrerar listan genom App\Actions\Access\ResolveItemScope som allt
     * annat. Ett item hon förlorat åtkomsten till försvinner därför ur
     * listan medan raden ligger kvar.
     *
     * @return HasMany<Favorite, $this>
     */
    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    /**
     * Personens besökta items — en rad per item hon öppnat, se
     * [[ADR-0049 Nyligen besökta]] och [[M23 Mobilen och kartan]] § 160.
     *
     * **Per användare och per item, alltså en pivot och ingen kolumn på
     * `item`**: vad en person tittat på är inte ett faktum om itemet, och i en
     * delad container hade en kolumn gjort en persons historik till allas.
     * Paret är unikt — ett nytt besök uppdaterar raden i stället för att
     * skriva en andra.
     *
     * Relationen bär ingen åtkomst. Den säger vad användaren öppnat, inte vad
     * hon får se — skrivningen ligger efter grinden i
     * App\Http\Controllers\ItemController::show(), och
     * App\Actions\Item\ListRecentVisits filtrerar läsningen genom
     * App\Actions\Access\ResolveItemScope som allt annat. Ett item hon
     * förlorat åtkomsten till försvinner därför ur listan medan raden ligger
     * kvar, och den blir synlig igen om åtkomsten kommer tillbaka.
     *
     * @return HasMany<RecentVisit, $this>
     */
    public function recentVisits(): HasMany
    {
        return $this->hasMany(RecentVisit::class);
    }

    /**
     * Personens öppnade bilagor — en rad per bilaga hon öppnat, se
     * [[ADR-0051 Senast öppnade filer]] och [[M24 Desktopdesignen]] § 177.
     *
     * **Samma form som `recentVisits()`, och av samma skäl**: en tidsstämpel
     * på `attachment` hade visat andras beteende och glömt allt utom den
     * senaste öppningen, medan paret `(user_id, attachment_id)` är unikt och
     * en ny öppning uppdaterar raden i stället för att skriva en andra.
     *
     * Relationen bär ingen åtkomst. Den säger vad användaren öppnat, inte vad
     * hon får se — skrivningen ligger efter grinden i
     * App\Http\Controllers\AttachmentDownloadController, och
     * App\Actions\Attachment\ListRecentOpens filtrerar läsningen genom
     * App\Actions\Access\ResolveItemScope som allt annat.
     *
     * @return HasMany<AttachmentOpen, $this>
     */
    public function attachmentOpens(): HasMany
    {
        return $this->hasMany(AttachmentOpen::class);
    }

    /**
     * Begärda adressändringar — en rad per begäran, se [[M20 Kontot]] § 130
     * och [[Konton och åtkomst]] § email_change.
     *
     * **Raden hänger på personen och inte på adressen**, till skillnad från
     * `magic_link_token`: den som bekräftar bytet måste vara samma användare
     * som begärde det, och App\Actions\Account\ConfirmEmailChange jämför
     * `user_id` innan något skrivs. En obekräftad rad är en pågående begäran;
     * en bekräftad rad är historik över ett byte som redan skett.
     *
     * @return HasMany<EmailChange, $this>
     */
    public function emailChanges(): HasMany
    {
        return $this->hasMany(EmailChange::class);
    }

    /**
     * Tipsen personen kryssat bort i informationsytan — en rad per nyckel,
     * se [[M19 Dashboarden]] § 128 och App\Support\Tips.
     *
     * **Per användare och per nyckel, och därför en tabell och ingen flagga.**
     * Det dolda tillståndet följer personen mellan webbläsare (issuens krav 1)
     * och gäller ett tips i taget (krav 2): ett tips som läggs till senare har
     * ingen rad här och visas därför även för den som dolt allt som fanns
     * förut. Relationen bär ingen åtkomst och ingen regel — vilka nycklar som
     * finns står i App\Support\Tips, och
     * App\Http\Controllers\DismissedTipController prövar den innan något
     * skrivs hit.
     *
     * @return HasMany<DismissedTip, $this>
     */
    public function dismissedTips(): HasMany
    {
        return $this->hasMany(DismissedTip::class);
    }

    /**
     * Personens passkeys (issue 549 · [[ADR-0105 Passkeys]]). Högst
     * `Passkey::MAX_PER_USER`.
     *
     * @return HasMany<Passkey, $this>
     */
    public function passkeys(): HasMany
    {
        return $this->hasMany(Passkey::class);
    }

    /**
     * Se [[ADR-0013 Språk och i18n]] § Konsekvenser: "användarens locale
     * åsidosätter kontots." Är `locale` satt på användaren används den
     * rakt av.
     *
     * Är den NULL faller vi tillbaka på kontots — men bara när personen är
     * medlem i exakt ETT konto. Fler än ett konto (en B2B-personal som
     * hör till flera organisationer) är ett gränsfall dokumentationen inte
     * tar upp, se PR #34-uppföljningen "Frågor och antaganden": det finns
     * inget entydigt "kontot" att falla tillbaka på då, och att gissa ett
     * (t.ex. först skapade, eller det med rollen `owner`) vore att hitta på
     * en regel ingen bett om. Returnerar i stället NULL, som
     * `LocaleResolver` gör till katalogen `en`.
     *
     * Svaret är locale-strängen (`sv_SE`), inte en språkkatalog, och prövar
     * inte vem som får svenska. Det läser App\Support\Notification\
     * LocaleResolver och profilsidan.
     */
    public function chosenLocale(): ?string
    {
        if ($this->locale !== null) {
            return $this->locale;
        }

        $accounts = $this->accounts;

        return $accounts->count() === 1 ? $accounts->first()->locale : null;
    }

    /**
     * Språket Laravel skriver mejl och notifikationer till personen på
     * ([[ADR-0133 Svenska som andra språk]] § 7): alltid en katalog, `en`
     * eller `sv`, och aldrig `null`. Ett `null` hade gett mejlet det språk
     * anropet råkar ha, alltså avsändarens. Regeln ägs av
     * App\Support\Notification\LocaleResolver::forUser().
     */
    public function preferredLocale(): string
    {
        return app(LocaleResolver::class)->forUser($this);
    }

    /**
     * Personens tidszon, med kontots som reserv och appens som sista utväg
     * ([[Konton och åtkomst]] § user: `timezone` åsidosätter kontots värden
     * för den här personen).
     *
     * **Regeln bor här och inte i anroparen** (issue 135). Den fanns tidigare
     * som två privata kopior — App\Http\Controllers\DashboardController::
     * timezoneFor() och App\Support\Notification\QuietHours::timezoneFor() —
     * och två kopior av samma regel är förr eller senare två svar på samma
     * fråga. QuietHours har sin kvar än så länge; den rörs inte av issue 135.
     *
     * `first()` är godtyckligt när användaren har flera konton — accepterat,
     * en gissning är bättre än UTC. Samma resonemang som `chosenLocale()`
     * och QuietHours::timezoneFor(); `account.timezone` är till skillnad från
     * `user.timezone` inte nullable, så reserven finns alltid.
     */
    public function preferredTimezone(): string
    {
        $timezone = $this->timezone;

        if ($timezone === null && $this->accounts->isNotEmpty()) {
            $timezone = $this->accounts->first()->timezone;
        }

        return $timezone ?? config('app.timezone');
    }

    /**
     * Personens kalenderdatum — vad "idag" betyder för henne (issue 135).
     *
     * **Datumet är midnatt i APPENS tidszon, inte i hennes.** `due_at` och
     * `visible_from` är DATE-kolumner som lagras och jämförs i UTC, och
     * `Carbon::today('Europe/Stockholm')` är ett annat ÖGONBLICK än midnatt i
     * UTC — 22:00 dagen innan. Jämförs det med en DATE-kolumn blir svaret fel,
     * både med `lessThan()` och rakt in i `whereDate()`. Tidszonen används
     * därför bara för att avgöra VILKET datum hon är i; själva datumet byggs
     * om till appens tidszon. Frågorna läser `toDateString()`.
     */
    public function today(): Carbon
    {
        return Carbon::parse(Carbon::now($this->preferredTimezone())->toDateString());
    }
}
