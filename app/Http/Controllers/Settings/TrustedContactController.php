<?php

namespace App\Http\Controllers\Settings;

use App\Actions\TrustedContact\AcceptTrustedContactInvitation;
use App\Actions\TrustedContact\AddTrustedContact;
use App\Actions\TrustedContact\ExecuteTrustedContactRequest;
use App\Actions\TrustedContact\ListTrustedContacts;
use App\Actions\TrustedContact\RecentLogin;
use App\Actions\TrustedContact\RequestTrustedContactAccess;
use App\Actions\TrustedContact\RevokeTrustedContact;
use App\Actions\TrustedContact\UpdateTrustedContact;
use App\Exceptions\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreTrustedContactRequest;
use App\Http\Requests\Settings\UpdateTrustedContactRequest;
use App\Models\TrustedContact;
use App\Models\TrustedContactRequest;
use App\Models\User;
use App\Support\Auth\TwoFactorRequirement;
use App\Support\Frontend\ApiErrorTranslator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Betrodda kontakter — säkerhetssidans sektion och mejlets landningssida, se
 * [[ADR-0112 Konto efter dödsfall]] § 2 och [[Konton och åtkomst]]
 * § trusted_contact (issue 588).
 *
 * **Ägarens fyra handlingar bor här.** Lägg till, ändra och ta bort kräver
 * att personen äger kontot och att inloggningen nyligen bekräftats
 * (App\Actions\TrustedContact\RecentLogin). Läsningen av listan bor i
 * App\Actions\TrustedContact\ListTrustedContacts, som SecurityController
 * anropar för sidpropparna — kontrollern formulerar ingen egen fråga.
 *
 * **Kontakten har två vägar in.** Dels mejlets sida, som `open()` lägger
 * tokenet i sessionen för och `show()` renderar, dels sin egen säkerhetssida
 * där en accepterad kontakt kan avböja med samma `destroy()` som ägaren
 * använder. Vilken av de två rollerna anroparen har avgör vilken väg som
 * gäller — och en rad som varken är hennes eller på hennes konto ger 404,
 * aldrig 403, så ett gissat ULID inte avslöjar att raden finns.
 *
 * **Tokenet ligger i sessionen efter första klicket.** `open()` är den enda
 * rutten utanför `auth`, eftersom en utloggad mottagare annars möts av
 * inloggningssidan innan tokenet hunnit sparas. Efter omdirigeringen kräver
 * sidan inloggning, som issuen säger. Det är samma mönster som
 * App\Http\Controllers\InvitationResponseController::open() — tokenet syns i
 * åtkomstloggen en gång, i mejlets länk, och inte i sidans URL efteråt.
 *
 * **Webben översätter felkoderna.** Actions kastar App\Exceptions\Api\
 * ApiException med stabila koder; här blir de ett formulärfel på
 * `trusted_contact` (ägarens formulär) eller `invitation` (mejlets sida)
 * genom App\Support\Frontend\ApiErrorTranslator. Ingen rå JSON-kod når
 * webbläsaren (AGENTS.md § Felformat i API:et gäller `/api`).
 */
class TrustedContactController extends Controller
{
    /**
     * Sessionsnyckeln för tokenet ur mejlets länk. Ett värde, inte en tabell:
     * en inbjudan i taget är det som gäller, och en ny länk skriver över den
     * förra.
     */
    private const SESSION_KEY = 'trusted_contact_invitation';

