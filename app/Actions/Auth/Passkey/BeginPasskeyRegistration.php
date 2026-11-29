<?php

namespace App\Actions\Auth\Passkey;

use App\Exceptions\Api\ApiException;
use App\Models\Passkey;
use App\Models\User;
use App\Support\Auth\TotpInvalidException;
use App\Support\Auth\TotpRequiredException;
use App\Support\Auth\TwoFactorChallenge;
use Illuminate\Contracts\Session\Session;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * Registreringens första steg: alternativen webbläsaren ber enheten om en
 * nyckel med (issue 549 · [[ADR-0105 Passkeys]] § 1).
 *
 * **Credentials är discoverable och kräver användarverifiering**
 * (`residentKey: required`, `userVerification: required`), så att issue 550
 * kan logga in utan användarnamn. En passkey utan verifiering vore en
 * faktor, inte två.
 *
 * **Challengen sparas i sessionen och gäller i fem minuter.** Hela
 * alternativobjektet sparas, inte bara challengen, så att svaret prövas mot
 * exakt det som skickades. Ett nytt anrop skriver över det gamla.
 *
 * **Har kontot TOTP krävs en giltig kod här**, som vid lösenordsbytet
 * (App\Http\Requests\Settings\UpdatePasswordRequest): den som sitter i en
 * kapad session ska inte kunna lägga till sin egen nyckel utan den andra
 * faktorn. Taket på tio gäller redan här, så att ingen får en dialog som
 * sedan nekas.
 */
final class BeginPasskeyRegistration
{
    public const SESSION_KEY = 'passkey.registration';

    public function __construct(private readonly PasskeyCeremony $ceremony) {}

    /**
     * @return array<string, mixed> Alternativen, färdiga för webbläsaren.
     *
     * @throws ApiException
     */
    public function handle(User $user, Session $session, ?string $code): array
    {
        $this->requireCode($user, $code);

        if (Passkey::query()->where('user_id', $user->id)->count() >= Passkey::MAX_PER_USER) {
            throw ApiException::make('passkey.limit_reached', ['limit' => Passkey::MAX_PER_USER]);
        }

        $options = PublicKeyCredentialCreationOptions::create(
            $this->ceremony->rp(),
            PublicKeyCredentialUserEntity::create($user->email, $user->ulid, $user->name),
            random_bytes(32),
            [
                PublicKeyCredentialParameters::createPk(-7),
                PublicKeyCredentialParameters::createPk(-257),
            ],
            AuthenticatorSelectionCriteria::create(
                residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED,
                userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            ),
            PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            $this->excluded($user),
            self::timeoutMilliseconds(),
        );

        $serializer = $this->ceremony->serializer();
        $json = $serializer->serialize($options, 'json', $this->ceremony->serializerContext());

        $session->put(self::SESSION_KEY, [
            'options' => $json,
            'expires_at' => now()->getTimestamp() + PasskeyCeremony::CHALLENGE_TTL_SECONDS,
        ]);

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return $decoded;
    }

    private static function timeoutMilliseconds(): int
    {
        return PasskeyCeremony::CHALLENGE_TTL_SECONDS * 1000;
    }

    private function requireCode(User $user, ?string $code): void
    {
        if (! TwoFactorChallenge::isRequired($user)) {
            return;
        }

        try {
            TwoFactorChallenge::verify($user, $code ?? '');
        } catch (TotpRequiredException) {
            throw ApiException::make('auth.totp_required');
        } catch (TotpInvalidException) {
            throw ApiException::make('auth.totp_invalid');
        }
    }

    /**
     * Nycklarna som redan finns, så att enheten inte registrerar samma
     * credential två gånger.
     *
     * @return list<PublicKeyCredentialDescriptor>
     */
    private function excluded(User $user): array
    {
        return Passkey::query()
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->get(['credential_id', 'transports'])
            ->map(fn (Passkey $passkey): PublicKeyCredentialDescriptor => PublicKeyCredentialDescriptor::create(
                PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                Base64UrlSafe::decodeNoPadding($passkey->credential_id),
                $passkey->transports,
            ))
            ->all();
    }
}
