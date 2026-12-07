# M128 · Bearbeta hela uppgiften

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-06 ur Tonys fix: när en uppgift i inboxen bearbetas får användaren välja item, lista och datum, men inte om uppgiften ska återkomma. Efter milstolpen ger bearbetningen samma val som när en uppgift skapas direkt på ett item: typ, intervall, datum, påminnelsedagar, titel och anteckning.

**Ordningen:** en Docs-issue (628) och tre implementationsissues. 629 väntar på 628. 630 och 631 väntar på 629, eftersom de skickar fälten som servern tar emot där. Docs-issuen är #2115. Issuerna är skapade i GitHub (#2116, #2117, #2118) utan Build och sammanfattade här. GitHub-issuerna är bindande.

## Beslut

[[ADR-0054 Inboxen]], tillägg 2026-12-06. Att bearbetningen bär samma val som skapandet är Tonys beslut, och resten är utformat av Claude.

---

### 628. Beslutet i valvet

GitHub #2115. Docs-issue. Tillägget i ADR-0054, den här milstolpen och raden i [[Backlog]].

**Läs:** [[ADR-0054 Inboxen]] § 6

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 629. Servern tar emot schemats fält vid bearbetningen

GitHub #2116. `ProcessInboxTaskRequest` och `ProcessInboxTask` tar typ, intervall, datum, påminnelsedagar, titel och anteckning, och skriver dem genom `UpdateSchedule` i samma transaktion som flytten. Gäller webben och `/api`.

**Läs:** [[ADR-0054 Inboxen]] § 6

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 628

### 630. Bearbetningen i webben använder schemaformuläret

GitHub #2117. Inboxens steg efter målväljaren ritar `ScheduleForm` i läget *process*, förifyllt med uppgiftens värden.

**Läs:** [[ADR-0054 Inboxen]] § 6

**Axlar:** `ambiguity` medium · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `fixed` When you process a task in the inbox you can now make it repeat, the same way as when you create it on an item.

**Beror på:** 629

### 631. Agenten bearbetar hela uppgiften

GitHub #2118. `inbox_tasks_process` tar typ, intervall, datum och påminnelsedagar.

**Läs:** [[ADR-0054 Inboxen]] § 6

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` Agents can make a task repeat when they process it from the inbox.

**Beror på:** 629
