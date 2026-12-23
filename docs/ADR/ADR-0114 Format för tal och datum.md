# ADR-0114 Format för tal och datum

**Status:** Antagen 2026-12-02 · Byggs i [[M122 Format för tal och datum]] · Ändrar en mening i [[ADR-0034 Engelska vid lansering]] och en rad i [[ADR-0016 Kostnadsregistrering]] · Rör [[ADR-0085 Profilen bär personkontot]], [[ADR-0087 MCP-server för agenter]] och [[ADR-0102 Transaktioner på items]] · Kompletterad av [[ADR-0134 Ordningen i listor och bokstäverna i sökningen]] · [[ADR-index]]

Tonys fynd 2026-12-02: *"Under 'Finances' visas summor som 'SEK 33,100.00' men de måste anges som 33100.00 eller 33100,00. Antingen följer vi browserns inställningar … eller så låter vi användaren välja hur kostnad ska registreras under sin profil precis som 'metric/imperial'. Detsamma gäller datum."* Samma dag: *"vi ska inte tvinga användaren att ange ett datum, anges inget sätter vi dagens per automatik. Vi ska inte heller tvinga en description."*

Tony bad samma dag om förslaget och issuerna och antog det med svar på de fyra öppna frågorna (§ Beslut 2026-12-02).

## Kontext

- **Talens form är hårdkodad till engelska.** `TransactionDonut.vue`, `TransactionTimeChart.vue` och `ItemCostSection.vue` formaterar med `Intl.NumberFormat('en', …)`. [[ADR-0034 Engelska vid lansering]] motiverar det med att *"talets form följer samma språk som orden gör"*, och eftersom engelska är det enda språket får alla `SEK 33,100.00`.
- **Datumen formateras med språket.** `formatLocaleDate()` i `useRelativeDate.js` anropar `toLocaleDateString(locale)` med den delade proppen `locale`, som `SetLocale` sätter till `en` för alla. `en` utan region ger amerikansk ordning, så den 2 december 2026 visas som `12/2/2026`.
- **Inmatningen är redan halvvägs.** `MinorUnits` tar emot både punkt och komma som decimaltecken men inga tusentalsavgränsare (`/^-?\d+(?:[.,]\d+)?$/`). `33100,00` fungerar alltså, men inte `33 100,00` eller `33,100.00`. Beloppet som förifylls vid redigering har alltid punkt.
- **Datumfältet är webbläsarens eget.** `<input type="date">` visar datumet efter webbläsarens inställning och skickar alltid `Y-m-d`.
- **Profilen har redan ett språkval som inte gör något.** Profilen visar *Language* med `sv_SE` och `en_GB`, men bara `lang/en/` finns. En svensk som väljer svenska för att få svenska format får ingen skillnad.
- **Datum och beskrivning är obligatoriska.** [[ADR-0016 Kostnadsregistrering]]: *"Datum, belopp, valuta och beskrivning är obligatoriska."* `StoreItemTransactionRequest`, `transactions_create` och den avvecklade `costs_create` kräver båda fälten, och `item_transaction.description` är `NOT NULL`.

## Beslut

### 1. Formatet är en egen inställning, skild från språket

Tal och datum formateras efter användarens **format** och inte efter gränssnittets språk. Formatet är en BCP 47-tagg med region, till exempel `sv-SE`, `en-US`, `en-GB` och `de-DE`. Det lagras i den nya kolumnen `user.format_locale VARCHAR(10) NULL`.

Kontot får ingen motsvarande kolumn. Formatet är personens, inte kontots, precis som enhetssystemet sedan [[ADR-0085 Profilen bär personkontot]].

### 2. Förvalet är webbläsaren

`NULL` betyder *följ webbläsaren*. Webben läser då `navigator.language` och tar:

1. taggen själv, om den finns i listan över format (§ 3),
2. annars det första formatet i listan med samma språk, så att `sv` blir `sv-SE` och `en` blir `en-US`,
3. annars `en-US`, som är vad `Intl` ger för `en`.

Ingen användare behöver öppna profilen för att få sina egna format. Den som vill ha något annat än webbläsaren, till exempel en svensk med en engelsk webbläsare, väljer i profilen.

### 3. Profilen får fältet *Number and date format*

Fältet står bredvid *Unit system*. Första valet är *Same as browser (sv-SE)*, med den tagg webbläsaren faktiskt gav, och det sparar `NULL`. Därefter kommer listan över format. Varje rad visar ett exempel, så att användaren ser formatet och inte behöver känna igen en kod:

| Val | Exempel |
|---|---|
| Sweden | `33 100,00` · `2026-12-02` · `14:05` |
| United States | `33,100.00` · `12/2/2026` · `02:05 PM` |
| United Kingdom | `33,100.00` · `02/12/2026` · `14:05` |
| Germany | `33.100,00` · `2.12.2026` · `14:05` |

