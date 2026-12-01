# M118 · Släppytan som alltid syns

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-01. Testarna har framfört, genom Tony, att uppladdningen på *Documents* kräver två klick innan filerna ens går att lämna: först *Add document* för att fälla ut formuläret, sedan *Upload* efter släppet. Släppytan finns redan, i `AttachmentUploadQueue.vue`, men den står inuti det infällbara formuläret (`InlineCreate`) både på itemets *Documents*-flik (`ItemAttachmentSection.vue`) och på containerns (`pages/Containers/Documents.vue`), så den syns först efter ett klick. Ytan visar inte heller att den tar emot något medan en fil dras över den, och på containerns flik är kön avstängd tills ett item är valt. Dialogen för transaktionens dokument (`TransactionDocuments.vue`) öppnas med ett eget klick och berörs inte.

**Ordningen:** en Docs-issue och två implementationsissues. Docs-issuen är #1998. Issuerna är skapade i GitHub (#1999 och #2000) och sammanfattade här. GitHub-issuerna är bindande.

## Beslut

Tonys beslut 2026-12-01 står i tillägget 2026-12-01 i [[ADR-0074 Registrering i vyn]]: släppytan syns alltid där användaren får ladda upp, och hela ytan går att klicka på. Uppladdningen får snabbradens form (§ 1) och står som rad noll före listan (§ 2).

---

### 582. Släppytan på itemets Documents

GitHub #1999. Efteråt står släppytan alltid syns överst på itemets *Documents*-flik, i stället för det infällbara formuläret. Hela ytan är en `<label>` för filväljaren, så ett klick eller tryck var som helst öppnar den; fältet är visuellt dolt men nåbart med tangentbordet, och fokusringen syns på ytan. Ytan skiftar kantlinje och bakgrund medan en fil hålls över den, och ett släpp eller ett val startar uppladdningen utan *Upload*-knapp. Plusknappen, plusmenyn och `N` fokuserar ytan och rullar fram den. Transaktionens dialog får samma klickbara yta och markering, men behåller *Upload*-knappen.

**Läs:** GitHub-issuen #1999, [[ADR-0074 Registrering i vyn]] § Tillägg 2026-12-01: släppytan på Documents

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` Files can be dragged straight onto an item's Documents tab, or clicked or tapped to choose, and the upload starts at once.

**Beror på:** denna docs-issue

### 583. Släppytan på containerns Documents

GitHub #2000. Efteråt står släppytan alltid syns överst på containerns *Documents*-flik, med itemväljaren på ytans rad. Filer som släpps innan ett item är valt väntar i kön, väljaren öppnas och en rad ber om ett item; när itemet är valt laddas filerna upp. Har containern exakt ett item är det förvalt som i dag. Kontovalet står före ytan, med samma förval som i dag.

**Läs:** GitHub-issuen #2000, [[ADR-0074 Registrering i vyn]] § Tillägg 2026-12-01: släppytan på Documents

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` On a container's Documents tab, files can be dropped right away and the item they belong to chosen afterwards.

**Beror på:** 582 och denna docs-issue
