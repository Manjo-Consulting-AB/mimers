# M102 · Historiken i exporten

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-11-28. Exportsidan och hjälpartikeln lovade att containerexporten innehåller historiken, men `container.json` bar varken itemens versioner, kostnaderna eller anteckningen. Efter milstolpen bär exporten alla tre, och bara det beställaren når. `audit_log` följer inte med. Beslutet är ett tillägg i [[ADR-0088 Versionshistorik för items]].

**Ordningen:** docs-issuen är GitHub #1823 och issue 538 är GitHub #1824. Issuen är skapad i GitHub och sammanfattad här. GitHub-issuen är bindande.

---

### 538. Versionerna, kostnaderna och anteckningen i containerexporten

GitHub #1824. Efteråt bär varje item i `container.json` nycklarna `notes`, `versions` och `transactions`. Versionerna är det som fliken History visar, högst containerns tak och i samma form som `ItemVersionResource`. Raderna är utgifter och intäkter utan mjukraderade rader och utan något om konton. Allt hänger på itemen i beställarens omfång, och `index.html` ritar dem. Kontoexporten följer med, `format_version` står kvar på 1, och exportsidans intro och hjälpartikeln säger vad filen innehåller.

**Läs:** [[ADR-0088 Versionshistorik för items]] § Riktning 5 och 6 och tillägget 2026-11-28, [[ADR-0102 Transaktioner på items]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Beror på:** docs-issuen #1823
