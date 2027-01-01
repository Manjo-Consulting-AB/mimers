# ADR-0086 Pro, Pro+ och grundarpris

**Status:** Antagen 2026-11-18 · Ersätter konsumentnivåerna och ägarbytets bonus i [[ADR-0014 Prismodell]]; B2B-delen där gäller oförändrad · § 7 ersatt av [[ADR-0093 Ägarbytets bonus till nya kunder]] 2026-11-22 · § 6 upphävd 2026-11-25 · Grundarpriserna ändrade 2026-12-23 · Kampanjen på 19 € struken 2026-12-24 · [[ADR-index]]

Tonys beslut 2026-11-18.

## Kontext

[[ADR-0014 Prismodell]] gav två konsumentnivåer: Gratis med 1 GB och Pro med 25 GB för 39–49 €/år, där prispunkten lämnades öppen.

Två saker skaver med det. De flesta behöver inte 25 GB, och den som gör det belastar lagringen hos inleed, där 200 GB finns från start (se [[ADR-0007 Fillagring hos inleed]]). Dessutom vill Tony inte att produkten ska uppfattas som girig. Det talar för ett lägre pris med mindre lagring, och ett högre pris för dem som behöver utrymmet.

Ett rakt lågt pris prövades och valdes bort, se § Alternativ.

## Beslut

**1. Tre konsumentnivåer.**

| | Gratis | Pro | Pro+ |
|---|---|---|---|
| Listpris | 0 | 39 €/år | 69 €/år |
| Grundarpris | — | 19 €/år | 39 €/år |
| Utrymme | 1 GB | 10 GB | 50 GB |

Pro och Pro+ har samma funktioner. Det enda som skiljer dem är utrymmet. Funktionerna och de övriga gränserna är desamma som i ADR-0014: obegränsat antal containers och delning, 64 MB per fil, PDF-pärm, ägarbyte, webhooks, utlåningspåminnelser och kostnadsrapporter. Gratis är oförändrad.

**2. Grundarpriset gäller det första året.** Den som startar en prenumeration inom tolv månader från den dag betalflödet öppnar får grundarpriset. Priset gäller så länge prenumerationen löper. Den som byter från Pro till Pro+ behåller grundarpriset och får grundarpriset för Pro+. Upphör prenumerationen och förnyas inte inom fristen på tre månader (se [[ADR-0009 Kvoter och livscykel]]), förlorar kontot grundarpriset.

**3. Inbjudningskoder kan ge grundarpriset, eller ett annat pris.** En voucher pekar redan på en plan (se [[ADR-0055 Inbjudningskoder och stängd registrering]]). En kod som pekar på en grundarplan ger alltså grundarpriset, oavsett datum. Senare kan vi skapa koder med andra priser utan ny kod: det blir bara nya planrader med `is_public = false`.

**4. Ett pris byts genom en ny planrad, aldrig genom att en befintlig skrivs om.** Grundarpriserna är egna rader, `pro_founder` och `pro_plus_founder`, med `is_public = false` och samma `limits` som `pro` och `pro_plus`. En prenumeration bär sitt pris genom sin `plan_id`. Höjer vi senare listpriset skapas en ny rad, och den gamla sätts till `is_public = false`. Befintliga prenumerationer ligger då kvar på sin rad och sitt pris.

**5. Vi lovar att priset inte höjs för befintliga kunder.** En löpande prenumeration behåller sitt pris. Prisändringar gäller bara nya prenumerationer. § 4 är det tekniska stödet för löftet.

**6. Vi är öppna med vart pengarna går.** En offentlig sida förklarar i klartext vad priset betalar för: lagring i Sverige och Frankrike, backup, support och utveckling. Den förklarar också vad vi inte gör: inga annonser, ingen försäljning av data. Sidan upprepar löftet i § 5 och att export och påminnelser är fria på alla nivåer. *Upphävd 2026-11-25, se § Tillägg 2026-11-25.*

*Ersatt av ADR-0093 2026-11-22: bonusen ges bara till nya kunder och förlänger aldrig en plan.*

