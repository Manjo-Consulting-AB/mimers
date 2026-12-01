# M116 · Agenten känner sina gränser

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-01. En MCP-agent får veta att det finns ett tak först när den slår i det: `agent.rate_limited` med `retry_after_seconds`, eller `agent.delete_limit`. Bättre vore att den fick veta taket redan när den ansluter, så att den kan ta det lugnt och slippa felen. `MimersServer::createContext()` bygger redan i dag `instructions` per anslutning, med agentreglerna efter `BASE_INSTRUCTIONS`, och gränserna står i `config('mcp.rate_limits')`. Raderingstaket räknas av `AgentDeletionLimit` och släpps när användaren har läst notisen, inte efter en tid.

**Ordningen:** en Docs-issue och två implementationsissues. Docs-issuen är #1986. Issuerna är skapade i GitHub (#1987 och #1988) och sammanfattade här. GitHub-issuerna är bindande.

## Beslut

Tonys beslut 2026-12-01 står i tillägget 2026-12-01 i [[ADR-0087 MCP-server för agenter]]: gränserna sägs till agenten när den ansluter, i `instructions`, så att den kan ta det lugnt. Instruktionen ersätter inte 429-svaret; felet ligger kvar.

---

### 578. Gränserna i agentens instruktioner

GitHub #1987. Efteråt står ett stycke om gränserna i `instructions` i svaret på `initialize`, efter den fasta texten och före agentreglerna. Det byggs ur `config('mcp.rate_limits')` och följer alltså siffrorna i [[ADR-0087 MCP-server för agenter]] Riktning 13, nämner varje slag med gränser per agent och, i en egen mening, de gränser som alla användarens agenter delar, och säger att agenten ska vänta `retry_after_seconds` vid `agent.rate_limited` och sluta radera vid `agent.delete_limit` och säga till användaren.

**Läs:** GitHub-issuen #1987, [[ADR-0087 MCP-server för agenter]] § Tillägg 2026-12-01: agenten får gränserna när den ansluter

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** denna docs-issue

### 579. Hjälpfrågan om agentens gränser

GitHub #1988. Hjälpcentret får en fråga om agentens gränser i kategorin för agenter.

**Läs:** GitHub-issuen #1988, [[ADR-0087 MCP-server för agenter]] § Tillägg 2026-12-01: agenten får gränserna när den ansluter

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` The help center explains what limits an agent has and what it should do when it reaches them.

**Beror på:** 578 och denna docs-issue
