# M183 · Startsidans nya uttryck

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-22. När milstolpen är klar har startsidan ett eget uttryck i stället för mallkänslan: en karta i hjälten, ett eget typsnitt, varma färger och åtta avsnitt med olika tyngd.

**Förlagan** är `docs/Design/startsida-skiss.html`, som Tony godkänt. Den läggs in i en egen PR tillsammans med typsnittet, bilden på Moon och delningsbilden. PR:en ska vara mergad före issue 823.

**Ordningen:** en docs-issue (822) och nio implementationsissues (823–831), i en rak följd. GitHub-numret för docs-issuen är #2652, och för resten #2653, #2654, #2655, #2656, #2657, #2658, #2659, #2660, #2661. GitHub-issuerna är bindande.

## Beslut

[[ADR-0132 Startsidans nya uttryck]].

---

### 822. Startsidans nya uttryck i valvet

GitHub #2652. Docs-issue: ADR-0132, den här milstolpen, raderna i [[ADR-index]] och [[Backlog]], och hänvisningar i två ADR:er och [[Landningssida]]. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 823. Typsnittet och färgerna på startsidan

GitHub #2653. Newsreader från egen server som `--font-serif`, och startsidans egna färgroller under `.landing-page`.

**Läs:** [[ADR-0132 Startsidans nya uttryck]] § 1

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` The start page has its own typeface and a warmer look.

**Beror på:** 822

### 824. Hjälten blir en levande karta

GitHub #2654. Hjälten blir mörk och får en klickbar karta i `HeroMap.vue` i stället för platshållaren.

**Läs:** [[ADR-0132 Startsidans nya uttryck]] § 2

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` The start page opens with a map you can explore, from your home and car to your boat and cat.

**Beror på:** 823

### 825. What matters to you som fotoband

GitHub #2655. Sex höga foton där det valda breder ut sig, innehållet på en öppen yta under dem, bilen vald från start och filmerna borttagna.

**Läs:** [[ADR-0132 Startsidans nya uttryck]] § 3

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` The start page shows its use cases as large photos, with the details right below.

**Beror på:** 824

### 826. Påminnelserna som ett år

GitHub #2656. Skärmbilden och korten i *Never lose track* ersätts av en årslinje i `YearLine.vue`.

**Läs:** [[ADR-0132 Startsidans nya uttryck]] § 4

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` The start page shows a year of reminders, each with the thing it belongs to.

**Beror på:** 825

### 827. Everything connected med bilen i mitten

GitHub #2657. `ItemMap.vue` ersätter `ItemParts.vue`: bilen i mitten på gul yta, sex delar som öppnar skärmbilden större och fem relaterade saker runt om.

**Läs:** [[ADR-0132 Startsidans nya uttryck]] § 5

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` The start page shows how everything connects to one car. Open any part to see it in Mimers.

**Beror på:** 826

### 828. Ägarbytet som Freyas historia

GitHub #2658. Ägarbyteskortet ersätts av båtfotot och en obruten linje genom ägarbytet i `OwnershipLog.vue`.

**Läs:** [[ADR-0132 Startsidans nya uttryck]] § 6

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` The start page shows how a boat’s records continue with its new owner.

**Beror på:** 827

### 829. Delning, AI och förtroende i ett avsnitt

GitHub #2659. Avsnitten 05, 07 och 08 blir ett, med assistenten som en rad i åtkomstlistan och filmen bredvid.

**Läs:** [[ADR-0132 Startsidans nya uttryck]] § 7

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` The start page shows people and AI assistants in the same access list.

**Beror på:** 828

### 830. Priserna, avslutet och sidfoten

GitHub #2660. Priserna i en sammanhållen yta med Pro mörkt, avslutet mörkt med större rubrik och sidfoten i samma ton.

**Läs:** [[ADR-0132 Startsidans nya uttryck]] § 8

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** `improved` The pricing summary on the start page is easier to compare.

**Beror på:** 829

### 831. Delningsbilden och beskrivningen

GitHub #2661. Startsidan skickar titel, beskrivning, kanonisk adress och delningsbild till sidhuvudet.

**Läs:** [[ADR-0132 Startsidans nya uttryck]] § 9

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` Links to Mimers show a picture and a description when you share them.

**Beror på:** 830

### 850. Städningen efter den nya startsidan

GitHub #2698. Oanvända ikoner och texter efter den nya startsidan tas bort, och designdokumentet följer sidan.

**Läs:** [[ADR-0132 Startsidans nya uttryck]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 831
