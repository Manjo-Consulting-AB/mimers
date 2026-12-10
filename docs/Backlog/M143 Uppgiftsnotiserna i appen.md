# M143 · Uppgiftsnotiserna i appen

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-10. Efter milstolpen syns `task.due` och `task.overdue` i notislistan i appen, påslagna som förval och med en växel var under notisinställningarna. E-posten är fortfarande veckosammanfattningen. När en förekomst bockas av eller hoppas över markeras dess olästa rader i appen som lästa, för alla mottagare.

**Ordningen:** en Docs-issue (676) och en implementationsissue (677), som väntar på 676. Docs-issuen är #2259. Implementationsissuen är skapad i GitHub (#2260) utan Build och sammanfattad här. GitHub-issuen är bindande.

## Beslut

[[ADR-0077 Notislistan i appen]] § Tillägg 2026-12-10 — uppgiftsnotiserna i appen.

---

### 676. Beslutet i valvet

GitHub #2259. Docs-issue. Tillägget i ADR-0077, stycket i [[Notiser]], den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0077 Notislistan i appen]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 677. Uppgiftsnotiserna i appen

GitHub #2260. `task.due` och `task.overdue` läggs till i `IN_APP_DEFAULTS` i `NotificationPreferences`. En ny action `MarkTaskRemindersRead` sätter `read_at` på förekomstens olästa `in_app`-rader, och `CloseOccurrence` anropar den i samma transaktion.

**Läs:** [[ADR-0077 Notislistan i appen]] § Tillägg 2026-12-10 — uppgiftsnotiserna i appen

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `new` Tasks that fall due or are overdue now show up in the notification list in the app, not only by email.

**Beror på:** 676
