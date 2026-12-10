# M144 · Mörkare glas i hjälten

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-10. Efter milstolpen är glaset under hjältens tal, kort och meny mörkt i stället för vitt, så att den vita texten går att läsa även där bilden är ljus. Det är en token, så varje yta på glaset ändras på en gång.

**Ordningen:** en Docs-issue (678) och en implementationsissue (679), som väntar på 678. Docs-issuen är #2266. Implementationsissuen är skapad i GitHub (#2267) utan Build och sammanfattad här. GitHub-issuen är bindande.

## Beslut

[[ADR-0057 Ikoner och typsnitt]] § Tillägg 2026-12-10 — mörkare glas.

---

### 678. Beslutet i valvet

GitHub #2266. Docs-issue. Tillägget och tabellens rad i ADR-0057, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0057 Ikoner och typsnitt]] § 6

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 679. Mörkare glas

GitHub #2267. `--color-glass` i `resources/css/app.css` får värdet `rgb(11 31 53 / 0.65)`, och provet som läser tokenen följer med.

**Läs:** [[ADR-0057 Ikoner och typsnitt]] § Tillägg 2026-12-10 — mörkare glas

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` The panels at the top of a container and the dashboard are darker, so their text is easier to read on a bright picture.

**Beror på:** 678
