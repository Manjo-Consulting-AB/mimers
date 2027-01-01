# M198 Grundarpris under open beta

2027-01-01. Grundarpriset gäller den som tecknar sig under open beta, inte till ett datum. Beslutet står i [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2027-01-01.

**Körordning:** 922 → 923. GitHub-issuerna är bindande.

**Efter utrullningen:** `PADDLE_FOUNDER_UNTIL` töms i produktionens `shared/.env`, följt av `php artisan config:cache`. Det görs för hand och hör inte till någon issue.

---

### 922. Beslutet i valvet

GitHub #3005. Docs-issue: tillägget i ADR-0086, hänvisningen i ADR-0119, ADR-index, den här milstolpen och raden i [[Backlog]]. Ingen kod ändras.

**Läs:** [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2027-01-01

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** Inget

### 923. Texterna säger open beta

GitHub #3006. Startsidan, prissidan och hjälpartikeln säger att grundarpriset gäller under open beta, på båda språken.

**Läs:** [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2027-01-01

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` The founder price now applies for as long as Mimers is in open beta. Subscribe during the beta and keep the price for as long as your subscription runs.

**Beror på:** 922
