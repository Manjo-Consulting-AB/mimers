<?php

namespace App\Actions\Auth\Passkey;

use App\Models\Passkey;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Symfony\Component\Uid\Uuid;
use Throwable;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\TrustPath\EmptyTrustPath;

/**
 * Inloggningens andra steg: svaret verifieras och raden ger användaren
 * (issue 550 · [[ADR-0105 Passkeys]] § 2).
 *
 * **Användaren tas ur raden på `credential_id`, aldrig ur klienten.** Inget
 * fält i förfrågan pekar ut ett konto.
 *
 * **Challengen förbrukas först av allt**, så att ett svar som fälls inte kan
 * göras om med samma challenge. Bibliotekets kontroller täcker challenge,
 * origin, rpId-hash, användarverifiering, signatur och räknaren.
 *
 * **Alla orsaker är ett och samma undantag.** Saknad eller utgången
 * challenge, okänd nyckel, fel origin och sjunkande räknare skiljs inte åt
 * utåt; vad som fällde hjälper bara den som försöker. Undantaget bär
 * användaren när nyckeln var känd, så att controllern kan skriva
 * `auth.login_failed` på kontot — och utan användare annars.
 */
final class FinishPasskeyLogin
{
    public function __construct(private readonly PasskeyCeremony $ceremony) {}

    /**
     * @param  string  $credentialJson  `PublicKeyCredential` som JSON, ur webbläsaren.
     *
     * @throws PasskeyLoginFailed
     */
    public function handle(Session $session, string $credentialJson): User
    {
        /** @var mixed $pending */
        $pending = $session->pull(BeginPasskeyLogin::SESSION_KEY);

        if (! is_array($pending) || ! is_string($pending['options'] ?? null) || ! is_int($pending['expires_at'] ?? null)) {
            throw new PasskeyLoginFailed(null);
        }

        $passkey = null;
        $user = null;

        try {
            $serializer = $this->ceremony->serializer();

            $credential = $serializer->deserialize($credentialJson, PublicKeyCredential::class, 'json');
            $response = $credential->response;

            if (! $response instanceof AuthenticatorAssertionResponse) {
                throw new \InvalidArgumentException('Not an assertion response.');
            }

            $credentialId = Base64UrlSafe::encodeUnpadded($credential->rawId);

            $passkey = Passkey::query()->where('credential_id', $credentialId)->first();
            $user = $passkey === null ? null : User::query()->find($passkey->user_id);

            if ($passkey === null || $user === null) {
                throw new \InvalidArgumentException('Unknown credential.');
            }

            if (now()->getTimestamp() > $pending['expires_at']) {
                throw new \InvalidArgumentException('Challenge expired.');
            }

            $options = $serializer->deserialize($pending['options'], PublicKeyCredentialRequestOptions::class, 'json');

            $updated = $this->ceremony->assertionValidator()->check(
                $this->record($passkey, $user, $credential->rawId),
                $response,
                $options,
                $this->ceremony->rpId(),
                $response->userHandle,
            );
        } catch (Throwable) {
            throw new PasskeyLoginFailed($user);
        }

        // Raden uppdateras under lås och bara om räknaren fortfarande är
        // den vi prövade mot: två samtidiga svar med samma räknare ska inte
        // båda lyckas.
        $won = DB::transaction(function () use ($passkey, $updated): bool {
            $fresh = Passkey::query()->whereKey($passkey->getKey())->lockForUpdate()->first();

            if ($fresh === null || $fresh->sign_count !== $passkey->sign_count) {
                return false;
            }

            $fresh->sign_count = $updated->counter;
            $fresh->last_used_at = now();
            $fresh->save();

            return true;
        });

        if (! $won) {
            throw new PasskeyLoginFailed($user);
        }

        return $user;
    }

    private function record(Passkey $passkey, User $user, string $rawId): CredentialRecord
    {
        return CredentialRecord::create(
            $rawId,
            'public-key',
            array_values($passkey->transports),
            'none',
            EmptyTrustPath::create(),
            Uuid::fromString($passkey->aaguid),
            $passkey->public_key,
            $user->ulid,
            $passkey->sign_count,
            null,
            $passkey->backup_eligible,
        );
    }
}
