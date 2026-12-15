# M164 · Panelerna går att dra igen

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-15. Efter milstolpen går panelerna på containerns översikt att dra i sitt handtag i redigeringsläget, som [[ADR-0126 Översiktens fria rutnät]] § 7 säger.

**Tonys fynd (2026-12-15), efter utrullningen av [[M163 Översiktens fria rutnät]]:** det går inte att flytta panelerna. Handen visas över handtaget men panelen följer inte med. Storleksändring, *Hide* och tangentbordet fungerar.

**Orsaken, verifierad i koden och i paketets källkod 2026-12-15:** issue 736 gjorde handtaget till en `<button>` (ADR-0126 § 8). `GridItem` i `grid-layout-plus` 1.1.1 har förvalet `dragIgnoreFrom: "a, button"`, och interact.js låter `ignoreFrom` gå före `allowFrom`. Handtaget matchar båda, så inget drag startar. Storleksändringen fungerar för att hörnet är en `<span>`, och `cursor-grab` är bara CSS. Proven läser källkoden och såg bara att `dragAllowFrom` fanns.

**Ordningen:** en docs-issue (740) och en implementationsissue (741). Docs-issuen är #2425 och implementationsissuen #2426, skapad utan Build. GitHub-issuerna är bindande.

## Beslut

Inget nytt beslut. [[ADR-0126 Översiktens fria rutnät]] § 7–8 gäller som skrivet: handtaget är en knapp och panelen dras i det.

---

### 740. Draget i valvet

GitHub #2425. Docs-issue: den här milstolpen och raden i [[Backlog]].

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 741. Handtaget startar draget

GitHub #2426. `GridItem` får `dragIgnoreFrom` som undantar handtaget men behåller förvalets länkar och knappar, och provet slår fast det.

**Läs:** [[ADR-0126 Översiktens fria rutnät]] § 7–8, 10

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `fixed` You can drag the panels on a container's overview again in Customize overview.

**Beror på:** 740
