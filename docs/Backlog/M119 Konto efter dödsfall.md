# M119 · Konto efter dödsfall

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-02. När en användare dör är kontot låst för de efterlevande. Kortet slutar fungera och kontot nedgraderas. Efter 18 månader raderas det med containrarna. Medlemmarna i delade containrar förlorar sin åtkomst. Milstolpen bygger två vägar in: en **betrodd kontakt** som användaren utser i förväg, och ett **dödsboärende** som personalen sköter med `estate:*`. Båda slutar i ägarbyte, läsrätt, kontoexport eller radering. Ingen loggar in som den avlidne.

> **Bygget startar före den juridiska granskningen** (Tony 2026-12-02). Granskningen går parallellt som issue 591, utanför kön. Dess svar kan ändra § 7 och § 8 i ADR:en, villkoren och gallringsfristen, och förs då in som rättelser.

**Ordningen:** en Docs-issue (584), sju implementationsissues (585–590, 608) och granskningen (591). 585 väntar på 584. 586 och 588 väntar på 585. 587 väntar på 586. 589 väntar på 588. 590 väntar på 587 och 589. 608 väntar på 586 och docs-issuen #2041. 591 står utanför kön. Docs-issuen är #2009. Issuerna är skapade i GitHub (#2010–#2015, granskningen #2016, 608 som #2042) och sammanfattade här. GitHub-issuerna är bindande.

## Beslut

[[ADR-0112 Konto efter dödsfall]], antagen 2026-12-02, med Tonys svar i § Beslut 2026-12-02. Taket efter ett bekräftat dödsfall är sex månader. Datamodellen står i [[Konton och åtkomst]] § Konto efter dödsfall.

---

### 584. ADR:en, datamodellen och milstolpen

GitHub #2009. Docs-issue. [[ADR-0112 Konto efter dödsfall]], [[Digitalt arv – underlag]], tillägget i [[ADR-0017 Missbruksvektorer]] § 8, [[Konton och åtkomst]] § Konto efter dödsfall, villkoret i [[Planer och kvoter]] § Kontolivscykel och den här milstolpen. Skrivet på grenen `claude/affectionate-fermi-c5vmbj`.

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

### 585. Dödsboärendet och pausen

GitHub #2010. Tabellerna `estate_case` och `estate_case_event`, kolumnerna `deceased_status`, `deceased_reported_at` och `deceased_confirmed_at` på `account`, och kommandona `estate:open`, `estate:show`, `estate:list` och `estate:note`. Varje kommando kräver `--by`. När ett ärende kopplas till ett konto sätts `deceased_status = 'reported'`. Användaren får då ett mejl om att ett dödsfall har anmälts, med en länk för att avbryta. `EstateCase::pauses($account)` byggs i samma form som `LegalHold::covers()` och ställs av alla jobb som hårdraderar: `DeletesDormantAccounts`, `EnforcesDowngrades`, `TrimItemVersions`, `EmptyTrash`, gallringen av containrar och `DeleteUser`.

**Läs:** [[ADR-0112 Konto efter dödsfall]] § 6, § 7 och § 9, [[Konton och åtkomst]] § Konto efter dödsfall och § legal_hold, [[ADR-0095 Integritetsbegäranden]] § 1–3

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 584 (docs)

**Klart när:**
- [ ] Ett konto med ett anmält dödsfall raderas inte av livscykeln, nedgraderingen eller någon annan hårdradering, och fungerar i övrigt som vanligt
- [ ] Användaren får ett mejl när ärendet kopplas till kontot, och länken i det avbryter anmälan och skriver en händelse
- [ ] Ingen kopia av en handling kan sparas, och `estate:list` visar aldrig namn eller e-postadress
- [ ] Säkerhetsloggen får `account.deceased_reported`

### 586. Bekräftelsen och låsningen

GitHub #2011. `estate:confirm-death` sätter `deceased_status = 'confirmed'`. Sessioner, API-token, passkeys, agentbehörigheter och kalenderflöden återkallas. Inloggning nekas med `auth.account_closed` i webben, API:et, MCP och kalenderflödet. Prenumerationen avslutas utan ny debitering, och notiserna till personen upphör. Medlemmarna läser men skriver inte, enligt regel 4 i § Behörighetsregler, och får ett besked som säger att containern inte längre kan ändras men inte varför. Mejlet vid bekräftelsen har en länk som en levande användare använder för att styrka att hen lever. `estate:revert` sätter tillbaka kontot.

