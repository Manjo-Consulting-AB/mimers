<?php

namespace App\Actions\Auth\Passkey;

use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredentialRpEntity;

/**
 * Det som är gemensamt för passkeyns ceremonier (issue 549 ·
 * [[ADR-0105 Passkeys]] § 1): vem som är relying party, vilken origin som
 * gäller, hur svaret läses och vilka kontroller som körs.
 *
 * **Relying party-id är värden i `app.url`, och origin kontrolleras mot den.**
 * Därför fungerar en passkey från staging aldrig i produktion: skilda
 * värdar ger skilda `rpIdHash`, och webbläsaren lämnar inte ut en credential
 * till fel värd. Ingen egen konfigurationsnyckel — en andra källa till
 * samma värde kunde glida isär från den första.
 *
 * **Bara attestationen `none`.** Vi frågar inte vilken tillverkare som
 * byggde nyckeln; en passkey bevisar att personen har den, inte vilken
 * den är.
 */
final class PasskeyCeremony
{
    /** Challengen gäller så här länge (sekunder). */
    public const CHALLENGE_TTL_SECONDS = 300;

    public function rpId(): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($host) ? $host : 'localhost';
    }

    public function origin(): string
    {
        $parts = parse_url((string) config('app.url'));
        $origin = ($parts['scheme'] ?? 'https').'://'.$this->rpId();

        if (isset($parts['port'])) {
            $origin .= ':'.$parts['port'];
        }

        return $origin;
    }

    public function rp(): PublicKeyCredentialRpEntity
    {
        return PublicKeyCredentialRpEntity::create((string) config('app.name'), $this->rpId());
    }

    public function serializer(): SerializerInterface
    {
        return (new WebauthnSerializerFactory($this->attestationSupport()))->create();
    }

    /**
     * @return array<string, mixed>
     */
    public function serializerContext(): array
    {
        return [AbstractObjectNormalizer::SKIP_NULL_VALUES => true];
    }

    public function registrationValidator(): AuthenticatorAttestationResponseValidator
    {
        $factory = new CeremonyStepManagerFactory;
        $factory->setAttestationStatementSupportManager($this->attestationSupport());
        $factory->setAllowedOrigins([$this->origin()]);

        return AuthenticatorAttestationResponseValidator::create($factory->creationCeremony());
    }

    /**
     * Inloggningens kontroller (issue 550): challenge, origin, rpId-hash,
     * användarverifiering, signatur och räknare. Räknaren är bibliotekets
     * standard och fäller även ett oförändrat värde när något av dem är över
     * noll — strängare än "lägre än", med flit: en klonad nyckel ger just det.
     */
    public function assertionValidator(): AuthenticatorAssertionResponseValidator
    {
        $factory = new CeremonyStepManagerFactory;
        $factory->setAllowedOrigins([$this->origin()]);

        return AuthenticatorAssertionResponseValidator::create($factory->requestCeremony());
    }

    private function attestationSupport(): AttestationStatementSupportManager
    {
        return new AttestationStatementSupportManager([new NoneAttestationStatementSupport]);
    }
}
