# M113 · Rättelser på säkerhetssidan

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-11-30. Tony gick igenom mimers.app/security och hittade tre fel, alla i `lang/en/pages/security.md`:

1. Avsnittet *Who can access your content* säger att Inleeds tekniker lyder under Inleeds biträdesavtal med oss, men länkar inte till avtalet. Avtalet ligger på https://inleed.se/bitradesavtal.pdf.
2. Avsnittet *Reporting a vulnerability* säger *we will not report you to the police*. Det ska stå *the authorities*. Polisen är inte den enda myndighet en anmälan kan gå till.
3. Avsnittet *Hosting and backups* säger att filerna backas upp veckovis. Det är vilseledande. Inleeds egen backup tar databasen och filerna varje natt. Den veckovisa filsynken till Manjos egen server enligt [[ADR-0015 Backup]] är en andra nivå.

**Ordningen:** en Docs-issue och en implementationsissue. Docs-issuen är #1956. Issuen är skapad i GitHub (#1957) och sammanfattad här. GitHub-issuen är bindande.

## Beslut

Tonys beslut 2026-11-30:

- Orden *data processing agreement* i *Who can access your content* länkar till `https://inleed.se/bitradesavtal.pdf`.
- *report you to the police* blir *report you to the authorities*.
- *Hosting and backups* säger först att databasen och filerna backas upp varje natt hos Inleed. Därefter står att kopior även finns på en separat server som Manjo Consulting AB äger: databasen dagligen och filerna veckovis. Den nattliga backupen är Inleeds egen. [[ADR-0015 Backup]] och skripten ändras inte.
- Texten om backup beskriver rutinen som den ser ut i dag. Hela backuprutinen rivs upp och görs om när Mimers flyttar till en egen VPS. Då skrivs *Hosting and backups* om, och [[ADR-0015 Backup]] får en efterföljare. Rättelsen här ändrar inte i den planen.
- Säkerhetssidan ingår i biträdesavtalet (`/dpa`), så datumet *Last updated* sätts till dagen för ändringen.
- Ingen ADR. Det här är rättelser av sidans text, och nivåerna står redan i tabellen i [[ADR-0015 Backup]].
- Nedbrytning: en Docs-issue och en implementationsissue.

---

### 569. Tre rättelser på säkerhetssidan

GitHub #1957. Efteråt länkar säkerhetssidan till Inleeds biträdesavtal, säger att databasen och filerna backas upp varje natt hos Inleed med kopior på Manjos egen server, och skriver *the authorities* i stället för *the police*. *Last updated* sätts till dagen för ändringen.

**Läs:** GitHub-issuen #1957, [[ADR-0015 Backup]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `fixed` The Security page now links to Inleed's data processing agreement, says that backups of both the database and files run every night, and refers to "the authorities" rather than "the police".

**Beror på:** denna docs-issue
