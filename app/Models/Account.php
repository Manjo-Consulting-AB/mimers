<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use RuntimeException;
use WeakMap;

/**
 * Ägarenheten i systemet, se [[Konton och åtkomst]] § account och
 * [[ADR-0002 Konto äger container]]. Ett privatkonto är bara ett konto med
 * en enda medlem — samma tabell som en organisation med flera.
 *
 * Inget soft delete: kontolivscykeln går via `status`
 * (`active` | `read_only` | `closed`), inte via `deleted_at`.
 *
 * `currency` är kontots valuta och botten i valutans arv, se [[ADR-0037
 * Valutans arv]] och issue 85. Den är OBLIGATORISK av samma skäl som
 * `locale`, `timezone` och `unit_system`: kontot är nivån som svarar på vad
 * en global summa betyder, och ett `null` där hade lämnat containerns arv
 * (`Container::effectiveCurrency()`) utan något att falla tillbaka på.
 *
 * Värdet sätts av kolumnens default när kontot skapas — registreringen frågar
 * aldrig efter det ([[ADR-0037 Valutans arv]] § Konsekvenser) — och en
 * ändring gäller bara NYA poster: ingen befintlig `item_transaction`-rad märks
 * någonsin om, för det som står i en rad är vad som betalades.
 */
#[Fillable(['type', 'name', 'locale', 'timezone', 'unit_system', 'currency', 'status', 'read_only_reason', 'registration_ip'])]
#[RouteKey('ulid')]
class Account extends Model
{
    /** @use HasFactory<AccountFactory> */
    use HasFactory, HasUlid;

    /**
     * Tabellen heter `account`, inte Eloquents standardplural `accounts`.
     */
    protected $table = 'account';

    /**
     * Ett dödsfall är anmält men inte prövat. Kontot fungerar som vanligt,
     * men `EstateCase::pauses()` svarar ja och hårdraderingen pausas. Sätts
     * bara av `estate:link` ([[ADR-0112 Konto efter dödsfall]] § 9).
     */
    public const DECEASED_STATUS_REPORTED = 'reported';

    /**
     * Dödsfallet är prövat och kontot låst. Sätts av `estate:confirm-death`
     * (issue 586); till dess skrivs inget sådant värde.
     */
    public const DECEASED_STATUS_CONFIRMED = 'confirmed';

    /**
     * Registrerings-IP:t lämnar aldrig servern (Beslut 7). Kolumnen finns
     * bara för den nattliga missbruksrapporten (50b) och gallras efter
     * config('konton.registration_ip_retention_days'); ingen resurs, ingen
     * rutt och inget exportfält läser den. `$hidden` hindrar en framtida
     * toArray() från att läcka den.
     *
     * @var list<string>
     */
    protected $hidden = ['registration_ip'];

    /**
     * `transfer_bonus_granted_at` är mottagarkontots spärr mot att få
     * ägarbytesbonusen mer än en gång — NULL betyder "aldrig fått den", se
     * issue 49 och [[ADR-0017 Missbruksvektorer]] § 4. Kolumnen sätts av
     * accepttransaktionen, aldrig av en request, och står därför inte i
     * #[Fillable] ovan.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transfer_bonus_granted_at' => 'datetime',
            'versioning_max_versions' => 'integer',
            'require_two_factor' => 'boolean',
            'deceased_reported_at' => 'datetime',
            'deceased_confirmed_at' => 'datetime',
            'founder_price_until' => 'datetime',
        ];
    }

    /**
     * Är dödsfallet bekräftat? Då är kontot låst: inloggning nekas och
     * skrivning nekas enligt regel 4, se [[Konton och åtkomst]]
     * § Konto efter dödsfall och [[ADR-0112 Konto efter dödsfall]] § 9.
     * Sätts bara av `estate:confirm-death` och nollställs av `estate:revert`.
     */
    public function isDeceasedConfirmed(): bool
    {
        return $this->deceased_status === self::DECEASED_STATUS_CONFIRMED;
    }

    /**
     * Är kontot fryst för skrivning? Status `read_only` eller `closed`, eller
     * ett bekräftat dödsfall. Läsning påverkas aldrig.
     */
    public function isFrozen(): bool
    {
        return in_array($this->status, ['read_only', 'closed'], true)
            || $this->isDeceasedConfirmed();
    }

