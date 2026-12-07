# M131 · Startsidan och prissidan

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-06 efter designbriefen [[Landningssida]]. Efter milstolpen har Mimers en prissida på `/pricing` och en startsida på `/` för gäster, båda med priser och gränser ur tabellen `plan`. Paddle kopplas på i en senare milstolpe, när avtalet är signerat ([[ADR-0014 Prismodell]] § Tillägg 2026-11-25).

**Ordningen:** en Docs-issue (639) och två implementationsissues. 640 väntar på 639, och 641 väntar på 640 eftersom startsidan använder planinformationen som 640 bygger. Docs-issuen är #2133. Issuerna är skapade i GitHub (#2134, #2135) utan Build och sammanfattade här. GitHub-issuerna är bindande.

**Kontrollpunkt efter milstolpen:** när båda sidorna är i produktion skickar Tony in domänen till Paddles granskning ([[ADR-0119 Startsidan och prissidan]] § 10). Skarp checkout aktiveras i Paddle-milstolpen, efter godkännandet.

## Beslut

[[ADR-0119 Startsidan och prissidan]], antagen 2026-12-06. § 1–6 och § 10 är Tonys, och § 7–9 är utformade av Claude.

---

### 639. Beslutet i valvet

GitHub #2133. Docs-issue. ADR-0119, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0014 Prismodell]] § Tillägg 2026-11-25

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 640. Prissidan

GitHub #2134. `/pricing` med Free, Pro och Pro+, hela jämförelsen ur `plan`, grundarpriset, en knapp per plan, *Prices include VAT*, länkar till villkoren, `/refund-policy` och `/privacy` vid knapparna och en kort FAQ. Planinformationen byggs i en klass som startsidan återanvänder.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § 2–8, [[Landningssida]] § 09 – Pricing, [[Planer och kvoter]] § plan, § Gränserna i MVP

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** `new` See every plan, what it includes and what it costs on the new pricing page.

**Beror på:** 639

### 641. Startsidan

GitHub #2135. Startsidan på `/` för en gäst, enligt [[Landningssida]]: hero, användningsområden, påminnelser, produkten, delning, ägarbyte, AI-assistenter, förtroende, planöversikten utan köpknappar, avslutande CTA, menyn och sidfoten. En inloggad skickas till dashboarden som förut.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § 1–3, § 7–9, [[Landningssida]]

**Axlar:** `ambiguity` high · `blast_radius` contained · `risk_class` none

**Användartext:** `new` Mimers has a new front page that shows what it does and what it costs.

**Beror på:** 639, 640
