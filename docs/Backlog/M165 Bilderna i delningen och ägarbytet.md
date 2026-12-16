# M165 · Bilderna i delningen och ägarbytet

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-16. Efter milstolpen visar avsnitten *Share without losing control* och *When it changes hands* på startsidan riktiga bilder i stället för platshållare: en AI-genererad illustration av en delad båt och ett bildbanksfoto av en överlämning.

**Ordningen:** först en docs-issue (742), sedan kopplas bilderna in (743). Bildfilerna läggs in i en egen PR, eftersom en byggagent inte kan skapa binärfiler. Docs-issuen är #2434 och implementationsissuen #2435. De sammanfattas här, men det är GitHub-issuerna som är bindande.

## Beslut

[[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 — Share without losing control och When it changes hands får riktiga bilder.

### 742. Bilderna i valvet

GitHub #2434. Docs-issue: tillägget i ADR-0119, raderna i avsnitt 05 och 06 i [[Landningssida]], den här filen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-14
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** —

### 743. Bilderna i delningen och ägarbytet

GitHub #2435. Avsnitten 05 och 06 ritar `sharing.webp` och `ownership.webp` i stället för platshållarna, med nya alt-texter. `sharing.svg` och `ownership.svg` tas bort.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `improved` The sharing and ownership sections on the start page show real pictures instead of placeholders, with new alt texts.
**Beror på:** 742, bildernas PR
