<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Account\SetAccountRequireTwoFactor;
use App\Actions\Security\RevokeSession;
use App\Actions\TrustedContact\ListTrustedContacts;
use App\Actions\User\DeleteUser;
use App\Exceptions\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateRequireTwoFactorRequest;
use App\Models\Account;
use App\Models\Container;
use App\Models\Passkey;
use App\Models\SecurityLog;
use App\Models\TotpRecoveryCode;
use App\Models\User;
use App\Support\Auth\TwoFactorRequirement;
use App\Support\Frontend\ApiErrorTranslator;
use App\Support\Security\DeviceName;
use App\Support\Security\IpGroup;
use App\Support\Sort\NameOrder;
use App\Support\User\DeletionBlocker;
use App\Support\User\DeletionWarning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Säkerhetssidan — ytan där tvåfaktorn slås på, stängs av och förses med
 * återställningskoder, se issue 53b.
 *
 * **Bara läsning.** Kontrollern renderar vyn och svarar med fem frågor:
 * har kontot ett lösenord, har det en bekräftad TOTP, när bekräftades den,
 * hur många oförbrukade återställningskoder finns kvar, och vad en
 * personradering skulle göra (issue 145). Den skriver ingenting, och den har
 * ingen affärslogik — allt som ändrar tillstånd görs
 * av App\Support\Auth\TotpBroker och App\Support\Auth\RecoveryCodeBroker,
 * bakom de fyra rutter som redan finns sedan issue 6a–6c
 * ([[ADR-0021 Frontendteknik]], [[ADR-0024 Tunna controllers och actions]]).
 * Formulären i vyn postar dit: POST /totp, POST /totp/confirm,
 * DELETE /totp, POST /totp/recovery-codes.
 *
 * **Lösenordsformuläret är undantaget sedan issue 129.** Det postar till
 * PUT /settings/security/password, och skrivningen bor i
 * App\Http\Controllers\Settings\PasswordController — den rör `user` och
 * ingenting på den här sidan, och tvåfaktorns brokrar äger den inte.
 *
 * **De två engångshemligheterna, issue 53b § Beslut 3.** `totp_uri` och
 * `recovery_codes` ligger i sessionens *flash* — App\Http\Controllers\Auth\TotpController
 * och App\Http\Controllers\Auth\RecoveryCodeController lägger dem där med
 * `back()->with(...)` — och läses här ur sessionen. Laravel tömmer flash
 * efter nästa request, så en omladdning av sidan visar dem inte igen:
 * `TotpBroker::generate()` och `RecoveryCodeBroker::generate()` returnerar
 * sina hemligheter en enda gång, och databasen har bara bcrypt-hashar.
 *
 * De är sidprops och aldrig delade props. En hemlighet i
 * HandleInertiaRequests::share() hamnar i HTML-källan på varje sida
 * användaren besöker under samma request-cykel — se issue 51 § Beslut 5.
 * `session()->keep()` eller `reflash()` är fel svar av samma skäl: att
 * förlänga en flash är att göra engångsvisningen tvågångs.
 *
 * **Inloggningshistoriken, issue 117.** Sedan issue 113 skriver
 * App\Http\Controllers\Auth\AuthenticatedSessionController,
 * MagicLinkLoginController och App\Http\Requests\Auth\LoginRequest varsin rad
 * i `security_log`, och den här sidan är den ENDA ytan där användaren får
 * läsa ur den: sina egna inloggningar, de tjugo senaste, med tid, enhetsnamn
 * och utfall ([[ADR-0043 Tre loggar]] § Säkerhetsloggen — *det bästa skyddet
 * mot ett kapat konto: användaren upptäcker det själv*). Resten av
 * säkerhetsloggen är vår.
 *
 * Tre saker om den listan. **Raderna kommer färdiga och vyn tolkar
 * ingenting**: `device_name` är enhetsnamnet App\Support\Security\DeviceName
 * tolkade när raden skrevs, och `succeeded` är avgjort här — vyn väljer bara
 * ordet. **`ip_group` följer aldrig med**: pseudonymen är vår, och issue 117
 * visar den inte, varken i vyn eller i proparna. **Urvalet är
 * inloggningshändelserna**, inte varje `auth.*`: tvåfaktor på och av och nya
 * återställningskoder är kontohändelser och inte inloggningar, och de hör
 * till resten.
 *
 * **Personraderingens underlag, issue 145.** `deletion` skickas sedan issue
 * 864 av App\Http\Controllers\Settings\ProfileController, där formuläret
 * ritas; `deletionSummary()` nedan står kvar här eftersom bekräftelsesidan
 * också använder den. Underlaget bär vilka konton som raderas med personen, vilka som lämnas, och vad som i så fall spärrar —
 * räknat av App\Actions\User\DeleteUser, som äger frågan. Vyn visar det och
 * formulerar ingenting själv: spärrarnas koder blir meningar i
 * `lang/en/ui.php`, och kontonas och containrarnas namn slås upp i
 * `deletion()` nedan. Det är samma upplysning som prövningen när länken
 * öppnas vilar på — den som ser en spärr här ser samma spärr där.
 *
 * Rutten bakom `auth` (routes/web.php) — en utloggad besökare skickas till
 * /login av middlewaren och når aldrig den här metoden.
 */
