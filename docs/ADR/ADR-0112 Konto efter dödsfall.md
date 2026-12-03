# ADR-0112 Konto efter dödsfall

**Status:** Antagen 2026-12-02 · Byggs i [[M119 Konto efter dödsfall]]; den juridiska granskningen ([[Digitalt arv – underlag]] § 5) går parallellt · Bygger vidare på [[ADR-0045 Radering av konto och person]], [[ADR-0095 Integritetsbegäranden]] (ärenden som sköts med kommandon), [[ADR-0098 Kontoexporten]] och [[ADR-0043 Tre loggar]] (den rättsliga spärren som mönster) · Rör [[ADR-0017 Missbruksvektorer]], [[ADR-0054 Inboxen]], [[ADR-0092 Tvåfaktor som krav för delade containrar]] och [[ADR-0093 Ägarbytets bonus till nya kunder]] · [[ADR-index]]

Tonys fråga 2026-12-02: *"Om en användare avlider är hens konto låst för efterlevande. Vi behöver en funktion och process för att hantera account transfer/lock."* Frågan är inte akut, och förslaget fick mogna. Tony antog det samma dag, med taket i § 9 satt till sex månader (§ Beslut 2026-12-02). Underlaget, med källor, står i [[Digitalt arv – underlag]].

## Kontext

- Ett konto har exakt en användare ([[Konton och åtkomst]] § account). Ingen annan kan logga in i det, och det är meningen.
- När en användare dör händer följande av sig självt, och inget av det är bra ([[Digitalt arv – underlag]] § 4):
  - kortet slutar fungera och kontot nedgraderas,
  - kontot raderas efter 18 månader utan aktivitet, med containrarna,
  - medlemmar i delade containrar förlorar åtkomsten,
  - agenter och kalenderflöden fortsätter att fungera.
- De efterlevande har ingen väg in, och supporten har inget verktyg. I dag finns bara nödlösningen att sätta en `legal_hold`, som pausar raderingen men är avsedd för rättsliga krav.
- Det Mimers förvaltar är ofta just det de efterlevande behöver: husets dokumentation, båtens servicehistorik och kvitton för försäkringar. Det gör frågan större för oss än för en meddelandetjänst.
- Branschen har två mönster ([[Digitalt arv – underlag]] § 1): en kontakt som användaren själv utser i förväg (Bitwarden, Apple, Google, Meta) och ett ärende hos supporten för de anhöriga som inte har utsetts (alla). **Ingen lämnar ut inloggningen**, och ingen låter en anmälan om dödsfall stå oprövad.
- Svensk rätt: dödsbodelägarna förvaltar boet gemensamt, och ett val i inställningarna är inget testamente ([[Digitalt arv – underlag]] § 2).
- **De flesta kunder kommer inte att vara svenska** (Tony 2026-12-02). Arvet följer den avlidnes lag, och Skatteverkets handlingar finns bara för den som var folkbokförd i Sverige. Processen måste fungera utan att personalen kan varje lands arvsrätt ([[Digitalt arv – underlag]] § 3).
- USA (RUFADAA) och Frankrike (artikel 85 i *Loi Informatique et Libertés*) ger redan användarens eget val **i tjänsten** företräde framför testamente och villkor ([[Digitalt arv – underlag]] § 3).

## Beslut

### 1. Två vägar som slutar i befintliga mekanismer

| Väg | För vem | Bevis om dödsfall |
|---|---|---|
| **Betrodd kontakt** (§ 2–5) | Den som användaren själv har utsett | Inget. Väntetiden och användarens möjlighet att neka bär säkerheten. |
| **Dödsboärende** (§ 6–8) | Dödsboet, när ingen har utsetts eller när valet inte räcker | Krävs, och prövas av personalen |

Båda vägarna slutar i något som redan finns: ett **ägarbyte** (`ownership_transfer`), en **läsrätt** (`container_access` med `read`), en **kontoexport** ([[ADR-0098 Kontoexporten]]) eller en **radering** (`DeleteAccount`). Ingen ny form av ägande eller åtkomst införs.

**Ingen loggar in i den avlidnes konto**, och inga inloggningsuppgifter lämnas ut. Ett konto har en användare, också efter döden.

Ordet i gränssnittet avgörs i issuen. Här används *betrodd kontakt* för det som Apple och Meta kallar *Legacy Contact*.

