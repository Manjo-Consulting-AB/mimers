# M163 · Översiktens fria rutnät

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-15. Efter milstolpen ligger panelerna på containerns översikt i ett fritt rutnät om 12 kolumner. Personen drar dem dit hon vill och ändrar både bredd och höjd, panelerna flyter uppåt så att inga hål blir kvar, och innehållet följer panelens storlek. Under `lg:` staplas panelerna i läsordning.

**Tonys fynd (2026-12-15):** panelerna går att flytta så att det inte blir stora tomrum, men översikten känns fortfarande extremt statisk. På skärmbilderna står korta paneler bredvid en lång med ett hål under, och uppgiftsraderna i en smal panel bryts ord för ord.

**Ordningen:** en docs-issue (733), sedan servern (734), rutnätet (735), tangentbordet (736), panelernas innehåll (737) borttagningen av den gamla ordningen (738) och sist att dölja och visa paneler (739). Docs-issuen är #2410 och implementationsissuerna #2411–#2416, alla skapade utan Build. GitHub-issuerna är bindande.

**Mellan 735 och 736** går rutnätet inte att styra med tangentbordet. Båda ingår i samma release, så det når aldrig produktion.

**Efter milstolpen** läser ingen kod `overview_panel`. Tabellen raderas i en senare milstolpe, efter en release, enligt expand/contract.

## Beslut

[[ADR-0126 Översiktens fria rutnät]], som ersätter [[ADR-0073 Översiktens ordning]].

---

### 733. Det fria rutnätet i valvet

GitHub #2410. Docs-issue: ADR-0126, statusen på ADR-0073, avsnittet `overview_tile` i [[Konton och åtkomst]], raden i [[Registerförteckning]], den här filen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0073 Översiktens ordning]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 734. Layouten på servern

GitHub #2411. Tabellen `overview_tile`, panellistans förval och minsta storlekar, läsningen och sparningen av layouten, rutterna `PUT` och `DELETE /settings/overview-layout` med valideringen i ADR-0126 § 11, och proppen `layout` på översikten, med kolumnen `hidden` för dolda paneler. Översiktens listor hämtar upp till 20 rader, och proppen `stackLimits` bär de gamla talen för den staplade vyn. Den gamla ordningen står kvar orörd.

**Läs:** [[ADR-0126 Översiktens fria rutnät]] § 1, 4, 11–13 · [[Konton och åtkomst]] § overview_tile

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 733

### 735. Rutnätet på översikten

GitHub #2412. Översikten ritar panelerna i `grid-layout-plus` från `lg:` och staplar dem i läsordning under. Redigeringsläget drar och ändrar storlek och sparar vid *Done*. *Recent images* blir en egen panel med ett tomt läge. Pilarna och breddväxeln från ADR-0073 tas bort.

**Läs:** [[ADR-0126 Översiktens fria rutnät]] § 2–5, 7, 9–10

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` You can now drag the panels on a container's overview anywhere and resize them freely, and the other panels move up so no gaps are left.

**Beror på:** 734

### 736. Tangentbordet i rutnätet

GitHub #2413. Handtaget blir en knapp. Piltangenterna flyttar panelen och Skift med piltangenterna ändrar storleken, med en ren funktion som trycker undan och kompakterar, och platsen läses upp.

**Läs:** [[ADR-0126 Översiktens fria rutnät]] § 3, 8–9

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 735

### 737. Panelerna fyller sin ruta

GitHub #2414. Listorna visar så många hela rader som får plats, upp till 20, och sedan *+N more*. Under `lg:` visas lika många som förut. Uppgiftsraden får ett kompakt läge i en smal panel, och *Items* får två kolumner först i en bred, båda med container queries.

**Läs:** [[ADR-0126 Översiktens fria rutnät]] § 6

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` Panels on the overview now adapt to their size: a narrow panel shows tasks on a single line, and a panel shows how many more rows there are when they don't fit.

**Beror på:** 736

### 738. Den gamla ordningen tas bort

GitHub #2415. Proppen `panels`, rutterna `/settings/overview-panels`, deras action, request och controller, modellen `OverviewPanel` och listans gamla bredder tas bort. `DeleteUser` och `CollectPersonData` städar fortfarande `overview_panel`.

**Läs:** [[ADR-0126 Översiktens fria rutnät]] § Konsekvenser

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 737

### 739. Dölja och visa paneler

GitHub #2416. I redigeringsläget har varje panel en knapp *Hide*, och under rutnätet står *Hidden panels* med en knapp *Add* per dold panel. En dold panel syns inte på någon bredd och kommer tillbaka längst ned med den storlek den hade. Är alla dolda visar översikten ett tomt läge.

**Läs:** [[ADR-0126 Översiktens fria rutnät]] § 15

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` You can now hide panels you don't use on a container's overview, and add them back from Customize overview.

**Beror på:** 738
