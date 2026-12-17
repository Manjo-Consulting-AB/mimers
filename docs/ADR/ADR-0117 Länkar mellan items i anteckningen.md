# ADR-0117 Länkar mellan items i anteckningen

**Status:** Antagen 2026-12-06 · Bygger på [[ADR-0066 Itemets anteckning]] · Vidgad av [[ADR-0120 Länkar mellan items i fler fält]] · Ordningen ändrad av [[ADR-0122 Relevans i sökningen]] · [[ADR-index]]

Tonys feature request 2026-12-06, diskuterad samma dag. Det som står som *utformat av Claude* har Tony ännu inte godkänt uttryckligen.

## Kontext

- Itemets anteckning är Markdown som servern ritar ([[ADR-0066 Itemets anteckning]] § 2). En länk till ett annat item går att skriva i dag, men bara som en hel adress, `/containers/{container}/items/{item}`, som användaren måste kopiera ur webbläsaren.
- Agenten läser anteckningen som rå text med `items_get` och vet inte att en sådan adress pekar på ett item som den kan hämta.
- Tony föreslog en kortform som `container-namn:item-namn`. Namn är varken unika eller beständiga: inget hindrar två items med samma namn i en container, och ett namnbyte hade tyst brutit varje länk. Därför är det id:t som sparas, inte namnet.

## Beslut

### 1. Länken sparas som `item:<ULID>` (Tony 2026-12-06)

En länk till ett item är en vanlig Markdown-länk med itemets ULID efter prefixet `item:`, till exempel `[Motorn](item:01JABC…)`. Id:t är unikt i hela Mimers, så länken behöver ingen container och håller när itemet flyttas eller byter namn. Länktexten är det skribenten skrev, och den ändras aldrig av Mimers.

En adress till ett item i Mimers, `/containers/{container}/items/{item}`, relativ eller på appens egen värd, räknas som samma länk till `{item}`. Texten skrivs inte om när anteckningen sparas.

### 2. Länken ritas för den som läser (utformat av Claude)

`App\Actions\Item\RenderItemNotes` får veta vem som läser. En länk till ett item blir en vanlig länk till itemets sida, i samma flik, när läsaren har `view` på itemet enligt `ItemPolicy`. Alla länkar i en anteckning slås upp med en fråga, inte en per länk.

### 3. Annars ritas länktexten som struken text (Tony 2026-12-06)

Är itemet raderat, i papperskorgen, eller ligger det i en container som är i papperskorgen eller har lämnats över till ett annat konto, ritas länktexten som struken text, `<del>`, utan länk. *Utformat av Claude:* samma sak gäller när läsaren av andra skäl saknar åtkomst, och när id:t inte finns. Läsaren kan alltså inte se skillnad på ett raderat item och ett hon inte får se, och Mimers skriver aldrig ut något om målet utöver det skribenten själv skrev.

### 4. Länken ger ingen åtkomst och är ingen relation (utformat av Claude)

En länk i anteckningen ger ingen behörighet, syns inte på kartan och räknas inte som en relation ([[ADR-0035 Relationen mellan objekt]]). Den får därför gå till ett item i en annan container, också i ett annat konto. Frågan i [[Tankar]] om relationer mellan containrar påverkas inte.

### 5. PDF-pärmen ritar länktexten utan länk (utformat av Claude)

Pärmen ([[ADR-0091 PDF-pärmen]]) läses utan session. En länk som exportören har åtkomst till blir vanlig text, och en som hon saknar åtkomst till blir struken text enligt § 3.

### 6. Agenten känner igen länken (Tony 2026-12-06)

`/api` och agentverktygen returnerar anteckningen som rå text, som i dag. `items_get` säger att `item:<ULID>` och en adress till ett item i Mimers pekar på ett item som hämtas med `items_get`, och `items_notes_update` säger att en länk till ett item skrivs som `[namn](item:<ULID>)`. Agentens åtkomst prövas som vanligt när den hämtar itemet.

### 7. Användaren skriver `[[` (Tony 2026-12-06)

I anteckningens textfält öppnar `[[` en lista över items. Det användaren skriver efter `[[` söker, och listan visar högst åtta träffar med containerns namn bredvid. Ett val med klick eller Enter ersätter `[[` och sökordet med `[Itemets namn](item:<ULID>)`. Esc stänger listan och lämnar texten orörd. Piltangenterna flyttar markeringen.

*Utformat av Claude:* listan frågar samma urval som den globala sökningen, `App\Actions\Item\SearchAccessibleItems`, genom en ny JSON-rutt `GET /items/lookup?q=`. Den söker alltså över allt användaren har åtkomst till, precis som `/search`, och ingen ny formulering av åtkomstfiltret skrivs.

## Motivering

Användaren skriver namnet och Mimers sparar id:t: det är så de flesta verktyg med `[[`-länkar gör, och det enda sättet att få en länk som tål namnbyten och dubbletter. Att rita per läsare gör att en anteckning i en delad container aldrig visar mer än läsaren redan får se.

## Alternativ

- **`container-namn:item-namn` i texten.** Valdes bort: tvetydigt vid samma namn, och ett namnbyte bryter länken tyst.
- **Skriva om namnformen till id när anteckningen sparas.** Valdes bort: texten ändras under användarens fingrar, och vid två träffar måste Mimers ändå fråga.
- **Skriva om en klistrad adress till `item:<ULID>`.** Valdes bort: ritningen känner igen adressen ändå (§ 1), och då behöver texten inte ändras.
- **Göra länken till en relation.** Valdes bort: anteckningen är fri text, och en relation är något man väljer aktivt (§ 4).

## Konsekvenser

- `RenderItemNotes` tar läsaren som parameter. Itemets sida, svaret när anteckningen sparas och pärmen skickar den.
- En ny rutt, `GET /items/lookup`, och listan i `ItemNotes.vue`.
- Länkar till containrar och bilagor kan få samma form senare (`container:<ULID>`) men ingår inte.

## Uppföljning 2026-12-09 — ordningen i listan

Listan i § 7 sorteras efter relevans och har fått fyra tillägg: itemet man skriver i står inte med, items i samma container kommer först inom samma rang, de senast besökta itemen visas när sökordet är tomt, och träffen i namnet ritas i fetstil. Taket på åtta står kvar. Se [[ADR-0122 Relevans i sökningen]] § 5.

## Tillägg 2026-12-17: länken syns på målet

Ett item visar *Linked from*: de items vars anteckning eller beskrivning länkar hit och som läsaren får se. Det ändrar § 4 i en punkt, nämligen att länken syns på målet. Länken är fortfarande ingen relation, syns inte på kartan och ger ingen åtkomst. Se [[ADR-0127 Anteckningens verktyg]] § 5.
