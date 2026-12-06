# ADR-0104 Säkerhetslöften

**Status:** Antagen 2026-11-29 · Ändrar [[ADR-0015 Backup]] och [[ADR-0096 Kontaktformuläret]] · Kompletterad 2026-11-30 (§ 6, § 7, § 13) · [[ADR-index]]

Tonys beslut 2026-11-29, efter elva säkerhetsfrågor från en potentiell kund som ska dokumentera sin IT-miljö i Mimers och koppla Claude via MCP.

## Kontext

Kunden ställde 2026-11-28 elva frågor som `/privacy`, `/terms` och `/subprocessors` inte besvarar:

1. Kryptering i vila.
2. Backuper.
3. Vem som kan läsa uppgifterna.
4. Tvåfaktor.
5. Sessioner och nycklar.
6. AI.
7. Granskning och rapportering av sårbarheter.
8. Intrång.
9. Rättningstider.
10. Nedläggning och försäljning.
11. Underbiträden och biträdesavtal.

Flera av svaren fanns bara internt eller inte alls. Policyn hänvisar till ett biträdesavtal som inte finns, och filkopian i backupen gallras aldrig. Det här är löftena vi kan hålla i dag, eller efter issue 539–544, utan att produkten ändras.

## Beslut

### 1. Rapporter om sårbarheter

`/.well-known/security.txt` enligt RFC 9116, genererad av en rutt med `Expires` sex månader fram, så att filen aldrig går ut.

Rapporter tas emot via kontaktformuläret med en elfte kategori, `security` (*Security & Vulnerabilities*), före `other`. `/contact?category=security` förväljer den.

Ingen extern penetrationstest görs nu. Frågan står kvar i [[Tankar]].

### 2. Aktiva sessioner

`/settings/security` visar användarens webbsessioner ur tabellen `sessions`, med *Delete* på alla utom den aktuella. Sessions-id:t lämnar aldrig servern, och raden identifieras med sin SHA-256. Raderingen skrivs i säkerhetsloggen som `auth.session_revoked`.

### 3. Rättningstider

Kritiska sårbarheter rättas inom 72 timmar och höga inom 7 dagar från att de blir kända för oss.

Dependabot (som finns sedan issue 1117) och `audit.yml` (issue 1046) letar varje dag i stället för varje vecka, så att en sårbarhet syns samma dag som den blir känd.

### 4. Backupernas lagringstid

Data som raderats för gott finns kvar i backuper i högst 12 månader. Databasdumparna håller det redan.

Filsynken flyttar en fil som försvunnit i produktion till `raderade/<datum>/` bredvid spegeln (`rsync --delete --backup --backup-dir`), och katalogerna gallras efter 365 dagar.

**Ändrar [[ADR-0015 Backup]] § Motivering:** förbudet mot `--delete` gäller fortfarande en radering som når backupen direkt. `--backup-dir` flyttar i stället för att radera, så skyddet står kvar.

### 5. Besked vid intrång

Kunden meddelas inom 24 timmar från att ett intrång som rör kundens uppgifter är bekräftat, med det vi då vet. IMY anmäls enligt art. 33.

Incidentplanen (vem som gör vad, rotation av `APP_KEY`, ogiltigförklarade sessioner och tokens) står kvar som en öppen fråga i [[Tankar]] och besvaras av § 12.

### 6. Biträdesavtalet och underbiträdena

Ett biträdesavtal enligt art. 28 på `/dpa`, som gäller genom villkoren utan underskrift (art. 28.3 tillåter det). Inleeds avtal är förlaga för strukturen.

Nya eller utbytta underbiträden meddelas med mejl till kontots ägare och på `/subprocessors` minst 30 dagar i förväg. Kunden kan invända och, om det inte löser sig, säga upp med återbetalning.

Utskicket är kommandot `owners:notify` (issue 546), som också bär besked vid intrång, nedläggning och försäljning.

Flytten från Inleeds delade hosting till en egen VPS hos Inleed är inget byte av underbiträde och meddelas inte enligt § 6 (Tony 2026-11-29).

*Behandlingens varaktighet.* Behandlingen pågår tills uppgifterna raderats: innehåll kunden raderar ligger i papperskorgen i upp till 30 dagar, kontoradering följer [[ADR-0045 Radering av konto och person]], backuperna gallras inom 12 månader (§ 4) och raderingar tillämpas igen när en backup läses tillbaka.

*Säkerhetsåtgärderna.* Biträdesavtalets säkerhetsåtgärder är `/security` i den version sidans datum anger. Sidan ingår i avtalet. Den får ändras, men inte så att den samlade skyddsnivån sänks. Väsentliga ändringar meddelas i ändringsloggen `/changelog` ([[ADR-0106 Ändringsloggen]]), och tidigare versioner lämnas ut på begäran. Arkivet är git-historiken för `lang/en/pages/security.md`. En fryst bilaga per kund valdes bort som för tungrodd för ett avtal som ingås genom villkoren.

*Revision.* Rutinrevision sker i första hand genom dokumentation. En rutinrevision på plats görs högst en gång per år, med minst 30 dagars varsel, under sekretess och på kundens skäliga bekostnad. Taket begränsar inte ytterligare revisioner som krävs enligt lag eller av en tillsynsmyndighet, eller som föranleds av en bekräftad incident eller rimliga tecken på väsentlig bristande efterlevnad.

*Ansvar.* Villkorens ansvarsbegränsning inskränker inte ansvar eller rättigheter enligt dataskyddsförordningen som inte kan avtalas bort, särskilt art. 82.