class SecurityController extends Controller
{
    /**
     * Inloggningshändelserna ur säkerhetsloggen — de enda rader användaren
     * får läsa (issue 117 · [[ADR-0043 Tre loggar]] § Säkerhetsloggen).
     *
     * `auth.magic_link` hör hit och inte till resten: ett inlöst magic link ÄR
     * en genomförd inloggning — ett konto utan bekräftad tvåfaktor loggar in
     * i steg ett, ett med i steg två — och utan den raden hade en användare
     * som bara loggar in med länk mötts av en tom historik, precis det skyddet
     * ADR:en finns för att ge.
     */
    private const LOGIN_ACTIONS = [
        SecurityLog::ACTION_LOGIN,
        SecurityLog::ACTION_LOGIN_FAILED,
        SecurityLog::ACTION_MAGIC_LINK,
    ];

    /**
     * De tjugo senaste (issue 117). Fler än så är ingen överblick; är det ett
     * kap syns det i de första raderna.
     */
    private const LOGIN_LIMIT = 20;

    public function __invoke(
        Request $request,
        ListTrustedContacts $listTrustedContacts,
    ): Response {
        $user = $request->user();
        $owned = self::ownedAccount($user);

        return Inertia::render('Settings/Security', [
            // Issue 450 · tvåfaktorkravet för delade containrar (ADR-0092).
            // `sharing` är null för den som inte äger något konto; kryssrutan
            // ritas då inte alls.
            'sharing' => $owned === null ? null : [
                'account' => $owned->ulid,
                'require' => (bool) $owned->require_two_factor,
                'lacking' => TwoFactorRequirement::lackingInAccount($owned, $user)
                    ->map(fn (User $lacking): array => ['ulid' => $lacking->ulid, 'name' => $lacking->name])
                    ->values()
                    ->all(),
                'blocking' => TwoFactorRequirement::requirementsOf($user),
                'ownerEnrolled' => TwoFactorRequirement::satisfiedBy($user),
            ],

            // Lösenordsformulärets andra läge, se issue 129: en användare
            // som bara använt magic link har `password_hash` NULL och ska
            // mötas av "sätt ett lösenord" i stället för ett fält för ett
            // nuvarande lösenord hon inte har. Vyn får ett JA/NEJ och inte
            // hashen — `password_hash` är dold i serialiseringen
            // (`#[Hidden]` på App\Models\User), och den ska inte heller
            // finnas i en sidprop.
            'hasPassword' => $user->password_hash !== null,

            'totpEnabled' => $user->totp_confirmed_at !== null,
            'hasPasskey' => $user->passkeys()->exists(),
            'totpConfirmedAt' => $user->totp_confirmed_at?->toDateString(),

            // Oförbrukade rader, inte antalet utfärdade: en kod som använts
            // vid inloggning är kvar i tabellen men räknas inte — se
            // App\Support\Auth\RecoveryCodeBroker::consume().
            'recoveryCodesRemaining' => TotpRecoveryCode::query()
                ->where('user_id', $user->id)
                ->whereNull('used_at')
                ->count(),

            'totpUri' => $request->session()->get('totp_uri'),
            'recoveryCodes' => $request->session()->get('recovery_codes'),

            // Passkeys (issue 549): bara det personen ser — namn och
            // tider. Nyckelmaterialet är dolt i modellen och lämnar aldrig servern.
            'passkeys' => $user->passkeys()
                ->orderBy('id')
                ->get()
                ->map(fn (Passkey $passkey): array => PasskeyController::present($passkey))
                ->all(),

            'logins' => $this->logins($user),

            'sessions' => $this->sessions($request, $user),

            // Betrodda kontakter, se [[ADR-0112 Konto efter dödsfall]] § 2
            // (issue 588). `trustedContacts` är null för den som inte äger
            // något konto — sektionen ritas då inte alls. `trustedContactOf`
            // är raderna där PERSONEN är kontakt hos någon annan; den listan
            // har inget med kontot att göra.
            'trustedContacts' => $listTrustedContacts->overview($user),
            'trustedContactOf' => $listTrustedContacts->ofUser($user),
        ]);
    }

