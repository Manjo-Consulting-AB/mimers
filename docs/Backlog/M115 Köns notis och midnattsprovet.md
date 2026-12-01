# M115 · Köns notis och midnattsprovet

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-01. Fyndet kommer ur #1959, där kön pausade 2026-11-30 23:13 UTC med en oläslig kommentar:

1. **Kommentaren var full av ANSI-färgkoder.** `pausa_rod_main` (`.github/scripts/ko/flode.py`) lägger Pests råa utskrift i kommentaren via `kapa`. Pest färgar utskriften, så GitHub visar `^[[32;1m✓^[[39;22m …`. Koderna äter också av de 3000 tecknen.
2. **Sviten var röd av ett tidszonsfel i testet, inte av koden.** `DashboardkostnadTest` ("räknar inte in en rad utanför mottagarens omfång") daterar raden med `Carbon::now('Europe/Stockholm')`. Dashboarden räknar innevarande månad i mottagarens tidszon (`User::preferredTimezone()`, `HeroFigures::currentMonth`). Klockan 23:13 UTC är det 00:13 den 1 dec i Stockholm men fortfarande 30 nov i UTC. Raden hamnar då i fel månad och `totals` blir tom. Provet faller varje natt mellan 00:00 och 01:00 svensk tid (02:00 på sommaren).

**Ordningen:** en Docs-issue och två implementationsissuer. Docs-issuen är #1967. Issuerna är skapade i GitHub (#1968 och #1969) och sammanfattade här. GitHub-issuerna är bindande.

## Beslut

Tonys beslut 2026-12-01:

- Utskriften i köns kommentarer rensas från ANSI-koder i `kapa`-vägen, så att alla kommentarer får det, inte bara pausnotisen.
- Provet daterar raden i mottagarens tidszon och låser klockan, så att det inte beror på när sviten körs.
- Ingen ADR. Det här är två rättelser.
- Nedbrytning: en docs-issue och två implementationsissuer.

---

### 575. Köns kommentarer utan färgkoder

GitHub #1968. Efteråt rensar `kapa` utskriften från ANSI-färgkoder innan den läggs i köns kommentarer, så att pausnotisen och alla andra kommentarer blir läsbara och de 3000 tecknen räcker till innehållet.

**Läs:** GitHub-issuen #1968, `.github/scripts/ko/proc.py` (`kapa`), `.github/scripts/ko/flode.py` (`pausa_rod_main`)

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** denna docs-issue

### 576. Kostnadsprovet i mottagarens tidszon

GitHub #1969. Efteråt daterar `DashboardkostnadTest` raden i mottagarens tidszon och låser klockan, så att provet är grönt oavsett när sviten körs, också mellan midnatt och 01:00 svensk tid.

**Läs:** GitHub-issuen #1969, `tests/Feature/Kostnad/DashboardkostnadTest.php`, `app/Actions/Dashboard/HeroFigures.php`, [[ADR-0044 Användarens dag]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** denna docs-issue
