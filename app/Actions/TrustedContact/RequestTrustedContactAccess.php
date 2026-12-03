<?php

namespace App\Actions\TrustedContact;

use App\Actions\Notification\NotifyTrustedContactRequested;
use App\Actions\Security\RecordSecurityEvent;
use App\Exceptions\Api\ApiException;
use App\Models\SecurityLog;
use App\Models\TrustedContact;
use App\Models\TrustedContactRequest;
use App\Models\User;
use App\Support\Auth\TwoFactorRequirement;
use Illuminate\Support\Facades\DB;

/**
 * Kontaktens begäran om åtkomst — `pending`-raden med `due_at`, se
 * [[ADR-0112 Konto efter dödsfall]] § 3 och [[Konton och åtkomst]]
 * § trusted_contact_request (issue 589).
 *
 * **Tvåfaktor är kravet.** En begäran som kan ge ägarskapet till ett helt hem
 * får inte göras med bara ett lösenord. Kravet prövas med
 * App\Support\Auth\TwoFactorRequirement::satisfiedBy(), samma prövning som
 * [[ADR-0092 Tvåfaktor som krav för delade containrar]] använder: bekräftad
 * TOTP, eller en webbsession som personen loggade in i med passkey. Ett
 * bärartoken eller en agent räknas aldrig som passkey-session.
 *
 * **Högst en öppen begäran per kontakt.** Kontakten låses under prövningen,
 * så två samtidiga begäranden inte båda ser en ledig plats. Efter `rejected`
 * får kontakten begära igen tidigast 30 dagar senare; cooldownen mäts från
 * `decided_at`, inte från `updated_at`, så en senare rörd rad inte flyttar
 * fristen.
 *
 * **Raden skrivs före mejlet.** Beskedet skapas efter transaktionen: en rad
 * som rullats tillbaka får aldrig ha hunnit mejlas. Mejlet är en notisrad
 * (`trusted_contact.requested`), inte ett transaktionellt utskick — användaren
 * kan stänga av mejlet, men appkanalen följer med begäran.
 */
class RequestTrustedContactAccess
{
    public function __construct(
        private readonly RecordSecurityEvent $recordSecurityEvent,
        private readonly NotifyTrustedContactRequested $notify,
    ) {}

    /**
     * @throws ApiException 403 `trusted_contact.two_factor_required`, 404
     *                      `resource.not_found` (okänd eller återkallad
     *                      kontakt), 422 `trusted_contact.request_open` eller
     *                      `trusted_contact.request_cooldown`
     */
    public function handle(
        User $contactUser,
        TrustedContact $contact,
        ?string $ip = null,
        ?string $userAgent = null,
    ): TrustedContactRequest {
        if ($contact->contact_user_id === null
            || (int) $contact->contact_user_id !== (int) $contactUser->getKey()
            || $contact->revoked_at !== null
            || $contact->accepted_at === null) {
            throw ApiException::make('resource.not_found', [], 404);
        }

        if (! TwoFactorRequirement::satisfiedBy($contactUser)) {
            throw ApiException::make('trusted_contact.two_factor_required', [], 403);
        }

        $request = DB::transaction(function () use ($contact, $contactUser, $ip, $userAgent): TrustedContactRequest {
            // Lås kontakten först. Den enda öppna begäran och cooldownen läses
            // under låset, så två samtidiga begäranden serialiseras.
            $locked = TrustedContact::query()
                ->whereKey($contact->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->revoked_at !== null || $locked->accepted_at === null) {
                throw ApiException::make('resource.not_found', [], 404);
            }

            $open = TrustedContactRequest::query()
                ->where('trusted_contact_id', $locked->getKey())
                ->whereIn('status', TrustedContactRequest::OPEN_STATUSES)
                ->first();

            if ($open !== null) {
                throw ApiException::make('trusted_contact.request_open', [], 422);
            }

            $lastRejected = TrustedContactRequest::query()
                ->where('trusted_contact_id', $locked->getKey())
                ->where('status', TrustedContactRequest::STATUS_REJECTED)
                ->orderByDesc('decided_at')
                ->first();

            if ($lastRejected !== null
                && $lastRejected->decided_at !== null
                && $lastRejected->decided_at->copy()->addDays(TrustedContactRequest::REJECTION_COOLDOWN_DAYS)->isFuture()) {
                throw ApiException::make('trusted_contact.request_cooldown', [
                    'available_at' => $lastRejected->decided_at
                        ->copy()
                        ->addDays(TrustedContactRequest::REJECTION_COOLDOWN_DAYS)
                        ->toDateString(),
                ], 422);
            }

            $request = new TrustedContactRequest;
            $request->trusted_contact_id = $locked->getKey();
            $request->status = TrustedContactRequest::STATUS_PENDING;
            $request->requested_at = now();
            $request->due_at = now()->addDays($locked->wait_days);
            $request->save();

            $this->recordSecurityEvent->handle(
                action: SecurityLog::ACTION_TRUSTED_CONTACT_REQUESTED,
                account: $locked->account,
                user: $contactUser,
                ip: $ip,
                userAgent: $userAgent,
                meta: [
                    'trusted_contact' => $locked->ulid,
                    'request' => $request->ulid,
                    'scope' => $locked->scope,
                    'permission' => $locked->permission,
                    'wait_days' => $locked->wait_days,
                ],
            );

            return $request;
        });

        // Efter commit: beskedet till ägaren. Se klassens docblock.
        $this->notify->handle($request, NotifyTrustedContactRequested::STAGE_REQUESTED);

        return $request;
    }
}
