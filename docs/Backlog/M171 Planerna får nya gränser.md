# M171 · Planerna får nya gränser

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-17 ur Tonys beslut att sänka Free till 500 MB och låta Pro+ skilja sig från Pro i mer än utrymme. Efter milstolpen har Free 500 MB, versionshistoriken har ett tak per plan (3, 10 och 20 versioner per item), Pro+ har dubbla gränser för agenterna, och prissidan, startsidan, planvyn och hjälpartiklarna säger detsamma. Prioriterad support för Pro+ står där den ska, och bara där.

**Läget i dag, verifierat 2026-12-17:** `free` har 1 GB i `storage_bytes`. Versionstaket är en kontoinställning 0–20 med förval 3, oberoende av plan. `config('mcp.rate_limits')` gäller alla agenter lika. Prissidans fråga *Can I switch between Pro and Pro+?* och hjälpartiklarna säger att utrymmet är den enda skillnaden, och att Pro har prioriterad support.

**Ordningen:** en docs-issue (775) och fem implementationsissues (776–780), i en rak följd där varje väntar på den före. GitHub-numren är #2516 till #2521, i samma ordning, skapade utan Build. GitHub-issuerna är bindande.

## Beslut

[[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-17, [[ADR-0087 MCP-server för agenter]] § Tillägg 2026-12-17 (2), [[ADR-0088 Versionshistorik för items]] § Tillägg 2026-12-17 och [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17 (3). Free med 500 MB och att Pro+ får mer är Tonys beslut, och hur det förs in är utformat av Claude.

---

### 775. Beslutet i valvet

GitHub #2516. Docs-issue. Tilläggen i de fyra ADR:erna, tabellen i [[Planer och kvoter]], den här milstolpen och raderna i [[ADR-index]] och [[Backlog]]. Ingen kod ändras.

**Läs:** [[ADR-0086 Pro, Pro+ och grundarpris]] § 1

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 776. Planernas nya gränser

GitHub #2517. En migration ger `free` 500 MB och sätter `versioning_max_versions`, `mcp_rate_factor` och `priority_support` på de fem raderna. Planinformationen för sidorna bär de nya nycklarna.

**Läs:** [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-17

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `improved` The Free plan now includes 500 MB of storage.

**Beror på:** 775

### 777. Versionstaket följer planen

GitHub #2518. Det versionstak som gäller vid en skrivning begränsas av planen, och inställningen på `/settings/storage` tar högst planens tak.

**Läs:** [[ADR-0088 Versionshistorik för items]] § Tillägg 2026-12-17

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `improved` Version history now follows your plan: up to 3 versions per item on Free, 10 on Pro and 20 on Pro+.

**Beror på:** 776

### 778. Agentgränserna följer planen

GitHub #2519. Gränserna för läsning, skapa och ändra och uppladdning multipliceras med planens faktor, och gränsstycket i serverns instruktioner säger agentens egna tal. Raderingstaket är oförändrat.

**Läs:** [[ADR-0087 MCP-server för agenter]] § Tillägg 2026-12-17 (2)

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `mcp` Agents on Pro+ now get twice the request limits of Pro for reading, creating, updating and uploading.

**Beror på:** 777

### 779. Prissidan, startsidan och planvyn

GitHub #2520. Jämförelsen på `/pricing`, prissammanfattningen på startsidan och planvyn i inställningarna får raderna för versionshistorik, agentgränser och support, och frågorna om skillnaden mellan Pro och Pro+ och om prioriterad support får sina svar.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17 (3)

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` The pricing page now compares version history, agent request limits and support, and tells Pro and Pro+ apart.

**Beror på:** 778

### 780. Hjälpartiklarna

GitHub #2521. Hjälpartiklarna säger 500 MB för Free, att Pro+ skiljer sig från Pro, och att bara Pro+ har prioriterad support. Ingen artikel påstår längre att Pro och Pro+ är lika i allt utom utrymmet.

**Läs:** [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-17

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 779