    /**
     * Är personen medlem i ett konto vars dödsfall är bekräftat? Frågan
     * ställs av inloggningens alla vägar, API-middlewaret, MCP och
     * kalenderflödet — ett låst konto ska inte kunna användas genom någon
     * av dem, se [[ADR-0112 Konto efter dödsfall]] § 9.
     *
     * Frågan läses på PERSONENS konton och inte på ett konto som råkar ägas
     * av någon annan: en mottagare med giltig åtkomst till en låst container
     * är medlem i sitt eget, levande konto och ska fortfarande kunna läsa
     * containern (regel 4).
     */
    public static function hasConfirmedDeceased(User $user): bool
    {
        // Relationen läses som egenskap och inte som fråga: listan behövs
        // redan av policies och omfångsupplösningen, och en förladdad
        // `accounts` återanvänds där i stället för att kosta en andra fråga.
        return $user->accounts
            ->contains(fn (Account $account): bool => $account->isDeceasedConfirmed());
    }

    /**
     * Kontots medlemmar. Rollen (`owner` | `admin` | `member`) lagras på
     * kopplingstabellen `account_user`, se [[Konton och åtkomst]]
     * § account_user.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'account_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Kontots prenumeration, om den finns — högst en rad, se issue 25 §
     * Beslut 5. Bara relationen läggs till här; uppslaget som 27, 28 och 29
     * behöver är currentPlan(), nedan.
     *
     * @return HasOne<Subscription, $this>
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /**
     * Kontots webhook-endpoints (issue 37a § Beslut 3). Relationen finns för
     * att routes/api.php nästlar {webhook} under {account} med
     * scopeBindings() — Laravel löser den nästlade bindningen genom just den
     * här metoden (App\Models\Account → webhooks()), så utan den går en
     * endpoint i konto B att ändra via konto A:s rutt.
     *
     * @return HasMany<WebhookEndpoint, $this>
     */
    public function webhooks(): HasMany
    {
        return $this->hasMany(WebhookEndpoint::class);
    }

    /**
     * Kontots mallar — containers kategorier och fält som sparats för att
     * användas igen, se [[ADR-0089 Egna fält på items]] § Riktning 6 och
     * [[Items och organisation]] § container_template (issue 421).
     *
     * Relationen bär ingen åtkomst: mallar nås bara av kontots medlemmar,
     * och frågan ställs genom App\Models\ContainerTemplate::scopeMemberOf().
     * En mjukraderad mall är inte med (SoftDeletes globala scope) och
     * upptar därför ingen av de 50 platserna.
     *
     * @return HasMany<ContainerTemplate, $this>
     */
    public function templates(): HasMany
    {
        return $this->hasMany(ContainerTemplate::class);
    }

    /**
     * Kontots betrodda kontakter, se [[ADR-0112 Konto efter dödsfall]] § 2
     * och [[Konton och åtkomst]] § trusted_contact (issue 588).
     *
     * Relationen bär både levande och återkallade rader; den som listar dem
     * filtrerar på `revoked_at`. Taket på fem gäller bara levande rader.
     *
     * @return HasMany<TrustedContact, $this>
     */
    public function trustedContacts(): HasMany
    {
        return $this->hasMany(TrustedContact::class);
    }

    /**
     * Kontots medlemskap i en familj — raden där kontot är medlem, om det
     * finns någon, se [[Planer och kvoter]] § family_member och
     * [[ADR-0128 Pro+ Familj]].
     *
     * @return HasOne<FamilyMember, $this>
     */
    public function familyMembership(): HasOne
    {
        return $this->hasOne(FamilyMember::class, 'account_id');
    }

    /**
     * Familjens medlemmar — raderna där kontot är betalare.
     *
     * @return HasMany<FamilyMember, $this>
     */
    public function familyMembers(): HasMany
    {
        return $this->hasMany(FamilyMember::class, 'payer_account_id');
    }

    /**
     * Free-planen delad per request, så att de delade propsen kostar samma
     * antal frågor för tre konton som för ett (issue 51 § Beslut 3).
     *
     * WeakMap:en nycklas på requesten och töms när den collectas. En
     * processbred statisk cache vore fel: testsviten ändrar planrader
     * (sättPlangräns()) i samma PHP-process, och en cachad modell skulle
     * bära en annan tests limits in i nästa. Den töms dessutom när en
     * Plan-rad sparas eller raderas.
     *
     * @var WeakMap<object, Plan>|null
     */
    private static ?WeakMap $freePlans = null;

