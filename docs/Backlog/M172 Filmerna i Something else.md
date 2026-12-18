# M172 · Filmerna i Something else

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-18. Efter milstolpen länkar korten under *Something else* på startsidan inte längre till `/use-cases`. Ett kort med film är en knapp, och ett klick visar en kort film om förslaget där bilden med köttbullarna står. Filmen öppnas större i en dialog. Ett kort utan film går inte att klicka på, och `/use-cases` är borttagen.

**Läget i dag, verifierat 2026-12-18:** `SomethingElseProof.vue` ritar sex länkar till `/use-cases#{nyckel}`. `/use-cases` är en informationssida i listan i `routes/web.php`, med texten i `lang/en/pages/use-cases.md`. Panelen i `UseCases.vue` visar alltid `use-something-else.webp`. `AgentVideo.vue` (M169) är förlagan för filmen och dialogen, och ikonerna `media-play` och `media-pause` finns.

**Ordningen:** en docs-issue (781) och en implementationsissue (782). Koden byggs före filmerna: ett kort blir klickbart när dess tre filer finns i `public/images/landing/`. Tony spelar in filmerna, och Claude lägger in dem i en PR med bara filerna. Docs-issuen är #2523 och implementationsissuen #2524, skapade utan Build. GitHub-issuerna är bindande.

## Beslut

[[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-18 — Förslagen i Something else visar en film.

---

### 781. Filmerna i Something else i valvet

GitHub #2523. Docs-issue: tillägget i ADR-0119, raden i [[ADR-index]], noten i [[Landningssida]], den här filen och raden i [[Backlog]]. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 782. Förslagen visar en film

GitHub #2524. Korten under *Something else* blir knappar när deras film finns, och ett klick visar filmen i panelens bildruta. Den nya komponenten `IdeaVideo.vue` bygger på `AgentVideo.vue`. Rutten `/` skickar vilka förslag som har en film, och `/use-cases` tas bort.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-18

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` The ideas under Something else on the start page show a short video instead of opening another page.

**Beror på:** 781
