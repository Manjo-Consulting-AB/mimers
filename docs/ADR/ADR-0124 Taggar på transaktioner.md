# ADR-0124 Taggar på transaktioner

**Status:** Antagen 2026-12-13 · Bygger på [[ADR-0004 Fria taggar och kategorier]], [[ADR-0102 Transaktioner på items]] och [[ADR-0109 Bilagor på transaktioner]] · Ändrar vad ett taggfilter träffar i kostnadsrapporten ([[Items och organisation]] § Kostnadsrapporter) · Ändrad av [[ADR-0125 Det säljaren behåller vid ägarbyte]] i § 6 · Tillägg 2026-12-14: hjälptexten bakom ett i · [[ADR-index]]

Tonys beslut 2026-12-13. Det som står som *utformat av Claude* har Tony inte godkänt uttryckligen. Kodarbetet ligger i [[M155 Taggar på transaktioner]].

## Kontext

- En tagg hör till en container och sitter i dag bara på items (`item_tag`, [[ADR-0004 Fria taggar och kategorier]]).
- Kostnadsrapporten på `/api` kan filtrera och gruppera på tagg (`tags[]`, `group_by=tag`), men den läser **itemets** taggar. Alla transaktioner på ett item hamnar därför under samma taggar.
- Exempel: itemet *Bilen* har både försäkring, service och bränsle. Med taggar bara på itemet går det inte att få fram "vad har service kostat" över alla items, om inte varje kostnadsslag får ett eget item.
- Webbens *Finances*, både containerns sida och `/finances`, har inget taggfilter alls.

Tony 2026-12-13: en transaktion ska kunna bära taggar. Taggarna är containerns egna, samma som items använder. Målet är att kunna söka och filtrera på taggar när transaktioner sammanställs i rapporter.

## Beslut

### 1. En egen kopplingstabell (Tony 2026-12-13, kolumnerna utformade av Claude)

Tabellen heter `item_transaction_tag` och har kolumnerna `id`, `item_transaction_id` (FK, `ON DELETE CASCADE`), `tag_id` (FK, `ON DELETE CASCADE`) och `created_at`. Den har `UNIQUE (item_transaction_id, tag_id)` och indexet `(tag_id, item_transaction_id)` för filtret åt andra hållet. Den har varken `ulid` eller `deleted_at`: kopplingen adresseras alltid genom sina två ändar, som `item_tag` och `item_transaction_attachment`. `tag` och `item_transaction` får inga nya kolumner.

### 2. Containerns taggar, inga andra (Tony 2026-12-13)

En transaktion kan bara bära **levande** taggar i **samma container** som transaktionen. Servern prövar det vid varje skrivning. Det finns ingen egen uppsättning taggar för transaktioner, och en tagg kan sitta på items och transaktioner samtidigt.

Taggar skapas inte från transaktionsformuläret. De skapas där de skapas i dag: på containerns taggsida och i itemformuläret.

### 3. Samma regler som itemets taggar (utformat av Claude)

- **Mängden ersätter.** Skickas `tags` ersätter listan transaktionens hela taggmängd, och `[]` tar bort alla. Utelämnas nyckeln rörs taggarna inte. Det är samma regel som för itemet ([[Items och organisation]] § item_tag).
- **Papperskorgen.** Ligger taggen i papperskorgen finns kopplingen kvar men syns inte, och den syns igen när taggen återställs. En skrivning av `tags` ersätter hela mängden, också kopplingar till taggar i papperskorgen, precis som `SyncItemTags` gör för itemet.
- **Inget eget tak.** Antalet begränsas av containerns taggar och av det unika indexet.
- **Ingen egen händelse** i händelseloggen när transaktionens taggar ändras, samma som för bilagorna ([[ADR-0109 Bilagor på transaktioner]] § Medvetet utanför).

### 4. Ett taggfilter träffar både transaktionen och itemet (Tony 2026-12-13)

En transaktion **bär en tagg** i rapporten när transaktionen själv eller dess item bär den. Det gäller överallt där transaktioner filtreras eller grupperas på tagg: kostnadsrapporten på `/api` och båda *Finances*-sidorna.

