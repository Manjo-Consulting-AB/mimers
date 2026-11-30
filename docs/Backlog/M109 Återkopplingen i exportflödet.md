# M109 · Återkopplingen i exportflödet

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-11-30 ur epiken #1929. Användare som beställde en export kunde inte avgöra om raden som syntes var den nya eller en äldre. Efter beställningen ligger raden redan överst i listan, eftersom redirecten efter POST skickar med den i props, men den visar bara datum och inget klockslag, statusen heter *The bag is being packed*, och både flashmeddelandet och `running_notice` säger att exporten dyker upp nedan. Det är ett återkopplingsproblem, inte ett problem med jobbet, statusmodellen eller pollningen, och de ändras inte.

- **Listan *Ordered exports* är den enda bekräftelsen** på en beställning. Flashmeddelandet efter en beställning och `running_notice` tas bort. Undantaget är pärmen som beställs från itemets sida, som behåller sin flash eftersom den sidan saknar lista.
- **Statusorden** är *Generating* (för både `pending` och `running`), *Ready*, *Failed* och *Expired*. De ersätter orden ur issue 67c.
- **Tiderna:** beställningstiden visas med klockslag, och en färdig rad säger när filen försvinner, med datum och klockslag, i stället för räkningen i hela dagar. Retentionstiden ändras inte.
- **PDF-pärmen** följer med, eftersom den ritas i samma lista med samma rad.
- Notisen `account_export.ready` står kvar som komplement.

**Ordningen:** 563, sedan 564, sedan 565, eftersom var och en bygger på den förra. Docs-issuen är #1931. Issuerna är skapade i GitHub (#1932, #1933 och #1934) och sammanfattade här. GitHub-issuerna är bindande.

---

### 563. Kontoexporten ritas med ExportRow

GitHub #1932. Efteråt ritar `AccountExportSection.vue` sina rader med `ExportRow.vue`, som får `deleteUrl` i stället för `containerUlid` och etiketten `export.kind.account`. Containerns exportlista sorteras på `created_at` och sedan `id`, så att två beställningar i samma sekund ändå får den nyaste överst. Ingenting syns annorlunda för användaren; det här är grunden 564 och 565 bygger på.

**Läs:** [[ADR-0098 Kontoexporten]] § Beslut, `resources/js/components/ExportRow.vue`, `resources/js/components/AccountExportSection.vue`, `tests/Feature/Frontend/KontoexportVyTest.php`

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` Account exports and container exports now show the same details in the list.

**Beror på:** docs-issuen #1931

---

### 564. Exportradens status och tider

GitHub #1933. Efteråt säger raden *Generating* för både `pending` och `running`, och *Ready*, *Failed* och *Expired* för resten. En rad som genereras visar en snurra och meningen `export.generating_hint`, beställningstiden skrivs med `eventDate()` så att den bär klockslag, och en färdig rad säger *Available until* med datum och klockslag i användarens tidszon. Statusordet läses upp en gång av en skärmläsare genom `aria-live="polite"` och `aria-atomic="true"`. Det gäller container-, konto- och pärmexporten, som alla ritas med `ExportRow` efter 563, och retentionstiden ändras inte.

**Läs:** `resources/js/components/ExportRow.vue` (efter 563), `resources/js/components/exportPresentation.js`, `resources/js/composables/useRelativeDate.js` (docblocken och `formatEventDate`), [[ADR-0044 Användarens dag]] § Beslut 4

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` The export list now says whether an export is generating, ready or failed, shows when you ordered it to the minute, and when the file disappears.

**Beror på:** #1932 (issue 563)

---

### 565. Listan är bekräftelsen på beställningen

GitHub #1934. Efteråt är listan den enda bekräftelsen: `ExportController::store`, `BinderController::store` och `AccountExportController::store` dirigerar om utan flash, `running_notice` och `flash.account-export-requested` tas bort, och knappen säger *Ordering export…* medan anropet pågår. `BinderController::storeForItem` behåller `export-requested`, eftersom itemets sida saknar lista. Ett prov i varje flöde låser att den nya raden ligger först i props efter redirecten.

**Läs:** `resources/js/pages/Containers/Export.vue`, `resources/js/components/AccountExportSection.vue`, `app/Http/Controllers/BinderController.php`, `tests/Feature/Frontend/ExportvyTest.php`, `tests/Feature/Export/KontoexportBestallningTest.php`

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` After you order an export, the list shows the new export at the top right away, instead of a separate message.

**Beror på:** #1933 (issue 564)
