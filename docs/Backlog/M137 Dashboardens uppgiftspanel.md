# M137 · Dashboardens uppgiftspanel

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-08. Efter milstolpen heter uppgiftspanelerna på dashboarden och containeröversikten *Tasks*, och en växel i panelens rubrikrad döljer de uppgifter användaren inte kan bocka av, till exempel i en container som delats med henne med läsrätt.

**Ordningen:** en Docs-issue (661) och två implementationsissuer (662, 663). 662 och 663 väntar på 661, och 663 väntar på 662 eftersom båda ändrar `lang/en/ui.php`. Docs-issuen är #2205. Implementationsissuerna är skapade i GitHub (#2206, #2207) utan Build och sammanfattade här. GitHub-issuen är bindande.

## Beslut

[[ADR-0052 Uppgifternas listor och uppgifter utan datum]] § Uppföljning 2026-12-08 — dashboardens uppgiftspanel. [[ADR-0075 Tasks som listans namn]].

---

### 661. Beslutet i valvet

GitHub #2205. Docs-issue. Uppföljningen i ADR-0052, kolumnen `show_read_only_tasks` i [[Konton och åtkomst]], den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0052 Uppgifternas listor och uppgifter utan datum]] § Uppföljning 2026-10-09 — växeln gäller bara Active

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 662. Panelerna heter Tasks

GitHub #2206. `dashboard.tasks.heading` och `container.overview.tasks` blir *Tasks*, så att både dashboardens och containeröversiktens panel heter *Tasks*.

**Läs:** [[ADR-0052 Uppgifternas listor och uppgifter utan datum]] § Uppföljning 2026-12-08 — dashboardens uppgiftspanel, [[ADR-0075 Tasks som listans namn]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` Panelerna heter *Tasks*.

**Beror på:** 661

### 663. Växeln för uppgifter användaren inte kan bocka av

GitHub #2207. Kolumnen `user.show_read_only_tasks`, fältet i `PUT /settings/tasks`, filtret i `ListTodo::handle()` för dashboardens panel och växeln i panelens rubrikrad. `/tasks`, containrarna, brickorna och räknarna ändras inte.

**Läs:** [[ADR-0052 Uppgifternas listor och uppgifter utan datum]] § Uppföljning 2026-12-08 — dashboardens uppgiftspanel, [[Konton och åtkomst]] § user

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` En växel döljer uppgifter du inte kan bocka av.

**Beror på:** 661, 662
