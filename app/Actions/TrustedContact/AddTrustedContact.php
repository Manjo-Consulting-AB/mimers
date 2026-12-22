<?php

namespace App\Actions\TrustedContact;

use App\Actions\Security\RecordSecurityEvent;
use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\SecurityLog;
use App\Models\TrustedContact;
use App\Models\User;
use App\Notifications\TrustedContactChangedNotification;
use App\Notifications\TrustedContactInvitationNotification;
use App\Support\Notification\LocaleResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Lägger till en betrodd kontakt, se [[ADR-0112 Konto efter dödsfall]] § 2
 * och [[Konton och åtkomst]] § trusted_contact (issue 588).
 *
 * **Ett anrop gör fyra saker, i den här ordningen:** prövar taket och
 * transferregeln, skriver raden och omfånget, skriver
 * `trusted_contact.added` i säkerhetsloggen, och skickar två mejl — ett till
 * adressen med inbjudningslänken och ett till ägaren som kvitto.
 *
 * **Mejlen skickas efter transaktionen.** En rad som rullats tillbaka får
 * aldrig ha hunnit mejlas, och ett SMTP-fel får inte rulla tillbaka raden.
 * Klartexttokenet lever bara i den här metoden och i `$url`; databasen har
 * SHA-256 av det.
 *
 * **`meta` i säkerhetsloggen bär omfång, behörighet och väntetid — aldrig
 * adressen och aldrig tokenet** ([[ADR-0043 Tre loggar]] § Säkerhetsloggen).
 * Adressen finns i `trusted_contact.email` och i inbjudningsmejlet, och det
 * räcker.
 */
class AddTrustedContact
{
    public function __construct(
        private readonly TrustedContactRules $rules,
        private readonly RecordSecurityEvent $recordSecurityEvent,
        private readonly LocaleResolver $locales,
    ) {}

    /**
     * @param  array{email: string, scope: string, permission: string, wait_days: int, containers: list<string>}  $data
     *
     * @throws ApiException
     */
    public function handle(
        User $owner,
        Account $account,
        array $data,
        ?string $ip = null,
        ?string $userAgent = null,
    ): TrustedContact {
        $rawToken = Str::random(64);

        $contact = DB::transaction(function () use ($owner, $account, $data, $rawToken, $ip, $userAgent): TrustedContact {
            // Lås kontoraden först. Taket och transferregeln läses under
            // låset, så två samtidiga tillägg inte båda ser en ledig plats
            // ([[ADR-0112 Konto efter dödsfall]] § 2, issue 588).
            Account::query()->whereKey($account->getKey())->lockForUpdate()->first();

            $this->rules->assertWithinLimit($account);

            $scope = $data['scope'];
            $containers = $this->rules->resolveContainers($account, $scope, $data['containers']);

            $this->rules->assertNoTransferConflict(
                $account,
                null,
                $data['permission'],
                $scope,
                $containers,
            );

            $contact = new TrustedContact([
                'account_id' => $account->getKey(),
                'email' => $data['email'],
                'token_hash' => hash('sha256', $rawToken),
                'scope' => $scope,
                'permission' => $data['permission'],
                'wait_days' => $data['wait_days'],
            ]);
            $contact->save();

            if ($scope === TrustedContact::SCOPE_SELECTED) {
                $contact->containers()->sync($containers->pluck('id')->all());
            }

            $this->recordSecurityEvent->handle(
                action: SecurityLog::ACTION_TRUSTED_CONTACT_ADDED,
                account: $account,
                user: $owner,
                ip: $ip,
                userAgent: $userAgent,
                meta: [
                    'trusted_contact' => $contact->ulid,
                    'scope' => $scope,
                    'permission' => $data['permission'],
                    'wait_days' => $data['wait_days'],
                ],
            );

            return $contact;
        });

        // Två mejl: inbjudan till adressen (med klartexttokenet i länken),
        // och kvittot till ägaren. Båda efter commit — se klassens docblock.
        $url = rtrim((string) config('app.url'), '/').'/trusted-contacts/invitations/'.$rawToken;

        Notification::route('mail', (string) $contact->email)
            ->notify((new TrustedContactInvitationNotification($url, $owner->name, $account->name, $owner))
                ->locale($this->locales->forAddress((string) $contact->email)));

        $owner->notify(new TrustedContactChangedNotification(
            TrustedContactChangedNotification::ADDED,
            $contact->email,
            $account->name,
        ));

        return $contact->load(['contactUser', 'containers']);
    }
}
