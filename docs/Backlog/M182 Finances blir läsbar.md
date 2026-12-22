# M182 · Finances blir läsbar

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-22, efter en genomgång av en utskrift av containerns flik *Finances* med fem valutor. När milstolpen är klar visar fliken och `/finances` en valuta och en period i taget, och diagrammen går att läsa.

**Hjälten rörs inte** (Tony 2026-12-22). Den är gemensam genom hela strukturen.

**Ordningen:** en docs-issue (817) och fyra implementationsissues (818–821), i en rak följd. GitHub-numren är #2643 för docs-issuen och #2644, #2646, #2647 och #2648 för resten. GitHub-issuerna är bindande.

## Beslut

[[ADR-0131 Finances en valuta och en period]].

---

### 817. Finances i valvet

GitHub #2643. Docs-issue: ADR-0131, den här milstolpen, raderna i [[ADR-index]] och [[Backlog]] och hänvisningar i tre ADR:er. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 818. Perioden och talen i rapporten

GitHub #2644. Servern tar förvalda perioder med *Last 12 months* som förval och skickar totaler, nedbrytning per item, kategoriernas föräldrar och radernas kategori.

**Läs:** [[ADR-0131 Finances en valuta och en period]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 817

### 819. Verktygsraden, brickorna och valutan

GitHub #2646. Period, valuta och *Add cost* överst, hopfällda filter, brickor i en valuta och tabellen *By currency*.

**Läs:** [[ADR-0131 Finances en valuta och en period]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` Finances shows one currency and one period at a time, with a comparison to the previous period.

**Beror på:** 818

### 820. Diagrammen

GitHub #2647. Grafen över tid i full bredd, kategorierna som träd och items som sorterade staplar.

**Läs:** [[ADR-0131 Finances en valuta och en period]] § Diagrammen

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` The Finances charts are easier to read: every month is shown, subcategories sit under their category, and the largest items come first.

**Beror på:** 819

### 821. Utskriften

GitHub #2648. Mobilens menyrad, sidopanelen och kontrollerna döljs vid utskrift, och staplarna behåller sin färg.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `fixed` Printed pages are no longer covered by the menu bar.

**Beror på:** 820
