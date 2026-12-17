# M170 · Menyn på dokumentraden syns hela
Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-17. Efter milstolpen syns hela *More*-menyn på varje dokumentrad i listvyn på *Documents*, också på den sista raden, och menyn öppnas uppåt när det inte finns plats under knappen.

**Tonys fynd (2026-12-17):** väljer man *More* på det sista dokumentet i *Documents* öppnas menyn nedåt inne i modulens yta. *Move…*, *Back to Inbox* och de andra valen syns inte och går inte att nå.

**Orsaken, verifierad i koden 2026-12-17:** listvyns tabell i `resources/js/pages/Containers/Documents.vue` ligger i `<div class="mt-4 overflow-hidden rounded-card border border-border bg-surface">`. Menyn i `resources/js/components/AttachmentRowActions.vue` (issue 373, [[M57 Dokumentraden]]) är en absolut panel, `absolute right-0 z-10 mt-2`, som alltid öppnas nedåt. `overflow-hidden` klipper också absoluta barn, och `z-10` hjälper inte. På de sista raderna hamnar menyn under ramens nederkant och klipps bort. Itemets bilageflik ritar samma komponent men har ingen klippande ram, och felet syns inte där.

**Ordningen:** en docs-issue (773) och en implementationsissue (774). Docs-issuen är #2512 och implementationsissuen #2513, skapade utan Build. GitHub-issuerna är bindande.

## Beslut

Inget nytt beslut. Menyn ligger kvar i sin `<details>` på raden. Den teleporteras inte till `<body>`: det hade krävt omplacering vid rullning och storleksändring och en ny fokushantering för en meny som bara behöver slippa klippas.

---

### 773. Menyn i valvet

GitHub #2512. Docs-issue: milstolpefilen och raden i [[Backlog]]. Ingen kod ändras.

**Läs:** none
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** none

### 774. Menyn på sista raden

GitHub #2513. Listvyns ram på *Documents* klipper inte längre *More*-menyn, och menyn öppnas uppåt när den inte får plats under knappen. De rundade hörnen ser ut som förut, också när den sista raden är markerad.

**Läs:** [[M57 Dokumentraden]] § 373
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `fixed` The More menu on the last rows in Documents is fully visible again.
**Beror på:** 773
