# M135 · Sökningens omfång och filter

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-08. Efter milstolpen kan den som har många containrar, egna eller delade, välja var hon söker: alla, bara sina egna eller bara de delade, och vilka containrar. Hon ser hur många träffar varje container har, kan filtrera på kategori och taggar, får träffarna i sidor och sidans fält söker medan hon skriver. Valet kommer ihåg.

**Ordningen:** en Docs-issue (652), två serverissues (653, 654) och tre webbissues (655–657). Docs-issuen är #2193. Issuerna är skapade i GitHub (#2194–#2198) utan Build och sammanfattade här. GitHub-issuen är bindande.

## Beslut

[[ADR-0121 Sökningens omfång och filter]], antagen 2026-12-08.

---

### 652. Beslutet i valvet

GitHub #2193. Docs-issue. ADR-0121, den här milstolpen, kolumnen `user.search_filter` i [[Konton och åtkomst]], en hänvisning i ADR-0062 § 7 och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0012 Sök]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 653. Omfånget, urvalet, antalet och sidorna i servern

GitHub #2194. `scope`, `container[]`, antal per container, total och markörsidor på `GET /search`. `SearchAccessibleItems` får en metod som returnerar frågan. `/api` oförändrat.

**Läs:** [[ADR-0121 Sökningens omfång och filter]] § 1–4

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 652

### 654. Kategori och taggar på namn i servern

GitHub #2195. `tags[]=<namn>` och `category=<namn>` på `GET /search`, med alternativen ur containrarna i omfånget och urvalet.

**Läs:** [[ADR-0121 Sökningens omfång och filter]] § 5

**Axlar:** `ambiguity` high · `blast_radius` contained · `risk_class` elevated

**Användartext:** —

**Beror på:** 653

### 655. Filterkolumnen och sidorna i webben

GitHub #2196. Kolumnen med omfång, containrar och antal, fältet *Filter containers*, totalen i rubriken och *Show more*.

**Läs:** [[ADR-0121 Sökningens omfång och filter]] § 1–4

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` Search can now be limited to your own containers, to those shared with you, or to the containers you pick, and shows how many results each container has.

**Beror på:** 653

### 656. Kategori, taggar och den löpande sökningen i webben

GitHub #2197. Kategori och taggar i kolumnen. Sidans fält söker 300 ms efter senaste tangenttryckningen. Skalets fält söker vid Enter som förut.

**Läs:** [[ADR-0121 Sökningens omfång och filter]] § 5–6, [[ADR-0062 Kartans luft, listans ruta och den löpande sökningen]] § 7

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` Search filters by category and tags across all your containers, and the search page now searches as you type.

**Beror på:** 654, 655

### 657. Det sparade valet och länken från containern

GitHub #2198. `user.search_filter`, chipsen med *Clear filters* och *Search in this container* i containerns hjälte.

**Läs:** [[ADR-0121 Sökningens omfång och filter]] § 7–8

**Axlar:** `ambiguity` high · `blast_radius` cross-module · `risk_class` none

**Användartext:** `new` Search remembers which containers you searched in last time, and every container has a link to search only in it.

**Beror på:** 655
