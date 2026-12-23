# ADR-0122 Relevans i sökningen

**Status:** Antagen 2026-12-09 · Bygger på [[ADR-0012 Sök]] · Ändrar ordningen i [[ADR-0117 Länkar mellan items i anteckningen]] § 7 och [[ADR-0121 Sökningens omfång och filter]] § 4 · Kompletterad av [[ADR-0134 Ordningen i listor och bokstäverna i sökningen]] · [[ADR-index]]

## Kontext

Sökningen över items, `App\Actions\Item\SearchAccessibleItems`, matchar sökordet mot namnet, beskrivningen, anteckningen och textvärdena i egna fält, och sorterar träffarna på namn. Den ordningen säger ingenting om hur väl en träff passar.

Det syns tydligast i `[[`-listan ([[ADR-0117 Länkar mellan items i anteckningen]] § 7), som visar de åtta första träffarna. Den som skriver `[[bil` och har åtta items som börjar på A eller B och nämner "bil" i beskrivningen eller anteckningen ser aldrig itemet som heter *Bil*. Ju mer text användaren skriver, desto vanligare blir det, och sedan [[ADR-0120 Länkar mellan items i fler fält]] används listan i fler fält.

Två fel till hör till samma fråga. Sökordet söks som en enda sträng, så *röd cykel* hittar inte *Cykel, röd*. Tecknen `%` och `_` i sökordet tolkas som jokertecken av `LIKE`, så `[[100%` matchar nästan allt.

## Beslut

### 1. Varje ord för sig (Tony 2026-12-09)

Sökordet delas upp i ord på blanktecken. Ett item är en träff när **varje ord** finns i minst ett av namnet, beskrivningen, anteckningen eller ett textvärde i ett eget fält. Orden får finnas i olika fält. Ett ord som står två gånger räknas en gång, och bara de tio första orden räknas.

Ett tomt sökord, eller ett som bara består av blanktecken, ger inget textvillkor, precis som i dag.

### 2. Tecknen i sökordet betyder sig själva (utformat av Claude)

`%`, `_` och `!` i ett ord söks som vanliga tecken. Mönstret skyddas med `ESCAPE '!'`, samma lösning som bilagornas filnamn i `App\Actions\Attachment\ListContainerAttachments`.

### 3. Rangen (Tony 2026-12-09, nivåerna utformade av Claude)

Varje träff får en rang. Lägst rang kommer först:

| Rang | Träffen |
|---|---|
| 0 | Namnet är hela sökordet. |
| 1 | Namnet börjar med hela sökordet. |
| 2 | Varje ord börjar ett ord i namnet, alltså först i namnet eller direkt efter ett blanksteg. |
| 3 | Varje ord finns någonstans i namnet. |
| 4 | Varje ord finns i namnet, beskrivningen eller ett eget fält. |
| 5 | Övriga träffar, där minst ett ord bara finns i anteckningen. |

"Hela sökordet" är sökordet trimmat, med blanktecken mellan orden sammanslagna till ett mellanslag. Jämförelserna är lika skiftlägesokänsliga som sökningen själv. Rangen räknas i SQL-frågan med `CASE`, så att den blir densamma på MariaDB och SQLite. Inom samma rang sorteras träffarna på namn och sedan på id. Ett tomt sökord har ingen rang, och då gäller namn och id som förut.

### 4. Ordningen gäller överallt där man söker (Tony 2026-12-09)

- **`SearchAccessibleItems::handle()`**, och därmed `GET /api/items?q=` och MCP-verktyget `items_search`.
- **`/search`.** Ordningen blir rang, namn, id. Markören i [[ADR-0121 Sökningens omfång och filter]] § 4 bär rangen, namnet och id:t. En markör i den gamla formen räknas som trasig och ger första sidan, som en trasig markör redan gör.
- **Containerns itemlista** när den har ett sökord och användaren inte har valt sortering på ett fält. Har hon valt en sortering går den före rangen.
- **`[[`-listan**, med tillägget i § 5.

### 5. `[[`-listan (Tony 2026-12-09, utformat av Claude)

1. **Högst åtta, i frågan.** Snittet görs med `LIMIT 8` i SQL i stället för att alla träffar hämtas och kortas i PHP.
2. **Inte sig själv.** Itemet man skriver i står inte i listan. En länk till sig själv leder ingenstans.
3. **Samma container först.** Inom samma rang kommer items i containern man står i före andra. Det man länkar till ligger oftast nära.
4. **De senast besökta när sökordet är tomt.** När man bara har skrivit `[[` visar listan upp till åtta av de senast besökta itemen, nyast först. Urvalet är detsamma som sökningens, så ett item man inte når, eller som ligger i papperskorgen eller inboxen, syns inte. Itemet man skriver i står inte med. Finns inga besök visar listan en uppmaning att börja skriva.
5. **Träffen i fetstil.** Den första förekomsten av varje ord i namnet ritas i fetstil. Raden ritas utan `v-html`.

Rutten `GET /items/lookup` får två frivilliga parametrar, `item` och `container`, med ULID:er från sidan man står på. De påverkar bara ordningen och vad som utesluts. De vidgar aldrig urvalet, och ett okänt eller oåtkomligt ULID ignoreras utan fel, så att parametrarna inte kan användas för att pröva om något finns.

## Motivering

Användaren som söker letar nästan alltid efter ett namn. En träff i namnet är därför starkare än en träff i en beskrivning, och en träff i anteckningen är svagast, eftersom anteckningen är längst och oftast nämner andra saker. Egna fält placeras med beskrivningen, eftersom serienummer och modellbeteckningar ofta står där.

Nivåer i SQL fungerar inom [[ADR-0012 Sök]]: ingen sökmotor, inget index som måste byggas om och samma resultat i drift som i testerna. Relevans med böjningsformer, som att *batteri* hittar *batterier*, kräver fortfarande en sökmotor och väntar på den.

Att varje ord ska finnas, men gärna i olika fält, är vad en användare förväntar sig av en sökruta. Det smalnar av när hon skriver fler ord, i stället för att ge färre träffar för att orden står i fel ordning.

## Konsekvenser

- `Item::scopeMatchingText()` delar upp sökordet och skyddar tecknen. Både den globala sökningen och containerns lista får det, eftersom de delar den.
- Rangen formuleras på ett ställe, på `App\Models\Item`, och läses av `SearchAccessibleItems`, `SearchController`, `ListItems` och `ItemLookupController`.
- `/search` byter markörens form. En gammal markör ger första sidan.
- MCP-verktyget `items_search` beskriver ordningen och regeln om orden för agenten. Ändringen ryms i betan ([[ADR-0087 MCP-server för agenter]]).
- Uppslaget läser de senast besökta itemen med `App\Actions\Item\ListRecentVisits` och filtrerar dem genom `SearchAccessibleItems`. Ingen ny formulering av åtkomsten skrivs.

## Alternativ

**FULLTEXT med `MATCH … AGAINST`.** Ger en relevanspoäng, men bara på MariaDB. Testerna kör SQLite, poängen går inte att förutsäga för korta ord, och ett ord kortare än `innodb_ft_min_token_size` hittas inte alls. Valdes bort.

**Bara namnet i `[[`-listan.** Enklare, men listan skulle då söka annorlunda än `/search`, vilket [[ADR-0117 Länkar mellan items i anteckningen]] § 7 uttryckligen undviker. Rangen ger namnträffarna företräde utan att tappa de andra.

**Ordningen bara i `[[`-listan.** Valdes bort (Tony 2026-12-09). Samma sökord ska ge samma ordning var det än skrivs.