### 2. Användaren utser betrodda kontakter

- Användaren utser **högst fem** betrodda kontakter på `/settings/security`. Varje kontakt anges med en e-postadress.
- **Kontakten måste acceptera.** En inbjudan skickas, och kontakten accepterar med ett Mimers-konto med verifierad e-post. Kontakten är därmed ett konto, inte en adress. Det gör att ingen kan överraskas och att kontakten inte kan vara en adress som ingen läser längre. Mönstret kommer från Bitwarden.
- **För varje kontakt väljer användaren:**
  - **omfånget**: alla containrar kontot äger, eller utvalda containrar. **Inboxen ingår aldrig**, eftersom den är personens egna halvfärdiga anteckningar ([[ADR-0054 Inboxen]] § 2).
  - **vad kontakten får**: `transfer` (ägarskapet flyttas till kontakten) eller `read` (läsrätt till containern).
  - **väntetiden**: 7, 14, 30 eller 60 dagar, med förval 30.
- En container kan ha `transfer` till **högst en** kontakt, eftersom den bara kan ha en ägare. Den kan ha `read` till flera.
- **Att lägga till eller ändra en kontakt** kräver en nyligen bekräftad inloggning, skriver en rad i säkerhetsloggen och skickar ett mejl till användaren. Den som tagit över användarens e-post eller session ska inte i tysthet kunna utse sig själv.
- Användaren kan ta bort en kontakt när som helst, också medan en begäran väntar. Begäran avbryts då.

### 3. Kontakten begär åtkomst

- Kontakten begär från sina egna inställningar. **Kontakten måste ha bekräftad tvåfaktor eller vara inloggad med passkey** när begäran görs, med samma prövning som i [[ADR-0092 Tvåfaktor som krav för delade containrar]]. En begäran som kan ge ägarskapet till ett helt hem ska inte kunna göras med bara ett lösenord.
- Begäran skrivs till säkerhetsloggen hos båda.
- **Användaren får besked direkt** i alla kanaler, och därefter **en påminnelse var sjunde dag och en sista ett dygn före verkställigheten**. Lärdomen från livscykeln gäller: ett enda mejl som hamnar i skräpposten får inte avgöra ([[Planer och kvoter]] § Kontolivscykel).
- Användaren kan **neka** eller **godkänna direkt** med en länk i mejlet eller i inställningarna. Nekar användaren får kontakten veta det, och kan begära igen tidigast efter 30 dagar.

### 4. Aktivitet stoppar den automatiska verkställigheten

**Har användaren varit aktiv efter begäran, verkställs den inte när väntetiden löpt ut.** Aktivitet avgörs med `last_active_at`, samma mått som livscykeln. Begäran står då och väntar på att användaren uttryckligen godkänner eller nekar.

Det här är tillägget till Bitwardens modell. En levande användare som inte läser sin e-post ska inte förlora sitt hem till en kontakt som begär för tidigt. Bara en användare som tystnat helt förlorar containrarna utan att själv ha godkänt.

### 5. Verkställigheten

| Vad | Vad som händer |
|---|---|
| `transfer` | En `ownership_transfer` skapas och accepteras i samma transaktion, med samma regler som `AcceptOwnershipTransfer`: kvoten prövas, förbrukningen flyttas, åtkomsterna följer med och en rad skrivs i `audit_log` med `meta.via = 'trusted_contact'`. **Ingen bonus** enligt [[ADR-0093 Ägarbytets bonus till nya kunder]], eftersom bonusen är en marknadsföringskostnad för sålda containrar. |
| `read` | En `container_access` med `read` och `granted_by_user_id` satt till användaren skapas. |

- **Räcker inte kontaktens kvot** verkställs ingenting, och begäran går till läget `blocked_by_quota` med felkoden `quota.storage_exceeded`. Kontakten kan frigöra utrymme eller uppgradera och försöka igen. Begäran löper inte ut av sig själv i det läget, och containern är skyddad enligt § 9 under tiden.
- **En verkställd `transfer` kan inte ångras.** Ett ägarbyte är ett ägarbyte. Användaren som var tyst och kommer tillbaka får bjudas in av den nya ägaren.
- **En `read` lever bara så länge kontot lever.** Raderas kontot försvinner läsrätten med containern. Gränssnittet säger det när användaren väljer `read`, och kontakten får det i beskedet när rätten ges.
- Den betrodda kontakten **ändrar inte kontots status.** Vägen säger ingenting om att användaren har dött, eftersom den också är till för den som blivit sjuk. Livscykeln fortsätter som vanligt för det som är kvar i kontot.

