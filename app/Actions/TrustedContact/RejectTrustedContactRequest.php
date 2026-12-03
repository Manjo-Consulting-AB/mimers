<?php

namespace App\Actions\TrustedContact;

use App\Actions\Security\RecordSecurityEvent;
use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\SecurityLog;
use App\Models\TrustedContactRequest;
use App\Models\User;
use App\Notifications\TrustedContactRequestDecidedNotification;
use Illuminate\Support\Facades\DB;

/**
 * Användaren nekar en begäran, se [[ADR-0112 Konto efter dödsfall]] § 3
 * (issue 589).
 *
 * **Nekandet stänger begäran och startar cooldownen.** Kontakten får veta
 * det, och får begära igen tidigast 30 dagar senare — fristen mäts från
 * `decided_at` i App\Actions\TrustedContact\RequestTrustedContactAccess.
 *
 * **Raden skrivs före mejlet.** Mejlet går efter transaktionen; en nekad rad
 * som rullats tillbaka får aldrig ha hunnit meddela kontakten att den
 * nekades.
 */
class RejectTrustedContactRequest
{
    public function __construct(
        private readonly RecordSecurityEvent $recordSecurityEvent,
    ) {}

    /**
     * @throws ApiException 422 `trusted_contact.request_not_open`
     */
    public function handle(
        TrustedContactRequest $request,
        ?string $ip = null,
        ?string $userAgent = null,
    ): TrustedContactRequest {
        [$rejected, $account, $contactUser] = DB::transaction(function () use ($request, $ip, $userAgent): array {
            $locked = TrustedContactRequest::query()
                ->whereKey($request->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isOpen()) {
                throw ApiException::make('trusted_contact.request_not_open', [], 422);
            }

            $message = $locked->trustedContact;
            $account = Account::query()->findOrFail($message->account_id);
            $contactUser = $message->contactUser;

            $locked->status = TrustedContactRequest::STATUS_REJECTED;
            $locked->decided_at = now();
            $locked->save();

            $this->recordSecurityEvent->handle(
                action: SecurityLog::ACTION_TRUSTED_CONTACT_REJECTED,
                account: $account,
                user: $this->ownerOf($account),
                ip: $ip,
                userAgent: $userAgent,
                meta: [
                    'trusted_contact' => $message->ulid,
                    'request' => $locked->ulid,
                ],
            );

            return [$locked, $account, $contactUser];
        });

        // Efter commit: beskedet till kontakten. Se klassens docblock.
        $contactUser?->notify(new TrustedContactRequestDecidedNotification(
            TrustedContactRequestDecidedNotification::DECLINED,
            $account->name,
        ));

        return $rejected;
    }

    private function ownerOf(Account $account): ?User
    {
        return $account->users()
            ->wherePivot('role', 'owner')
            ->orderBy('user.id')
            ->first();
    }
}
