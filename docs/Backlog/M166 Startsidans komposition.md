# M166 · Startsidans komposition

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-16. Efter milstolpen har startsidan fyra kompositioner i stället för ett och samma tvåkolumnsrutnät, större rubriker, och bilder som går att läsa. Skärmbilder visas som utsnitt i verklig storlek, och gränssnitt som bara illustrerar en idé ritas i HTML med appens egna ord. Hjälten är ett eget spår och ingår inte, utom i rubrikskalan.

**Ordningen:** först en docs-issue (744), sedan rubrikerna (745), och därefter avsnitten i sidans ordning (746–753). Ingen issue behöver nya bildfiler. De sammanfattas här, men det är GitHub-issuerna som är bindande.

## Beslut

[[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2) — Startsidan får en varierad komposition.

### 744. Kompositionen i valvet

GitHub #2441. Docs-issue: tillägget i ADR-0119, raderna i [[Landningssida]], den här filen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** —

### 745. Rubrikerna och rytmen

GitHub #2442. Startsidans H1 och H2 blir större, avsnitten får mer luft, och den versala raden ovanför H1 tas bort.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2) punkt 3
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `improved` The start page has larger headings and more room between its sections.
**Beror på:** 744

### 746. Fotot i användningsområdena

GitHub #2443. Panelens foto går ut till panelens kant och tar 7/12 av bredden.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2) punkt 5
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `improved` The use case panels on the start page show a larger photo.
**Beror på:** 745

### 747. Uppgifterna och det de hör till

GitHub #2444. Tre uppgiftskort, vart och ett med sitt item, överlappar telefonbildens ram i *Reminders and time*.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2) punkt 7
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `improved` The reminders section on the start page shows which item each task belongs to.
**Beror på:** 746

### 748. Delarna i Everything connected

GitHub #2445. Avsnittet blir mörkt och visar itemets huvud och sex utsnitt i verklig storlek i stället för rundturen.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2) punkt 4 och 6
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `improved` The Everything connected section on the start page shows every part of an item at once, at a readable size.
**Beror på:** 747

### 749. Delningskortet

GitHub #2446. Illustrationen i *Share without losing control* ersätts av ett kort i HTML med appens roller och nivåer.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2) punkt 8
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `improved` The sharing section on the start page uses the same roles and levels as the app.
**Beror på:** 748

### 750. Ägarbyteskortet

GitHub #2447. Fotot i *When it changes hands* ersätts av ett kort i HTML som visar vad som följer med och vad säljaren behåller.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2) punkt 9
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `improved` The ownership section on the start page shows what goes with a container and what the seller keeps.
**Beror på:** 749

### 751. Agentkortet

GitHub #2448. Platshållaren i *Make your information work for you* ersätts av ett kort i HTML med en fråga, vad assistenten gjorde och svaret.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2) punkt 10
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `improved` The AI section on the start page shows an assistant answering a question within its access.
**Beror på:** 750

### 752. Trust utan bild

GitHub #2449. Förtroendepunkterna ritas som stor typografi utan bockikoner.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2) punkt 11
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** 751

### 753. Pricing och avslutet

GitHub #2450. Pro framhävs i startsidans prissammanfattning, grundarpriset blir en pill, och avslutet får en större rubrik. Det är milstolpens sista issue.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2) punkt 12
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `improved` The pricing summary on the start page highlights Pro.
**Beror på:** 752

### 754. Kolumnerna och karusellen i valvet

GitHub #2467. Docs-issue: tillägget 2026-12-16 (3) i ADR-0119, raden i [[Landningssida]], de här två avsnitten och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2)
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** 753

### 755. Kolumnerna och karusellen i Everything connected

GitHub #2468. Delarna står i två kolumner med olika höjder på dator och i en karusell som sveps för hand på mobil. *Documents* och *Tasks* visar längre listor, och *Relations* visar kartans fokusnivå i stället för hela containern. Bilderna kommer från bild-PR #2466.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (3)
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `improved` The Everything connected section on the start page shows more documents and tasks, and can be swiped through on a phone.
**Beror på:** 754

### 756. Valet i adressen, lightboxen och ägarbyteskortet i valvet

GitHub #2472. Docs-issue: tillägget 2026-12-17 i ADR-0119, raderna i [[Landningssida]], de här fyra avsnitten och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (3)
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** 755

### 757. Home förvald och valet i adressen

GitHub #2473. Under *What matters to you?* är Home vald från början och ett område är alltid valt. `/?use={område}` öppnar sidan med ett annat område valt.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17 punkt 1–2
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `improved` The start page opens with Home selected under What matters to you, and a link can choose another area.
**Beror på:** 756

### 758. Delarna i Everything connected öppnas större

GitHub #2474. Varje utsnitt i *Everything connected* är en knapp som öppnar det i en dialog, i högst 150 % av appens storlek.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17 punkt 3
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `improved` The screenshots in Everything connected on the start page open larger when you click them.
**Beror på:** 757

### 759. Två behållna item och sidfoten i mitten

GitHub #2475. Ägarbyteskortet visar *Purchase receipt* och *Private logbook* under *You keep*, och länkarna i startsidans sidfot står i mitten.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17 punkt 4–5
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `improved` The ownership card on the start page shows that the seller can keep more than one thing.
**Beror på:** 758