    /**
     * POST /settings/security/trusted-contacts — lägg till.
     */
    public function store(
        StoreTrustedContactRequest $request,
        AddTrustedContact $addTrustedContact,
        ListTrustedContacts $listTrustedContacts,
        RecentLogin $recentLogin,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $account = $listTrustedContacts->accountFor($user);

        abort_if($account === null, 403);

        $this->assertRecentLogin($request, $recentLogin);

        try {
            $addTrustedContact->handle(
                $user,
                $account,
                $request->contactData(),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ApiException $exception) {
            throw ValidationException::withMessages([
                'trusted_contact' => $translator->message($exception),
            ]);
        }

        return back()->with('status', 'trusted-contact-added');
    }

    /**
     * PATCH /settings/security/trusted-contacts/{ulid} — ändra.
     */
    public function update(
        UpdateTrustedContactRequest $request,
        string $trustedContact,
        UpdateTrustedContact $updateTrustedContact,
        RecentLogin $recentLogin,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $contact = $this->ownedContact($user, $trustedContact);

        $this->assertRecentLogin($request, $recentLogin);

        try {
            $updateTrustedContact->handle(
                $user,
                $contact->account,
                $contact,
                $request->contactData(),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ApiException $exception) {
            throw ValidationException::withMessages([
                'trusted_contact' => $translator->message($exception),
            ]);
        }

        return back()->with('status', 'trusted-contact-updated');
    }

    /**
     * DELETE /settings/security/trusted-contacts/{ulid} — ägaren tar bort,
     * eller kontakten avböjer.
     */
    public function destroy(
        Request $request,
        string $trustedContact,
        RevokeTrustedContact $revokeTrustedContact,
        RecentLogin $recentLogin,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $contact = TrustedContact::query()
            ->where('ulid', $trustedContact)
            ->with(['account', 'contactUser'])
            ->first();

        abort_if($contact === null, 404);

        $isOwner = $contact->account->users()
            ->wherePivot('role', 'owner')
            ->where('user.id', $user->getKey())
            ->exists();

        $isContact = $contact->contact_user_id !== null
            && $contact->contact_user_id === $user->getKey();

        abort_if(! $isOwner && ! $isContact, 404);

        // Bara ägarens borttagning är en känslig ändring i ADR:ens mening;
        // kontaktens avböjande ger ingen åtkomst och kräver därför ingen
        // färsk inloggning.
        if ($isOwner) {
            $this->assertRecentLogin($request, $recentLogin);
        }

        $revokeTrustedContact->handle(
            $contact,
            $isOwner
                ? RevokeTrustedContact::REASON_OWNER_REMOVED
                : RevokeTrustedContact::REASON_CONTACT_DECLINED,
            $user,
            $request->ip(),
            $request->userAgent(),
        );

        return back()->with('status', 'trusted-contact-removed');
    }

    /**
     * POST /settings/security/trusted-contacts/{trustedContact}/request —
     * kontakten begär åtkomst, se [[ADR-0112 Konto efter dödsfall]] § 3
     * (issue 589).
     *
     * **Bara kontakten själv.** En rad som inte är hennes ger 404, aldrig
     * 403 — samma avvägning som övriga vyer. Tvåfaktorskravet och den enda
     * öppna begäran bor i App\Actions\TrustedContact\
     * RequestTrustedContactAccess.
     */
    public function requestAccess(
        Request $request,
        string $trustedContact,
        RequestTrustedContactAccess $requestTrustedContactAccess,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $contact = TrustedContact::query()
            ->where('ulid', $trustedContact)
            ->first();

        abort_if($contact === null || $contact->contact_user_id !== $user->getKey(), 404);

        try {
            $requestTrustedContactAccess->handle($user, $contact, $request->ip(), $request->userAgent());
        } catch (ApiException $exception) {
            // Ägarbytet kräver TOTP, och en passkey räcker inte: en egen
            // mening, annars säger felet åt henne att logga in med passkey.
            $message = $exception->errorCode() === 'trusted_contact.two_factor_required'
                && ($exception->data()['requires'] ?? null) === 'totp'
                ? (string) trans('ui.error.trusted_contact.two_factor_totp_required')
                : $translator->message($exception);

            throw ValidationException::withMessages([
                'trusted_contact' => $message,
            ]);
        }

        return back()->with('status', 'trusted-contact-request-created');
    }

    /**
     * POST /settings/security/trusted-contact-requests/{trustedContactRequest}/retry
     * — kontakten försöker igen sedan kvoten strypt begäran.
     *
     * **Samma tvåfaktorskrav som begäran.** Ett försök är ett nytt
     * åtkomstanspråk, inte en upprepning av en gammal begäran: en kapad
     * session ska inte kunna verkställa en `blocked_by_quota`-rad utan
     * stark autentisering.
     */
    public function retry(
        Request $request,
        string $trustedContactRequest,
        ExecuteTrustedContactRequest $executeTrustedContactRequest,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $row = TrustedContactRequest::query()
            ->where('ulid', $trustedContactRequest)
            ->with('trustedContact')
            ->first();

        abort_if($row === null || $row->trustedContact->contact_user_id !== $user->getKey(), 404);

        abort_if($row->status !== TrustedContactRequest::STATUS_BLOCKED_BY_QUOTA, 404);

        if (! TwoFactorRequirement::satisfiedBy($user)) {
            throw ValidationException::withMessages([
                'trusted_contact' => $translator->message(
                    ApiException::make('trusted_contact.two_factor_required', [], 403),
                ),
            ]);
        }

        try {
            // Ett nytt försök är bara ett uttryckligt svar när användaren har
            // godkänt begäran. Har hon inte det prövas aktiviteten som på den
            // automatiska vägen: en rad som blockerades på kvoten kan inte
            // kringgå § 4 genom att kontakten frigör utrymme och trycker igen.
            $outcome = $executeTrustedContactRequest->handle(
                $row,
                explicit: $row->decided_at !== null,
            );
        } catch (ApiException $exception) {
            throw ValidationException::withMessages([
                'trusted_contact' => $translator->message($exception),
            ]);
        }

        return back()->with('status', match ($outcome) {
            ExecuteTrustedContactRequest::OUTCOME_EXECUTED => 'trusted-contact-request-executed',
            ExecuteTrustedContactRequest::OUTCOME_BLOCKED_BY_QUOTA => 'trusted-contact-request-blocked',
            ExecuteTrustedContactRequest::OUTCOME_AWAITING_APPROVAL => 'trusted-contact-request-awaiting',
            ExecuteTrustedContactRequest::OUTCOME_OBJECTION => 'trusted-contact-request-objection',
            ExecuteTrustedContactRequest::OUTCOME_HELD => 'trusted-contact-request-held',
            ExecuteTrustedContactRequest::OUTCOME_SKIPPED => 'trusted-contact-request-not-open',
            default => 'trusted-contact-request-unavailable',
        });
    }

    /**
     * GET /trusted-contacts/invitations/{token} — länken i mejlet.
     *
     * Ingen rendering och ingen inloggning: tokenet läggs i sessionen och
     * svaret är en omdirigering. Se klassens docblock.
     */
    public function open(Request $request, string $token): RedirectResponse
    {
        // Ett rimligt tak; ett token är 64 tecken, och ett godtyckligt långt
        // värde ska inte hamna i sessionen.
        if (strlen($token) <= 255) {
            $request->session()->put(self::SESSION_KEY, $token);
        }

        return redirect()->route('trusted-contacts.invitations.show');
    }

    /**
     * GET /trusted-contacts/invitations — sidan som visar vems kontakt man
     * blir, innan man accepterar.
     *
     * Fyra tillstånd, som App\Http\Controllers\InvitationResponseController:
     * `ready`, `unverified`, `mismatch` och `unavailable`. Det sista är ETT
     * tillstånd för okänt, förbrukat och återkallat token — de får inte gå
     * att skilja åt.
     */
    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $token = $request->session()->get(self::SESSION_KEY);

        if (! is_string($token) || $token === '') {
            return $this->invitationPage('unavailable');
        }

        $contact = TrustedContact::query()
            ->where('token_hash', hash('sha256', $token))
            ->with(['account', 'containers'])
            ->first();

        if (! $contact instanceof TrustedContact
            || $contact->accepted_at !== null
            || $contact->revoked_at !== null
            || $contact->email === null) {
            return $this->invitationPage('unavailable');
        }

        $invitation = [
            'owner' => $this->ownerName($contact),
            'account' => $contact->account->name,
            'scope' => $contact->scope,
            'permission' => $contact->permission,
            'wait_days' => $contact->wait_days,
            'containers' => $contact->containers->pluck('name')->values()->all(),
        ];

        if (! $user->hasVerifiedEmail()) {
            return $this->invitationPage('unverified', $invitation);
        }

        if (mb_strtolower((string) $user->email) !== mb_strtolower((string) $contact->email)) {
            return $this->invitationPage('mismatch', $invitation);
        }

        return $this->invitationPage('ready', $invitation);
    }

    /**
     * POST /trusted-contacts/invitations/accept — accepten.
     *
     * Kräver inloggning och verifierad e-post; adressjämförelsen och
     * villkoren bor i App\Actions\TrustedContact\AcceptTrustedContactInvitation.
     */
    public function acceptInvitation(
        Request $request,
        AcceptTrustedContactInvitation $acceptTrustedContactInvitation,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $token = $request->session()->get(self::SESSION_KEY);

        if (! is_string($token) || $token === '') {
            abort(404);
        }

        try {
            $acceptTrustedContactInvitation->handle($user, $token);
        } catch (ApiException $exception) {
            throw ValidationException::withMessages([
                'invitation' => $translator->message($exception),
            ]);
        }

        $request->session()->forget(self::SESSION_KEY);

        return redirect()
            ->route('settings.security')
            ->with('status', 'trusted-contact-invitation-accepted');
    }

    /**
     * POST /trusted-contacts/invitations/decline — avböjandet.
     *
     * Kräver inloggning och rätt adress, men INTE verifierad e-post: att
     * tacka nej ger ingen åtkomst, och att tvinga fram en verifiering för att
     * bli av med en inbjudan vore fel väg (samma avvägning som
     * App\Http\Controllers\InvitationResponseController::reject()).
     */
    public function declineInvitation(
        Request $request,
        RevokeTrustedContact $revokeTrustedContact,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $token = $request->session()->get(self::SESSION_KEY);

        if (! is_string($token) || $token === '') {
            abort(404);
        }

        $contact = TrustedContact::query()
            ->where('token_hash', hash('sha256', $token))
            ->with(['account', 'contactUser'])
            ->first();

        if (! $contact instanceof TrustedContact
            || $contact->accepted_at !== null
            || $contact->revoked_at !== null
            || $contact->email === null) {
            abort(404);
        }

        if (mb_strtolower((string) $user->email) !== mb_strtolower((string) $contact->email)) {
            throw ValidationException::withMessages([
                'invitation' => $translator->message(
                    ApiException::make('trusted_contact.email_mismatch', [], 403),
                ),
            ]);
        }

        $revokeTrustedContact->handle(
            $contact,
            RevokeTrustedContact::REASON_INVITATION_DECLINED,
            $user,
            $request->ip(),
            $request->userAgent(),
        );

        $request->session()->forget(self::SESSION_KEY);

        return redirect()
            ->route('settings.security')
            ->with('status', 'trusted-contact-invitation-declined');
    }

    /**
     * En kontakt som användaren äger kontot för, eller 404.
     *
     * Ingen implicit route-binding: ULID:n slås upp här och prövas mot
     * rollen. En rad som inte är hennes är osynlig, som i
     * InvitationResponseController.
     */
    private function ownedContact(User $user, string $ulid): TrustedContact
    {
        $contact = TrustedContact::query()
            ->where('ulid', $ulid)
            ->with('account')
            ->first();

        abort_if($contact === null || $contact->revoked_at !== null, 404);

        $owns = $contact->account->users()
            ->wherePivot('role', 'owner')
            ->where('user.id', $user->getKey())
            ->exists();

        abort_if(! $owns, 404);

        return $contact;
    }

    /**
     * Den nyligen bekräftade inloggningen, som ett formulärfel på
     * `trusted_contact` — samma nyckel som ägarens övriga fel, så vyn visar
     * en mening och ingen rå kod.
     *
     * @throws ValidationException
     */
    private function assertRecentLogin(Request $request, RecentLogin $recentLogin): void
    {
        if ($recentLogin->confirmed($request)) {
            return;
        }

        throw ValidationException::withMessages([
            'trusted_contact' => trans('ui.settings.security.trusted_contacts.recent_login_required'),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $invitation
     */
    private function invitationPage(string $state, ?array $invitation = null): Response
    {
        return Inertia::render('TrustedContacts/Invitations/Show', [
            'state' => $state,
            'invitation' => $invitation,
        ]);
    }

    private function ownerName(TrustedContact $contact): string
    {
        return $contact->account->users()
            ->wherePivot('role', 'owner')
            ->orderBy('user.id')
            ->value('name') ?? $contact->account->name;
    }
}
