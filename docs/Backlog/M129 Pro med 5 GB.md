# M129 · Pro med 5 GB

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-06 ur Tonys beslut att sänka Pro till 5 GB, så att Pro+ med 50 GB ger tio gånger så mycket för en liten prisskillnad. Efter milstolpen har `pro` och `pro_founder` 5 GB, och hjälpartiklarna säger detsamma.

**Ordningen:** en Docs-issue (632) och en implementationsissue (633), som väntar på 632. Docs-issuen är #2119 och kodissuen #2120, skapade i GitHub utan Build. GitHub-issuerna är bindande.

## Beslut

[[ADR-0086 Pro, Pro+ och grundarpris]], tillägg 2026-12-06. 5 GB för Pro är Tonys beslut, och hur ändringen förs in är utformat av Claude.

---

### 632. Beslutet i valvet

GitHub #2119. Docs-issue. Tillägget i ADR-0086, tabellen i [[Planer och kvoter]], den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0086 Pro, Pro+ och grundarpris]] § 1

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 633. Pro och grundarpriset för Pro får 5 GB

GitHub #2120. En migration sätter `storage_bytes` till 5 GB på `pro` och `pro_founder`, och hjälpartiklarna säger 5 GB.

**Läs:** [[ADR-0086 Pro, Pro+ och grundarpris]] § 1

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** `improved` Pro now includes 5 GB of storage. Pro+ includes 50 GB.

**Beror på:** 632
