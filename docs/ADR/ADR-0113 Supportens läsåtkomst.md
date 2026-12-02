# ADR-0113 Supportens läsåtkomst

**Status:** Antagen 2026-12-02 · Byggs i [[M121 Supportens läsåtkomst]] · Bygger vidare på [[ADR-0003 Åtkomstmodell]], [[ADR-0028 Åtkomst på itemnivå]], [[ADR-0092 Tvåfaktor som krav för delade containrar]] och [[ADR-0096 Kontaktformuläret]] · Rör [[ADR-0043 Tre loggar]], [[ADR-0054 Inboxen]], [[ADR-0087 MCP-server för agenter]] och [[ADR-0104 Säkerhetslöften]] · [[ADR-index]]

Tonys fråga 2026-12-02: *"Jag, och förmodligen en framtida support, får ibland frågor från användare om hur saker fungerar i deras containers. Vissa företag så som Fortnox har en knapp som användaren kan aktivera för att ge supporten tillfällig access till användarens konto för att se det användaren ser. Vore det en lämplig lösning även för oss?"* Svaret blev ja, med två förbehåll: åtkomsten ska gälla en container och inte kontot, och den ska byggas på delningen som redan finns, inte på att logga in som användaren. Tony bad samma dag om förslaget och issuerna och antog det med förslagen på alla fyra öppna frågor (§ Beslut 2026-12-02).

## Kontext

- **Supporten kan i dag inte se det användaren frågar om.** Ett ärende kommer med mejl från `/contact` ([[ADR-0096 Kontaktformuläret]]). Mejlet har personens och kontots ULID men inte vilken container eller vilket item frågan gäller. Supporten svarar utan att se något.
- **Den enda vägen in är systemadministratörens.** Säkerhetssidan säger att bara systemadministratören hos Manjo har åtkomst ([[ADR-0104 Säkerhetslöften]] § 11). Att svara på en supportfråga genom att läsa i databasen vore tekniskt möjligt, men användaren har inte bett om det och ser det inte.
- **Det finns ingen personalroll** ([[ADR-0095 Integritetsbegäranden]], [[Tankar]] § En adminsida). Personalens verktyg är kommandon, som `privacy:*` och `estate:*`.
- **Delningen har redan det som behövs.** `container_access` har nivån `read`, utgångstiden `expires_at`, avgränsningen till ett item ([[ADR-0028 Åtkomst på itemnivå]]), återkallelse med ett klick, deltagarlistan och loggning. Nedladdningar ur en container som användaren inte äger skrivs redan i säkerhetsloggen ([[ADR-0043 Tre loggar]] § Säkerhetsloggen).
- **Branschens mönster** är Fortnox, Intercom, Zendesk och flera bokföringsprogram. Där slår kunden på åtkomsten, den är tidsbegränsad och den syns för kunden. Det som skiljer lösningarna åt är om supporten loggar in *som* kunden eller ser kundens data med sin egen identitet. Det senare är vanligare hos dem som tar spårbarheten på allvar.

## Beslut

### 1. Supporten ser bara det användaren har gett den åtkomst till

Supporten loggar aldrig in som användaren, och det finns ingen funktion för det. Supporten läser inte heller i databasen för att besvara en fråga om innehållet i en container. Det enda sättet för supporten att se en container är en supportåtkomst som användaren själv har gett.

Undantagen är de vägar som redan finns och har egna regler: drift och incidenter ([[ADR-0104 Säkerhetslöften]] § 12), integritetsärenden ([[ADR-0095 Integritetsbegäranden]]), den rättsliga spärren ([[ADR-0043 Tre loggar]] § Den rättsliga spärren) och dödsboärenden ([[ADR-0112 Konto efter dödsfall]]).

### 2. Supportåtkomsten är en rad i `container_access` med `kind = support`

Det blir en femte form bredvid `member`, `managed`, `guest` och ägarskapet ([[ADR-0003 Åtkomstmodell]]):

- **Mottagaren är supportkontot**, `grantee_type = account`. Vilket konto det är står i `config('support.account')` som ett ULID. Kontot är ett vanligt personkonto med en användare, och regeln om en användare per konto gäller som vanligt. I dag är det Manjos administratörskonto (§ Beslut 2026-12-02).
- **Nivån är alltid `read`.** Supporten ändrar aldrig något åt användaren. Behöver något ändras gör användaren det själv, med supportens vägledning.
- **Hela containern eller ett item med dess ättlingar**, enligt [[ADR-0028 Åtkomst på itemnivå]]. Förvalet är hela containern.
- **`agent_level` är alltid `NULL`.** Inga agenter når containern genom supportåtkomsten ([[ADR-0087 MCP-server för agenter]] Riktning 6).
- **Den räknas inte mot `shared_users_per_container`.** Användaren ska inte behöva välja mellan en delning och att få hjälp.

### 3. Åtkomsten har alltid en utgångstid

