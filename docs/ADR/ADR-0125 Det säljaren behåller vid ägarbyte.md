# ADR-0125 Det säljaren behåller vid ägarbyte

**Status:** Antagen 2026-12-13 · Ersätter beslut 11 i issue 39b (*kategorin nollställs och taggarna tas bort på de behållna itemen*) · Bygger på [[ADR-0016 Kostnadsregistrering]], [[ADR-0089 Egna fält på items]] och [[ADR-0124 Taggar på transaktioner]] · [[ADR-index]]

Tonys beslut 2026-12-13. Det som står som *utformat av Claude* har Tony inte godkänt uttryckligen. Kodarbetet ligger i [[M157 Strukturen vid ägarbyte]].

## Kontext

Vid ett ägarbyte kan säljaren behålla items (`ownership_transfer.excluded_item_ids`). De flyttas till en ny container, *… (behållna poster)*, som säljaren äger ([[Konton och åtkomst]] § ownership_transfer). Den nya containern får bara namn och `kind` från originalet.

Kategorier, taggar och fält hör till containern. I dag nollställs därför kategorin på de behållna itemen, och deras taggar tas bort. Fälten rörs inte alls. Ett behållet item har kvar sina värden i fält som nu hör till köparens container. Säljaren ser inga fält i sin nya container, och köparen kan döpa om eller ta bort fält som säljarens data hänger på.

Tony 2026-12-13: fälten är en del av containern och kan vara grunden för vad containern är till för. Båda ska ha dem. Datan följer det användaren valt att behålla eller skicka. Kategorier och taggar behandlas likadant.

Exempel: containern har fälten *bränsle*, *olja* och *däck* med data i item 1, 2 och 3. Säljaren behåller item 1 och överlåter 2 och 3. Båda containrarna har alla tre fälten. Säljaren ser item 1 med dess data, köparen item 2 och 3 med deras. Ingen ser den andras items.

## Beslut

### 1. Containerns struktur kopieras till säljarens nya container (Tony 2026-12-13)

Den nya containern får en kopia av originalets **levande** kategorier, taggar och containerfält (`item_field` med `item_id` NULL). Alla kopieras, oavsett om något behållet item använder dem. Köparens container behåller originalen orörda.

- **Kategorier:** hela trädet med `parent_id`, `name` och `position`.
- **Taggar:** `name` och `color`.
- **Fält:** `label`, `type`, `position` och övriga kolumner som beskriver fältet, aldrig dess värden.

Det som ligger i papperskorgen kopieras inte. Ägarbytet tömmer originalets papperskorg ([[ADR-0008 Soft delete och papperskorg]]).

### 2. Datan följer itemet (Tony 2026-12-13)

Det som hör till ett behållet item följer med till säljaren och kopplas om till kopian av sin kategori, tagg eller sitt fält.

| Data på ett behållet item | Efter ägarbytet |
|---|---|
| `item.category_id` | kopian av samma kategori |
| `item_tag` | kopiorna av samma taggar |
| `item_transaction_tag` på itemets transaktioner | kopiorna av samma taggar |
| `item_field_value` och `item_field_point` i ett containerfält | kopian av samma fält |
| Itemets egna fält (`item_field` med `item_id` satt) | flyttas, inte kopieras: `container_id` blir den nya containerns |
| Transaktionerna | flyttas, se [[M156 Transaktionerna vid ägarbyte]] |

Data på items som går till köparen rörs inte. Köparen ser aldrig de behållna itemens data, och säljaren aldrig köparens.

### 3. Kopiorna betalas av säljaren, utan kvotprövning (utformat av Claude)

Kopiorna är nya rader i säljarens container, och säljarens konto betalar för deras byte ([[ADR-0081 All lagrad data räknas mot kvoten]] § 3). De skrivs genom `MetadataLedger` men prövas inte mot säljarens kvot: det är köparen som accepterar, och hennes accept får inte nekas för att säljarens kvot är full. Följden av en full kvot är att säljarens nästa skrivning nekas, samma linje som `CountedRows::moveToContainerOwner()`.

### 4. Allt i ägarbytets databastransaktion (utformat av Claude)

Kopieringen och omkopplingen sker i `AcceptOwnershipTransfer`, i samma databastransaktion som utlyftet av de behållna itemen och **före** kvotens flytt, så att inget räknas på fel konto och ett fel rullar tillbaka hela ägarbytet.

## Medvetet utanför

- Containerns övriga inställningar: valuta, urvalet av valutor, beskrivning, bild och agentregler. Den nya containern får dem inte.
- Mallar ([[ADR-0101 Mallarna]]). Kopieringen är inte en mall och skapar ingen.
- Ett val per fält eller per kategori om det ska kopieras. Allt levande kopieras.

## Motivering

Kategorierna, taggarna och fälten är det säljaren byggt för att containern ska fungera. Att de försvann var ett pris för att hålla ägarbytet enkelt, inte ett mål. När ett behållet item tappar sin kategori och sina taggar, och har data i fält säljaren inte längre äger, är det säljaren som får betala med förlorad ordning.

## Konsekvenser

- [[Konton och åtkomst]] § ownership_transfer får ett stycke om vad säljarens nya container får.
- [[ADR-0124 Taggar på transaktioner]] § 6: transaktionernas taggar kopplas om till kopiorna i stället för att raderas, när M157 är byggd.
- Issue 720–722 i [[M157 Strukturen vid ägarbyte]].

## Alternativ som valts bort

- **Behålla beslut 11** (nollställa kategorin, ta bort taggarna, lämna fälten). Säljaren förlorar struktur och data blir hängande mot köparens fält.
- **Kopiera bara det de behållna itemen använder.** Tony valde att alla fält följer med, eftersom de beskriver containern och inte bara itemen.
- **Flytta strukturen i stället för att kopiera.** Köparen förlorar då det containern byggdes kring.
