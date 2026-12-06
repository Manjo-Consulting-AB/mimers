# M127 · Länkar i anteckningen

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-06 ur Tonys feature request: användare och agenter ska kunna länka till ett annat item i anteckningen utan att kopiera en adress. Efter milstolpen skriver användaren `[[`, väljer itemet i en lista och får en länk som sparas med itemets id, ritas för den som läser och visas struken när itemet är borta eller utom räckhåll.

**Ordningen:** en Docs-issue (624) och tre implementationsissues. 625 och 626 väntar på 624, och 627 väntar på 625 eftersom listan infogar länkar som ritningen måste förstå. Docs-issuen är #2110. Issuerna är skapade i GitHub (#2111, #2112, #2113) utan Build och sammanfattade här. GitHub-issuerna är bindande.

## Beslut

[[ADR-0117 Länkar mellan items i anteckningen]], antagen 2026-12-06. § 1, § 3, § 6 och § 7 är Tonys, och resten är utformat av Claude.

---

### 624. Beslutet i valvet

GitHub #2110. Docs-issue. ADR-0117, den här milstolpen, tillägget i ADR-0066 och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0066 Itemets anteckning]] § 2

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 625. Länken ritas för den som läser

GitHub #2111. `RenderItemNotes` känner igen `item:<ULID>` och adresser till items, ritar en länk när läsaren har `view` och struken text annars. Itemets sida, svaret när anteckningen sparas och PDF-pärmen skickar läsaren.

**Läs:** [[ADR-0117 Länkar mellan items i anteckningen]] § 1, § 2, § 3, § 5

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `new` A link to another item in a note is shown struck through when the item is deleted or you can no longer open it.

**Beror på:** 624

### 626. Agenten känner igen länken

GitHub #2112. Beskrivningarna av `items_get` och `items_notes_update` förklarar formen `item:<ULID>`.

**Läs:** [[ADR-0117 Länkar mellan items i anteckningen]] § 6

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` Agents can follow and write links between items in notes.

**Beror på:** 624

### 627. `[[` i anteckningen

GitHub #2113. Listan som öppnas av `[[` i anteckningens textfält, rutten `GET /items/lookup`, raden under fältet och en hjälpartikel.

**Läs:** [[ADR-0117 Länkar mellan items i anteckningen]] § 7

**Axlar:** `ambiguity` medium · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `new` Type [[ in a note to link to another item.

**Beror på:** 624, 625
