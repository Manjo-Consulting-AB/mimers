# M132 · Startsidan bakom en flagga

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-08. Efter milstolpen visas startsidan och prissidan (M131) bara i miljöer där `LANDING_ENABLED` är på. Staging kan då visa designen medan produktionen tar emot funktioner och rättningar utan den.

**Ordningen:** en Docs-issue (642) och en implementationsissue (643). 643 väntar på 642. Docs-issuen är #2178. Issuen är skapad i GitHub (#2179) utan Build och sammanfattad här. GitHub-issuen är bindande.

**Efter milstolpen, och inte en del av den:** när designen är klar skriver Tony en issue som sätter `LANDING_ENABLED=true` i produktionens `shared/.env`. Den issuen bär Användartext-raderna som 640 och 641 hade: *Mimers has a new front page that shows what it does and what it costs.* och *See every plan, what it includes and what it costs on the new pricing page.* Releasen som följer får en ändringslogg med dem.

## Beslut

[[ADR-0119 Startsidan och prissidan]] § 11, antagen 2026-12-08.

---

### 642. Beslutet i valvet

GitHub #2178. Docs-issue. ADR-0119 § 11, den här milstolpen, och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0119 Startsidan och prissidan]] § 8–9

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 643. Flaggan

GitHub #2179. `LANDING_ENABLED` i `config/pricing.php`. Av: `/` omdirigerar med 302 som före M131 och `/pricing` svarar 404. På: som i v0.58.0. Ändringsloggens v0.58.0-post tas bort.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § 9 och § 11, [[ADR-0106 Ändringsloggen]]

**Axlar:** `ambiguity` high · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 642
