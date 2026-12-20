# M179 · Hemligheterna och tredjepartskoden

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-20 ur genomgången av Dependabots PR #2586. När milstolpen är klar bygger staging i ett jobb utan deploynyckeln och rullar ut i ett jobb som bara kör GitHubs egna actions.

**Läget i dag, verifierat 2026-12-20:** `staging.yml` har ett jobb, `slapp`, som kör `shivammathur/setup-php`, `actions/setup-node`, `composer install` och `npm ci` före steget med `DEPLOY_KEY`. `production.yml` kör redan bara `actions/checkout`, `gh` och `ssh`. Miljöerna `staging`, `production` och `bygg` har regler för taggar och grenar sedan 2026-12-20.

**Ordningen:** en docs-issue (802) och en implementationsissue (803). GitHub-numren är #2593 och #2594. GitHub-issuerna är bindande.

## Beslut

[[ADR-0129 Hemligheterna och tredjepartskoden]]. Regeln och miljön `bygg` är Tonys beslut, jobbens form och provet är utformade av Claude.

---

### 802. Hemligheterna och tredjepartskoden i valvet

GitHub #2593. Docs-issue. ADR-0129, den här milstolpen, raderna i [[ADR-index]] och [[Backlog]] och två stycken i [[Pipeline]]. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 803. Staging bygger och rullar ut i skilda jobb

GitHub #2594. `staging.yml` delas i jobben `bygg` och `rulla-ut`, och `ArbetsflodenTest` får provet som håller regeln.

**Läs:** [[ADR-0129 Hemligheterna och tredjepartskoden]] § Utformat av Claude

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** —

**Beror på:** 802
