# M104 · Passkeys

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-11-29. Tony beslutade att Mimers ska ha passkeys, efter kundens fråga 4 i [[M103 Säkerhetslöftena]]. En passkey blir en egen webbinloggning som ersätter lösenord och TOTP, och den uppfyller tvåfaktorkravet i en session som loggades in med den. Beslutet står i [[ADR-0105 Passkeys]], som ändrar [[ADR-0011 Autentisering]] och [[ADR-0092 Tvåfaktor som krav för delade containrar]].

**Ordningen:** 549, 550, 551 och 562. 550 beror på 549 och på 545 i M103, 551 på 549 och 550, 562 på docs-issuen och på #1912 (issue 558). Docs-issuen är GitHub #1843; issue 549–551 är #1840–#1842. Issuerna är skapade i GitHub och sammanfattade här. GitHub-issuen är bindande.

---

### 549. Registrera och hantera passkeys

GitHub #1840. Efteråt kan en inloggad användare lägga till, namnge och ta bort passkeys under säkerhetsinställningarna, högst 10 per användare. Tabellen `passkey`, `web-auth/webauthn-lib` på servern och `@simplewebauthn/browser` i klienten ([[ADR-0105 Passkeys]] § 1). Händelserna `auth.passkey_added` och `auth.passkey_removed` skrivs i säkerhetsloggen och ett mejl går när en passkey läggs till (§ 4).

**Läs:** [[ADR-0105 Passkeys]], [[Konton och åtkomst]] § passkey

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Beror på:** docs-issuen #1843

---

### 550. Logga in med passkey

GitHub #1841. Efteråt har inloggningssidan en väg in med passkey som ersätter både lösenord och TOTP-kod ([[ADR-0105 Passkeys]] § 2). Lösenord och mail-länk står kvar. Bara webben, inte `/api`. `auth.login` skrivs med sättet `passkey`.

**Läs:** [[ADR-0105 Passkeys]], [[ADR-0011 Autentisering]] § Beslut

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Beror på:** 549, och 545 i [[M103 Säkerhetslöftena]]

---

### 551. En passkey uppfyller tvåfaktorkravet

GitHub #1842. Efteråt uppfyller en passkey kravet i ADR-0092, men bara i en webbsession som loggades in med passkey ([[ADR-0105 Passkeys]] § 3). Agenter och API-token för en användare utan TOTP räknas som utan tvåfaktor, och en ägare med ett krav kan inte ta bort sin sista starka metod.

**Läs:** [[ADR-0105 Passkeys]], [[ADR-0092 Tvåfaktor som krav för delade containrar]] § Beslut

**Axlar:** `ambiguity` high · `blast_radius` cross-module · `risk_class` elevated

**Beror på:** 549 och 550

---

### 562. Passkeys på säkerhetssidan

GitHub #1920. Efteråt nämner `/security` passkeys som ett sätt att logga in, att en passkey ersätter lösenord och TOTP-kod, när den uppfyller tvåfaktorkravet och att servern bara sparar den publika nyckeln ([[ADR-0105 Passkeys]] § 2 och § 3). Sidan är biträdesavtalets säkerhetsåtgärder ([[ADR-0104 Säkerhetslöften]] § 13) och används som svar till kunder.

**Läs:** [[ADR-0105 Passkeys]] § Beslut

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` Our Security page now describes passkeys: how they replace your password and code, and when they meet a two-factor requirement.

**Beror på:** den här docs-issuen, och #1912 (issue 558), som också ändrar `lang/en/pages/security.md`