**Läs:** [[ADR-0112 Konto efter dödsfall]] § 9–11, [[Konton och åtkomst]] § Konto efter dödsfall och § Behörighetsregler, [[ADR-0104 Säkerhetslöften]] § `security:revoke-all`

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 585

**Klart när:**
- [ ] Ett bekräftat konto kan inte logga in eller använda en token, en passkey, en agent eller ett kalenderflöde
- [ ] En medlem i en delad container läser men skriver inte, och ägarkontots egna medlemmar likaså
- [ ] Prenumerationen debiteras inte igen
- [ ] `estate:revert` återställer kontot utan att något har raderats
- [ ] Säkerhetsloggen får `account.deceased_confirmed` och `account.deceased_revoked`

### 587. Dödsboets val och taket

GitHub #2012. `estate:verify-authority`, `estate:export`, `estate:transfer`, `estate:delete`, `estate:object` och `estate:close`. Exporten är kontoexporten ([[ADR-0098 Kontoexporten]]), levererad som en engångslänk till `requester_email`. Ägarbytet följer `AcceptOwnershipTransfer`, utan bonus och med `meta.via = 'estate_case'`. En invändning stoppar allt som inte redan är verkställt. Taket: sex månader efter `deceased_confirmed_at`, eller när ärendet stängs, raderas det som är kvar med `DeleteAccount`. Medlemmarna får ett besked tre månader före. Kraven på underlaget är trappade enligt ADR:en § 7.