- **Filter med flera taggar är OCH, som i dag.** Varje tagg prövas för sig: taggen *service* kan sitta på transaktionen och *bil* på itemet, och transaktionen träffar ändå `tags[]=service&tags[]=bil`.
- **Gruppering per tagg** räknar transaktionen **en gång** i varje tagg den bär, även när både transaktionen och itemet bär samma tagg. Gruppen "ingen tagg" är transaktioner där varken transaktionen eller itemet bär en levande tagg.
- Rapportens beteende för transaktioner utan egna taggar ändras inte.

### 5. Behörigheten följer grindarna som finns (utformat av Claude)

Att sätta taggar på en transaktion som skapas kräver `create` på itemet, samma grind som att skapa transaktionen. Att ändra taggarna på en befintlig transaktion kräver `update` (nivån `write`). Den som kan läsa transaktionen ser dess taggar. Att filtrera på tagg i *Finances* har samma plangrind som de andra filtren där ([[ADR-0103 Finances över hela kontot]] § Riktning 5): taggarna själva är fria, filtret följer rapporten. På en plan utan rapporten kan användaren alltså sätta och se taggar men inte filtrera eller gruppera på dem; Tony valde 2026-12-13 att behålla grinden, i linje med [[ADR-0038 Gränsen för Pro i kostnaderna]].

### 6. Ägarbyte och gallring (utformat av Claude)

| Händelse | Kopplingen |
|---|---|
| Taggen eller transaktionen gallras | Raderas av `ON DELETE CASCADE`, också vid gallring av ett item eller en container. |
| Items stannar hos säljaren vid ett ägarbyte och flyttas till en ny container (`AcceptOwnershipTransfer`) | Kopplingarna på deras transaktioner raderas hårt, också på mjukraderade transaktioner, av samma skäl som `item_tag`: taggarna hör till den gamla containern. |
| Transaktionen ändras på andra fält | Står kvar. |

*Ändrat 2026-12-13: kopplingarna på de behållna itemens transaktioner raderas inte längre utan kopplas om till kopiorna av taggarna i säljarens nya container, se [[ADR-0125 Det säljaren behåller vid ägarbyte]].*

### 7. Kvoten (utformat av Claude)

Kopplingsrader utan text räknas inte mot kvoten ([[ADR-0081 All lagrad data räknas mot kvoten]] § 2), på samma sätt som `item_tag` och `item_transaction_attachment`.

### 8. API, MCP och exporten (utformat av Claude)

Det här läggs bara till. Inget bryter, och ingen avvecklingstid behövs ([[ADR-0087 MCP-server för agenter]] § Riktning 15).

- `POST` och `PATCH …/transactions` och MCP-verktygen `transactions_create` och `transactions_update` tar emot `tags`, en lista med taggarnas ULID, samma nyckel som itemets skrivningar.
- Transaktionens svar (`ItemTransactionResource`, `transactions_list`) bär `tags`, med `ulid`, `name` och `color` för de levande taggarna, sorterade på namn.
- Raderna på containerns *Finances* och på `/finances` bär samma `tags`.
- `costs_*` och `/costs` är under avveckling ([[ADR-0102 Transaktioner på items]] § Riktning 7) och får inget av det här.
- I containerexporten ([[ADR-0098 Kontoexporten]]) bär varje transaktion `tag_ulids`, med de levande taggarnas ULID. De pekar på taggarna i containerns `tags`. `format_version` står kvar.

### 9. Ytan (Tony 2026-12-13 om var, utformningen av Claude)

- **Formuläret.** Transaktionsformuläret, både på itemets flik *Finances* och på containerns sida *Finances*, får fältet *Tags*: samma flervalsväljare som itemformuläret, med containerns levande taggar. Redigeringen förväljer transaktionens taggar.
- **Raderna.** På itemets flik, på containerns sida och på `/finances` står transaktionens **egna** taggar som färgprickar med namn under beskrivningen, i samma form som itemets taggar (`ItemTagList`). Itemets taggar visas inte på raden.
- **Filtret.** Filterraden på containerns *Finances* får en taggväljare med OCH mellan taggarna. På `/finances` visas väljaren bara när exakt en container är vald, eftersom taggar hör till en container. Ett klick på en tagg i en rad lägger till den i filtret, där filtret finns. På containerns *Finances* utan rapporten i planen visar klicket i stället uppgraderingsytan, som en teaser; på `/finances` med fler än en container vald och på itemets flik är taggen inte klickbar.

