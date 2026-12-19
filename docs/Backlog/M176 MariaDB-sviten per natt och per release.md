# M176 · MariaDB-sviten per natt och per release

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-18. Efter milstolpen körs `mariadb.yml` en gång per natt på `main` och när en versionstagg pushas, i stället för vid varje push till `main`.

**Mätningen (2026-12-18):** december låg på 9 815 debiterade Actions-minuter efter 18 dagar, alltså ~650 per dygn och ~20 000 i månaden. Under 15–18 december gick 44 % till `MariaDB / sviten` (72 körningar à 11,6 minuter, ungefär 20 merges per dygn), 29 % till CodeQL och 25 % till `CI / test`. Siffrorna kommer från GitHubs faktureringsdata och jobben i Actions, och de två stämmer överens på ~1 % per dygn. Så länge repot är publikt kostar minuterna ingenting. Blir det privat blir det ~$90 i månaden på både Free och Team, se [[Pipeline]] § Minutbudgeten.

**Varför det räcker:** sviten blockerar ingenting. Den hittar fel efter merge och inte före ([[Pipeline]] § `.github/workflows/mariadb.yml`). En körning vid varje merge ger alltså bara tidigare upptäckt. Med en körning per natt syns ett fel nästa morgon. Med en körning på versionstaggen prövas varje release mot MariaDB innan den publiceras, och det var skälet till Tonys beslut 2026-11-25.

**Python-analysen i CodeQL står kvar som den är** (Tony 2026-12-18). GitHubs default setup kör alla språk vid samma tillfällen. Att flytta python till natten hade krävt en egen `codeql.yml`, och python står för ~5 % av minuterna.

**Uppföljning:** Tony och Claude läser av förbrukningen 14 dagar efter att 790 mergats.

**Ordningen:** en docs-issue (789) och en implementationsissue (790). Docs-issuen är #2554 och implementationsissuen #2555, skapade utan Build. GitHub-issuerna är bindande.

## Beslut

Tonys beslut 2026-12-18, skrivet i [[Pipeline]] § `.github/workflows/mariadb.yml`. Det ersätter triggern från beslutet 2026-11-25. Skälen till sviten står kvar.

---

### 789. MariaDB-sviten per natt i valvet

GitHub #2554. Docs-issue: den här milstolpen, raden i [[Backlog]] och [[Pipeline]] § `.github/workflows/mariadb.yml` och § Minutbudgeten.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 790. MariaDB-sviten körs per natt och på versionstaggen

GitHub #2555. `mariadb.yml` triggas av ett nattligt schema, av en pushad `v*`-tagg och för hand, men inte längre av push till `main`. Ett prov slår fast det.

**Läs:** [[Pipeline]] § `.github/workflows/mariadb.yml`

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 789
