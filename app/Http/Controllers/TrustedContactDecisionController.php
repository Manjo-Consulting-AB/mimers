<?php

namespace App\Http\Controllers;

use App\Actions\TrustedContact\ApproveTrustedContactRequest;
use App\Actions\TrustedContact\ExecuteTrustedContactRequest;
use App\Actions\TrustedContact\RejectTrustedContactRequest;
use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\TrustedContactRequest;
use App\Models\User;
use App\Support\Frontend\ApiErrorTranslator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Användarens svar på en betrodd kontakts begäran — från mejlet eller från
 * säkerhetssidan, se [[ADR-0112 Konto efter dödsfall]] § 3 och issue 589.
 *
 * **Mejlvägen är signerad, säkerhetssidans väg är inloggad.** Länken i
 * notismejlet är en `temporarySignedRoute` och kräver ingen inloggning: den
 * som äger kontot kanske inte är inloggad när beskedet kommer, och signaturen
 * är beviset. `show()` ritar bara en sida — en GET får aldrig skriva, samma
 * form som App\Http\Controllers\EstateObjectionController — och `store()`
 * skriver först när knappen trycks. Säkerhetssidans knappar går i stället
 * genom `decide()`, som kräver inloggning och prövar ägarskapet.
 *
 * **Svaret verkställs i samma svep.** Ett godkännande kör
 * App\Actions\TrustedContact\ApproveTrustedContactRequest, som verkställer
 * begäran; ett nekande kör RejectTrustedContactRequest. Utfallet visas på
 * kvittosidan respektive i ett flash-meddelande.
 */
class TrustedContactDecisionController extends Controller
{
    /**
     * GET — beslutsidan bakom mejlets signerade länk. Rör ingenting.
     */
    public function show(Request $request, TrustedContactRequest $trustedContactRequest): Response
    {
        $row = $trustedContactRequest->load(['trustedContact.account', 'trustedContact.contactUser', 'trustedContact.containers']);

        return Inertia::render('TrustedContacts/Decision', [
            'state' => $row->isOpen() ? 'open' : 'closed',
            // POST:en går till exakt samma adress som sidan kom in på, med
            // signaturen kvar i adressfältet.
            'actionUrl' => $request->fullUrl(),
            'request' => $this->present($row),
        ]);
    }

    /**
     * POST — den signerade länkens svar.
     */
    public function store(
        Request $request,
        TrustedContactRequest $trustedContactRequest,
        ApproveTrustedContactRequest $approve,
        RejectTrustedContactRequest $reject,
        ApiErrorTranslator $translator,
    ): Response {
        $decision = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
        ])['decision'];

        try {
            $outcome = $decision === 'approve'
                ? $approve->handle($trustedContactRequest)
                : $this->reject($reject, $trustedContactRequest, $request);
        } catch (ApiException $exception) {
            return Inertia::render('TrustedContacts/Decided', [
                'state' => 'unavailable',
                'decision' => $decision,
                'outcome' => null,
                'message' => $translator->message($exception),
            ]);
        }

        return Inertia::render('TrustedContacts/Decided', [
            'state' => 'recorded',
            'decision' => $decision,
            'outcome' => $outcome,
            'message' => null,
        ]);
    }

    /**
     * POST /settings/security/trusted-contact-requests/{trustedContactRequest}/approve
     * och …/reject — säkerhetssidans svar. Kräver inloggning och ägarskap.
     */
    public function decide(
        Request $request,
        string $trustedContactRequest,
        string $decision,
        ApproveTrustedContactRequest $approve,
        RejectTrustedContactRequest $reject,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        abort_unless(in_array($decision, ['approve', 'reject'], true), 404);

        $row = TrustedContactRequest::query()
            ->where('ulid', $trustedContactRequest)
            ->with('trustedContact.account')
            ->first();

        abort_if($row === null, 404);

        $this->assertOwner($user, $row->trustedContact->account);

        try {
            $outcome = $decision === 'approve'
                ? $approve->handle($row)
                : $this->reject($reject, $row, $request);
        } catch (ApiException $exception) {
            throw ValidationException::withMessages([
                'trusted_contact' => $translator->message($exception),
            ]);
        }

        if ($decision === 'reject') {
            return back()->with('status', 'trusted-contact-request-rejected');
        }

        // Ägarens egna besked per utfall. Kvotstoppet gäller KONTAKTENS
        // konto, och en invändning är inte samma sak som en kvot — ett enda
        // "det finns inte plats i ditt konto" vore fel om båda.
        return back()->with('status', match ($outcome) {
            ExecuteTrustedContactRequest::OUTCOME_EXECUTED => 'trusted-contact-request-executed',
            ExecuteTrustedContactRequest::OUTCOME_BLOCKED_BY_QUOTA => 'trusted-contact-request-approved-blocked',
            ExecuteTrustedContactRequest::OUTCOME_OBJECTION => 'trusted-contact-request-approved-objection',
            ExecuteTrustedContactRequest::OUTCOME_HELD => 'trusted-contact-request-approved-held',
            ExecuteTrustedContactRequest::OUTCOME_SKIPPED => 'trusted-contact-request-not-open',
            default => 'trusted-contact-request-owner-unavailable',
        });
    }

    private function reject(
        RejectTrustedContactRequest $reject,
        TrustedContactRequest $row,
        Request $request,
    ): string {
        $reject->handle($row, $request->ip(), $request->userAgent());

        return 'rejected';
    }

    /**
     * Bara kontots ägare får svara från säkerhetssidan. En annan medlem ser
     * 404 — raden är inte hennes.
     */
    private function assertOwner(User $user, Account $account): void
    {
        $owns = $account->users()
            ->wherePivot('role', 'owner')
            ->where('user.id', $user->getKey())
            ->exists();

        abort_if(! $owns, 404);
    }

    /**
     * Sammanfattningen beslutsidan visar. Aldrig kontaktens adress.
     *
     * @return array<string, mixed>
     */
    private function present(TrustedContactRequest $row): array
    {
        $contact = $row->trustedContact;

        $contactName = $contact->contact_user_id === null
            ? null
            : $contact->contactUser()->value('name');

        return [
            'account' => $contact->account->name,
            'contact' => is_string($contactName) && $contactName !== '' ? $contactName : $contact->account->name,
            'permission' => $contact->permission,
            'scope' => $contact->scope,
            'wait_days' => $contact->wait_days,
            'status' => $row->status,
            'requested_at' => $row->requested_at->toIso8601String(),
            'due_at' => $row->due_at->toIso8601String(),
            'containers' => $contact->containers->pluck('name')->values()->all(),
        ];
    }
}
