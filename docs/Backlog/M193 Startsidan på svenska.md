# M193 Startsidan på svenska

2026-12-26. Startsidan och prissidan får svenska texter på egna adresser, och språket följer med in i registreringen. Besluten står i [[ADR-0133 Svenska som andra språk]] § Tillägg 2026-12-26.

**Körordning:** 891 → 892 → 893 → 894. GitHub-issuerna är bindande.

**På staging:** sätt `LANDING_SWEDISH=true` i `shared/.env`.

**I produktionen:** flaggan slås på först när Paddle har granskat domänen, och samtidigt som [[M186 Svenskan släpps till alla]].

---

### 891. Beslutet i valvet

GitHub #2867. Docs-issue: tillägget i ADR-0133, den här milstolpen och kolumnen i datamodellen. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** Inget

### 892. De svenska texterna

GitHub #2868. Texterna till startsidan, prissidan och informationssidornas titlar, ordagrant ur issuen.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 2 till § 4

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 891

### 893. De svenska adresserna

GitHub #2869. `/sv` och `/sv/pricing` bakom `LANDING_SWEDISH`, länken mellan språken, valet i sessionen och raden om att en sida bara finns på engelska.

**Läs:** [[ADR-0133 Svenska som andra språk]] § Tillägg 2026-12-26

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `new` The start page and the pricing page are now available in Swedish.

**Beror på:** 892

### 894. Språket följer med till kontot

GitHub #2870. Den som registrerar sig på svenska får bekräftelsemejlet på svenska och ett konto med svenska valt.

**Läs:** [[ADR-0133 Svenska som andra språk]] § Tillägg 2026-12-26 · [[ADR-0137 Vägen in]] § 2 och 3 · [[Konton och åtkomst]] § pending_registration

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** —

**Beror på:** 893
