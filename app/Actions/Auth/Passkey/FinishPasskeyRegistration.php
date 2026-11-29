<?php

namespace App\Actions\Auth\Passkey;

use App\Actions\Security\RecordSecurityEvent;
use App\Exceptions\Api\ApiException;
use App\Models\Passkey;
use App\Models\SecurityLog;
use App\Models\User;
use App\Notifications\PasskeyAddedNotification;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Throwable;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;

/**
 * Registreringens andra steg: svaret från enheten verifieras av
 * `web-auth/webauthn-lib` och raden sparas (issue 549 ·
 * [[ADR-0105 Passkeys]] § 1).
 *
 * **Challengen förbrukas först av allt.** Den tas ur sessionen innan något
 * prövas, så att ett svar som fälls inte kan göras om med samma challenge
 * och ett utgånget alternativ inte lever kvar. Bibliotekets kontroller
 * täcker challenge, origin, rpId-hash, att användaren var närvarande och
 * verifierad, och att algoritmen är en vi bad om.
 *
 * **Ett misslyckande är ett enda svar.** `passkey.registration_failed` säger
 * inte vilken kontroll som fällde — det hjälper bara den som försöker. Det
 * bibliotekets undantag säger hamnar inte hos klienten, och nyckelmaterial
 * skrivs aldrig i loggen.
 *
 * **Taket på tio prövas på nytt under radlås.** Två flikar som slutför
 * samtidigt ska inte kunna ta kontot förbi taket.
 *
 * Spåret är `auth.passkey_added` med namnet, och mejlet går efter commit,
 * som vid lösenordsbytet (App\Actions\Account\ConfirmPasswordChange).
 */
final class FinishPasskeyRegistration
{
    public function __construct(
        private readonly PasskeyCeremony $ceremony,
        private readonly RecordSecurityEvent $recordSecurityEvent,
    ) {}

    /**
     * @param  string  $credentialJson  `PublicKeyCredential` som JSON, ur webbläsaren.
     *
     * @throws ApiException
     */
    public function handle(
        User $user,
        Session $session,
        string $name,
        string $credentialJson,
        ?string $ip,
        ?string $userAgent,
    ): Passkey {
        /** @var mixed $pending */
        $pending = $session->pull(BeginPasskeyRegistration::SESSION_KEY);

        if (! is_array($pending) || ! is_string($pending['options'] ?? null) || ! is_int($pending['expires_at'] ?? null)) {
            throw ApiException::make('passkey.challenge_missing');
        }

        if (now()->getTimestamp() > $pending['expires_at']) {
            throw ApiException::make('passkey.challenge_expired');
        }

        $record = $this->verify($pending['options'], $credentialJson);

        $credentialId = Base64UrlSafe::encodeUnpadded($record->publicKeyCredentialId);

        $passkey = DB::transaction(function () use ($user, $name, $record, $credentialId, $ip, $userAgent): Passkey {
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if (Passkey::query()->where('user_id', $user->id)->count() >= Passkey::MAX_PER_USER) {
                throw ApiException::make('passkey.limit_reached', ['limit' => Passkey::MAX_PER_USER]);
            }

            if (Passkey::query()->where('credential_id', $credentialId)->exists()) {
                throw ApiException::make('passkey.registration_failed');
            }

            $passkey = new Passkey;
            $passkey->user_id = $user->id;
            $passkey->name = $name;
            $passkey->credential_id = $credentialId;
            $passkey->public_key = $record->credentialPublicKey;
            $passkey->sign_count = $record->counter;
            $passkey->transports = array_values($record->transports);
            $passkey->aaguid = $record->aaguid->toRfc4122();
            $passkey->backup_eligible = (bool) $record->backupEligible;
            $passkey->save();

            // Namnet och enheten, aldrig nyckelmaterialet.
            $this->recordSecurityEvent->handle(
                action: SecurityLog::ACTION_PASSKEY_ADDED,
                user: $user,
                ip: $ip,
                userAgent: $userAgent,
                meta: ['name' => $name],
            );

            return $passkey;
        });

        $user->notify(new PasskeyAddedNotification($name));

        return $passkey;
    }

    /**
     * @throws ApiException
     */
    private function verify(string $optionsJson, string $credentialJson): CredentialRecord
    {
        try {
            $serializer = $this->ceremony->serializer();

            $options = $serializer->deserialize($optionsJson, PublicKeyCredentialCreationOptions::class, 'json');
            $credential = $serializer->deserialize($credentialJson, PublicKeyCredential::class, 'json');

            $response = $credential->response;

            if (! $response instanceof AuthenticatorAttestationResponse) {
                throw new \InvalidArgumentException('Not an attestation response.');
            }

            return $this->ceremony->registrationValidator()->check($response, $options, $this->ceremony->rpId());
        } catch (Throwable) {
            throw ApiException::make('passkey.registration_failed');
        }
    }
}