### 6. Dödsboärendet sköts med kommandon

Ärendet sköts av personalen med kommandon, på samma sätt som integritetsbegärandena ([[ADR-0095 Integritetsbegäranden]] § 1): `estate:*` under `app/Console/Commands/Estate/` med logiken i `app/Actions/Estate/`. Det finns ingen rutt, inget API, ingen vy och inget MCP-verktyg. Varje kommando kräver `--by`.

- Tabellerna är `estate_case` och den append-only tabellen `estate_case_event`. `account_id` och `user_id` är identifierare utan främmande nyckel, som i `legal_hold` och `privacy_request`, så att ärendet överlever den radering som det kan beställa.
- **Ärendet är inte ett integritetsärende.** GDPR gäller inte för avlidna ([[Digitalt arv – underlag]] § 2), och ärendet har andra frister och andra parter. Därför har det en egen tabell och ingen ny typ i `privacy_request`.
- Intaget sker per mejl och, när det finns, via kontaktformuläret med ett eget ämne ([[ADR-0096 Kontaktformuläret]]).

### 7. Underlaget i ärendet

Mimers tolkar inte arvsrätt. **Mimers bestämmer bara vilka handlingar som godtas, och kriterierna är desamma i alla länder.** Exemplen per land står i [[Digitalt arv – underlag]] § 3.

| Vad som ska visas | Vad som godtas |
|---|---|
| **Dödsfallet** | En offentlig handling om dödsfallet, utfärdad av en myndighet i det land där dödsfallet registrerades. I Sverige ett dödsfallsintyg från Skatteverket. |
| **Behörigheten att företräda boet** | En handling **utfärdad eller bestyrkt av en domstol, en notarie eller en myndighet** som namnger den som skriver, eller den som har gett fullmakt, som företrädare för boet eller som arvinge till kontots innehåll. Exempel: det europeiska arvsintyget, *Grant of Probate*, *Letters Testamentary*, *Erbschein*, en svensk bouppteckning med fullmakt från samtliga delägare. |
| **Reservvägen** | Ett domstolsbeslut riktat till Mimers, som namnger den avlidne, kontots e-postadress, mottagaren och vad Mimers ska göra. Det godtas överallt, och det är vad personalen hänvisar till när en handling inte går att bedöma. |
| **Identiteten** | Den som skriver styrker sin identitet med en giltig legitimationshandling. |

- **Språk.** Handlingar på engelska eller svenska godtas som de är. Andra språk kräver en översättning.
- **Äkthet.** Apostille krävs bara när handlingen ger anledning att tvivla, inte som regel.
- **Ingen kopia av en handling sparas.** Ärendet antecknar dokumenttyp, land, utfärdare, datum och vad det visade, på samma sätt som verifieringen i [[ADR-0095 Integritetsbegäranden]] § 2.
- **Flera företrädare.** När handlingen visar att flera personer förvaltar boet gemensamt, som delägarna i ett svenskt dödsbo, krävs att alla står bakom begäran. En av dem kan anmäla dödsfallet och **invända** mot att något verkställs, men kan inte ensam få något utlämnat eller överfört. Är de oense tar Mimers inte ställning, och ärendet väntar med kontot skyddat enligt § 9.

**Kraven är trappade efter vad som begärs:**

| Begäran | Underlag |
|---|---|
| Pausa raderingen (anmält, § 9) | Ingen handling. Att pausa skadar ingen. |
| Låsa kontot (bekräftat, § 9) | Handlingen om dödsfallet och identiteten hos den som skriver |
| Radera kontot i förtid | Handlingen om dödsfallet, och att den som skriver är nära anhörig eller företräder boet |
| Kontoexport eller ägarbyte | Handlingen om dödsfallet **och** behörigheten att företräda boet |

Det är samma trappa som Apple och Google har: det är lättare att stänga ett konto än att få ut innehållet.

### 8. Det dödsboet kan välja

Dödsboet väljer ett eller flera av följande, för hela kontot eller per container:

