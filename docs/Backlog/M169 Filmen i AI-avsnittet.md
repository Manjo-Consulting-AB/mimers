# M169 · Filmen i AI-avsnittet

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-17. Efter milstolpen visar avsnitt 07 på startsidan, *Make your information work for you.*, en film från en riktig session i Claude-appen mot demonstrationskontot i stället för agentkortet. Filmen visas i halv storlek, startar när avsnittet syns och öppnas större i en dialog vid ett klick. Texten i vänstra kolumnen ändras inte.

**Läget i dag, verifierat 2026-12-17:** avsnitt 07 visar `AgentCard.vue`, ett kort i HTML som är `aria-hidden`, med texterna i `landing.ai.card.*`. Startsidan har ingen film. Ikonlistan saknar play och paus.

**Ordningen:** en docs-issue (771) och en implementationsissue (772). Filmen och stillbilden läggs in av Claude i en PR med bara filerna, eftersom en byggagent inte kan skapa binärfiler. Den PR:en ska vara mergad innan 772 byggs. Docs-issuen är #2506 och implementationsissuen #2507, skapade utan Build. GitHub-issuerna är bindande.

## Beslut

[[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17 (2) — Agentkortet ersätts av en film.

---

### 771. Filmen i valvet

GitHub #2506. Docs-issue: den här filen, raden i [[Backlog]] och raden om bygget i ADR-0119. Tillägget i ADR-0119, raden i [[ADR-index]] och noterna i [[Landningssida]] finns redan på `main`.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17 (2)

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 772. Filmen ersätter agentkortet

GitHub #2507. Den nya komponenten `AgentVideo.vue` ersätter `AgentCard.vue` i avsnitt 07: en tystad film i 270 px bredd som startar när den syns, har en pausknapp och öppnas större i en `<dialog>` med kontroller. Ikonlistan får rollerna `media-play` och `media-pause`.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17 (2)

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` The AI section on the start page shows a real conversation with Claude, and the video opens larger when you click it.

**Beror på:** 771 och PR:en med filmen
