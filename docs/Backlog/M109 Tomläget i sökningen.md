# M109 · Tomläget i sökningen

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-11-30 ur epiken #1930. En global sökning på `/search` utan träffar visar i dag bara en vanlig mening, `No hits for “…”`. Den har låg visuell tyngd och kan upplevas som att sökningen bara återställde vyn. Efteråt bär tomläget sökordet som rubrik, en kort vägledning och en länk som rensar sökningen. Utgångsläget och läget med träffar ändras inte.

## Beslut

1. **`UiEmptyState`** får en valfri prop `heading-level`. Utan prop fungerar komponenten exakt som förut. Med `heading-level="2"` renderas titeln som `<h2>` med oförändrat utseende.
2. **Sökresultatet:** `Search.vue` använder `UiEmptyState` i läget `filtered` med `heading-level="2"`. Rubriken bär sökordet.
3. **Rensa sökning** är en vanlig länk till `/search` utan JavaScript. `/search` utan `q` är redan utgångsläget.
4. **Språk:** strängarna är engelska i `lang/en/ui.php`. Epikens svenska formuleringar är bara designvägledning.
5. **Integritet:** inga siffror, antal eller formuleringar som antyder att det kan finnas träffar i dolda eller otillgängliga delar. Vägledningen är statisk och vet ingenting om omfånget, så beslut 6 i issue 59b gäller oförändrat.
6. **Tester:** rättningen av det felaktiga språktestet i `SokvyTest` ingår i issue 563.
7. **Regeln för tomlägets rubrik:** titeln i `UiEmptyState` är en rubrik bara när tomläget ersätter sidans huvudinnehåll, som sökningens träfflista. Står tomläget under en sektions egen rubrik, som fliken Costs, är titeln text. Designen är densamma i båda fallen. Det är bara elementet som skiljer, och nivån följer sidans rubrikträd.
8. **Nedbrytning:** en Docs-issue och en implementationsissue. Ingen separat ADR.

`blast_radius` är `cross-module` eftersom en delad designsystemkomponent ändras, även om förvalet lämnar övriga anropare orörda.

**Ordningen:** 563 är ensam. Docs-issuen är den här.

---

### 563. Tydligt tomläge vid sökning utan träffar

GitHub #1935. Efteråt framgår det tydligt att en global sökning på `/search` som inte ger några träffar har körts och gav noll träffar. Rubriken bär sökordet, en kort vägledning följer och en vanlig länk rensar sökningen till `/search` utan JavaScript. Utgångsläget och läget med träffar ändras inte.

**Läs:** [[M109 Tomläget i sökningen]] § Beslut, `resources/js/components/UiEmptyState.vue`, `resources/js/pages/Search.vue`, `lang/en/ui.php` § `search` (sök på `'search' => [` med kommentaren om issue 59b), `tests/Feature/Frontend/SokvyTest.php`, `tests/Feature/Frontend/DesignsystemTest.php` (`tom-tillståndet skiljer inget alls från inget som matchar`)

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` A search with no results now says so clearly, with your search term as a heading, a hint on what to try next and a link to clear the search.

**Beror på:** #1936 (M109 och besluten)
