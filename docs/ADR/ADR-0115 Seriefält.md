# ADR-0115 Seriefält

**Status:** Föreslagen 2026-12-04 · Ändrar [[ADR-0089 Egna fält på items]] § Riktning 1 och § Riktning 8 · Bygger vidare på [[ADR-0099 Kryssrutefält]], [[ADR-0087 MCP-server för agenter]], [[ADR-0088 Versionshistorik för items]] och [[ADR-0081 All lagrad data räknas mot kvoten]] · [[ADR-index]]

Tonys beslut 2026-12-04 efter en diskussion samma dag. Det som står som *utformat av Claude* har Tony ännu inte godkänt uttryckligen.

## Kontext

- Ett eget fält har ett enda värde per item. Typerna är text, tal, datum och ja/nej ([[ADR-0089 Egna fält på items]], [[ADR-0099 Kryssrutefält]]).
- Användaren vill följa ett tal över tid. Det kan vara motortimmar per datum, lagersaldot för en produkt eller värdet på en aktieportfölj vid varje avstämning. I dag skriver man över värdet, och historiken finns bara i versionshistoriken, blandad med alla andra ändringar på itemet.
- Det här är något agenter kan sköta. En agent kan läsa av en mätare, en lagerlista eller ett depåbesked och lägga in värdet regelbundet utan att någon klickar.
- Frågan restes i [[Tankar]] 2026-12-04.

## Beslut

### 1. En fjärde fälttyp, serie (Tony 2026-12-04)

Ett eget fält kan, utöver text, tal, datum och ja/nej, vara en **serie**: tal med en tidpunkt, för ett item och ett fält. Rubriken bär enheten, som för talfälten (*Engine hours*, *In stock (pcs)*, *Market value (SEK)*).

### 2. Mätare och nivå är samma sak (Tony 2026-12-04)

Systemet skiljer inte på en räknare som bara går uppåt (motortimmar) och ett saldo som går åt båda hållen (lager, portfölj). Båda är en serie av värden. Vad värdena betyder avgör den som registrerar dem.

### 3. Människa och agent har samma rätt (Tony 2026-12-04)

Ett fält som bara agenter får skriva i valdes bort. Den som får ändra itemet (`ItemPolicy::update`) får lägga till, ändra och ta bort värden i serien, i webben, i REST och genom MCP. Agenten har aldrig mer rätt än användaren ([[ADR-0087 MCP-server för agenter]]), och användaren måste kunna rätta ett felaktigt värde.

### 4. Varje värde har en tidpunkt (Tony 2026-12-04)

Ett värde bär datum och klockslag, inte bara datum. En användare kommer förr eller senare att registrera två mätningar samma dag, och de ska ligga i den ordning de gjordes. Serien ordnas efter tidpunkten. Senaste värdet är värdet med den senaste tidpunkten, inte det som skrevs sist.

*Utformat av Claude:* tidpunkten lagras med sekunder i UTC och visas i användarens tidszon. Utelämnas den blir den nu. Anges bara ett datum blir tidpunkten dagens början i användarens tidszon, så ett depåbesked med bara ett datum hamnar före dagens mätningar med klockslag. Två värden får inte ha exakt samma tidpunkt. En skrivning med en tidpunkt som redan finns ersätter värdet, så en agent som skickar samma avläsning två gånger lägger inte in den två gånger.

### 5. Varje värde är en egen rad (utformat av Claude)

Värdena ligger i en egen tabell, `item_field_point`, med en rad per item, fält och tidpunkt. Ingen skrivning ersätter hela serien, så två agenter som skriver samtidigt tappar inte varandras värden. En array i ett fält valdes bort, se § Alternativ som valts bort.

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | `ulid` adresserar värdet i REST, MCP och webben |
| item_id | FK → item, CASCADE | |
| item_field_id | FK → item_field, CASCADE | |
| recorded_at | TIMESTAMP | Värdets tidpunkt i UTC, med sekunder |
| value | DECIMAL(20,6) | Aldrig flyttal, som `item_field_value.value_number` |
| note | VARCHAR(255) NULL | Frivillig, räknas som fritext i kvoten |
| billed_account_id | FK → account | Som `item_field_value` |
| created_at, updated_at | | |

UNIQUE `(item_field_id, item_id, recorded_at)`, som också är indexet för att läsa serien i ordning. Ingen `deleted_at`, som för `item_field_value`. Ett borttaget värde är borta, och händelseloggen bär det, se § 8.

### 6. Senaste värdet står i `item_field_value` (utformat av Claude)

Seriens senaste värde, alltså värdet med den senaste tidpunkten, speglas i `item_field_value.value_number`. `value_date` lämnas tom, eftersom tidpunkten läses från värdet självt. Raden skrivs om i samma transaktion som varje skrivning i serien. Utan värden i serien finns ingen rad.

Det gör att det som redan fungerar för talfälten fungerar för serien utan ny frågekod:

- *Filter och sortering* gäller senaste värdet och har talfältets operatorer.
- *Typlåset* ([[ADR-0089 Egna fält på items]] § Riktning 3) slår till när serien har ett värde.
- *Itemet, listorna, `items_get` och exporterna* visar senaste värdet med tidpunkt.

Det speglade värdet skrivs aldrig direkt. `fields` i `PATCH` av itemet, `items_create` och `items_update` avvisar en serie med 422 `field.series_points_only`.

### 7. Versionshistoriken bär inte serien (utformat av Claude)

