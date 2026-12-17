# M168 · Versionen är det som var

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-17. Efter milstolpen säger MCP-verktygen att en version är itemet som det var före en ändring, och var itemets nuvarande innehåll finns, så att också en svagare modell läser rätt fält. Bara beskrivningarna ändras.

**Läget i dag, verifierat 2026-12-17:** `items_versions_list` beskriver raderna som *"the saved versions"* utan att säga att `content` är innehållet före ändringen. Serverns instruktioner nämner *comments*, som inte finns. En agent tog en versions tomma anteckning för itemets nuvarande, trots att `items_get` returnerade den.

**Ordningen:** en docs-issue (769) och en implementationsissue (770). Docs-issuen är #2494 och implementationsissuen #2495, skapade utan Build. GitHub-issuerna är bindande.

## Beslut

[[ADR-0087 MCP-server för agenter]] § Tillägg 2026-12-17.

---

### 769. Beslutet i valvet

GitHub #2494. Docs-issue: tillägget i ADR-0087, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0087 MCP-server för agenter]] § Riktning 15

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 770. Beskrivningarna av versioner, historik och anteckning

GitHub #2495. Efteråt säger beskrivningarna av `items_versions_list`, `history_list` och `items_get`, och serverns instruktioner, vad en version är och var anteckningen finns. Inget svar ändras.

**Läs:** [[ADR-0087 MCP-server för agenter]] § Tillägg 2026-12-17

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `mcp` Agents are told more clearly that an item's saved versions show it as it was before a change, so they no longer mistake an old note for the current one.

**Beror på:** 769