    /**
     * Slår kontots tvåfaktorkrav på eller av. Behörigheten prövas i
     * actionen; "ägaren saknar tvåfaktor" blir ett formulärfel på
     * `require_two_factor`, aldrig en rå felkod.
     */
    public function updateRequireTwoFactor(
        UpdateRequireTwoFactorRequest $request,
        SetAccountRequireTwoFactor $action,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        $user = $request->user();
        $account = self::ownedAccount($user, $request->input('account'));

        abort_if($account === null, 403);

        try {
            $action->handle($account, $user, $request->boolean('require_two_factor'));
        } catch (ApiException $exception) {
            throw ValidationException::withMessages([
                'require_two_factor' => $translator->message($exception),
            ]);
        }

        return back();
    }

    /**
     * Kontot kryssrutan gäller: ett konto användaren äger eller administrerar.
     */
    private static function ownedAccount(User $user, mixed $ulid = null): ?Account
    {
        return $user->accounts()
            ->wherePivotIn('role', ['owner', 'admin'])
            ->when(is_string($ulid), fn ($query) => $query->where('account.ulid', $ulid))
            ->orderBy('account.id')
            ->first();
    }

    /**
     * Personraderingens underlag, se [[M22 Redo för testare]] § 145 och
     * resources/js/components/UserDeletionSummary.vue: vilka konton som
     * raderas, vilka som lämnas, och vad som i så fall spärrar.
     *
     * **`public static`, för att två sidor visar samma sak.** Sedan
     * 2026-09-28 renderar också bekräftelsesidan bakom mejlets länk de här tre
     * listorna
     * (App\Http\Controllers\Settings\UserDeletionController::confirm()), och
     * det ska vara samma underlag ur samma källa — en avskrift där hade varit
     * en andra sanning om vad raderingen gör. Formen är statisk för att ingen
     * av sidorna äger metoden: den läser `DeleteUser` och slår upp namn, och
     * den rör inget tillstånd.
     *
     * **Uppdelningen räknas av App\Actions\User\DeleteUser, inte här.** Vilka
     * konton som försvinner är samma fråga som raderingen ställer, och en
     * avskrift i en kontroller hade varit en andra sanning om den — den hade
     * glidit isär från raderingen den beskriver. `accountsToDelete()` och
     * `accountsToLeave()` är samma privata uppdelning som `handle()` gör.
     *
     * **Spärrarna kommer som koder med data, och bara det som får visas
     * följer med.** App\Support\User\DeletionBlocker bär konton och containrar
     * som ULID; vyn behöver namnen, och de slås upp här — i en enda fråga per
     * spärr, och bara för de koder som bär data. `legal_hold` är undantaget:
     * den har ingen `$data` alls, och `account`/`containers` blir null och
     * tomt. Att ett konto är spärrat är i sig en uppgift om en pågående
     * utredning, och den ska inte gå att läsa ur en sidprop
     * (DeletionBlocker::legalHold()).
     *
     * **Upplysningarna har samma form och samma uppslag.** Sedan
     * [[ADR-0045 Radering av konto och person]] § Uppföljning 2026-11-14 är
     * en delad container ingen spärr utan en upplysning
     * (App\Support\User\DeletionWarning), och den bär kontot, containrarna
     * och medlemmarna som ULID. Här blir de namn — medlemmarna inkluderade,
     * för det är deras namn meningen nämner.
     *
     * Ingen `withTrashed()` på kontona: en person är inte medlem i ett
     * mjukraderat konto — `account` har ingen `deleted_at` — så uppslaget är
     * ett vanligt. Containrarna däremot kan vara mjukraderade, och
     * `containersWithActiveMembers()` räknar dem med flit: en mjukraderad
     * container med aktiva medlemmar kräver samma bekräftelse som en levande,
     * och en upplysning vars namn inte går att slå upp vore en upplysning utan
     * innehåll.
     *
     * @return array{
     *     accountsToDelete: list<array{ulid: string, name: string}>,
     *     accountsToLeave: list<array{ulid: string, name: string}>,
     *     blockers: list<array{code: string, account: string|null, containers: list<string>}>,
     *     warnings: list<array{code: string, account: string|null, containers: list<string>, members: list<string>}>
     * }
     */
    public static function deletionSummary(User $user, DeleteUser $deleteUser): array
    {
        /** @var list<array{ulid: string, name: string}> $toDelete */
        $toDelete = $deleteUser->accountsToDelete($user)
            ->map(fn (Account $account): array => [
                'ulid' => $account->ulid,
                'name' => $account->name,
            ])
            ->values()
            ->all();

        /** @var list<array{ulid: string, name: string}> $toLeave */
        $toLeave = $deleteUser->accountsToLeave($user)
            ->map(fn (Account $account): array => [
                'ulid' => $account->ulid,
                'name' => $account->name,
            ])
            ->values()
            ->all();

        return [
            'accountsToDelete' => $toDelete,
            'accountsToLeave' => $toLeave,
            'blockers' => array_map(
                fn (DeletionBlocker $blocker): array => [
                    'code' => $blocker->code,
                    // `data` är tom för legal_hold, och då blir båda null
                    // respektive tomma — se docblocket ovan.
                    'account' => self::accountName($blocker->data['account'] ?? null),
                    'containers' => self::containerNames($blocker->data['containers'] ?? []),
                ],
                $deleteUser->blockers($user),
            ),
            'warnings' => array_map(
                fn (DeletionWarning $warning): array => [
                    'code' => $warning->code,
                    // Samma form som spärrarna: `data` är alltid satt för
                    // den enda sorten, men uppslagen tål att fältet saknas.
                    'account' => self::accountName($warning->data['account'] ?? null),
                    'containers' => self::containerNames($warning->data['containers'] ?? []),
                    'members' => self::userNames($warning->data['members'] ?? [], $user),
                ],
                $deleteUser->warnings($user),
            ),
        ];
    }

