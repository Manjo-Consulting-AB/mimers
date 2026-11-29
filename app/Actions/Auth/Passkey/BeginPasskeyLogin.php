<?php

namespace App\Actions\Auth\Passkey;

use Illuminate\Contracts\Session\Session;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * Inloggningens första steg: alternativen webbläsaren frågar enheten med
 * (issue 550 · [[ADR-0105 Passkeys]] § 2).
 *
 * **Ingen `allowCredentials`.** Credentials är discoverable, så användaren
 * väljer konto i webbläsaren; servern vet inte vem som loggar in förrän
 * svaret kommer, och en lista vore dessutom en sidokanal om vilka adresser
 * som har en passkey. Användarverifiering krävs — en passkey utan den vore
 * en faktor, inte två.
 *
 * **Challengen sparas i sessionen och gäller i fem minuter**, som vid
 * registreringen. Hela alternativobjektet sparas så att svaret prövas mot
 * exakt det som skickades; ett nytt anrop skriver över det gamla.
 */
final class BeginPasskeyLogin
{
    public const SESSION_KEY = 'passkey.login';

    public function __construct(private readonly PasskeyCeremony $ceremony) {}

    /**
     * @return array<string, mixed> Alternativen, färdiga för webbläsaren.
     */
    public function handle(Session $session): array
    {
        $options = PublicKeyCredentialRequestOptions::create(
            random_bytes(32),
            $this->ceremony->rpId(),
            [],
            PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            PasskeyCeremony::CHALLENGE_TTL_SECONDS * 1000,
        );

        $json = $this->ceremony->serializer()->serialize($options, 'json', $this->ceremony->serializerContext());

        $session->put(self::SESSION_KEY, [
            'options' => $json,
            'expires_at' => now()->getTimestamp() + PasskeyCeremony::CHALLENGE_TTL_SECONDS,
        ]);

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return $decoded;
    }
}