**7. Bonusen vid ägarbyte sänker aldrig planen.** Mottagaren får fortfarande tolv månader, en gång per konto (se [[ADR-0017 Missbruksvektorer]] § 4). Har kontot redan en aktiv Pro- eller Pro+-rad förlängs den raden ett år, på samma plan. Annars ges Pro. Kvotprövningen sker som förut mot mottagarens nuvarande plan, innan bonusen ges. Är containern större än 10 GB behöver mottagaren alltså Pro+ för att kunna ta emot den.

## Motivering

**Grundarpriset ger det låga priset utan att låsa affären vid det.** 19 € ligger nära de 10 € som ADR-0014 valde bort, eftersom intäkten inte bär supporten. Om priset vore 19 € för alla och måste höjas senare, skulle det se ut precis som det Evernote kritiseras för. Ett listpris på 39 € som ligger fast, och en tydlig rabatt för dem som kommer tidigt, ger samma generositet till de första kunderna utan det problemet. Det passar också hur produkten ska marknadsföras det första året: de tidiga användarna belönas för att de tog en chans.

**Girighet uppfattas sällan utifrån prisnivån.** Det som uppfattas som girigt är prishöjningar efter att kunden låst in sig, data som hålls som gisslan och gränser som kommer som en överraskning. Det andra och tredje är redan hanterat: export och påminnelser är gratis, fristen är tre månader och användaren väljer själv vad som ska bort, och kvoten förklaras med ett meddelande. Det första hanteras av § 5. Öppenheten i § 6 gör mer för förtroendet än tio euro hit eller dit. *(Upphävd 2026-11-25, se § Tillägg 2026-11-25.)*

**Ett för lågt pris är en risk för ett arkiv.** Den som lägger in tio års dokumentation är mest rädd för att tjänsten läggs ner. Ett pris som uppenbart bär driften är en del av löftet.

**10 GB i Pro ger plats för år av ackumulering.** Med 3–5 MB per mobilbild rymmer 10 GB ungefär 2 000–3 000 bilder och dokument. Det räcker för flera objekt under flera år. Den som slår i taket har då mycket historik i appen, och då blir uppgraderingen ett naturligt steg och inte ett hinder. 5 GB hade drabbat det samlade kontot för båt, hus och bil, som Pro positioneras som, för tidigt.

**Pro+ ligger tydligt över Pro.** Med 69 € mot 39 € är steget 30 € för fem gånger så mycket utrymme. Det är lätt att motivera för den som behöver det, men det drar inte alla till Pro+. Risken är att Pro+ jämförs med vanlig molnlagring, där 50–100 GB kostar 10–20 €/år. Den risken accepteras: den som behöver Pro+ har redan sin historik här, och köper sammanhanget runt filerna, inte gigabyten.

**Lagringen är billigare än den ser ut.** Kvoten mäter den logiska storleken, och dedup sänker den faktiska förbrukningen (se [[Planer och kvoter]]). De flesta fyller aldrig sin kvot. Den mindre Pro-kvoten handlar därför mest om kapacitetsplanering hos inleed och om att den som använder mycket också betalar mer. Den betyder lite för kostnaden per kund.

## Konsekvenser

- `plan` får tre nya rader: `pro_plus`, `pro_founder` och `pro_plus_founder`. `pro` får `storage_bytes` sänkt från 25 GB till 10 GB och `price_amount` satt till 3900 EUR. Det kräver en migration och en kodissue.
- **Befintliga konton behöver ingen flytt.** Kontona i systemet har Pro och använder långt under 10 GB, så sänkningen av kvoten drabbar ingen.
- Bonusen i `AcceptOwnershipTransfer` gör idag om en rad med annan plan till Pro. Med Pro+ skulle det sänka planen, så § 7 kräver en ändring i koden.
- Grundaråret räknas från den dag betalflödet öppnar. Datumet bestäms när betalflödet byggs, och skrivs in här och i [[Planer och kvoter]].
- Hur en voucher ger ett **pris** och inte bara en **period** (`duration_days`) bestäms när betalflödet byggs. Planraden finns redan, men kopplingen till Paddle gör det inte. Merchant of record är Paddle, inte Lemon Squeezy — se [[ADR-0014 Prismodell]] § Tillägg 2026-11-24.
- Sidan om vart pengarna går (§ 6) byggs inte, se § Tillägg 2026-11-25.
- Den öppna frågan om prispunkt i [[Översikt]] är besvarad.

