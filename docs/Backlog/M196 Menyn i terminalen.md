# M196 Menyn i terminalen

2026-12-30. Personalens kommandon samlade i en meny som körs över ssh. Besluten står i [[ADR-0142 Menyn i terminalen]].

**Körordning:** 912 → 913 → 914 → 915. GitHub-issuerna är bindande.

---

### 912. Beslutet i valvet

GitHub #2960. Docs-issue: ADR-0142, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]]. Ingen kod ändras.

**Läs:** [[ADR-0142 Menyn i terminalen]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** Inget

### 913. Menyn med Kund, Inbjudningskoder och Drift

GitHub #2961. `php artisan mimers` öppnar menyn och kör kommandona som finns.

**Läs:** [[ADR-0142 Menyn i terminalen]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** —

**Beror på:** 912

### 914. Bekräftelse i estate:delete

GitHub #2962. Handläggaren skriver ärendets referens innan kontot raderas.

**Läs:** [[ADR-0142 Menyn i terminalen]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** —

**Beror på:** 912

### 915. Integritet och Dödsbon

GitHub #2963. Ärendena väljs i en lista, och alla `privacy:*` och `estate:*` går att nå.

**Läs:** [[ADR-0142 Menyn i terminalen]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** —

**Beror på:** 913, 914