Användaren väljer mellan **24 timmar, 72 timmar och 7 dagar**. Förvalet är 72 timmar. `expires_at` krävs, och det finns ingen permanent supportåtkomst. Den förlängs genom att användaren ger en ny åtkomst. Utgången nekas i kod, som för gästerna. Raden ligger kvar som historik.

### 4. Ägarkontots medlemmar ger åtkomsten

Bara den som får hantera åtkomster till containern kan ge supporten åtkomst, enligt regel 3 i [[Konton och åtkomst]] § Behörighetsregler. En deltagare som har en fråga ber ägaren.

- **En aktiv supportåtkomst per container.** En ny åtkomst ersätter den gamla: den gamla återkallas och den nya skapas i samma transaktion.
- **Inboxen kan inte delas med supporten**, eftersom en åtkomst mot den inte ger någonting ([[ADR-0054 Inboxen]] § 2). Knappen visas inte där.
- **Ett konto som är `read_only` kan ge supporten åtkomst.** Det är ett undantag från regel 4 i § Behörighetsregler, se § Öppna frågor 2.

### 5. Supporten kan inte få åtkomst på andra vägar

- `POST /api/containers/{container}/accesses` och inbjudningarna avvisar `kind = support`, och de avvisar supportkontot och dess användare som mottagare för alla andra former. Annars kunde en användare ge supporten en permanent åtkomst med skrivrätt, av misstag eller på uppmaning av någon som utger sig för att vara supporten.
- Supportåtkomsten har en egen väg, se § 9.

### 6. Supportens användare måste ha tvåfaktor

En supportåtkomst ger ingenting om supportkontots användare saknar bekräftad tvåfaktor eller passkey. Det är regel 6 i § Behörighetsregler ([[ADR-0092 Tvåfaktor som krav för delade containrar]]), men kravet gäller alltid för `kind = support` och beror inte på ägarens inställning. Ett supportkonto ser många kunders containrar och är därför ett större mål än en vanlig deltagare.

### 7. Användaren ser att supporten har åtkomst

- **Deltagarlistan** visar supportkontot med kontots namn, *Mimers Support*, som vilken deltagare som helst.
- **En rad överst** på containerns och itemets sidor, för ägarkontots medlemmar, säger att supporten kan läsa containern till och med en viss tid. Raden har knappen *End access*, som återkallar åtkomsten.
- **Delningssidan** har en egen sektion för supporten, med knappen för att ge åtkomst och den aktiva åtkomsten om den finns.
- **Supportens användare** ser en rad överst som säger att det är en supportvy, att den bara går att läsa och när den går ut.

### 8. Loggarna och notisen

- **Händelseloggen** får `access.granted` och `access.revoked` som för alla åtkomster.
- **Säkerhetsloggen** får `support_access.granted`, `support_access.revoked` och `support_access.opened`. `opened` skrivs första gången supportens användare öppnar containern under en åtkomst, och sedan inte igen. Nedladdningarna loggas redan som `attachment.downloaded`.
- **Notisen `support_access.opened`** går i klockan till den som gav åtkomsten när supporten öppnar containern första gången. Den skickas inte med mejl och har ingen växel, som `access.left` ([[ADR-0003 Åtkomstmodell]], tillägget 2026-11-22).
- **Utgången** ger ingen notis. Raden överst försvinner.

### 9. Kontaktformuläret bär sammanhanget och kan ge åtkomsten

Kontaktlänken på containerns och itemets sidor öppnar `/contact` med sammanhanget, containerns och itemets ULID. [[ADR-0096 Kontaktformuläret]] § 3 utökas:

- **Mejlet får sammanhanget** när den inloggade får läsa containern: containerns namn och ULID, itemets namn och ULID och sidan användaren kom från. Ett ULID som personen inte får läsa tas bort tyst, så att formuläret inte blir ett sätt att pröva vilka ULID:n som finns.
- **Formuläret har en ruta** när personen får hantera åtkomster till containern: *Let Mimers Support view this container, read-only, for 72 hours*. Rutan är förkryssad nej. Är den kryssad ges åtkomsten när meddelandet skickas, med samma regler som i § 2–6, och mejlet säger att supporten har åtkomst och till när.
- Rutan finns inte för en utloggad person och inte när sammanhanget saknas.

### 10. Supporten avslutar åtkomsten när ärendet är klart

Supportens användare kan lämna containern som vilken mottagare som helst (regel 3, undantaget om att lämna). Rutinen är att lämna när ärendet är besvarat och inte vänta på utgången. Ägaren får då notisen `access.left` som vanligt.

## Öppna frågor

Besvarade 2026-12-02, se § Beslut 2026-12-02.