    /**
     * Kontots namn ur dess ULID, eller null när inget ULID följde med.
     *
     * ULID:et och inte `id`: App\Support\User\DeletionBlocker bär bara
     * identifierare utåt, och löpnummer läcker aldrig ut (AGENTS.md
     * § Databaskonventioner).
     */
    private static function accountName(mixed $ulid): ?string
    {
        if (! is_string($ulid)) {
            return null;
        }

        $name = Account::query()->where('ulid', $ulid)->value('name');

        return is_string($name) ? $name : null;
    }

    /**
     * Containrarnas namn ur deras ULID:er. `withTrashed()` av samma skäl som i
     * DeleteUser::containersWithActiveMembers(): en mjukraderad container med
     * aktiva medlemmar är en spärr, och en spärr ska gå att läsa.
     *
     * @return list<string>
     */
    private static function containerNames(mixed $ulids): array
    {
        if (! is_array($ulids)) {
            return [];
        }

        $ulids = array_values(array_filter($ulids, is_string(...)));

        if ($ulids === []) {
            return [];
        }

        /** @var list<string> $names */
        $names = Container::withTrashed()
            ->whereIn('ulid', $ulids)
            ->pluck('name')
            ->values()
            ->all();

        return $names;
    }

    /**
     * Medlemmarnas namn ur deras ULID:er.
     *
     * Samma ordning som App\Actions\User\DeleteUser::membersOf() valde
     * raderna i: namn och sedan id, så listan i meningen är densamma varje
     * gång. En medlem som inte längre finns ger ingen rad — listan kortas
     * hellre än visar ett ULID i meningen.
     *
     * @return list<string>
     */
    private static function userNames(mixed $ulids, User $viewer): array
    {
        if (! is_array($ulids)) {
            return [];
        }

        $ulids = array_values(array_filter($ulids, is_string(...)));

        if ($ulids === []) {
            return [];
        }

        /** @var list<string> $names */
        $names = NameOrder::orderBy(User::query()->whereIn('ulid', $ulids), $viewer, 'name')
            ->orderBy('id')
            ->pluck('name')
            ->values()
            ->all();

        return $names;
    }

