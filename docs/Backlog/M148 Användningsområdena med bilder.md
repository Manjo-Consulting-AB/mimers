# M148 · Användningsområdena med bilder

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-11. Efter milstolpen bär korten under *What matters to you?* på startsidan ett foto var, panelen visar samma foto större bredvid texten, och *Business* har ersatt *Summer house*. Texten i panelerna skrivs om i en senare runda.

**Ordningen:** en Docs-issue (687) och en implementationsissue (688), som väntar på 687 och på bilderna. Docs-issuen är #2300. Implementationsissuen är skapad i GitHub (#2301) utan Build och sammanfattad här. GitHub-issuen är bindande. Bilderna lades in av Claude i #2302, eftersom en byggagent inte kan skapa binärfiler.

## Beslut

[[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 — användningsområdena får bilder, och Business ersätter Summer house.

## Utkast till texten (underlag, inte beslut)

Tony 2026-12-10: texten tas i nästa runda. Utkasten nedan är det den rundan utgår från. Ingen issue i M148 bygger dem.

| Område | Liten rubrik | Rubrik | Brödtext |
|---|---|---|---|
| Home | 01 YOUR HOME, IN ORDER | Every room, every receipt, every repair. | Warranties, manuals, renovation costs and when the heat pump was last serviced, kept with the home they belong to. |
| Vehicles | 02 ON THE ROAD | A service history that keeps up with the miles. | Inspections, tyres, insurance and every service, linked to the vehicle. Mimers reminds you before the next one is due, and the history follows the car when you sell it. |
| Boat | 03 ON THE WATER | Ready for the season, every season. | Launch and haul-out, engine service, safety gear and mooring fees in one place. Know what needs doing before summer starts. |
| Business | 04 FOR YOUR BUSINESS | Stock, equipment and agreements, all accounted for. | Know what you have, where it is and who has it. Share exactly what each colleague, customer or supplier needs to see. |
| Projects | 05 PROJECTS | From the first sketch to the final invoice. | Drawings, quotes, permits, purchases and tasks for the build or the renovation, so nothing gets lost between plan and finish. |
| Something else | 06 ANYTHING ELSE | If it matters to you, it has a place here. | Collections, instruments, garden machinery, the horse. Mimers adapts to what you own, with your own fields and categories. |

Vehicles säger att historiken följer bilen vid försäljning. Det är ägarbytet, som ingår i Pro ([[ADR-0093 Ägarbytets bonus till nya kunder]]); texten får inte lova det för Free. Business bygger på att Tony använder Mimers som lagersystem i ett av sina bolag.

---

### 687. Beslutet i valvet

GitHub #2300. Docs-issue. Tillägget i ADR-0119, rollerna i ADR-0057, områdena och bildlistan i [[Landningssida]], den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Konsekvenser · [[Landningssida]] § 02 – Use cases

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 688. Bilderna på korten och i panelen

GitHub #2301. `UseCases.vue` ritar en miniatyr på varje kort och den stora bilden i panelen, `business` ersätter `summer_house`, ikonerna `landing-business` och `drafting-compass` kommer in, och platshållarna för användningsområdena tas bort.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 · [[ADR-0057 Ikoner och typsnitt]] § 1

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

Startsidan är av i produktion, [[ADR-0119 Startsidan och prissidan]] § 11.

**Beror på:** 687, #2302