1. **Kontoexport** till den som företräder boet. Den levereras som en engångslänk till den adress som står i ärendet, inte till den avlidnes adress.
2. **Ägarbyte** av utvalda containrar till ett namngivet Mimers-konto, med samma regler som i § 5.
3. **Radering** med `DeleteAccount`.

En betrodd kontakt som användaren själv har utsett verkställs **före** dödsboets val. Det är den rangordning som RUFADAA och den franska artikel 85 redan har, och den gör att den betrodda kontakten fungerar lika i alla länder, utan någon handling alls. Valet verkställs om dödsboet inte har invänt innan verkställigheten ([[Digitalt arv – underlag]] § 5.1, väntar på juridisk granskning).

### 9. Låsningen i två steg

Det nya fältet är `account.deceased_status`, `NULL` \| `reported` \| `confirmed`, med `deceased_reported_at` och `deceased_confirmed_at`.

| Steg | När | Vad som händer |
|---|---|---|
| **Anmält** | Personalen öppnar ett ärende för kontot | Användaren får ett mejl om att ett dödsfall anmälts, med en länk för att avbryta. **Kontot fungerar som vanligt.** Livscykelns radering och nedgraderingens radering **pausas**, men ingenting annat händer. Pausen är ofarlig för en levande användare och avgörande för en död. |
| **Bekräftat** | Personalen har prövat underlaget för dödsfallet enligt § 7. Behörigheten kan prövas senare. | Sessioner, API-token, passkeys, agentbehörigheter och kalenderflöden återkallas, och inloggning nekas med en ny felkod, förslagsvis `auth.account_closed`. Prenumerationen avslutas utan ny debitering. Notiser till personen upphör. Kontot behandlas som `read_only` gentemot medlemmarna ([[Konton och åtkomst]] § Behörighetsregler, regel 4): **de behåller läsrätten** men kan inte skriva. Väntande ägarbyten från kontot dras tillbaka, se tillägget 2026-12-02. |

- Frågan ställs av `EstateCase::pauses($account)`, med samma form som `LegalHold::covers()`. `DeletesDormantAccounts`, `EnforcesDowngrades` och alla andra jobb som hårdraderar ställer den.
- **Pausen har ett tak.** När ärendet stängs, eller **sex månader** efter bekräftelsen om ingen hört av sig, raderas det som är kvar i kontot med `DeleteAccount`. Medlemmarna i delade containrar får `container.deleted` som vid annan radering, och dessutom ett besked **tre månader innan**, så att de hinner be dödsboet om ett ägarbyte. Datan finns inte kvar för alltid bara för att någon dött.
- **En felaktig bekräftelse kan hävas.** Mejlet vid bekräftelsen har en länk som en levande användare använder för att styrka att hen lever. Personalen prövar det och sätter tillbaka kontot. Sessionerna har då redan återkallats, men ingenting har raderats.

### 10. Missbruk

Två nya vektorer, som läggs till i [[ADR-0017 Missbruksvektorer]]:

| Vektor | Skyddet |
|---|---|
| **Falsk dödsanmälan**, för att låsa ute eller kapa ett konto | En anmälan låser ingenting (§ 9). Användaren får besked direkt. Bara personalen bekräftar, och bara mot ett underlag. Inget lämnas ut utan behörighet enligt § 7. |
| **En betrodd kontakt som begär för tidigt** | Användaren får besked och påminnelser, väntetiden löper, aktivitet stoppar verkställigheten (§ 4), och kontakten måste ha tvåfaktor (§ 3). |
| **En kapad session som utser en kontakt** | Nyligen bekräftad inloggning, mejl till användaren och säkerhetslogg (§ 2). Väntetiden ger användaren minst sju dagar att upptäcka det. |

### 11. Loggarna

- **Säkerhetsloggen** får `trusted_contact.added`, `trusted_contact.removed`, `trusted_contact.requested`, `trusted_contact.rejected`, `trusted_contact.executed`, `account.deceased_reported`, `account.deceased_confirmed` och `account.deceased_revoked`.
- **`audit_log`** får `container.transferred` som vid andra ägarbyten, med `meta.via` satt till `trusted_contact` eller `estate_case`. Loggen läses av hela ägarkontot, så den säger aldrig *dödsfall*. Ett ägarbyte är vad det är.
- **Ärendet** skriver inget till `audit_log` eller `security_log` utöver det ovan, och mätningen läser inte `estate_case`.

### 12. Villkoren och registerförteckningen