**Läs:** [[ADR-0112 Konto efter dödsfall]] § 7–9, [[Konton och åtkomst]] § ownership_transfer och § Konto efter dödsfall, [[ADR-0098 Kontoexporten]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 586

**Klart när:**
- [ ] En export eller ett ägarbyte nekas utan `authority_verified_at`, och en radering i förtid nekas utan `death_verified_at`
- [ ] En invändning stoppar export, ägarbyte och radering tills den hävs
- [ ] Ett ägarbyte prövar mottagarens kvot och ger ingen bonus
- [ ] Kontot raderas sex månader efter bekräftelsen, och medlemmarna får beskedet tre månader före
- [ ] Varje steg skriver en händelse i `estate_case_event`

### 588. Att utse en betrodd kontakt

GitHub #2013. Tabellerna `trusted_contact` och `trusted_contact_container`, och ytan på `/settings/security`. Användaren utser högst fem kontakter med omfång, behörighet och väntetid. Inboxen kan aldrig väljas. Kontakten accepterar inbjudan med ett konto med verifierad e-post. Att lägga till eller ändra kräver en nyligen bekräftad inloggning, mejlar användaren och skriver till säkerhetsloggen. `transfer` till mer än en kontakt för samma container nekas med `trusted_contact.transfer_conflict`. Kontakten ser i sina egna inställningar vems kontakt den är.

**Läs:** [[ADR-0112 Konto efter dödsfall]] § 2, [[Konton och åtkomst]] § trusted_contact, [[ADR-0054 Inboxen]] § 2

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** `new` You can name up to five trusted contacts who can take over or view your containers if you can no longer manage them.

**Beror på:** 585

**Klart när:**
- [ ] Högst fem kontakter per konto, och inboxen kan inte väljas
- [ ] En kontakt utan accepterad inbjudan kan ingenting
- [ ] Att lägga till eller ändra en kontakt kräver en nyligen bekräftad inloggning och skickar ett mejl till användaren
- [ ] Två kontakter kan inte båda ha `transfer` till samma container
- [ ] Säkerhetsloggen får `trusted_contact.added` och `trusted_contact.removed`

### 589. Begäran och verkställigheten

GitHub #2014. Tabellen `trusted_contact_request`. Kontakten begär med bekräftad tvåfaktor eller en passkey-session. Användaren får besked direkt, en påminnelse var sjunde dag och en sista ett dygn före `due_at`, och kan neka eller godkänna från mejlet eller inställningarna. Ett jobb verkställer när `due_at` har passerats, om användaren inte har varit aktiv sedan begäran. I så fall går begäran till `awaiting_approval`. `transfer` följer `AcceptOwnershipTransfer` utan bonus. `read` skapar en `container_access`. Räcker inte kvoten blir det `blocked_by_quota`. En invändning i ett dödsboärende stoppar verkställigheten.

**Läs:** [[ADR-0112 Konto efter dödsfall]] § 3–5 och § 8, [[Konton och åtkomst]] § trusted_contact_request, [[ADR-0092 Tvåfaktor som krav för delade containrar]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `new` A trusted contact can request access, and you are told at once and reminded until you answer or the waiting time runs out.

**Beror på:** 588

**Klart när:**
- [ ] En kontakt utan bekräftad tvåfaktor eller passkey-session kan inte begära
- [ ] Användaren får besked, påminnelser var sjunde dag och en sista ett dygn före
- [ ] En begäran verkställs inte om användaren har varit aktiv efter den, utan väntar på ett uttryckligt svar
- [ ] En nekad kontakt kan begära igen tidigast efter 30 dagar
- [ ] Ett ägarbyte som inte ryms i kvoten blir `blocked_by_quota` och kan försökas igen
- [ ] En verkställd begäran skriver `container.transferred` med `meta.via = 'trusted_contact'` i `audit_log` och `trusted_contact.executed` i säkerhetsloggen

### 590. Hjälpen för anhöriga

GitHub #2015. Hjälpcentret får en artikel för anhöriga som går att läsa utan att logga in. Den beskriver vad en betrodd kontakt gör, hur man anmäler ett dödsfall och vilka handlingar som godtas, med exempel från flera länder och domstolsbeslutet som reserv. Kontaktformuläret får ämnet för ett dödsfall. Artikeln om att utse en betrodd kontakt läggs bredvid.

**Läs:** [[ADR-0112 Konto efter dödsfall]] § 7 och § 12, [[ADR-0094 Hjälpcentret]], [[ADR-0096 Kontaktformuläret]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` The help center explains what happens to an account when its owner dies, and how family can reach us.

**Beror på:** 587 och 589

**Klart när:**
- [ ] Artikeln går att läsa utan att logga in
- [ ] Kontaktformuläret har ämnet, och en begäran med det öppnar ett `estate_case`

### 591. Juridisk granskning

GitHub #2016. Ingen agentuppgift, och ingen Build. En jurist med kompetens för Sverige, EU, Storbritannien och USA svarar på [[Digitalt arv – underlag]] § 5. Svaren förs in som ett tillägg i [[ADR-0112 Konto efter dödsfall]], villkorens text för båda vägarna skrivs, [[Registerförteckning]] får de två behandlingarna med rättslig grund och gallringsfrist, och `estate_case` får sin gallringsfrist i [[Konton och åtkomst]]. Kräver svaren ändringar i det som byggts blir de egna issues.

**Användartext:** —

**Klart när:**
- [ ] Varje fråga i underlaget § 5 är besvarad eller uttryckligen lämnad öppen
- [ ] Villkoren, registerförteckningen och gallringsfristen är skrivna

### 608. Väntande ägarbyten dras tillbaka vid bekräftelsen

GitHub #2042. `estate:confirm-death` sätter i samma transaktion varje `ownership_transfer` med `from_account_id` = kontot och `status = 'pending'` till `revoked`, också de som gått ut men står kvar. En senare accept faller då på `transfer.not_pending`. Spärren sitter i bekräftelsen och inte i `AcceptOwnershipTransfer`, eftersom dödsboets ägarbyte (issue 587) och den betrodda kontaktens (issue 589) följer den med det avlidna kontot som avsändare. `audit_log` får `ownership_transfer.revoked` per återkallat byte, med `user_id` NULL och utan att nämna dödsfall. `estate:revert` återställer dem inte. Byten som väntar *till* kontot rörs inte.

**Läs:** [[ADR-0112 Konto efter dödsfall]] § Tillägg 2026-12-02: ägarbyten som väntar

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** —

**Beror på:** 586 och docs-issuen #2041

**Klart när:**
- [ ] En bekräftelse drar tillbaka kontots väntande ägarbyten i samma transaktion, också de som gått ut men står kvar på `pending`
- [ ] En senare accept av ett återkallat byte nekas med `transfer.not_pending`
- [ ] `audit_log` får `ownership_transfer.revoked` per återkallat byte, med `user_id` NULL och utan att nämna dödsfall
- [ ] `estate:revert` återställer inte de återkallade bytena
- [ ] Byten som väntar till kontot rörs inte vid bekräftelsen