### 7. AI och analys

Kundernas innehåll används inte för att träna AI-modeller, varken av oss eller av någon vi lämnar det till. Det analyseras inte för reklam, profilering eller försäljning.

AI-löftet i första stycket gäller Mimers egen behandling och de underbiträden vi anlitar. Mimers anlitar inte agentens leverantör som underbiträde för en anslutning som kunden själv gör. Kunden väljer och godkänner leverantören.

Mimers behandling fram till och med utlämnandet till agenten omfattas av biträdesavtalet: att godkänna anslutningen (OAuth), upprätthålla agentens behörigheter, lämna ut data till agenten på kundens instruktion och logga dess åtkomst. Leverantörens fortsatta behandling, inklusive var den sker och eventuell träning, regleras av kundens avtal med leverantören.

Om utlämnandet till en leverantör utanför EU/EES är en tredjelandsöverföring som Mimers ansvarar för är **inte avgjort**. Det kräver en juridisk bedömning (#1913), och ADR:en tar inte ställning.

### 8. Nedläggning

Vid nedläggning stänger vi för nya registreringar och abonnemang och stänger av förnyelserna. Tjänsten lever tills det sista betalda abonnemanget löpt ut, alltså i högst 12 månader.

Om vi tvingas stänga tidigare av yttre omständigheter får kunderna minst 90 dagar att exportera. Återbetalning sker enligt villkoren.

### 9. Försäljning

Vi meddelar kunderna när en försäljning har genomförts, inte före. Uppgifterna följer med till köparen, som tar över policyns skyldigheter. Vad köparen gör med tjänsten och planerna efter det kan vi inte ansvara för.

### 10. Mejl vid inloggning från en ny enhet

En lyckad inloggning från en kombination av enhetsnamn och IP-grupp som kontot inte använt de senaste 12 månaderna ger mejlet *New sign-in to Mimers*. Det går inte att stänga av.

Det rättar också påståendet i [[ADR-0087 MCP-server för agenter]] om ett sådant mejl, som inte fanns.

### 11. Säkerhetssidan

`/security` samlar svaren: kryptering och vem som har nycklarna, drift och backuper, vem som har åtkomst (hos Manjo bara systemadministratören, hos Inleed de tekniker som driftar systemet under Inleeds biträdesavtal), kontot, AI, rättningstider, rapportering av sårbarheter med kvittens inom 3 arbetsdagar och skydd för den som testar i god tro men ingen bounty, incidenter och underbiträden.

Att innehållet inte är krypterat på applikationsnivå och att ingen extern penetrationstest gjorts står rakt ut. `security.txt` pekar på sidan med `Policy`.

### 12. Incidentplanen

`docs/Deploy/Incidentplan.md` och kommandot `security:revoke-all`, som gör alla sessioner, Sanctum-token och OAuth-token ogiltiga på en gång. Beskedet till kunderna går med `owners:notify incident`.

### 13. Delade containrar

Mimers tar inte ställning till vem som är personuppgiftsansvarig för uppgifterna i en delad container. Det avgörs av vem som faktiskt bestämmer ändamål och medel – en medlem, containerägaren eller båda gemensamt.

För containern som resurs – åtkomst, lagring, kvot, gallring och radering – följer Mimers instruktionerna från kontot som äger containern, under förutsättning att det har rätt att lämna dem för den aktuella behandlingen.

En medlem som lägger in uppgifter i någon annans container gör det på containerns villkor. När medlemmens konto raderas eller åtkomsten upphör ligger innehållet kvar i containern, utan koppling till kontot ([[ADR-0045 Radering av konto och person]] § Beslut 2 och 3).

Bakgrund: granskaren i #1910 påpekade att ägarskap inte i sig avgör personuppgiftsansvaret. En regel om att ägarens instruktioner alltid gäller allt innehåll valdes bort som för kategorisk.

## Motivering

Varje punkt är något vi kan hålla i dag, eller efter issue 539–544, utan att produkten ändras.

Kryptering på fältnivå eller ände-till-ände valdes bort här, eftersom det slår ut sökning, MCP och export. Den frågan står kvar i [[Tankar]] § Hur skyddar vi användarens information när vi blir hackade?

## Alternativ

`DB_SSLMODE=require`, som [[Tankar]] föreslog. Valdes bort. Inställningen läses bara av anslutningen `pgsql` i `config/database.php` och gör ingenting för MariaDB. Motsvarigheten `MYSQL_ATTR_SSL_CA` tillför inget när databasen ligger på samma maskin, och det kommer den att göra på den egna VPS:en hos Inleed i produktion (Tony 2026-11-29).

Passkeys beslutas i ADR-0105.

## Konsekvenser

- Issue 539–548.
- Issue 558.
- Texterna i issue 543 får inte rullas ut till produktion innan issue 541 är installerad på VPS:en.

## Tillägg 2026-12-06: känd webbläsare och Kom ihåg mig

Regeln i § 10 ersätts av [[ADR-0116 Känd webbläsare och Kom ihåg mig]] § 3: en inloggning är känd när webbläsaren bär kakan `mimers_device` och kontot loggat in från den de senaste 12 månaderna. Saknas kakan gäller den gamla regeln — samma enhetsnamn **och** samma IP-grupp — som reserv.

§ 2 utökas med att en borttagen session också byter remember-token, så att en ihågkommen webbläsare inte kommer tillbaka med nästa begäran, och att `/settings/security` får knappen *Sign out everywhere else*. Se [[ADR-0116 Känd webbläsare och Kom ihåg mig]] § 7.
