# M141 · Relevans i sökningen

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-09. Efter milstolpen söker sökningen på varje ord för sig och sorterar träffarna efter relevans, så att namnträffar kommer först. Det gäller `/search`, API:et, agenten, containerns lista och `[[`-listan. `[[`-listan utesluter dessutom itemet man skriver i, sätter samma container först, visar de senast besökta itemen när sökordet är tomt och markerar träffen i fetstil.

**Ordningen:** en Docs-issue (670) och tre implementationsissuer (671, 672, 673), i den ordningen. 671 ändrar vad som är en träff, 672 ordningen och 673 `[[`-listan. Varje issue bygger på den före. Docs-issuen är #2237. Implementationsissuerna är skapade i GitHub (#2238, #2239, #2240) utan Build och sammanfattade här. GitHub-issuen är bindande.

## Beslut

[[ADR-0122 Relevans i sökningen]].

---

### 670. Beslutet i valvet

GitHub #2237. Docs-issue. ADR-0122, uppföljningarna i ADR-0117 och ADR-0121, statusraden i ADR-0012, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 671. Varje ord för sig i sökordet

GitHub #2238. `Item::scopeMatchingText()` delar sökordet i ord, kräver att varje ord finns i något av fälten och skyddar `%`, `_` och `!`. Den globala sökningen och containerns lista får det båda. Ordningen ändras inte här.

**Läs:** [[ADR-0122 Relevans i sökningen]] § 1–2

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** —

**Beror på:** 670

### 672. Relevansordningen

GitHub #2239. Rangen på `Item`, ordningen i `SearchAccessibleItems::handle()`, `/search` med rangen i markören, containerns lista med sökord och utan vald sortering, och beskrivningen av `items_search` för agenten.

**Läs:** [[ADR-0122 Relevans i sökningen]] § 3–4, [[ADR-0121 Sökningens omfång och filter]] § 4

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** —

**Beror på:** 670, 671

### 673. `[[`-listan efter relevans

GitHub #2240. `GET /items/lookup` med `LIMIT 8`, parametrarna `item` och `container`, samma container först och de senast besökta itemen vid tomt sökord. I klienten skickar `useItemLinkInput` sidans item och container, och `ItemLinkSuggestions` ritar träffen i fetstil och uppmaningen när listan är tom.

**Läs:** [[ADR-0122 Relevans i sökningen]] § 5, [[ADR-0117 Länkar mellan items i anteckningen]] § 7

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` When you type [[ to link an item, the closest name matches now come first, and your recently visited items show before you start typing.

**Beror på:** 670, 672
