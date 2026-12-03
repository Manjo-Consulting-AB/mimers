# M120 · Strukturpanelens träd

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-02. När en användare med hundratals items går in i ett item står hela containerns träd utfällt i *Structure*-panelen till vänster, både i sidopanelen från `lg:` och i den utfällbara raden under `lg:`. Det skalar inte. Tony har diskuterat fyndet med designern och fattat beslutet i tillägget 2026-12-02 i [[ADR-0068 Itemets sida och skapandet]]: trädet fälls med växeln *Expand all*, som sparas per container och webbläsare, och panelen får ett filterfält för itemnamn.

**Ordningen:** en Docs-issue och två implementationsissues. Docs-issuen är #2022. Issuerna är skapade i GitHub (#2023 och #2024) och sammanfattade här. GitHub-issuerna är bindande.

## Beslut

Tonys beslut 2026-12-02 står i tillägget 2026-12-02 i [[ADR-0068 Itemets sida och skapandet]]: panelen får växeln *Expand all* med hela trädet utfällt på och vägen fram till itemet utfälld av, valet sparas per container och webbläsare med förvalet på vid högst 50 items, och panelen får ett filterfält som söker i det redan laddade trädet.

---

### 592. Växeln Expand all i strukturpanelen

GitHub #2023. Efteråt har strukturpanelen en växel *Expand all* i rubrikraden, och trädet ritas med trädets `collapsible`-läge. På är hela trädet utfällt som i dag. Av syns rötterna och vägen fram till det aktuella itemet, medan itemets egna barn är stängda; användaren fäller grenar med fällknappen. Växeln gäller både sidopanelen från `lg:` och den utfällbara raden under `lg:`. Sidan äger valet i `localStorage` per container, och förvalet är på när containerns träd har högst 50 olika items. Ett byte av växeln nollställer användarens fällningar.

**Läs:** GitHub-issuen #2023, [[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-02: strukturpanelens träd

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` The Structure panel beside an item can show the whole tree or only the way to the item you are on, and it remembers your choice for each container.

**Beror på:** denna docs-issue

### 593. Filterfältet i strukturpanelen

GitHub #2024. Efteråt har strukturpanelen ett filterfält för itemnamn. Det söker i det redan laddade trädet i webbläsaren, utan hänsyn till skiftläge och diakritiska tecken; träffarna visas med sina förfäder och allt annat döljs. Så länge fältet har text är grenarna med träffar utfällda oavsett växeln, och den matchande delen av namnet markeras med `<mark>`. Ger filtret ingen träff står raden *No items match.* Escape eller ett tömt fält återgår till växelns läge, och filtret sparas inte.

**Läs:** GitHub-issuen #2024, [[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-02: strukturpanelens träd

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` Type in the Structure panel to find an item by name; the matches are shown with the items they sit under.

**Beror på:** 592 och denna docs-issue
