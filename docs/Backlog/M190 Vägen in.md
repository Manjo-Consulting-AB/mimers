# M190 Vägen in

2026-12-23. Registreringen får startsidans uttryck, kontot skapas när adressen är bekräftad och sista steget är den första containern. Besluten står i [[ADR-0137 Vägen in]].

**Körordning:** 872 → 873 → 874 → 875 → 876. Milstolpen byggs efter [[M189 De öppna sidorna]]. GitHub-issuerna är bindande.

---

### 872. Vägen in i valvet

GitHub #2778. Docs-issue: ADR-0137, den här milstolpen, tabellen `pending_registration` och raderna i [[ADR-index]], [[Backlog]], ADR-0011, ADR-0055 och ADR-0119. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** Inget

### 873. Inloggningen och registreringen i startsidans uttryck

GitHub #2779. Den gemensamma ramen får startsidans färger, rubriker och en tom karta i stället för fotot och de fyra argumenten.

**Läs:** [[ADR-0137 Vägen in]] § 1 och 5

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` Logging in and signing up now share the look of the front page.

**Beror på:** 870

### 874. Kontot skapas när adressen är bekräftad

GitHub #2780. Registreringen väntar i en egen tabell. Knappen eller koden i mejlet skapar kontot och loggar in.

**Läs:** [[ADR-0137 Vägen in]] § 2 och 3 · [[ADR-0055 Inbjudningskoder och stängd registrering]] § 2, 3 och 8 · [[Konton och åtkomst]] § pending_registration

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `improved` Confirm your email with one click, or a code, and you are logged in straight away.

**Beror på:** 873

### 875. Den första containern

GitHub #2781. Den som just bekräftat sin adress väljer och namnger sin första container.

**Läs:** [[ADR-0137 Vägen in]] § 4 · [[ADR-0101 Mallarna]] § 2

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `new` New accounts start by choosing the first thing to keep track of.

**Beror på:** 874

### 876. Ingen inloggning med länk till en obekräftad adress

GitHub #2782. En obekräftad adress får ingen inloggningslänk, och en redan skickad länk fungerar inte.

**Läs:** [[ADR-0137 Vägen in]] § 6 · [[ADR-0011 Autentisering]] § Konsekvenser

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `fixed` Login links are now only sent to confirmed email addresses.

**Beror på:** 872
