# M154 · Skärmbilden i Reminders and time

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-13. Efter milstolpen visar avsnittet *Reminders and time* på startsidan en riktig skärmbild av uppgiftslistan med demonstrationsdata i stället för en platshållare. Bilden panorerar i sin ram när man scrollar.

**Ordningen:** först en docs-issue (710), sedan kopplas bilden in (711). Bildfilen läggs in i en egen PR, eftersom en byggagent inte kan skapa binärfiler. Docs-issuen är #2359 och implementationsissuen #2360. De sammanfattas här, men det är GitHub-issuerna som är bindande.

## Beslut

[[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-13 — Reminders and time får en riktig skärmbild som panorerar.

### 710. Skärmbilden i valvet

GitHub #2359. Docs-issue: tillägget i ADR-0119, raden i avsnitt 03 i [[Landningssida]], den här filen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (4)
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** —

### 711. Den panorerande skärmbilden

GitHub #2360. Avsnittet ritar `reminders.webp` i en ram med formatet 16:10. Bilden panorerar med scrollen, utom vid `prefers-reduced-motion` och under `md`. Platshållaren `reminders.svg` tas bort.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-13
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** 710, bildens PR
