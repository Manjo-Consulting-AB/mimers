# M133 · Knapparna i What matters to you?

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-08. Efter milstolpen är knapparna under *What matters to you?* på startsidan kort med en linjeikon ovanför etiketten, och det valda kortet pekar ner mot panelen, efter förlagan `docs/Design/what-matters.png`. Områdena, texterna och panelen är oförändrade.

**Ordningen:** en Docs-issue (644) och en implementationsissue (645). 645 väntar på 644. Docs-issuen är #2184. Implementationsissuen är skapad i GitHub (#2185) utan Build och sammanfattad här. GitHub-issuen är bindande.

## Beslut

[[ADR-0057 Ikoner och typsnitt]] § 1, stycket om startsidans användningsområden, antaget 2026-12-08. [[Landningssida]] § 02.

---

### 644. Beslutet i valvet

GitHub #2184. Docs-issue. Sex ikonroller i ADR-0057 § 1, förlagan i Landningssida § 02, den här milstolpen, och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0057 Ikoner och typsnitt]] § 1, [[Landningssida]] § 02

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 645. Korten med ikoner

GitHub #2185. Användningsområdena i `UseCases.vue` blir kort med en ikon ovanför etiketten och en pil under det valda kortet. Sex nya roller i `resources/js/icons/index.js`. Texterna, panelen och mobilens band är oförändrade.

**Läs:** [[ADR-0057 Ikoner och typsnitt]] § 1, [[Landningssida]] § 02 och § 8, [[ADR-0119 Startsidan och prissidan]] § 11

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

Startsidan ligger bakom flaggan, se [[ADR-0119 Startsidan och prissidan]] § 11.

**Beror på:** 644