1. **Tiderna.** 24 timmar, 72 timmar och 7 dagar, med 72 som förval?
2. **`read_only`-kontot.** Får ett konto som är nedgraderat till `read_only` ge supporten åtkomst? Förslaget är ja. Det är just de kontona som oftast har frågor, och en läsåtkomst för supporten ökar inte det kontot kan göra.
3. **Mejl när supporten öppnar.** Räcker notisen i klockan, eller ska den också gå med mejl?
4. **Supporten ber om åtkomst.** Ska supporten kunna skicka en förfrågan som användaren godkänner med ett klick? Förslaget är inte nu. Användaren startar alltid, antingen i formuläret eller på delningssidan.

## Motivering

- **Egen identitet i stället för användarens.** Allt supporten gör syns som supporten i loggarna och i deltagarlistan. Inloggning som användaren hade skrivit supportens handlingar på användaren, gått förbi tvåfaktorn och visat hela kontot med inställningar, agenter, säkerhetssida och betalning.
- **En container och inte kontot.** Frågorna gäller nästan alltid innehållet i en container. Kontoinställningar och betalning syns i supportens egna verktyg, och integritetsärenden har sin egen väg.
- **Delningen i stället för något nytt.** Behörigheten, utgången, återkallelsen, deltagarlistan och loggningen finns redan och är provade. Det nya är formen, vem mottagaren är och de regler som bara gäller supporten.
- **Bara läsning.** En support som kan skriva behöver regler för vem som gjort vad och för ansvaret när något blir fel. Läsning räcker för att svara på hur något fungerar.
- **Sammanhanget i formuläret löser de flesta frågor utan åtkomst.** Med containerns och itemets ULID kan supporten ofta svara direkt, och åtkomsten behövs bara när svaret beror på innehållet.

## Konsekvenser

- `container_access.kind` får värdet `support` i CHECK-villkoret, och tabellen får kolumnen `first_viewed_at TIMESTAMP NULL`, som bara sätts för `kind = support`. Datamodellen skrivs i [[Konton och åtkomst]] § container_access.
- [[ADR-0003 Åtkomstmodell]] får ett tillägg med den femte formen, och § Behörighetsregler i [[Konton och åtkomst]] får en regel 7 om supportåtkomsten.
- [[ADR-0096 Kontaktformuläret]] får ett tillägg om sammanhanget och rutan.
- [[ADR-0104 Säkerhetslöften]] får löftet i § 1, och säkerhetssidan säger att supporten bara ser det användaren har gett den åtkomst till. Säkerhetssidan och `/privacy` är godkänd copy, och de nya meningarna är Tonys att godkänna.
- [[Registerförteckning]] får raden *Supportåtkomst*: vad som behandlas, att grunden är avtalet och användarens egen begäran (art. 6.1 b), och att raden i `container_access` och säkerhetsloggen följer sina vanliga frister.
- **Supportkontot måste finnas i varje miljö** där funktionen ska användas, med tvåfaktor. Saknas `config('support.account')` döljs knappen och rutan.
- **Supportkontot kan inte få vanlig delning** (§ 5). Det gäller också Manjos administratörskonto. Rader som kontot redan har fått som `member`, `managed` eller `guest` rörs inte av bygget, och de ska ses över för hand innan `SUPPORT_ACCOUNT` sätts.
- **Om användaren krypterar sin data själv** ([[Tankar]], krypteringsfrågan) kan supporten inte läsa den, inte ens med åtkomst. Det är avsiktligt.

## Alternativ som valts bort

- **Att logga in som användaren** (impersonation). Det är vanligast i små SaaS-produkter och är lätt att bygga. Det valdes bort av skälen i § Motivering.
- **Åtkomst till hela kontot**, som hos Fortnox. Det ger mer än frågorna kräver, och kontosidorna har ingen läsform för någon annan än kontots egen användare.
- **Gästdelning till en supportadress utan egen form.** Det fungerar delvis redan i dag, men gästen räknas mot delningstaket, kan ges skrivrätt och kan ges utan utgångstid. Inget skiljer den från en vanlig deltagare i loggarna eller i deltagarlistan.
- **Bara skärmbilder.** De räcker för frågor om gränssnittet, och personalen ber om dem i svaret ([[ADR-0096 Kontaktformuläret]] § Konsekvenser). De räcker inte när svaret beror på hur strukturen, fälten eller scheman ser ut.

## Beslut 2026-12-02

Tony samma dag: *"Ja på alla fyra, kör förslagen. Support i det här fallet är manjo admin."*

1. **Tiderna** är 24 timmar, 72 timmar och 7 dagar, med 72 timmar som förval (§ 3).
2. **Ett `read_only`-konto får ge supporten åtkomst** (§ 4). Det är ett undantag från regel 4 i [[Konton och åtkomst]] § Behörighetsregler.
3. **Notisen i klockan räcker.** `support_access.opened` skickas inte med mejl (§ 8).
4. **Supporten kan inte be om åtkomst.** Användaren startar alltid, på delningssidan eller i formuläret.
5. **Supportkontot är Manjos administratörskonto.** Dess ULID sätts i `SUPPORT_ACCOUNT` i de miljöer där funktionen ska användas.
