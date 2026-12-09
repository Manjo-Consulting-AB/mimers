# M138 · Kom igång i hjälten

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-08. Efter milstolpen står kom igång-modulen som en bricka sist i dashboardens hjälte, med det rekommenderade stegets rubrik, hur många steg som är klara och en stapel. Hela brickan länkar till `/getting-started`. Kortet i högerkolumnen, dess knapp och dess kryss är borta.

**Ordningen:** en Docs-issue (664) och en implementationsissue (665). 665 väntar på 664. Docs-issuen är #2208. Implementationsissuen är skapad i GitHub (#2209) utan Build och sammanfattad här. GitHub-issuen är bindande.

## Beslut

[[ADR-0118 Kom igång-centret]] § Tillägg 2026-12-08 — brickan i hjälten, antaget 2026-12-08.

---

### 664. Beslutet i valvet

GitHub #2208. Docs-issue. Tillägget i ADR-0118, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0118 Kom igång-centret]] § 8. Ytorna (Tony 2026-12-06)

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 665. Brickan i hjälten

GitHub #2209. `HeroGettingStarted.vue` ersätter `GettingStartedCard.vue`. `AppHero` får proppen `gettingStarted` och ritar brickan sist i sifferraden, och `Dashboard.vue` ritar den sist under bandet under `md:`. Servern ändras inte.

**Läs:** [[ADR-0118 Kom igång-centret]] § Tillägg 2026-12-08 — brickan i hjälten, [[ADR-0090 Dashboardens hjälte]] § Tillägg 2026-11-24

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` *Getting started* står nu i bilden överst på dashboarden, tills du döljer det på sidan Getting started.

**Beror på:** 664
