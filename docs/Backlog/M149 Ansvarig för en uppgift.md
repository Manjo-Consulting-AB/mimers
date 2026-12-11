# M149 · Ansvarig för en uppgift

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-11. Efter milstolpen kan en uppgift ha en ansvarig, en person som når itemet på minst `write`. Den ansvarige följer med när en återkommande uppgift öppnas igen, och påminnelserna går bara till henne. Den som blir ansvarig får en notis i appen och ett mejl. Utan en ansvarig fungerar allt som förut. Alla med `write` kan fortfarande bocka av uppgiften. När personen inte längre kan stänga uppgiften tas ansvaret bort.

**Ordningen:** en Docs-issue (689) och fyra implementationsissues i rak följd: 690 datamodellen och regeln, 691 API:et och agenten, 692 påminnelserna och 693 gränssnittet. Docs-issuen är #DOCS. Implementationsissuerna är skapade i GitHub (#I690, #I691, #I692, #I693) utan Build och sammanfattade här. GitHub-issuerna är bindande.

## Beslut

[[ADR-0123 Ansvarig för en uppgift]].

---

### 689. Beslutet i valvet

GitHub #DOCS. Docs-issue. ADR-0123, den här milstolpen, kolumnen i [[Scheman och uppgifter]], stycket i [[Notiser]] § Vem får en uppgiftsnotis, raden i [[Konton och åtkomst]] § Personradering och raderna i [[ADR-index]], [[Backlog]] och [[Efter MVP]].

**Läs:** [[ADR-0052 Uppgifternas listor och uppgifter utan datum]] § Konsekvenser, [[Notiser]] § Vem får en uppgiftsnotis

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 690. Ansvarig i datamodellen, och regeln för vem som kan vara det

GitHub #I690. Kolumnen `schedule.assignee_user_id`, prövningen av vem som kan bli ansvarig (`ListAssignableUsers`) och nollställningen när någon tappar `write` (`ReleaseUnreachableAssignees`, anropen från actions som tar bort åtkomst, timsvepet och `DeleteUser`).

**Läs:** [[ADR-0123 Ansvarig för en uppgift]] § 1–4, § 8, § 12

**Axlar:** `ambiguity` high · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 689

### 691. Ansvarig i API:et och för agenten

GitHub #I691. `assignee` i svaren för schemat och todo-raden. Fältet går att sätta när en uppgift skapas, ändras och bearbetas ur inboxen, med felkoden `schedule.assignee_not_eligible`. Filtret `assignee` på todo-listan, listan över möjliga ansvariga per item, samma fält i MCP-verktygen och verktyget `assignees_list`.

**Läs:** [[ADR-0123 Ansvarig för en uppgift]] § 3–5, § 10–12, [[ADR-0087 MCP-server för agenter]] Riktning 15

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `mcp` Agents can see and set who is assigned to a task, and list who can be assigned.

**Beror på:** 690

### 692. Påminnelserna går till den ansvarige

GitHub #I692. `GeneratesTaskNotifications` hoppar över mottagare som inte är ansvariga när uppgiften har en ansvarig. Utan ansvarig är allt som förut.

**Läs:** [[ADR-0123 Ansvarig för en uppgift]] § 7, [[Notiser]] § Vem får en uppgiftsnotis

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 690

### 693. Ansvarig i gränssnittet

GitHub #I693. Fältet *Assigned to* i uppgiftens formulär och när en uppgift bearbetas ur inboxen. Den ansvariges namn på todo-raden, och filtret *Mine* på `/tasks`.

**Läs:** [[ADR-0123 Ansvarig för en uppgift]] § 5, § 10–12

**Axlar:** `ambiguity` high · `blast_radius` contained · `risk_class` none

**Användartext:** `new` A task can have an assignee: someone with edit access to the item. Reminders go only to them, and anyone with edit access can still complete the task. Filter by Mine on Tasks.

**Beror på:** 691

### 694. Notisen till den som blir ansvarig

GitHub #2313. Notistypen `task.assigned`: i appen och som mejl direkt, båda påslagna och med en växel. Den skapas när någon annan sätter en person som ansvarig, men inte när man tilldelar sig själv och inte när ansvaret tas bort.

**Läs:** [[ADR-0123 Ansvarig för en uppgift]] § 13, [[Notiser]] § notification och § notification_preference

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `new` When someone assigns a task to you, you get a notification in the app and by email.

**Beror på:** 691
