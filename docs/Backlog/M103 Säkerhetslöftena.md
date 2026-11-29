# M103 · Säkerhetslöftena

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-11-29. En potentiell kund som ska dokumentera sin IT-miljö i Mimers och koppla Claude via MCP ställde 2026-11-28 elva säkerhetsfrågor som `/privacy`, `/terms` och `/subprocessors` inte besvarar: kryptering i vila, backuper, vem som kan läsa, tvåfaktor, sessioner och nycklar, AI, granskning och rapportering av sårbarheter, intrång, rättningstider, nedläggning och försäljning, samt underbiträden och biträdesavtal. Tony fattade besluten 2026-11-29 och de står i [[ADR-0104 Säkerhetslöften]]. Milstolpen skriver in dem i valvet och bygger de delar som kräver kod.

**Ordningen:** 539, 540, 541, 542, 543, 544, 545, 546, 547 och 548. 543 får inte rullas ut till produktion innan 541 är installerad på VPS:en. 547 beror på 539, 540 och 544, och 548 beror på 546. Issuerna är skapade i GitHub (#1828, #1829, #1830, #1831, #1832, #1833, #1836, #1837, #1838 och #1839) och sammanfattade här. GitHub-issuen är bindande.

---

### 539. security.txt och kategorin för sårbarheter

GitHub #1828. `/.well-known/security.txt` enligt RFC 9116 genereras av en rutt med `Expires` sex månader fram, så att filen aldrig går ut. Kontaktformuläret får en elfte kategori, `security` (*Security & Vulnerabilities*), före `other`, och `/contact?category=security` förväljer den. Ingen extern penetrationstest görs nu ([[ADR-0104 Säkerhetslöften]] § 1).

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Beror på:** -

---

### 540. Aktiva sessioner på säkerhetssidan

GitHub #1829. `/settings/security` visar användarens webbsessioner ur tabellen `sessions`, med *Delete* på alla utom den aktuella. Sessions-id:t lämnar aldrig servern, och raden identifieras med sin SHA-256. Raderingen skrivs i säkerhetsloggen som `auth.session_revoked` ([[ADR-0104 Säkerhetslöften]] § 2).

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Beror på:** -

---

### 541. Filkopian i backupen gallras efter tolv månader

GitHub #1830. Data som raderats för gott finns kvar i backuper i högst 12 månader. Databasdumparna håller det redan. Filsynken flyttar en fil som försvunnit i produktion till `raderade/<datum>/` bredvid spegeln (`rsync --delete --backup --backup-dir`), och katalogerna gallras efter 365 dagar. Förbudet mot `--delete` i [[ADR-0015 Backup]] § Motivering gäller fortfarande en radering som når backupen direkt; `--backup-dir` flyttar i stället för att radera ([[ADR-0104 Säkerhetslöften]] § 4).

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Beror på:** -

---

### 542. Dependabot och auditen letar varje dag

GitHub #1831. Dependabot (sedan issue 1117) och `audit.yml` (issue 1046) letar varje dag i stället för varje vecka, så att en sårbarhet syns samma dag som den blir känd. Kritiska sårbarheter rättas inom 72 timmar och höga inom 7 dagar ([[ADR-0104 Säkerhetslöften]] § 3).

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Beror på:** -

---

### 543. Säkerhetslöftena i integritetspolicyn och villkoren

GitHub #1832. Texterna på `/privacy` och `/terms` får löftena: besked vid intrång inom 24 timmar och anmälan till IMY enligt art. 33, rättningstiderna, backupernas tolv månader, att innehållet inte används för AI-träning eller analys, nedläggning med 90 dagars export och återbetalning enligt villkoren, försäljning, biträdesavtalet på `/dpa`, säkerhetssidan och mejlet vid ny inloggning ([[ADR-0104 Säkerhetslöften]] § 5–§ 11). Texten får inte rullas ut till produktion innan issue 541 är installerad på VPS:en.

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Beror på:** 541 (inför utrullningen till produktion)

---

### 544. Biträdesavtalet på /dpa

GitHub #1833. Ett biträdesavtal enligt art. 28 på `/dpa`, som gäller genom villkoren utan underskrift (art. 28.3 tillåter det), med Inleeds avtal som förlaga för strukturen. Nya eller utbytta underbiträden meddelas med mejl till kontots ägare och på `/subprocessors` minst 30 dagar i förväg; kunden kan invända och, om det inte löser sig, säga upp med återbetalning ([[ADR-0104 Säkerhetslöften]] § 6).

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Beror på:** -

---

### 545. Mejl vid inloggning från en ny enhet

GitHub #1836. En lyckad inloggning från en kombination av enhetsnamn och IP-grupp som kontot inte använt de senaste 12 månaderna ger mejlet *New sign-in to Mimers*. Det går inte att stänga av. Det rättar också påståendet i [[ADR-0087 MCP-server för agenter]] om ett sådant mejl, som inte fanns ([[ADR-0104 Säkerhetslöften]] § 10).

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Beror på:** -

---

### 546. Utskicket till alla kontoägare

GitHub #1837. Kommandot `owners:notify` skickar utskicket till alla kontoägare och bär besked vid intrång, nedläggning, försäljning och nya eller utbytta underbiträden ([[ADR-0104 Säkerhetslöften]] § 5, § 6, § 8 och § 9).

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Beror på:** -

---

### 547. Säkerhetssidan /security

GitHub #1838. `/security` samlar svaren: kryptering och vem som har nycklarna, drift och backuper, vem som har åtkomst, kontot, AI, rättningstider, rapportering av sårbarheter med kvittens inom 3 arbetsdagar och skydd för den som testar i god tro men ingen bounty, incidenter och underbiträden. Att innehållet inte är krypterat på applikationsnivå och att ingen extern penetrationstest gjorts står rakt ut, och `security.txt` pekar på sidan med `Policy` ([[ADR-0104 Säkerhetslöften]] § 11).

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Beror på:** 539, 540 och 544

---

### 548. Incidentplanen och security:revoke-all

GitHub #1839. `docs/Deploy/Incidentplan.md` skrivs, och kommandot `security:revoke-all` gör alla sessioner, Sanctum-token och OAuth-token ogiltiga på en gång. Beskedet till kunderna går med `owners:notify incident` ([[ADR-0104 Säkerhetslöften]] § 12).

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Beror på:** 546