- Villkoren beskriver båda vägarna, att valet av betrodd kontakt är en instruktion till Mimers och inte ett testamente, och vad som händer med avtalet vid dödsfallet. **Texten skrivs efter den juridiska granskningen.**
- [[Registerförteckning]] får två nya behandlingar: betrodda kontakter (avtal) och dödsboärenden (berättigat intresse eller rättslig förpliktelse, avgörs i granskningen). Varje behandling får en egen gallringsfrist.
- Hjälpcentret får en artikel för anhöriga, som går att nå **utan att logga in** ([[ADR-0094 Hjälpcentret]]).

## Motivering

- **Två vägar, för att ingen av dem räcker ensam.** Den betrodda kontakten är snabb, kräver inget bevis och fungerar också vid sjukdom, men den täcker bara dem som har förberett sig. Dödsboärendet täcker alla, men är långsamt och kräver underlag. Alla stora tjänster har båda.
- **Befintliga mekanismer i slutet.** Ägarbyte, läsrätt, export och radering är redan byggda och testade, och har redan sina regler för kvoter, loggar och notiser. Det nya är vägen fram till dem, inte vad som händer när man kommer fram.
- **Pausen före låsningen.** Att pausa raderingen kostar en levande användare ingenting. Att låsa ute en levande användare kostar mycket. Därför pausar anmälan och bara bekräftelsen låser.
- **Aktiviteten som spärr.** Den gör att den betrodda kontakten kan ha en kort väntetid utan att bli farlig.
- **Medlemmarnas läsrätt.** I delade containrar finns ofta just de efterlevande. Att de förlorar sitt eget innehåll på grund av ett dödsfall som de inte kunnat påverka är det värsta utfallet, och det är vad som händer i dag.

## Konsekvenser

- Nya tabeller: `trusted_contact`, `trusted_contact_request`, `estate_case` och `estate_case_event`. Nya kolumner på `account`: `deceased_status`, `deceased_reported_at` och `deceased_confirmed_at`. Detaljerna skrivs i [[Konton och åtkomst]] när ADR:en är antagen.
- `DeletesDormantAccounts`, `EnforcesDowngrades` och de andra jobben som hårdraderar får ytterligare en fråga, `EstateCase::pauses()`.
- Nya notiser för kontakternas inbjudan, begäran, påminnelser, besked och verkställighet, och för medlemmarnas besked inför radering ([[Notiser]]).
- Inloggningen, API:et, MCP-servern och kalenderflödena nekar ett bekräftat konto.
- En egen milstolpe, med `risk_class: elevated` för allt utom hjälpartikeln. Arbetet rör autentisering, behörighet, ägande och radering.
- Den juridiska granskningen går parallellt med bygget (se § Beslut 2026-12-02).
- Till dess att låsningen är byggd gäller nödlösningen: personalen sätter en `legal_hold` med ärendet som skäl.

## Alternativ som valts bort

- **Lämna ut inloggningen eller låta en kontakt ta över kontot**, som Bitwardens *Takeover*. Det bryter regeln att ett konto har en användare, gör säkerhetsloggen meningslös och ger kontakten den avlidnes agenter, token och e-post. Det går inte heller att ångra.
- **En minnesprofil**, som Meta. Mimers har ingen offentlig profil att minnas, och det de efterlevande behöver är innehållet, inte en sida.
- **Bara inaktivitet**, som Googles *Inactive Account Manager*. Det kräver ingen anmälan och inga bevis, men även den kortaste perioden är månader, och livscykeln raderar redan efter 18. Det hjälper inte heller den som inte har förberett sig.
- **En åtkomstnyckel**, som Apple. Den skyddar mot en kontakt som begär utan att användaren velat det, men en nyckel som tappas bort går inte att ersätta, och Apple har ingen annan väg än supporten för den som tappat den. Väntetiden, beskeden och aktivitetsspärren ger samma skydd utan nyckeln.
- **Dödsboärendet som en ny typ i `privacy_request`.** Det hade återanvänt tabellen, men integritetsärenden har en frist på en månad enligt art. 12.3, en gallring på tre år och en part som är den registrerade själv. Ett dödsboärende har ingen av de tre.
- **En lista över godkända handlingar per land.** Den skulle bli lång, fel och föråldrad, och personalen hade ändå behövt bedöma det som inte står på den. Kriteriet *utfärdad eller bestyrkt av en domstol, en notarie eller en myndighet* med domstolsbeslutet som reserv fungerar överallt.
- **Bara svenska handlingar.** Det hade stängt ute de flesta kunderna.
- **Verifiera dödsfallet mot SPAR.** Det kräver personnummer, som Mimers inte lagrar, och ett avtal med SPAR. Det kan prövas om ärendena blir många.
- **En enskild delägares begäran räcker.** Det strider mot att boet förvaltas gemensamt och gör Mimers till part i en arvstvist.

