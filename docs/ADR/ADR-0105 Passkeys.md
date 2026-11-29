# ADR-0105 Passkeys

**Status:** Antagen 2026-11-29 · Ändrar [[ADR-0011 Autentisering]] (en tredje väg in) och [[ADR-0092 Tvåfaktor som krav för delade containrar]] (vad som uppfyller kravet) · [[ADR-index]]

Tonys beslut 2026-11-29. Kundens fråga 4 i [[M103 Säkerhetslöftena]] (*finns passkeys på planen?*) väckte frågan.

## Kontext

- [[ADR-0011 Autentisering]] ger två vägar in, lösenord och mail-länk, med TOTP som tillval ([[ADR-0023 TOTP-bibliotek]]). Båda vägarna går att nätfiska, och TOTP-koden med dem.
- En passkey är en nyckel som bor på enheten och bara svarar till rätt värd. Den är två faktorer i ett steg (enheten plus biometri eller PIN) och kan inte nätfiskas.
- [[AGENTS.md]] § Nya beroenden: ett beroende är ett arkitekturbeslut och hör i en ADR.

## Beslut

### § 1. Biblioteken

`web-auth/webauthn-lib` på servern och `@simplewebauthn/browser` i klienten, med egna tunna actions, på samma sätt som [[ADR-0023 TOTP-bibliotek]] valde ett bibliotek och inte ett ramverk. `laravel/passkeys` valdes bort eftersom det är version 0.x, och `spatie/laravel-passkeys` eftersom det är byggt för Livewire.

Credentials är discoverable och kräver användarverifiering. Relying party-id är värden i `app.url`, så staging och produktion har skilda nycklar. Tabellen `passkey` (se [[Konton och åtkomst]]) rymmer högst 10 per användare.

### § 2. Inloggningen

En passkey är en egen inloggning och ersätter både lösenord och TOTP-kod, eftersom den redan är två faktorer och inte kan nätfiskas. Lösenord och mail-länk står kvar och kräver TOTP när det är påslaget. Den som tappar sin enhet loggar in med mail-länken. Bara webben, inte `/api`.

### § 3. Tvåfaktorkravet

En passkey uppfyller kravet i [[ADR-0092 Tvåfaktor som krav för delade containrar]], men bara i en webbsession som loggades in med passkey. Den som bara har en passkey och loggar in med lösenord eller mail-länk har en faktor i den sessionen.

Agenter och API-token för en användare utan TOTP räknas som utan tvåfaktor, eftersom en token inte bär med sig hur den skapades. En ägare med ett krav kan inte ta bort sin sista starka metod.

### § 4. Spåren

`auth.passkey_added`, `auth.passkey_removed` och `auth.login` med sättet `passkey` i säkerhetsloggen. Ett mejl när en passkey läggs till. Raderna raderas med personen och tas med i svaret på art. 15, utan nyckelmaterial.

## Alternativ

- **Passkey bara som andra faktor.** Valdes bort: sämre upplevelse och mindre skydd mot nätfiske än en egen inloggning.
- **Passkey för `/api`.** Uppskjutet; ingen klient behöver det.
- **Fortify.** Valdes bort redan i [[ADR-0023 TOTP-bibliotek]].
- **`laravel/passkeys` och `spatie/laravel-passkeys`.** Se § 1.

## Konsekvenser

- Issue 549–551 i [[M104 Passkeys]].
- En ny tabell, `passkey`, i [[Konton och åtkomst]].
- `/security` (issue 547) nämner passkeys först när M104 är mergad.
