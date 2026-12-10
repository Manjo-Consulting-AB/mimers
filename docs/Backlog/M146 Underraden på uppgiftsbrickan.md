# M146 · Underraden på uppgiftsbrickan

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-10. Efter milstolpen visar hjältens bricka *Tasks due* en dämpad underrad när det finns något att göra som inte är förfallet. På dashboarden visas inboxen först och *Next* sedan. I containern visas *Next*. Brickans stora tal är oförändrat.

**Ordningen:** en Docs-issue (683) och en implementationsissue (684), som väntar på 683. Docs-issuen är #2285. Implementationsissuen är skapad i GitHub (#2286) utan Build och sammanfattad här. GitHub-issuen är bindande.

## Beslut

[[ADR-0052 Uppgifternas listor och uppgifter utan datum]] § Uppföljning 2026-12-10 — underraden på hjältens uppgiftsbricka.

---

### 683. Beslutet i valvet

GitHub #2285. Docs-issue. Uppföljningen i ADR-0052, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0052 Uppgifternas listor och uppgifter utan datum]] § 3 och § Uppföljning 2026-12-08

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 684. Underraden på uppgiftsbrickan

GitHub #2286. Servern räknar inboxen och *Next* för dashboardens tal och *Next* för containerns tal. `DashboardStats` och `ContainerHero` ritar en underrad efter ordningen i uppföljningen, och brickans länk följer raden när det stora talet är 0.

**Läs:** [[ADR-0052 Uppgifternas listor och uppgifter utan datum]] § Uppföljning 2026-12-10 — underraden på hjältens uppgiftsbricka

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` The Tasks due tile also shows how many tasks wait in your inbox or in Next, so a zero no longer hides work without a date.

**Beror på:** 683