    /**
     * Tömmer den delade free-planen när en planrad ändras. Registreras på
     * Plan-modellen från Accounts boot, så att Plan.php inte behöver röras.
     */
    protected static function booted(): void
    {
        Plan::saved(static function (): void {
            self::$freePlans = null;
        });

        Plan::deleted(static function (): void {
            self::$freePlans = null;
        });
    }

    /**
     * Kontots EGNA plan — prenumerationen, eller `free` — utan familjeregeln.
     *
     * Reglerna, i ordning (issue 25 § Beslut 6): inga subscription-rad →
     * `free`; raden bär sin plan → prenumerationens plan; annars `free`.
     * Vad "bär sin plan" betyder står i `Subscription::isCurrent()`, och
     * bara där (issue 265 § Beslut 1): en `active`-rad vars
     * `current_period_end` passerat faller alltså till `free`, medan
     * `past_due` behåller sin plan oavsett datum — en utebliven betalning ger
     * read_only och frist, inte en omedelbar krympning av kvoten (nedgraderingen
     * är issue 28). En `cancelled`-rad bär aldrig sin plan.
     *
     * Saknas free-planen är systemet trasigt och det ska märkas — kasta
     * hellre än att returnera null, annars ärver varje kontroll i 27 en
     * nullkontroll som ingen kommer att skriva. Undantaget är ett
     * RuntimeException, inte ModelNotFound: en saknad grundrad är ett
     * serverfel (500), aldrig en 404 mot klienten.
     *
     * Familjens betalare läser alltid sin egen plan genom den här metoden,
     * aldrig currentPlan(), så att frågan inte kan gå i ring (ADR-0128).
     */
    public function ownPlan(): Plan
    {
        $subscription = $this->subscription;

        if ($subscription !== null && $subscription->isCurrent()) {
            $plan = $subscription->plan;

            if ($plan !== null) {
                return $plan;
            }
        }

        return self::freePlan();
    }

    /**
     * Den plan som gäller för kontot just nu — aldrig null.
     *
     * Är kontot medlem i en familj vars betalare har `family_members` över 0
     * gäller betalarens plan (ADR-0128 Pro+ Familj). Annars gäller kontots
     * egen plan, ownPlan(). Betalarens plan läses alltid med ownPlan(), så
     * frågan kan inte gå i ring.
     */
    public function currentPlan(): Plan
    {
        $membership = $this->familyMembership;

        if ($membership !== null) {
            $payerPlan = $membership->payer->ownPlan();
            $familyMembers = $payerPlan->planLimit('family_members');

            if (is_int($familyMembers) && $familyMembers > 0) {
                return $payerPlan;
            }
        }

        return $this->ownPlan();
    }

    /**
     * Free-planen, delad per request så att uppslaget inte kostar en fråga
     * per konto i de delade propsen.
     *
     * Delningen gäller bara en pågående HTTP-rutt (`request()->route()` är
     * satt): i konsol och direkta modelanrop — inklusive tester som anropar
     * exportbyggare eller kvotprövningen två gånger i samma process — läses
     * raden varje gång, så att en ändrad plan och en mätning av antalet
     * frågor inte påverkas av en cache.
     */
    private static function freePlan(): Plan
    {
        if (! app()->bound('request')) {
            return self::lookupFreePlan();
        }

        $request = app('request');

        if ($request->route() === null) {
            return self::lookupFreePlan();
        }

        self::$freePlans ??= new WeakMap;

        return self::$freePlans[$request] ??= self::lookupFreePlan();
    }

    private static function lookupFreePlan(): Plan
    {
        return Plan::query()->where('code', 'free')->first()
            ?? throw new RuntimeException('Grundplanen [free] saknas i tabellen plan.');
    }

    /**
     * Läs en gräns ur kontots gällande plan. Den enda vägen in i limits för
     * kod utanför Plan, se issue 25 § Beslut 6 och 7.
     */
    public function planLimit(string $key): int|bool|null
    {
        return $this->currentPlan()->planLimit($key);
    }

    /**
     * SQL-uttrycket för kontots aktivitetstidpunkt — den senaste aktiviteten
     * bland medlemmarna, med `created_at` som fallback (innebörden beskrivs
     * i scopeInactiveSince nedan). Samma sträng används i scopets WHERE och
     * selectas som kolumn av App\Console\AdvancesAccountLifecycle för
     * loggradens `inactive_since`: definitionen formuleras en gång, inte en
     * gång i SQL och en gång om i PHP.
     */
    public static function inactiveSinceExpression(): string
    {
        return 'COALESCE('
            .'(SELECT MAX(user.last_active_at)'
            .' FROM account_user'
            .' JOIN user ON user.id = account_user.user_id'
            .' WHERE account_user.account_id = account.id),'
            .' account.created_at)';
    }