    /**
     * Användarens egna webbsessioner, nyast först (ADR-0104 § 2).
     *
     * **Sessions-id:t följer aldrig med.** `key` är dess SHA-256 och det enda
     * vyn kan skicka tillbaka; hela IP-adressen följer inte heller med, bara
     * gruppen. `current` är sessionen som begär sidan — den får ingen
     * Delete-knapp.
     *
     * @return list<array{key: string, device_name: string|null, network: string|null, last_activity: string, current: bool}>
     */
    private function sessions(Request $request, User $user): array
    {
        $currentId = $request->session()->getId();

        return array_map(fn (object $row): array => [
            'key' => hash('sha256', $row->id),
            'device_name' => DeviceName::from($row->user_agent),
            'network' => $row->ip_address === null ? null : IpGroup::from($row->ip_address),
            'last_activity' => Carbon::createFromTimestamp($row->last_activity)->toIso8601String(),
            'current' => $row->id === $currentId,
        ], RevokeSession::sessionsOf($user));
    }

    /**
     * Användarens tjugo senaste inloggningar, nyast först.
     *
     * `user_id` är hela urvalet: raderna är användarens EGNA, och en rad utan
     * användare — en misslyckad inloggning mot en adress som inte finns —
     * tillhör ingen och kan därför aldrig synas här.
     *
     * `succeeded` är utfall och inte handling: en misslyckad inloggning är den
     * enda som inte lyckades, och vyn behöver bara veta det — vilken av
     * handlingarna raden bar är vår sak.
     *
     * Sekundordningen är `id` och inte en andra tidsstämpel: två försök inom
     * samma sekund är det vanliga vid ett intrångsförsök, och utan den hade
     * deras inbördes ordning varit databasens.
     *
     * @return list<array{created_at: string, device_name: string|null, succeeded: bool}>
     */
    private function logins(User $user): array
    {
        return SecurityLog::query()
            ->where('user_id', $user->id)
            ->whereIn('action', self::LOGIN_ACTIONS)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::LOGIN_LIMIT)
            ->get()
            ->map(fn (SecurityLog $log): array => [
                'created_at' => $log->created_at->toIso8601String(),
                'device_name' => $log->device_name,
                'succeeded' => $log->action !== SecurityLog::ACTION_LOGIN_FAILED,
            ])
            ->all();
    }
}
