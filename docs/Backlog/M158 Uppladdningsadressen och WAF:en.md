# M158 · Uppladdningsadressen och WAF:en

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-13. Efter milstolpen säger `attachments_upload_url` vilken `Content-Type` agenten ska skicka, och uppladdningsadressen avvisar en kropp med formulärtyp, så att serverns WAF inte läser filen som formulärfält och grålistar agentens IP.

**Läget i dag, verifierat 2026-12-13:** beskrivningen säger bara *"PUT the raw file bytes to the URL"*. `curl --data-binary` skickar då `application/x-www-form-urlencoded`, och en PDF på 5,8 MB stoppades av WAF-regel 77350313 innan den nådde appen. `AttachmentUploadController` läser inte `Content-Type`.

**Ordningen:** en docs-issue (723) och en implementationsissue (724). Docs-issuen är #2379 och implementationsissuen #2380, skapade utan Build. GitHub-issuerna är bindande.

## Beslut

[[ADR-0087 MCP-server för agenter]] § Tillägg 2026-12-13.

---

### 723. Beslutet i valvet

GitHub #2379. Docs-issue: tillägget i ADR-0087, stycket i [[Pipeline]] § Uppladdningsgränser, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0087 MCP-server för agenter]] § Riktning 13

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 724. Content-Type på uppladdningsadressen

GitHub #2380. Efteråt returnerar `attachments_upload_url` den header som ska skickas, beskrivningen förbjuder formulärtyper, och adressen svarar 415 på `application/x-www-form-urlencoded` och `multipart/form-data`.

**Läs:** [[ADR-0087 MCP-server för agenter]] § Tillägg 2026-12-13

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** `mcp` Agents are told which Content-Type to send when uploading through an upload URL, and an upload sent as form data is rejected with a clear error instead of being blocked by the server.

**Beror på:** 723