## Beslut 2026-12-02

Tony svarade på de öppna frågorna 2026-12-02: *"Sätt 6 månader på #5 utöver det kör på förslagen."*

1. **Den betrodda kontakten ingår i alla planer.**
2. **Ingen kvotfrist vid ett arv.** En mottagare prövas mot sin egen plan, som vid andra ägarbyten utan bonus. Det öppnar ingen ny väg till gratis Pro.
3. **Beskedet till medlemmarna** säger att containern inte längre kan ändras, inte att ägaren har dött. Medlemmarna är inte alltid anhöriga.
4. **Återbetalning** av prenumerationens outnyttjade tid görs till dödsboet om boet begär det.
5. **Väntetiderna** är 7, 14, 30 och 60 dagar med förval 30. **Taket efter bekräftelsen är sex månader**, inte tolv. Medlemmarnas besked tre månader före raderingen står kvar.
6. **Granskningen täcker Sverige, EU, Storbritannien och USA.**
7. **Gallringsfristen** för dödsboärendet sätts efter granskningen. Till dess gallras inga ärenden.

**Bygget väntar inte på den juridiska granskningen** (Tony 2026-12-02, när issuerna skapades). Granskningen går parallellt som issue 591 i [[M119 Konto efter dödsfall]]. Svar som ändrar § 7, § 8, villkoren eller gallringsfristen förs in som ett tillägg här och rättas i koden med egna issues. Fram till att låsningen är byggd gäller nödlösningen: personalen sätter en `legal_hold` med ärendet som skäl.

## Tillägg 2026-12-02: ägarbyten som väntar

Granskningen av PR #2021 (issue 586) fann att ett ägarbyte som den avlidne erbjöd före bekräftelsen står kvar som `pending` och fortfarande kan accepteras efter `estate:confirm-death`. Då lämnar en container ett konto som är låst för de efterlevande, utan att dödsboet valt det. `AcceptOwnershipTransfer::handle()` prövar att bytet inte gått ut, att *mottagarkontot* inte är `read_only` eller `closed`, avsändarens rättsliga spärr (`LegalHold::covers`) och tvåfaktorkravet, men inte avsändarens `deceased_status`. `ConfirmDeath` återkallar sessioner, token, passkeys, agentbehörigheter och kalenderflöden, men rör inte `ownership_transfer`.

**Utformat av Claude:**

- **Bekräftelsen drar tillbaka kontots väntande ägarbyten.** I samma transaktion som `estate:confirm-death` sätter `deceased_status = 'confirmed'` blir varje `ownership_transfer` med `from_account_id` = kontot och `status = 'pending'` satt till `revoked`. Det gäller också de som gått ut men står kvar på `pending`. En senare accept faller då på `transfer.not_pending`, som för ett byte som avsändaren själv dragit tillbaka.
- **Spärren sitter i bekräftelsen, inte i `AcceptOwnershipTransfer`.** Dödsboets ägarbyte (`estate:transfer`, issue 587) och den betrodda kontaktens (issue 589) följer `AcceptOwnershipTransfer` med det avlidna kontot som avsändare. En spärr på avsändarens `deceased_status` där skulle neka just de vägar ADR:en bygger.
- **`audit_log` får `ownership_transfer.revoked`** per återkallat byte, som när avsändaren drar tillbaka själv, med `user_id` NULL eftersom handläggaren inte är en användare. Raden säger aldrig *dödsfall* (§ 11).
- **`estate:revert` återställer dem inte.** Ett återkallat byte är återkallat. Användaren som lever erbjuder bytet igen.
- **Byten som väntar *till* kontot rörs inte.** Ingen kan logga in och acceptera dem, och avsändaren kan dra tillbaka dem eller låta dem gå ut.

*Byggs som issue 608 (#2042) i [[M119 Konto efter dödsfall]].*