## Alternativ

**19 €/år med 5 GB för alla, utan grundarpris.** Tonys första förslag. Valdes bort: det halverar intäkten per kund (17,5 € netto efter avgiften till merchant of record, mot 36,5 €), och ett pris som måste höjas senare ser girigare ut än ett som ligger fast.

**En Pro-nivå på 39 € med 25 GB, som i ADR-0014.** Valdes bort: de som använder lite betalar för de som använder mycket, och kvoten är stor i förhållande till kapaciteten hos inleed.

**Grundarpriset till de N första kunderna.** Valdes bort: det kräver en räknare och ett tal, och ett datum är lättare att marknadsföra. Inbjudningskoderna i § 3 ger den riktade varianten när den behövs.

**Pro+ för 49 € med 50 GB.** Valdes bort: steget från Pro blir bara 10 €, och då får Pro+ en stor del av de kunder som hade klarat sig med Pro.

## Tillägg 2026-11-25

*Tony 2026-11-25:* **§ 6 upphävs.** Sidan om vart pengarna går byggs inte. Pengarna går till att driva tjänsten. Löftet i § 5 och att export och påminnelser är fria på alla nivåer står kvar, och det finns i övrigt i produktens texter. Frågan i [[Tankar]] om vad sidan skulle innehålla är därmed avgjord.

## Tillägg 2026-12-06: Pro får 5 GB

Tonys beslut 2026-12-06. Det som står som *utformat av Claude* har Tony ännu inte godkänt uttryckligen.

**Pro får 5 GB utrymme i stället för 10 GB** (Tony 2026-12-06). 5 GB räcker mer än väl för Pro, och Pro+ med 50 GB ger då tio gånger så mycket utrymme för en liten ökning i pris. Priserna ändras inte. Tabellen i § 1 gäller med 5 GB för Pro, och gränsen i § 7 är 5 GB.

Det ersätter stycket i § Motivering om att 10 GB ger plats för år av ackumulering. Med 3–5 MB per mobilbild rymmer 5 GB ungefär 1 000–1 500 bilder och dokument.

*Utformat av Claude:*

- **`pro` och `pro_founder` ändras på plats.** § 4 gäller priser, och här ändras bara `storage_bytes`. Betalflödet är inte kopplat till Paddle än, så ingen betalande kund får mindre utrymme än hon köpt. Grundarraden har samma `limits` som `pro` enligt § 4.
- **Inget konto flyttas och inget raderas.** Ett Pro-konto som redan använder mer än 5 GB behåller sina filer, men uppladdningar och ägarbyten som tar det över gränsen nekas med `quota.storage_exceeded`, som för varje konto över sin kvot. Det är ingen nedgradering enligt [[ADR-0009 Kvoter och livscykel]], så ingen bilaga tas bort.

Se [[M129 Pro med 5 GB]].

## Tillägg 2026-12-17: Free får 500 MB, och Pro+ skiljer sig från Pro i mer än utrymme

Tonys beslut 2026-12-17. Det som står som *utformat av Claude* har Tony inte godkänt punkt för punkt; han fick tabellen och hade inga invändningar.

**Free sänks till 500 MB, och Pro+ får mer än utrymme** (Tony 2026-12-17). Stegen blir 500 MB, 5 GB och 50 GB: Pro är tio gånger Free, Pro+ tio gånger Pro och hundra gånger Free. Tonys eget bruk, sju containrar varav flera välfyllda, ligger på 189 MB, så 500 MB räcker rikligt för den som provar. Tony räknar med att den som köper Pro gör det för agenterna och för fler containrar, inte för utrymmet, och att en del köper Pro+ för att få mer av allt.

| | Free | Pro | Pro+ |
|---|---|---|---|
| Utrymme | 500 MB | 5 GB | 50 GB |
| Versioner per item, högsta tak | 3 | 10 | 20 |
| Agentanrop | ingen agent | normala gränser | dubbla gränser för läsning, skapa och ändra och uppladdning |
| Support | vanlig | vanlig | prioriterad |