## Medvetet utanför

- Att skapa taggar från transaktionsformuläret.
- Taggar för transaktioner som inte går att sätta på items, eller tvärtom.
- Att visa itemets taggar på transaktionsraden.
- Taggsidans antal, som fortfarande räknar items.
- Pärmen ([[ADR-0091 PDF-pärmen]]), som inte skriver transaktionernas taggar.
- Taggar på transaktioner i sökningen (`/search`).

## Motivering

Taggen är redan Mimers sätt att säga "allt annat man vill kunna filtrera på" ([[ADR-0004 Fria taggar och kategorier]]). Att låta transaktionen bära samma taggar ger rapporten en dimension till utan att introducera ett nytt begrepp, en ny lista att underhålla eller en ny sida.

Att filtret träffar både transaktionen och itemet gör att ingen rapport som fungerar i dag slutar fungera. Den som har taggat sina items behöver inte tagga om varje transaktion, och den som vill skilja service från försäkring på samma item kan göra det på transaktionen.

## Konsekvenser

- [[Items och organisation]] får avsnittet `item_transaction_tag`, och § Kostnadsrapporter säger att ett taggfilter träffar både transaktionen och itemet.
- Issue 713–717 i [[M155 Taggar på transaktioner]].

## Alternativ som valts bort

- **Bara transaktionens taggar i rapporten.** Bryter rapporter som bygger på itemets taggar i dag. Tony valde bort det.
- **Kopiera itemets taggar till transaktionen när den skapas.** Gamla transaktioner saknar då taggar, och en ändrad tagg på itemet följer inte med. Tony valde bort det.
- **En egen taggtyp för transaktioner.** Två listor med samma namn som glider isär.
- **Taggarna som en JSON-kolumn på transaktionen.** Går inte att indexera för filtret åt andra hållet och tål inte en gallrad tagg.

## Tillägg 2026-12-14: hjälptexten bakom ett i

Taggfältets hjälptext i filterraden på *Finances* (§ 4: *A transaction matches a tag when the transaction itself or its item has it. With several tags, all must match.*) står i dag som en egen rad mellan rubriken *Tags* och väljaren. Rubriken ser därför inte ut som grannarnas, och fältet blir högre än de andra i raden.

**Tonys beslut (2026-12-14):** hjälptexten flyttas in bakom ett informations-i bredvid rubriken *Tags*, så att rubrikerna i filterraden ser likadana ut.

**Utformat av Claude:**

- **En egen liten komponent, `InfoHint`.** Ikonen `info` i 16 px i en knapp direkt efter rubriken. Tryckytan är minst 44 px, men rubrikraden blir inte högre än grannarnas.
- **Hovring på desktop, klick på mobil.** En mus över ikonen visar texten. Ett klick eller tryck fäller ut den tills användaren klickar igen, klickar utanför eller trycker Escape. Hovringen räknar bara `pointerType === 'mouse'`, så att ett tryck på en pekskärm inte öppnar och stänger rutan i samma stund.
- **Texten finns alltid i DOM:en** med sitt id, så väljarens `aria-describedby` pekar på den också när rutan är dold. Knappen har ett eget tillgängligt namn, *How tag filtering works*, och `aria-expanded`.
- **Texten ändras inte.** Komponenten har inga egna strängar; rubriken och texten kommer översatta från den som ritar ikonen ([[ADR-0013 Språk och i18n]]).
- **Gäller båda ställena** där taggväljaren visas: containerns *Finances* och `/finances`. Båda ritar `TransactionFilterBar`.

Rad: *Byggs som issue 728 (#2397) i [[M160 Hjälptexten bakom ett i]].*
