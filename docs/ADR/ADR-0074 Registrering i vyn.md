# ADR-0074 Registrering i vyn

**Status:** Antagen 2026-11-12 · Ändrar M27 · issue 246 § Beslut 2 för containerns *To do*-flik · Bygger på [[ADR-0054 Inboxen]] § 5 och § 8 · Tillägg 2026-12-10: platsvalet på Tasks · Tillägg 2026-12-13: uppladdningskön · [[ADR-index]]

Tonys beslut 2026-11-12, efter en genomgång av hur ny information registreras i containerns flikar *Items*, *Documents* och *To do*.

## Kontext

De tre flikarna löser samma uppgift, att lägga till något nytt, på tre olika sätt. *Items* har en primärknapp bredvid lägesväxeln. *Documents* har *Add document* med en meny längst till höger, och själva uppladdningen sker på itemets bilageflik. *To do* har *New task*, som leder till en egen sida (`/tasks/create`). Knapparna ligger långt från listan de fyller på, och på *To do* lämnar användaren sidan för något som oftast är en rad text.

## Beslut

**1. Ett gemensamt mönster, två former.** Registreringen sker i vyn, utan modal, utan låda och utan sidbyte. Mönstret har två former med samma formspråk (bakgrund, kantlinje, hörnradie, marginaler):

- **Snabbraden** (`QuickCreate`): ett textfält som alltid syns. Enter sparar. Används där det första fältet räcker för att skapa något, i första hand *To do*.
- **Det infällbara formuläret** (`InlineCreate`): en diskret rad med ett plus, som fälls ut till ett formulär på samma plats. Används där registreringen kräver mer än ett fält, som uppladdningen på *Documents*.

Skalen är presentation och vet ingenting om uppgifter, items eller filer. Varje vy sätter ihop sitt eget formulär och sin egen skrivväg.

Uppladdningen på *Documents* använder sedan 2026-12-01 en släppyta som alltid syns, se tillägget 2026-12-01.

**2. Raden står före innehållet.** Ordningen är rubrik, flikrad och filter, sedan registreringsraden och sist listan. Raden är alltså rad noll i listan den fyller på. Det nya ska synas där det hamnar, och en ny rad markeras kort.

**3. Raden står kvar efter sparning.** Att registrera flera saker i följd ska fungera utan extra klick. Efter en lyckad sparning töms fältet och fokus stannar i det. Escape tömmer först fältet och tar sedan bort fokus. Det infällbara formuläret stängs med Escape eller *Cancel*. Har det osparade ändringar frågar det först med bekräftelsedialogen.

**4. Inboxen är förvalt mål på containerns snabbrad.** Det följer issue 246 § Beslut 2 och [[ADR-0054 Inboxen]] § 8: en container är inte ett item.

- Väljer användaren ett item skapas uppgiften där.
- Väljer användaren *Inbox*, eller väljer hon ingenting, skapas uppgiften i den personliga inboxen.
- Fångsten går före att varje ny uppgift syns i containerns lista. Användaren ska inte tvingas välja ett item för att kunna fånga en uppgift.

*Tillägg 2026-11-12.* Platsvalet är **en** knapp vars lista börjar med *Inbox* och fortsätter med containerns items, i samma form som itemväljaren på *Costs* och *Documents*. Det är inte en förvald knapp bredvid en *Change*-knapp. Skäl: två knappar läses som två konkurrerande val.

**5. En uppgift som hamnar i inboxen bekräftas med en väg dit.** Bekräftelsen säger att uppgiften ligger i inboxen och har en länk till `/inbox`. Användaren ska inte behöva undra varför den nya uppgiften inte syns i listan. Hamnar en uppgift på ett item men döljs av fliken eller filtret säger raden det.

**6. *New task* lämnar containerns flik.** Knappen ersätts av snabbraden. Sidan `/tasks/create` finns kvar för `/tasks`, itemets flik och plusknappen. Hela formuläret, med datum och återkommande, nås därifrån tills det kan fällas ut i vyn.

**7. Ordningen är *To do*, *Items*, *Documents*, *Costs*.** *To do* först, eftersom vinsten är störst och skrivvägarna redan finns. *Items* därefter, med namnet i raden, övriga fält bakom *More details* och ett plus på varje trädnod för att skapa ett barn. *Documents* därefter, eftersom uppladdningen bär mest tillstånd: kö, förlopp, fel per fil och kopplingen till ett item. *Costs* sist (tillägg 2026-11-12). Kortkommandot `N` och plusknappens mål bestäms när alla fyra är byggda.