En skrivning i serien är ingen ändring av itemet och ger ingen version. En version bär inte heller seriefältens speglade värden. En återställning ([[ADR-0088 Versionshistorik för items]] § Riktning 5) hoppar över fält som är serier nu, även om fältet hade en annan typ när versionen sparades.

### 8. Händelseloggen bär värdena (utformat av Claude)

Att lägga till, ändra och ta bort ett värde skrivs till händelseloggen ([[ADR-0043 Tre loggar]] § Händelseloggen) med fält, tidpunkt, värde och tidigare värde. Agenten loggas som agenten ([[ADR-0087 MCP-server för agenter]] § Riktning 3). Ett borttaget eller överskrivet värde finns alltså kvar att läsa och kan skrivas in igen. Serien har ingen papperskorg.

### 9. Gränser och kvot (utformat av Claude)

- Högst 10 000 värden per item och fält (`fields.max_points_per_series`). Det räcker till ett värde om dagen i 27 år. En skrivning över gränsen avvisas med 422 `field.limit_reached`, med gränsen och värdet i `data`. Att ersätta ett befintligt värde räknas inte som ett nytt.
- Raderna räknas i `usage_counter.metadata_bytes` med samma påslag som annan itemdata. `note` räknas som fritext ([[ADR-0081 All lagrad data räknas mot kvoten]] § 2. Så räknas en rad).
- Ett fält i papperskorgen döljer seriens värden, och de kommer tillbaka med fältet och gallras med det. Ett item i papperskorgen tar med sig sina värden.

### 10. Agenternas verktyg (utformat av Claude)

ADR-0089 § Riktning 8 säger att värdena inte får egna verktyg. En serie kan inte skrivas med ett enda värde i `fields`, så serien får två:

- `series_record` skriver ett värde. Parametrarna är `item`, `field`, `value`, en frivillig `note` och en frivillig `at` (ISO 8601, med eller utan klockslag). Utelämnas `at` blir det nu. Ett datum utan klockslag tolkas enligt § 4 i användarens tidszon, på samma sätt som datum för transaktioner tolkas ([[ADR-0114 Format för tal och datum]] § 8). Med `point` (ett värdes `ulid`) ändras det värdet, och `value: null` tar bort det.
- `series_list` läser serien i tidsordning, med `ulid` och tidpunkt per värde och frivilliga `from` och `to`.

Att ta bort ett värde räknas inte mot raderingstaket och ger ingen notis enligt [[ADR-0087 MCP-server för agenter]] § Riktning 8. Att skriva över ett värde förstör lika mycket, och båda finns i händelseloggen. Verktygen läggs bara till, så § Riktning 15 kräver ingen avvecklingstid.

### 11. Webben (utformat av Claude)

- Typen heter *Series* i typväljaren.
- Itemets vy visar senaste värdet med tidpunkt. Den som får ändra itemet lägger till ett värde i en liten dialog med datum och klockslag (nu förvalt), värde och anteckning. Dialogen sparas med *Save*, eftersom den tar text.
- Seriens värden visas som ett linjediagram och en lista där varje värde går att ändra och ta bort.
- Formuläret för itemet tar inte emot seriens värden.

*Tillägg 2026-12-22 (Tony):* i en serie med fler än 60 värden ritar diagrammet linjen och bara det senaste värdet som punkt. Med fler än 400 värden delas tiden i 200 intervall, och lägsta och högsta värdet i varje intervall ritas, så att topparna syns. Listan visar de 50 senaste värdena och fler med *Show more*.

*Tillägg 2026-12-22 (2) (Tony):* diagrammet visar högsta och lägsta värdet och första och sista datumet, fyller panelens bredd och visar närmaste värde med tidpunkt när man pekar på eller drar över det. Skalan går från seriens lägsta till dess högsta värde.

## Kvar

- **Serier under *Costs*.** Ett värde i en valuta, som portföljens värde, kan inte summeras med transaktionerna ([[ADR-0016 Kostnadsregistrering]]) så länge valutan bara står i rubriken. Det kräver ett valutaattribut på fältet. Tas upp längre fram (Tony 2026-12-04).
- **Diagram på containerns översikt**, med samma fält summerat över flera items. Summan behöver bära varje items senaste kända värde framåt, eftersom avstämningarna sällan görs samma dag.
- **Gränsen mot affärssystem** i [[ADR-0033 Produktens omfång]], särskilt för lagersaldon.

Alla tre står i [[Tankar]].

## Alternativ som valts bort

- **En array i ett fält.** En agent läser hela arrayen, lägger till ett värde och skriver tillbaka. Skriver två agenter samtidigt tappas ett värde. Versionshistoriken hade burit hela arrayen vid varje tillägg, och arrayen går inte att filtrera eller sortera.
- **Ett fält som bara agenter får skriva i.** Se § 3.
- **Skilda typer för mätare och nivå.** Se § 2.
- **Bara datum, ett värde per dag.** Utkastets första version. Två mätningar samma dag hade skrivit över varandra. Se § 4.
- **Ett talfält och versionshistoriken.** Historiken finns där redan, men blandad med itemets alla andra ändringar. Den är begränsad av versionstaket och bär bara tidpunkten för ändringen. Den tidpunkt som ska stå på avstämningen går inte att ange.
- **Senaste värdet räknas fram vid läsning** i stället för att speglas (§ 6). Det kräver en underfråga per item för filter, sortering och listor, och samma ändring i varje läsväg.

## Konsekvenser

- Ny tabell `item_field_point`, räknad i `MetadataSize` och `CountedRows`. `item_field.type` får `series` i CHECK-villkoret.
- Byggs i [[M125 Seriefält]], issue 617–620.