Priserna och grundarpriserna ändras inte. Tabellen i § 1 gäller med 500 MB för Free, och där ADR-0014, ADR-0017 och ADR-0038 säger 1 GB för Free gäller 500 MB. Meningen i § 1 *Pro och Pro+ har samma funktioner. Det enda som skiljer dem är utrymmet* gäller inte längre: Pro+ skiljer sig i de fyra raderna ovan, och övriga funktioner och gränser är desamma.

*Utformat av Claude:*

- **Gränserna är nycklar i `limits`.** `versioning_max_versions` (3, 10, 20), `mcp_rate_factor` (0, 1, 2) och `priority_support` (falskt, falskt, sant) sätts på `free`, `pro` och `pro_plus`, och grundarraderna får samma värden som sin listrad (§ 4). `free` får `storage_bytes` 524 288 000, samma räkning som 5 GB för Pro. B2B-raderna rörs inte.
- **Inget konto flyttas och inget raderas.** Ett Free-konto som redan använder mer än 500 MB behåller sina filer, men uppladdningar och ägarbyten som tar det över gränsen nekas med `quota.storage_exceeded`, som för varje konto över sin kvot. Det är ingen nedgradering enligt [[ADR-0009 Kvoter och livscykel]]. Samma grepp som för Pro 2026-12-06.
- **Free behåller tre versioner.** Tony föreslog 0 för Free. Claude rådde att behålla 3, och tabellen gäller med det: versionerna är skyddet mot ens egna misstag, [[ADR-0088 Versionshistorik för items]] valde 3 som förval av just det skälet, och det är text som kostar nästan ingenting. Pro får 10 och Pro+ 20, som är det tak ADR-0088 redan har som teknisk gräns.
- **Agentgränserna dubblas, raderingstaket inte.** Se [[ADR-0087 MCP-server för agenter]] § Tillägg 2026-12-17 (2).
- **Prioriterad support betyder bara att Pro+-kunders ärenden tas först.** Ingen svarstid utlovas, och ingen sida eller hjälpartikel får lova någon. Det kostar inget förrän det finns ett ärendesystem. En begäran från den registrerade om hennes rättigheter följer lagens frist oavsett plan. Hjälpartiklarna sa tidigare att Pro har prioriterad support. Det rättas till att bara Pro+ har den, innan betalningen öppnat och innan någon köpt på det löftet.
- **Följ upp efter lansering.** Skillnaden mellan Pro och Pro+ är mindre än prisskillnaden antyder. Tony tror att många köper Pro+ ändå. Köper ingen det prövas fler fördelar innan något byggs, se [[Tankar]].

Se [[M171 Planerna får nya gränser]].

## Tillägg 2026-12-19: Pro+ kan delas av en familj

Tonys beslut 2026-12-19. Den som betalar för Pro+ kan bjuda in upp till fyra personer. Var och en behåller sitt eget konto, och familjen delar på de 50 GB. Det är en skillnad mellan Pro och Pro+ till, utöver dem i § Tillägg 2026-12-17. Priset i § 1 gäller tills vidare, både med och utan familj. Beslutet och hur det byggs står i [[ADR-0128 Pro+ Familj]].

## Tillägg 2026-12-23: Grundarpriset blir 29 € och 49 €

Tonys beslut 2026-12-23. Det som står som *utformat av Claude* har Tony inte godkänt punkt för punkt.

| | Pro | Pro+ |
|---|---|---|
| Ordinarie pris | 39 €/år | 69 €/år |
| Grundarpris | 29 €/år | 49 €/år |

Beloppen ersätter raden *Grundarpris* i § 1. Reglerna i § 2 och löftet i § 5 gäller oförändrade.

**Grundarpriset är ett tack till dem som trodde på oss när vi var små** (Tony). Därför behåller kunden det så länge prenumerationen löper, och det höjs inte. Just för att det är varaktigt var 19 € för lågt.

**Räkningen i § Alternativ var för hög.** Den gav 17,50 € netto på 19 € och 36,50 € på 39 €, men gjordes innan priserna blev inklusive moms ([[ADR-0119 Startsidan och prissidan]] § 4). Med 25 % moms och Paddles standardavgift, 5 % plus 0,50 dollar, blir det ungefär 13,80 € på 19 €, 21,30 € på 29 € och 28,80 € på 39 €. Momssatsen följer kundens land och avgiften ska stämmas av mot avtalet.

