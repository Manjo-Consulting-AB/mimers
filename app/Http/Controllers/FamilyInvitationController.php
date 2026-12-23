<?php

namespace App\Http\Controllers;

use App\Actions\Family\AcceptFamilyInvitation;
use App\Actions\Family\ResolveFamilyAccount;
use App\Actions\Family\RevokeFamilyInvitation;
use App\Exceptions\Api\ApiException;
use App\Models\FamilyInvitation;
use App\Models\User;
use App\Support\Frontend\ApiErrorTranslator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Mejlets landningssida för en familjeinbjudan — se [[ADR-0128 Pro+ Familj]]
 * § Utformat av Claude och [[Planer och kvoter]] § family_invitation
 * (issue 794).
 *
 * **Länken är `GET /family/invitations/{token}`.** Tokenet läggs i sessionen
 * och sidan ritas direkt; accept och avvisande postar utan kropp och servern
 * läser tokenet ur sessionen, samma form som App\Http\Controllers\
 * TrustedContactController. Sidan kräver inloggning — den som är utloggad
 * skickas till inloggningen och tillbaka till länken.
 *
 * **Tre tillstånd:** `ready` visar inbjudan och de två svaren, `unverified`
 * ber om bekräftad e-post och låter mottagaren ändå avböja, och `unavailable`
 * är ETT svar för okänt, utgånget, återkallat och redan använt token.
 * Adressen behöver inte matcha inbjudans — länken är beviset.
 *
 * Accepten kör App\Actions\Family\AcceptFamilyInvitation; avvisandet sätter
 * `revoked_at` genom App\Actions\Family\RevokeFamilyInvitation. Båda
 * omdirigerar till `settings.plan` (issue 862) med ett flash-kvitto.
 */
class FamilyInvitationController extends Controller
{
    /** Sessionsnyckeln för tokenet ur mejlets länk. */
    private const SESSION_KEY = 'family_invitation';

    /**
     * GET /family/invitations/{token} — sidan som visar inbjudan.
     */
    public function show(Request $request, string $token): Response
    {
        if (strlen($token) <= 255) {
            $request->session()->put(self::SESSION_KEY, $token);
        }

        $invitation = $this->outstandingInvitation($token);

        if (! $invitation instanceof FamilyInvitation) {
            return $this->invitationPage('unavailable');
        }

        $data = [
            'inviter' => $invitation->invitedBy->name ?? $invitation->payer->name ?? '',
            'account' => $invitation->payer->name ?? '',
            'cap' => $invitation->storage_cap_bytes === null
                ? null
                : Number::fileSize($invitation->storage_cap_bytes, 1),
        ];

        /** @var User $user */
        $user = $request->user();

        if (! $user->hasVerifiedEmail()) {
            return $this->invitationPage('unverified', $data);
        }

        return $this->invitationPage('ready', $data);
    }

    /**
     * POST /family/invitations/accept — accepten.
     */
    public function acceptInvitation(
        Request $request,
        AcceptFamilyInvitation $acceptFamilyInvitation,
        ResolveFamilyAccount $resolveAccount,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $token = $request->session()->get(self::SESSION_KEY);

        if (! is_string($token) || $token === '') {
            abort(404);
        }

        try {
            $acceptFamilyInvitation->handle($user, $token, $request->ip(), $request->userAgent());
        } catch (ApiException $exception) {
            throw ValidationException::withMessages([
                'invitation' => $translator->message($exception),
            ]);
        }

        $request->session()->forget(self::SESSION_KEY);

        // Direkt till plansidan: en omdirigering via `settings.family`
        // förbrukar den flashade statusen.
        return redirect()
            ->route('settings.plan', ['account' => $resolveAccount->handle($user)->ulid])
            ->with('status', 'family-invitation-accepted');
    }

    /**
     * POST /family/invitations/decline — avböjandet.
     */
    public function declineInvitation(
        Request $request,
        RevokeFamilyInvitation $revokeFamilyInvitation,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        $token = $request->session()->get(self::SESSION_KEY);

        if (! is_string($token) || $token === '') {
            abort(404);
        }

        $invitation = $this->outstandingInvitation($token);

        abort_if(! $invitation instanceof FamilyInvitation, 404);

        try {
            $revokeFamilyInvitation->handle($invitation);
        } catch (ApiException $exception) {
            throw ValidationException::withMessages([
                'invitation' => $translator->message($exception),
            ]);
        }

        $request->session()->forget(self::SESSION_KEY);

        return redirect()
            ->route('settings.plan')
            ->with('status', 'family-invitation-declined');
    }

    private function outstandingInvitation(string $token): ?FamilyInvitation
    {
        $invitation = FamilyInvitation::query()
            ->where('token_hash', hash('sha256', $token))
            ->with(['payer', 'invitedBy'])
            ->first();

        if (! $invitation instanceof FamilyInvitation) {
            return null;
        }

        if ($invitation->accepted_at !== null
            || $invitation->revoked_at !== null
            || ! $invitation->expires_at->greaterThan(now())) {
            return null;
        }

        return $invitation;
    }

    /**
     * @param  array{inviter: string, account: string, cap: string|null}|null  $invitation
     */
    private function invitationPage(string $state, ?array $invitation = null): Response
    {
        return Inertia::render('Family/Invitations/Show', [
            'state' => $state,
            'invitation' => $invitation,
        ]);
    }
}