Exemplen räknas fram med `Intl` och skrivs inte in för hand. Listan står i `config('formats.locales')` och valideras med `Rule::in()`. Förslaget till lista är `en-US`, `en-GB`, `sv-SE`, `nb-NO`, `da-DK`, `fi-FI`, `de-DE`, `nl-NL`, `fr-FR` och `es-ES`, i den ordningen. Att lägga till ett format är en rad i konfigurationen.

### 4. Siffror följer formatet, ord följer språket

Formatet styr allt som är siffror: belopp, antal, styckpris, tal i egna fält, numeriska datum och klockslag. Klockslaget skrivs med 12 eller 24 timmar efter formatet, så `sv-SE` ger `14:05` och `en-US` ger `02:05 PM` (Tonys fynd 2026-12-02 om *Container details*). Allt som är ord följer gränssnittets språk: månadsnamn, veckodagar och relativa datum som *in 3 days*. Diagrammets månadsetikett (`Dec 26`) är alltså fortfarande engelsk.

Utan den regeln skulle en svensk få *dec. 26* i ett i övrigt engelskt gränssnitt.

Valutans tecken och plats följer formatet, som `Intl` ger dem: `33 100,00 kr` för `sv-SE`, `SEK 33,100.00` för `en-US` och `33.100,00 SEK` för `de-DE`. En utländsk valuta får det tecken formatet har för den, till exempel `33 100,00 US$` för `sv-SE`.

### 5. All formatering går genom en modul i webben

Webben får en modul, förslagsvis `resources/js/composables/useFormat.js`, som är den enda som skapar `Intl.NumberFormat` och `Intl.DateTimeFormat` för siffror. Den läser användarens format ur den delade proppen `formatLocale` och tillämpar § 2 när proppen är `NULL`. `formatAmount()`, `formatSignedAmount()`, `formatLocaleDate()` och fältens talformatering anropar modulen. Ingen komponent skriver `'en'` för ett tal eller ett numeriskt datum.

### 6. Beloppsfältet läser formatet

I webben tolkas beloppsfältet efter användarens format innan det skickas:

- Mellanslag, hårda mellanslag och smala hårda mellanslag tas alltid bort.
- Formatets tusentalsavgränsare tas bort, men bara där den står före exakt tre siffror. Står den någon annanstans är beloppet ogiltigt, och fältet visar det felet som `cost.amount_invalid` redan har.
- Formatets decimaltecken blir en punkt. Det andra tecknet av punkt och komma godtas också som decimaltecken, om det inte är formatets tusentalsavgränsare.

För `sv-SE` betyder `33 100,00`, `33100,00` och `33100.00` samma sak. För `en-US` betyder `33,100.00` och `33100.00` samma sak, medan `33100,00` är ogiltigt, eftersom kommat är en tusentalsavgränsare som inte står före tre siffror.

Beloppet som förifylls vid redigering visas i användarens format, utan tusentalsavgränsare.

**REST och MCP ändras inte.** De tar fortfarande emot punkt eller komma som decimaltecken och inga tusentalsavgränsare, enligt `MinorUnits`. En agent eller ett skript har inget format, och en tolkning som beror på vem som anropar vore ett fel som syns först i någon annans data.

### 7. Datumfältet förblir webbläsarens

`<input type="date">` står kvar. Det visar datumet efter webbläsarens inställning och inte efter användarens format. Glappet märks bara hos den som valt ett annat format än webbläsarens, och en egen datumväljare kostar mer än glappet.

### 8. Datum och beskrivning är frivilliga

- **`incurred_on` får utelämnas** när en transaktion skapas, i webben, i REST och i MCP (`transactions_create` och `costs_create`). Servern sätter då dagens datum i användarens tidszon, alltså `User::today()`. Kolumnen förblir `NOT NULL`. Vid ändring kan datumet bytas men inte tömmas.
- **`description` får utelämnas, vara `null` eller vara tom.** Den lagras som `NULL` efter trimning. Kolumnen blir `VARCHAR(255) NULL`.
- **Där beskrivningen saknas visas ingenting i dess ställe**, varken motparten, ett streck eller transaktionens typ. Raden visar sina övriga fält som vanligt. Det gäller itemets *Costs*, containerns *Finances*, kontots `/finances` och PDF-pärmen (§ Beslut 2026-12-02, punkt 3).
- Skapaformuläret visar *Today if left empty* under datumfältet.

### 9. PDF-pärmen följer formatet när det är valt

Pärmen ([[ADR-0091 PDF-pärmen]]) skrivs på servern, som inte ser webbläsaren. När `format_locale` är satt formaterar pärmen belopp och datum efter det, med PHP:s `NumberFormatter` och `IntlDateFormatter`. När det är `NULL` står pärmen kvar på dagens former, `2026-12-02` och `33100.00 SEK`, som inte går att läsa fel i något land.

## Motivering

