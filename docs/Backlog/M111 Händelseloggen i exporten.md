# M111 · Händelseloggen i exporten

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-11-30. Efter [[M102 Historiken i exporten]] bär containerexporten versionerna men inte händelseloggen, alltså raderna som fliken *History* visar under versionerna, som *Anna changed name and notes*. Tillägget 2026-11-28 i [[ADR-0088 Versionshistorik för items]] valde uttryckligen bort `audit_log`. Efter milstolpen bär exporten loggen, och bara raderna beställaren får läsa. Beslutet är ett tillägg 2026-11-30 i samma ADR. Det är ett förslag tills Tony sätter `Build`.

**Ordningen:** docs-issuen är GitHub #1950 och issue 567 är GitHub #1951. Issuen är skapad i GitHub och sammanfattad här. GitHub-issuen är bindande.

---

### 567. Händelseloggen i containerexporten

GitHub #1951. Efteråt bär containerexporten händelseloggen: de rader beställaren får läsa enligt läsregeln i [[ADR-0043 Tre loggar]] § Händelseloggen, som `ListAuditEvents` redan formulerar. Ägarkontots medlemmar får alla rader i containern, en omfångsbegränsad beställare bara sina egna rader inom omfånget. Alla läsbara rader följer med, utan fliken taket på hundra, i samma form som flikarna (`PresentAuditEvents`, med namnen uppslagna vid exporten) och utan fritext. Kontoexportens containermappar följer med. `security_log` följer inte med, `format_version` står kvar på 1, och exportsidans intro och hjälpartikeln nämner loggen.

**Läs:** [[ADR-0088 Versionshistorik för items]] § Tillägg 2026-11-28 och 2026-11-30, [[ADR-0043 Tre loggar]] § Händelseloggen, [[M102 Historiken i exporten]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `new` Exports now include the event log — who did what, and when — for everything you can see in the container.

**Beror på:** docs-issuen #1950
