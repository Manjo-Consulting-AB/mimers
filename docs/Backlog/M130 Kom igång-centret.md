# M130 · Kom igång-centret

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-06 efter ett designförslag om ett *Getting Started Center*. Efter milstolpen har Mimers sidan `/getting-started`: moduler som lär ut, en knapp till rätt ställe i appen och ett klart-läge som servern räknar ur befintlig data. Dashboarden visar nästa rekommenderade steg i ett kort som ersätter tipsytan.

**Ordningen:** en Docs-issue (634) och fyra implementationsissues. 635 väntar på 634. 636 och 637 väntar på 635, och 638 väntar på 637. Docs-issuen är #2121. Issuerna är skapade i GitHub (#2122, #2123, #2124, #2125) utan Build och sammanfattade här. GitHub-issuerna är bindande.

## Beslut

[[ADR-0118 Kom igång-centret]], antagen 2026-12-06. § 1, § 3, § 5, § 6, § 8 och § 9 är Tonys, och resten är utformat av Claude. Tipsytan från [[M19 Dashboarden]] § 128 försvinner.

---

### 634. Beslutet i valvet

GitHub #2121. Docs-issue. ADR-0118, den här milstolpen, nyckeln `getting_started` i [[Konton och åtkomst]] § dismissed_tip, frågan om tiden till första skapandet i [[Tankar]] och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0094 Hjälpcentret]] § 1. Innehållet är markdownfiler med front matter

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 635. Stegen och prövningen

GitHub #2122. `App\Support\GettingStarted\Steps` med de elva stegen i ordning, och `App\Actions\GettingStarted\EvaluateProgress`, som ger varje `do`-steg ett av fyra lägen och räknar fram rekommendationen. Inget gränssnitt.

**Läs:** [[ADR-0118 Kom igång-centret]] § 2. Stegen är en lista i koden (utformat av Claude), § 3. Stegen i första versionen (Tony 2026-12-06), § 4. Fyra lägen (utformat av Claude), § 6. Rekommenderat nästa steg (Tony 2026-12-06)

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 634

### 636. Texterna i modulerna

GitHub #2123. Tipsens texter inflyttade i tre befintliga hjälpartiklar, och rubrik, inledning och knapptext per steg under `getting_started.*` i `lang/en/ui.php`.

**Läs:** [[ADR-0118 Kom igång-centret]] § 7. Innehållet är hjälpcentrets artiklar (utformat av Claude), § 9. Tipsytan försvinner (Tony 2026-12-06)

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 635

### 637. Sidan och kortet

GitHub #2124. `/getting-started`, `/getting-started/go/{nyckel}`, kortet på dashboarden med kryss och återställning, länken från `/help`, och tipsytan borttagen från dashboarden och containerns översikt.

**Läs:** [[ADR-0118 Kom igång-centret]] § 5. Plangrindade steg visas som teaser (Tony 2026-12-06), § 8. Ytorna (Tony 2026-12-06), § 9. Tipsytan försvinner (Tony 2026-12-06)

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `new` A new Getting started page walks you through Mimers step by step and shows what you've already done. Find it under Help.

**Beror på:** 635, 636

### 638. Mätningen

GitHub #2125. Räknarna `getting_started.*` i `App\Support\Usage\Features`, räknade i `usage_event_daily` när sidan visas, när en knapp används, när kortet döljs eller visas igen och när en prövning kastar.

**Läs:** [[ADR-0118 Kom igång-centret]] § 10. Mätningen (utformat av Claude)

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 637
