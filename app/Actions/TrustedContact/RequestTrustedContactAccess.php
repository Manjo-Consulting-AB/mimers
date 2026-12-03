<?php

namespace App\Actions\TrustedContact;

use App\Actions\Export\RequestAccountExport;
use App\Actions\Notification\NotifyTrustedContactRequested;
use App\Actions\OwnershipTransfer\AcceptOwnershipTransfer;
use App\Actions\Security\RecordSecurityEvent;
use App\Exceptions\Api\ApiException;
use App\Models\Container;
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
 * **Ett ägarbyte som kräver TOTP prövas redan här.** Gäller begäran
 * `transfer` och kräver någon container i omfånget tvåfaktor
 * ([[ADR-0092 Tvåfaktor som krav för delade containrar]]), skulle
 * App\Actions\OwnershipTransfer\AcceptOwnershipTransfer neka bytet när
 * väntetiden löpt ut om kontaktens personkonto saknar bekräftad TOTP. En
 * passkey-session räcker inte där, så begäran nekas nu med
 * `trusted_contact.two_factor_required` och `data.requires = 'totp'` — i
 * stället för att vänta i veckor och sedan hållas kvar.
 *
 * **Högst en öppen begäran per kontakt.** Kontakten låses under prövningen,
 * så två samtidiga begäranden inte båda ser en ledig plats. Efter `rejected`
 * får kontakten begära igen tidigast 30 dagar senare; cooldownen mäts från
 * `decided_at`, inte från `updated_at`, så en senare rörd rad inte flyttar
 * fristen.
 *
 * **Beskedet skapas i samma transaktion som raden.** Notisen är en
 * outbox-rad (`trusted_contact.requested`) som App\Actions\Notification\
 * CreateNotification skriver; leveransen sker först i
 * App\Console\DeliversNotifications, efter commit. Inget mejl kan alltså gå
 * för en rad som rullats tillbaka, och kastar notisen rullas begäran och
 * säkerhetsloggraden tillbaka med den. Mejlet är inte ett transaktionellt
 * utskick — användaren kan stänga av mejlet, men appkanalen följer med
 * begäran.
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

        if ($this->transferNeedsTotp($contactUser, $contact)) {
            throw ApiException::make('trusted_contact.two_factor_required', ['requires' => 'totp'], 403);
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

            // Outbox-raden i samma transaktion, se klassens docblock.
            $this->notify->handle($request, NotifyTrustedContactRequested::STAGE_REQUESTED);

            return $request;
        });

        return $request;
    }

    /**
     * Kräver ägarbytet TOTP som kontakten inte har? Se klassens docblock.
     */
    private function transferNeedsTotp(User $contactUser, TrustedContact $contact): bool
    {
        if ($contact->permission !== TrustedContact::PERMISSION_TRANSFER) {
            return false;
        }

        $toAccount = RequestAccountExport::personalAccountFor($contactUser);

        if ($toAccount === null) {
            return false;
        }

        $needsTwoFactor = $contact->containersInScope()
            ->contains(fn (Container $container): bool => $container->requiresTwoFactor());

        return $needsTwoFactor && AcceptOwnershipTransfer::lacksTwoFactor($toAccount);
    }
}
