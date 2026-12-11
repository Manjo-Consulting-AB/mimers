# M152 · Förslagen i Something else

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-11. Efter milstolpen är fliken *Something else* under *What matters to you?* en samling med sex förslag: Recipes, Pets, Network, Finances, Travel och Studies. Varje förslag länkar till sitt avsnitt på den nya sidan `/use-cases`. Fliken har en egen bild. Sidans texter skriver Tony efteråt.

**Ordningen:** först en docs-issue (703). Sedan kommer sidan med platshållare och ankare (704) och panelen med förslagen (705), som länkar till sidan och därför bygger på 704. 705 rör samma filer som 699–702 i [[M151 Panelerna för användningsområdena]] och byggs efter dem. Sist kopplas bilden in (706), när bildfilerna är inlagda i en egen PR, eftersom en byggagent inte kan skapa binärfiler. Docs-issuen är #2338 och implementationsissuerna #2339–#2341. De sammanfattas här, men det är GitHub-issuerna som är bindande.

## Beslut

[[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (4) — Something else blir förslag med en sida bakom.

### 703. Förslagen i valvet

GitHub #2338. Docs-issue: tillägget i ADR-0119, raden i avsnittet 02 i [[Landningssida]], den här filen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (3)
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** —

### 704. Sidan /use-cases med platshållare

GitHub #2339. `/use-cases` blir en informationssida med rubriken *Use cases*, en ingress och sex avsnitt med ankare och en platshållarrad.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (4)
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `new` The new /use-cases page shows a title, a description, an intro, six headings and a placeholder line in each section.
**Beror på:** 703

### 705. Panelen Something else med förslagen

GitHub #2340. Panelen för *Something else* får liten rubrik, rubrik och krok, och under dem sex kort som länkar till avsnitten på `/use-cases`. Sex nya ikonroller läggs till.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (3) och (4)
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `new` The Something else panel shows a small heading, a heading and a hook, and six cards that link to the sections on /use-cases.
**Beror på:** 704, 702 i [[M151 Panelerna för användningsområdena]]

### 706. Bilden till Something else

GitHub #2341. Fliken slutar låna Projects bild och använder `use-something-else`, med ny alt-text.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (4)
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `new` The Something else tab has its own image and a new alt text.
**Beror på:** 705, bildernas PR