    /**
     * Konton som saknar en prenumeration som bär sin plan — varken sin egen
     * eller en familjs betalares. En medlem i en familj vars betalare har en
     * aktuell prenumeration räknas som ett konto med aktiv prenumeration
     * ([[ADR-0128 Pro+ Familj]] § Utformat av Claude), och undantas därför
     * på samma sätt som ett konto med egen aktuell prenumeration.
     *
     * Regeln för vad som bär sin plan är `Subscription::scopeCurrent()`,
     * precis som förut; ett utgånget Pro undantar alltså inte.
     *
     * @param  Builder<Account>  $query
     * @return Builder<Account>
     */
    public function scopeWithoutCurrentSubscription(Builder $query): Builder
    {
        return $query
            ->whereDoesntHave('subscription', function (Builder $q): void {
                /** @var Builder<Subscription> $q */
                $q->current();
            })
            ->whereDoesntHave('familyMembership', function (Builder $q): void {
                /** @var Builder<FamilyMember> $q */
                $q->whereHas('payer', function (Builder $payer): void {
                    /** @var Builder<Account> $payer */
                    $payer->whereHas('subscription', function (Builder $subscription): void {
                        /** @var Builder<Subscription> $subscription */
                        $subscription->current();
                    });
                });
            });
    }

    /**
     * Bär kontot en prenumeration just nu — sin egen, eller betalarens när
     * kontot är medlem i en familj? Samma villkor som
     * `scopeWithoutCurrentSubscription()`, men läst på en rad för de
     * prövningar som görs om under radlås i livscykeljobben.
     *
     * Med `$lock = true` låses prenumerationsraden (och medlemsraden), så
     * att en betalning som går igenom samtidigt hinner före.
     */
    public function hasCurrentSubscription(bool $lock = false): bool
    {
        $own = Subscription::query()
            ->where('account_id', $this->getKey())
            ->current();

        if ($lock) {
            $own->lockForUpdate();
        }

        if ($own->first() !== null) {
            return true;
        }

        $membership = FamilyMember::query()
            ->where('account_id', $this->getKey());

        if ($lock) {
            $membership->lockForUpdate();
        }

        $row = $membership->first();

        if ($row === null) {
            return false;
        }

        $payerSubscription = Subscription::query()
            ->where('account_id', $row->payer_account_id)
            ->current();

        if ($lock) {
            $payerSubscription->lockForUpdate();
        }

        return $payerSubscription->first() !== null;
    }

    /**
     * Konton vars aktivitet ligger FÖRE $cutoff — kontolivscykelns enda
     * definition av inaktivitet (issue 29 § Beslut 1), anropad av
     * App\Console\AdvancesAccountLifecycle (29a) och av 29b:s raderingsjobb.
     * Formulera villkoret aldrig en andra gång någon annanstans: två
     * formuleringar kan glida isär, och 29b ska använda exakt samma
     * definition som påminnelsen och stängningen.
     *
     * Kontots aktivitet är den senaste aktiviteten bland dess medlemmar —
     * `MAX(user.last_active_at)` över `account_user`. Den härleds och lagras
     * aldrig: en denormaliserad `account.last_active_at`-kolumn vore en
     * andra sanning som kunde säga emot medlemmarnas egna tidsstämplar.
     * `user.last_active_at` skrivs av App\Http\Middleware\UpdateLastActiveAt
     * på varje autentiserat API-anrop, se [[Konton och åtkomst]] § user.
     *
     * `COALESCE` faller tillbaka på `account.created_at` när MAX ger NULL —
     * ett konto utan medlemmar (eller vars medlemmar aldrig gjort ett anrop)
     * har ingen aktivitet alls och räknas som inaktivt sedan kontot
     * skapades. Utan fallbacken vore det osynligt för hela förloppet.
     *
     * @param  Builder<Account>  $query
     * @return Builder<Account>
     */
    public function scopeInactiveSince(Builder $query, Carbon $cutoff): Builder
    {
        return $query->whereRaw(static::inactiveSinceExpression().' < ?', [$cutoff]);
    }
}