**En kampanjrabatt gäller bara det första året** (Tony). Den som registrerar sig genom en kampanj kan få Pro för 19 € första året. Därefter betalar kunden sitt grundarpris, 29 €. Kunden har alltså grundarpriset från början, och rabatten är tillfällig. Förnyelsen till 29 € är ingen prisökning enligt § 5.

**Kampanjrabatten gäller bara Pro** (Tony). Pro+ kostar 49 € för alla som startar under Mimers första tolv månader, och de behåller det priset (§ 2). Därefter betalar nya kunder 69 €. Pro+ och Familj är samma plan och har samma pris, se [[ADR-0128 Pro+ Familj]] § 9.

*Utformat av Claude:*

- **Grundarraderna ändras på plats.** § 4 säger att ett pris byts genom en ny planrad, för att en löpande prenumeration ska behålla sitt pris. Betalningen är inte öppen, så ingen har köpt till det gamla priset. När betalningen öppnat gäller § 4 utan undantag.
- **Kampanjrabatten är en rabatt i Paddle, inte en planrad och inte en voucher.** En egen planrad för 19 € hade behållit priset för alltid. En voucher ger en hel plan under en viss tid ([[ADR-0055 Inbjudningskoder och stängd registrering]]). Kunden får planen `pro_founder`, och rabatten gäller en betalning. Det går före sista meningen i § 3 när det gäller kampanjer.
- **Rabatten följer med en länk.** Kassan visar inget tomt kodfält, eftersom det får kunder att lämna köpet för att leta efter en kod. Varje kanal får en egen, tidsbegränsad rabatt så att det syns vilken som fungerar.
- **Priset efter första året står bredvid rabatten**, i annonsen, på kampanjsidan och i kassan: *€19 for your first year. Then €29 per year, your founder price for as long as you stay subscribed.* De vanliga prissidorna visar inte kampanjpriset.
- **Byggs i Paddle-milstolpen.** Den kräver en fungerande kassa. Att avgöra då: vad som händer med rabatten när kunden byter plan under det första året.

Se [[M187 Grundarpriset 29 och 49 euro]].

## Tillägg 2026-12-24: Ingen kampanj är beslutad

Tonys beslut 2026-12-24.

**Kampanjen med Pro för 19 € första året är struken.** Den ska inte byggas, och beloppet ska inte stå i koden, i texterna eller i Paddle-milstolpen. Grundarpriserna 29 € och 49 € gäller oförändrade.

**Kampanjer kan komma längre fram, och Tony lägger upp dem själv** med rabatter och koder i Paddle. En ny kampanj ska inte kräva någon ändring i Mimers.

*Utformat av Claude:*

- **Paddle-milstolpen bygger bara det som behövs för att en rabatt ska fungera.** Kassan tar emot en rabatt från Paddle, genom en länk eller en kod som kunden skriver in. Mimers visar inga egna kampanjpriser och har ingen egen lista över kampanjer.
- **Det ersätter i § Tillägg 2026-12-23** stycket om 19 € första året och punkterna *Rabatten följer med en länk*, *Priset efter första året står bredvid rabatten* och *Byggs i Paddle-milstolpen*. Var kunden skriver in koden avgörs när kassan byggs.
- **Oförändrat:** en rabatt är en rabatt i Paddle och inte en egen planrad. Kunden får sin vanliga plan, och när rabatten är slut gäller planens pris.

## Tillägg 2026-12-25: En kampanjlänk visar det nedsatta priset

Tonys beslut 2026-12-25, efter provet på staging.

**Den som kommer genom en länk ser det nedsatta priset på plansidan**, redan innan kassan öppnas. Mimers visar och listar fortfarande inga kampanjer i allmänhet, och utan kod i länken ser sidan ut som förut. Det ersätter meningen *Mimers visar inga egna kampanjpriser* i § Tillägg 2026-12-24 för den som kommer genom en länk. Resten av det tillägget gäller, även att en ny kampanj inte ska kräva någon ändring i Mimers.

*Utformat av Claude:*

- **Priset kommer från Paddle, Mimers räknar inget.** Servern slår upp koden och frågar Paddle vad kontot skulle betala med den (`pricing-preview`), med grundarpriserna för den som har dem.
- **Visningen ändrar inget i köpet.** Servern avgör fortfarande priset när transaktionen skapas. Svarar Paddle inte visas de vanliga priserna.