## Motivering

En registrering som ligger nära innehållet kräver kortare musvägar och låter användaren se det som redan finns medan hon lägger till något. Två former i stället för en: att tvinga *To do*:s enradiga fångst in i ett formulär som först måste öppnas kostar ett klick där snabbheten betyder mest, och att tvinga uppladdningen in i en enda rad ger inte plats för kön.

Inboxen som förval håller fast vid ADR-0054:s grundtanke att fånga först och sortera sedan. Ett krav på item hade gjort raden till ett sorteringssteg.

## Konsekvenser

- Containerns *To do*-flik bär ingen länk till `/tasks/create`. Proven som kräver knappen på tre ytor gäller två.
- Servern ändras inte för *To do*. Snabbraden postar till `POST /inbox/tasks` eller till itemets `POST …/schedules`, med `return` satt till flikens egen adress.
- Målväljaren kan begränsas till en container, så att containerns rad bara erbjuder containerns egna items.
- Bekräftelsen för `inbox-task-captured` får en länk, och den gäller alla ytor som fångar till inboxen.
- *Items* och *Documents* får egna milstolpar när *To do* är byggd.
- Kostnadsskrivningen (`POST …/costs`) tar emot `return`, godkänd av `TaskCreateController::safeReturn()`, och svarar med `status=cost-created` och `created_cost`. Utan `return` gäller dagens svar till itemets kostnadsflik (tillägg 2026-11-12).

## Alternativ

- **Ett item krävs på containerns rad.** Varje ny uppgift hade synts i listan, men fångsten hade krävt ett val först. Avvisat av skälet i § 4.
- **En modal eller en låda.** Ytterligare ett lager, och avståndet mellan det som registreras och listan består. Avvisat.
- **En komponent för alla tre datatyperna.** Hade kopplat ihop affärslogiken för uppgifter, items och filer. Avvisat till förmån för två presentationsskal (§ 1).

## Tillägg 2026-11-12: *Costs*

Tonys beslut 2026-11-12. Containerns *Costs*-flik följer samma mönster som *Documents*, med det infällbara formuläret (§ 1).

- **Platsen.** Raden står direkt ovanför kostnadstabellen och efter brickorna och Pro-delen, eftersom den är rad noll i listan den fyller på (§ 2).
- **Itemväljaren.** Itemet väljs i en enda knapp med en lista, i samma form som platsknappen på *To do* (issue 360) och itemväljaren på *Documents* (issue 368). Har containern ett enda item är det förvalt.
- **Ordningen.** § 7 omfattar nu fyra flikar: *To do*, *Items*, *Documents*, *Costs*.
- **Konsekvens.** Kostnadsskrivningen tar emot `return` (se Konsekvenser).

## Tillägg 2026-11-13: itemets flikar

Tonys beslut 2026-11-13. Itemets flikar *Documents*, *To do* och *Costs* lade inte till saker på samma sätt som containerns flikar gör efter M52–M56, och itemets plusmeny och snabbknappar öppnade en ny vy för uppgifter.

- **Principen.** Registreringen sker i vyn användaren står i. Ingen länk på en flik öppnar en ny vy. Plusknappen får vara en genväg som byter flik, men den landar där registreringen sker.
- **Itemets flikar.** *Documents* och *Costs* får det infällbara formuläret (§ 1) utan itemväljare, eftersom itemet är givet. *To do* får snabbraden utan platsknapp.
- **Scheman.** Snabbraden skapar en uppgift utan återkommande. Den som vill lägga in ett schema öppnar uppgiften och ändrar den där, tills vidare. Det inskränker § 6: `/tasks/create` nås inte längre från itemets flik eller itemets plusmeny, bara från `/tasks` och containerns plusknapp.
- **Plusmenyn och snabbknapparna.** Raderna för bilaga, uppgift och kostnad leder till fliken med `create=1`, som fäller ut formuläret eller fokuserar snabbraden.
- **Undantaget.** *Nytt barnitem* från strukturpanelen på itemets sida leder fortfarande till sidan `/items/create`, men sidan ritar containerns låga hjälte (`hero: 'compact'`), så att layouten är densamma som på itemets sida. Detsamma gäller itemets redigeringssida.
- **Konsekvens.** Issue 374–378 i [[M58 Registrering i vyn - itemets flikar]].

