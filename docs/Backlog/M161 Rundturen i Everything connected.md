# M161 · Rundturen i Everything connected

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-14. Efter milstolpen visar avsnittet *Everything connected* på startsidan en rundtur genom ett och samma item i stället för en platshållare. Åtta skärmbilder tonar över i varandra i en loop, och rundturen slutar i relationskartans tre nivåer. Under bilden står etiketter som visar vilken del av itemet som syns, och man kan klicka på dem.

**Ordningen:** först en docs-issue (729), sedan kopplas bilderna in (730). Bildfilerna läggs in i en egen PR, eftersom en byggagent inte kan skapa binärfiler. Docs-issuen är #2398 och implementationsissuen #2399. De sammanfattas här, men det är GitHub-issuerna som är bindande.

## Beslut

[[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-14 — Everything connected visar ett item från flera håll.

### 729. Rundturen i valvet

GitHub #2398. Docs-issue: tillägget i ADR-0119, raden i avsnitt 04 i [[Landningssida]], den här filen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-13
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** —

### 730. Rundturen genom ett item

GitHub #2399. Avsnittet ritar de åtta skärmbilderna i en ram med formatet 16:10. Bilderna tonar över i varandra i en loop, med sex klickbara etiketter och en knapp för paus under. Loopen står still vid `prefers-reduced-motion`. Platshållaren `product.svg` och nyckeln `landing.images.product` tas bort.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-14
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `new` The Everything connected section on the front page now takes you on a tour through one item.  
**Nya strängar:** *Details*, *Documents*, *Costs*, *Tasks*, *History*, *Relations*, *Pause*, *Play* och åtta alt-texter
**Beror på:** 729, bildernas PR
