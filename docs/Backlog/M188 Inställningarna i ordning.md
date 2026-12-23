# M188 Inställningarna i ordning

2026-12-23. Tony vill att Plan och Familj ligger på samma sida, och godkände resten av genomgången av inställningarna. Besluten står i [[ADR-0135 Inställningarnas indelning]].

**Körordning:** 860 → 861 → 862 → 863 → 864. GitHub-issuerna är bindande.

---

### 860. Inställningarnas indelning i valvet

GitHub #2755. Docs-issue: ADR-0135, den här milstolpen och raderna i [[ADR-index]], [[Backlog]], ADR-0045, ADR-0128 och [[Konton och åtkomst]]. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 861. Inställningsmenyn i tre grupper

GitHub #2756. Menyn delas i You, Account och Connections med synliga rubriker.

**Läs:** [[ADR-0135 Inställningarnas indelning]] § 1

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` The settings menu is now grouped, so it's easier to find what you're looking for.

**Beror på:** 860

### 862. Familjen på plansidan

GitHub #2757. Familjesidan blir ett avsnitt på plansidan, `/settings/family` leder dit, en medlem ser vem som betalar och nedgraderingen fälls ihop.

**Läs:** [[ADR-0135 Inställningarnas indelning]] § 2 · [[ADR-0128 Pro+ Familj]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `improved` Your plan and your family are now on the same settings page.

**Beror på:** 861

### 863. Ordningen på säkerhetssidan

GitHub #2758. Passkeys flyttas upp till tvåfaktorn, betrodda kontakter läggs sist och notisen leder till avsnittet.

**Läs:** [[ADR-0135 Inställningarnas indelning]] § 3

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** —

**Beror på:** 862

### 864. Profilens ordning och Dina data

GitHub #2759. Profilen ordnas om, och raderingen flyttas från Säkerhet till Profil, under exporten.

**Läs:** [[ADR-0135 Inställningarnas indelning]] § 4 · [[ADR-0045 Radering av konto och person]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `improved` Exporting and deleting your account are now together at the bottom of your profile settings.

**Beror på:** 863