**En inställning med webbläsaren som förval, inte det ena eller det andra.** Webbläsaren ensam räcker inte. Många svenskar har en engelsk webbläsare och vill ändå skriva `33 100,00`, och servern ser inte webbläsaren när den skriver pärmen. En inställning ensam räcker inte heller, eftersom den kräver att varje ny användare hittar den. Med webbläsaren som förval och profilen som undantag får de flesta rätt från början, och resten kan ändra det.

**Formatet är skilt från språket.** Meningen i ADR-0034 om att talets form följer språket stämde så länge språket var det enda användaren kunde välja. Men engelska talas med fem olika talformer, och en svensk som läser engelska skriver fortfarande belopp på svenska. Att koppla formatet till språket skulle låsa alla till amerikanska tal tills Mimers levererar ett andra språk.

**Beloppsfältet blir strängare än i dag, men bara på ett sätt.** Ett tvetydigt belopp som `1,234` betyder 1234 för en amerikan och 1,234 för en svensk. I dag läser servern det som 1,234 oavsett vem som skriver. Med formatet läses det rätt för båda. Det som blir ogiltigt är bara ett belopp där tusentalsavgränsaren står fel, och då är ett felmeddelande bättre än en tyst feltolkning.

**Datumet blir dagens, inte tomt.** Nästan alla kostnader registreras samma dag som de uppstår eller strax efter. Ett tomt datum skulle göra varje rapport per period ofullständig, medan dagens datum i de flesta fall är rätt och går att ändra.

**Beskrivningen är frivillig därför att motparten och beloppet ofta räcker.** *Volvo Penta, 4 200 kr* säger det som behövs. Att tvinga fram *service* i ett eget fält är friktion som får folk att låta bli att registrera.

## Konsekvenser

- **`user.format_locale VARCHAR(10) NULL`** i [[Konton och åtkomst]] § user, med en egen rad bredvid `locale, timezone, unit_system`.
- **`item_transaction.description` blir `VARCHAR(255) NULL`** i [[Items och organisation]] § cost_entry. `incurred_on` förblir `DATE NOT NULL`, med en not om att servern sätter dagens datum.
- **[[ADR-0034 Engelska vid lansering]] får ett tillägg**: talets och datumets form följer formatet, inte språket.
- **[[ADR-0016 Kostnadsregistrering]] får ett tillägg**: bara belopp och valuta är obligatoriska, och valutan har redan ett förval.
- **[[ADR-0085 Profilen bär personkontot]] får ett tillägg** om fältet *Number and date format* och att det inte har något konto som reserv.
- **MCP-verktygen ändrar beskrivning** men inte namn: `incurred_on` och `description` blir valfria i `transactions_create` och `costs_create`. Ändringen lägger bara till, så den behöver ingen avveckling ([[ADR-0087 MCP-server för agenter]] § Riktning 15). REST-svaret kan ha `description: null`.
- **Exporten** ([[ADR-0098 Kontoexporten]]) kan få `null` i `description`. Formatet för export ändras inte, eftersom exporten är maskinläsbar.
- **Språkvalet i profilen står kvar.** Svenska kommer, och då är det valet som byter språk medan formatet står för sig (§ Beslut 2026-12-02, punkt 4).

## Öppna frågor

Inga. De fyra frågorna besvarades 2026-12-02, se nedan.

## Beslut 2026-12-02

Tonys svar på de fyra öppna frågorna:

1. **Ska *Same as browser* finnas, eller ska webbläsarens format sparas vid registreringen?** *"Ja om inget annat är valt i settings."* Webbläsaren gäller så länge användaren inte har valt ett format i profilen. *Same as browser* finns och sparar `NULL`, som i § 2 och § 3.
2. **Är listan i § 3 rätt?** Ja, de tio formaten.
3. **Vad visas när beskrivningen saknas?** *"Inget."* Varken motparten, ett streck eller typen, se § 8.
4. **Ska språkvalet i profilen tas bort?** *"Nej, svenska kommer."* Valet står kvar.

## Alternativ

**Bara webbläsaren.** Valdes bort. Den slår fel för den som har en webbläsare på ett annat språk än sina siffror, och servern ser den inte.

**Bara en inställning, förvald till `en-US` eller `sv-SE`.** Valdes bort. Varje användare utanför förvalets land får fel tal tills den hittar profilen.

**Formatet följer språket, och språket blir valbart.** Det var ADR-0034:s antagande. Valdes bort därför att det kräver ett andra språk innan någon får sina egna tal, och därför att engelska har flera talformer.

**Tolka beloppet på servern efter användarens format.** Valdes bort. Samma anrop skulle betyda olika belopp beroende på vem som gör det, och REST och MCP används av skript och agenter som inte har något format.

**En egen datumväljare som följer formatet.** Valdes bort tills vidare. Den är ett eget gränssnittsprojekt med tillgänglighet, tangentbord och mobil, och glappet den stänger är litet.