## Tillägg 2026-11-18: plusknappen och `N`

Tonys beslut 2026-11-18, som besvarar det § 7 sköt upp. Plusknappen på *To do*, *Items*, *Documents* och *Costs* öppnar flikens eget formulär i vyn (#1400). `N` gör samma sak som plusknappen på varje sida som har en (#1401). Flikar utan plusknapp har inget `N`.

## Tillägg 2026-12-01: släppytan på Documents

Testarna har framfört, genom Tony 2026-12-01, att uppladdningen på *Documents* kräver två klick innan filerna ens går att lämna: först *Add document* för att fälla ut formuläret, sedan *Upload* efter släppet. Släppytan finns redan, i `AttachmentUploadQueue.vue`, men den står inuti det infällbara formuläret (`InlineCreate`) både på itemets *Documents*-flik (`ItemAttachmentSection.vue`) och på containerns (`pages/Containers/Documents.vue`), så den syns först efter ett klick. Ytan visar inte heller att den tar emot något medan en fil dras över den, och på containerns flik är kön avstängd tills ett item är valt. Dialogen för transaktionens dokument (`TransactionDocuments.vue`) öppnas med ett eget klick och berörs inte.

**Tonys beslut (2026-12-01):** släppytan syns alltid där användaren får ladda upp, och hela ytan går att klicka på.

**Utformat av Claude:**

- **Uppladdningen får snabbradens form.** § 1 säger att snabbraden används där det första fältet räcker för att skapa något. För en uppladdning räcker filen när itemet och kontot redan är givna. Därför ersätter en släppyta som alltid syns det infällbara formuläret på itemets och containerns *Documents*-flik. Ytan står där formuläret stod, som rad noll före listan (§ 2).
- **Hela ytan är filväljaren.** Ytan är en `<label>` för den vanliga `<input type="file" multiple>`. Ett klick eller tryck var som helst på ytan öppnar väljaren, och på en telefon erbjuder väljaren också kameran. Fältet är visuellt dolt men går fortfarande att nå med tangentbordet, och fokusringen syns på ytan. Det håller fast vid issue 60 Beslut 3: väljaren är den väg som alltid fungerar, och att dra är en bekvämlighet ovanpå.
- **Ytan visar när något dras över den.** Den skiftar kantlinje och bakgrund medan en fil hålls över den.
- **Ett släpp eller ett val startar uppladdningen.** Ingen *Upload*-knapp efter valet. Kön, framdriften per fil och felen per fil fungerar som i dag, under ytan.
- **Kontot står före ytan.** Förvalet är detsamma som i dag (containerns ägarkonto när användaren är medlem i det). Den som har flera konton ser väljaren ovanför ytan och byter innan hen släpper.
- **På containerns flik kan itemet väljas efteråt.** Itemväljaren står på ytans rad. Släpps filer innan ett item är valt väntar de i kön, väljaren öppnas och en rad ber om ett item. När ett item är valt laddas filerna upp. Har containern exakt ett item är det förvalt som i dag.
- **Plusknappen, plusmenyn och `N` fokuserar ytan** och rullar fram den, i stället för att fälla ut ett formulär (tillägget 2026-11-13 och 2026-11-18).
- **Transaktionens dialog ändras inte.** Den öppnas med ett eget klick, och den får samma klickbara yta och markering eftersom de bor i kön, men behåller *Upload*-knappen.

Rad: *Byggs som issue 582 (#1999) och 583 (#2000) i [[M118 Släppytan som alltid syns]].*

## Tillägg 2026-12-10: platsvalet på Tasks

Tony 2026-12-10, [[M145 Platsvalet på Tasks]]. Två brister i platsvalet från § 4. Listan över containerns items har ingen sökning, så i en container med 200 items måste användaren scrolla i en panel som visar ungefär sex rader. Knappen visar ett värde, *Inbox*, men inte vad värdet betyder. En ny användare ser inte att den avgör vart uppgiften hamnar.

**Tonys beslut (2026-12-10):** listan går att söka i, och raden säger vart uppgiften hamnar.

**Utformat av Claude:**

1. **Sökfältet står i panelen.** Det står överst i den panel som redan finns, under rubriken *Place* och före listan. Itemväljarens dialog (`ItemTargetPicker`) används inte här. Den är modal, och snabbraden ska gå att använda i ett flöde: skriv, välj, Enter (§ 3).
2. **Sökfältet visas bara när listan är lång,** alltså när containern har fler än 8 items. En kort lista behöver ingen sökning.
3. **Sökningen filtrerar i minnet** på itemets namn, utan att fråga servern. Matchningen är en skiftlägesokänslig delsträng, samma som i itemväljaren. *Inbox* står alltid överst och filtreras aldrig bort, så att vägen tillbaka till förvalet finns kvar. Ger sökningen ingen träff säger en rad det.
4. **Tangentbordet räcker hela vägen.** När panelen öppnas och sökfältet visas hamnar fokus i fältet. Pil ned flyttar fokus till första raden, pil upp och ned går mellan raderna, och pil upp från första raden går tillbaka till fältet. Enter i fältet väljer första träffande item när fältet inte är tomt. Ett val tömmer sökningen och lämnar fokus i titelfältet, precis som i dag.
5. **Platshållaren säger vart uppgiften hamnar:** *Add a task to Inbox…*, eller *Add a task to* följt av itemets namn. Det är där användaren tittar när hen skriver. Samma form gäller på itemets flik (tillägget 2026-11-13), med itemets namn.
6. **Knappen får ordet *To* och en ikon:** *To* står före platsens namn, och *Inbox* får inkorgsikonen. Ordet visar att knappen är ett val och inte en etikett. Ikonen skiljer inboxen från ett item. Ett item får ingen ikon, för `itemTargets` bär ingen, och servern ändras inte för det här.
7. **Ingen starkare färg på knappen.** Den hade konkurrerat med *Add*. Det är orden som förklarar.
8. **Bekräftelsen står kvar som den är.** § 5 säger redan att uppgiften ligger i inboxen och länkar dit, och en uppgift på ett item syns markerad i listan eller får raden om att filtret döljer den.

Rad: *Byggs som issue 681 och 682 i [[M145 Platsvalet på Tasks]].*

## Tillägg 2026-12-13: uppladdningskön

Tony har sett, 2026-12-13, att det är otydligt när en fil är uppladdad på *Documents*. Raden står kvar i kön med ett grått *Done* samtidigt som filen syns i listan under, så samma fil står två gånger, och meningen *Files uploaded: 3 of 3.* står under kön som en tredje bekräftelse. Kön är därtill ojämn: ett långt filnamn bryter raden på två rader medan de korta står på en. Listan markerar redan den nya raden i 2 sekunder (`bg-accent-soft`), men markeringen drunknar bredvid kön.

**Tonys beslut (2026-12-13):** en fil som är uppladdad står på ett ställe, i listan.

**Utformat av Claude:**

- **En lyckad fil lämnar kön.** I samma stund som servern svarat och listan fått raden försvinner filen ur kön, och listans markering är bekräftelsen. Kön visar bara filer som väntar, laddas upp eller misslyckades. Det ändrar issue 60 Beslut 4 bara för de lyckade raderna: de misslyckade står kvar med sitt fel tills användaren stänger dem, som förut.
- **Listan är fortfarande serverns.** Kön lägger aldrig in en rad i listan (issue 60 Beslut 6). Den slutar bara visa sin egen rad när listan har filen.
- **Raden under släppytan säger hur långt kön kommit.** Medan kön arbetar står *Uploading 2 of 3…*. När den är klar står *Files uploaded: 3 of 3.* som i dag, och den står kvar tills nästa fil släpps eller väljs. Raden annonseras som status för skärmläsare. Ingen timer: meningen försvinner inte av sig själv (issue 60 förbjuder en timer i kön).
- **Köns rader har en höjd.** Filnamnet kortas med ellips på en rad och hela namnet står i `title`. Storleken, procenten och knappen står på samma rad som namnet.
- **Gäller alla tre ställen** som använder kön: itemets *Documents*-flik, containerns *Documents*-flik och transaktionens dialog. I dialogen syns den uppladdade filen bland transaktionens valda dokument, som i dag.

Rad: *Byggs som issue 726 (#2388) i [[M159 Uppladdningskön visar bara det som pågår]].*