## Tillägg 2026-12-30: Rabattkoden följer med in

Tonys beslut 2026-12-30: den som kommer genom en annons ska få rätt pris utan att skriva något, och koden ska följa med genom registreringen.

*Utformat av Claude:*

- **Annonsen länkar till startsidan** med koden i adressen: `/sv?discount=KOD` eller `/?discount=KOD`. Koden sparas i sessionen, sedan på den väntande registreringen och till sist på kontot. Därför klarar den att mejlet öppnas i en annan webbläsare, och att kunden köper först efter några dagar.
- **Vägen in ändras inte** ([[ADR-0137 Vägen in]]). Alla börjar med Free, och sidorna säger bara att koden är sparad. Priset med rabatt visas på plansidan, som förut.
- **De öppna sidorna frågar aldrig Paddle** om koden och visar den inte. De lovar inget belopp.
- **Koden på kontot gäller tills kontot har betalat en gång.** En kod i adressen går före. En sparad kod som inte längre gäller säger ingenting.
- **En kampanjrabatt läggs upp i procent, också när annonsen lovar ett belopp.** Köpet skapas innan Paddle vet landet, alltså i euro, och Paddle nekar då ett fast belopp i en annan valuta. En procentsats med fyra decimaler ger rätt belopp på öret: 33,4448 % av 299 kr är 100 kr och 34,4828 % av 29 är 10. Provat i sandlådan 2026-12-30. Det går före punkten om fast belopp i [[ADR-0141 Priser i kronor och dollar]] § Konsekvenser.
- **Plansidan visar rabatten som ett belopp** när procentsatsen inte är ett heltal.

## Tillägg 2026-12-30 (2): Rabatten syns i priserna

Tony 2026-12-30: den som kommer genom en rabattlänk ska se på startsidan och prissidan att rabatten är aktiverad, i själva priserna.

*Utformat av Claude:*

- **Kortet visar det nedsatta priset** och vad planen kostar därefter. Sidan säger att rabatten är aktiverad.
- **Beloppen kommer från Paddle.** Servern frågar, sparar svaret en kort stund och skickar bara koden och landet, aldrig något om besökaren. Mimers räknar inget.
- **Bara den som har en kod i sin session ser det.** Utan kod ser sidorna ut som förut, och ingen fråga ställs.
- **En kod som inte gäller nämns inte.** Svarar Paddle inte visas de vanliga priserna och raden om att koden är sparad.

Tillägget ersätter punkten *De öppna sidorna frågar aldrig Paddle* i tillägget ovan.

## Tillägg 2027-01-01: Grundarpriset gäller under open beta

Tonys beslut 2027-01-01. Grundarpriset ges till den som startar en prenumeration under open beta, inte under de första tolv månaderna. Det ersätter första meningen i § 2, beslutet om slutdatumet 2027-12-31 och tolvmånadersregeln i § Tillägg 2026-12-23. Beloppen ändras inte.

**Skälet:** Mimers byggs fortfarande, så kunden betalar mindre. Det är lättare att förstå och att marknadsföra än ett datum.

**Kunden behåller priset efter betan**, så länge abonnemanget löper. Löftet i § 5 och fristen på tre månader i § 2 gäller oförändrade.

**Inget varsel utlovas** (Tony). Sidorna lovar inte att säga till innan betan tar slut. De som redan har ett konto får en notis i Mimers, eller ett mejl om vi väljer att skicka ett, om att betan är över.

**Texten på startsidan och prissidan** (Tony): *Grundarpris under open beta. Vi bygger fortfarande på Mimers, så du betalar mindre. Teckna dig under betan och behåll priset så länge abonnemanget löper.*

*Utformat av Claude:*

- **Open beta slutar med Mimers 1.0**, samma gräns som för MCP-betan.
- **`PADDLE_FOUNDER_UNTIL` är tomt under betan.** Då ges grundarpriset tills vidare. När betan slutar sätts datumet där, och ingen kod behöver ändras.
- **Texten med datum finns kvar** för den dag ett slutdatum är satt.
- **Värdet töms på servern först när de nya texterna är utrullade.** Annars säger sidorna *our first 12 months*.
