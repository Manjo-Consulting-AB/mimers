# M136 · Containerlistans delar i sidomenyn

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-08. Efter milstolpen står containrar användaren är inbjuden till under en egen rubrik i sidomenyn, och varje rubrik i containerlistan kan fällas ihop med ett klick.

**Ordningen:** en Docs-issue (658) och två implementationsissuer (659, 660). 659 väntar på 658, och 660 väntar på 659 eftersom båda ändrar `ShellContainerList.vue`. Docs-issuen är #2199. Implementationsissuerna är skapade i GitHub (#2200, #2201) utan Build och sammanfattade här. GitHub-issuen är bindande.

## Beslut

[[ADR-0050 Desktopdesignen]] § Uppföljning 2026-12-08, antagen 2026-12-08.

---

### 658. Beslutet i valvet

GitHub #2199. Docs-issue. Uppföljningen i ADR-0050, den här milstolpen, och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0050 Desktopdesignen]] § Skalet

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 659. Delade containrar under egen rubrik

GitHub #2200. `ListShellContainers` delar listan i egna och delade containrar. De delade står i en egen grupp sist, under *Shared with you*, efter *Add container*.

**Läs:** [[ADR-0050 Desktopdesignen]] § Uppföljning 2026-12-08, [[ADR-0036 Containerns art]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` Containers you are invited to now have their own heading in the sidebar.

**Beror på:** 658

### 660. Hopfällda rubriker i containerlistan

GitHub #2201. Rubrikerna i containerlistan blir knappar som fäller ihop containrarna under sig. Valet sparas per enhet i `localStorage`.

**Läs:** [[ADR-0050 Desktopdesignen]] § Uppföljning 2026-12-08

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` Click a heading in the container list to collapse the containers under it.

**Beror på:** 659
