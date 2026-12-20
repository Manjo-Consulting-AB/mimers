# ADR-0129 · Hemligheterna och tredjepartskoden

**Status:** Antagen 2026-12-20 · Bygger på [[ADR-0018 Utvecklingsprocess och deploy]] och [[ADR-0104 Säkerhetslöften]] · Ändrar beslutet i [[Pipeline]] § Minutbudgeten att staging bygger och rullar ut i ett jobb · [[ADR-index]]

## Kontext

Dependabots PR #2586 lyfte `shivammathur/setup-php`. Genomgången av vad en sådan lyftning faktiskt når visade tre saker (verifierat 2026-12-20):

- **`staging.yml` kör tredjepartskod i samma jobb som deploynyckeln.** Jobbet `slapp` kör `shivammathur/setup-php`, `actions/setup-node`, `composer install` och `npm ci`, och sist steget *Rulla ut* med `DEPLOY_KEY`, `MAILGUN_SECRET` och de andra hemligheterna. Att hemligheterna bara står i ett stegs `env:` skyddar inte: runnern håller dem i minnet för hela jobbet. Angreppet på `tj-actions/changed-files` (mars 2025) läste dem just ur `Runner.Worker`-processens minne.
- **Stagings nyckel räcker för att nå produktionen.** Miljöerna har var sin nyckel, men båda loggar in som samma konto `s174280` med fullt skal. `~/mimers` och `~/mimers-staging` ägs av samma användare.
- **Miljöerna saknade regler för vilka grenar som får använda dem.** Ett arbetsflöde på vilken gren som helst i repot kunde skriva `environment: production` och få hemligheterna. Kön och agenterna pushar grenar direkt i repot.

Beslutet att lägga bygge och utrullning i ett jobb togs 2026-09-07 för att spara en debiterad minut per körning. Repot är sedan dess publikt, och Actions-minuterna kostar inget.

## Beslut

Tonys beslut 2026-12-20:

1. **Ett jobb som bär en miljös hemligheter kör ingen tredjepartskod.** Det kör bara actions under `actions/` och inga `composer`- eller `npm`-kommandon. Bygget och utrullningen är skilda jobb.
2. **Miljöerna används bara från taggar `v*`**, och `staging` och `bygg` även från `main` för `workflow_dispatch`. Reglerna sattes i repots inställningar 2026-12-20.
3. **`SENTRY_AUTH_TOKEN` flyttar till en egen miljö, `bygg`**, som inte bär någon annan hemlighet. Bygget behöver token för att ladda upp källkartor, men inte deploynyckeln.

## Utformat av Claude

- **`staging.yml` får två jobb.** `bygg` har `environment: bygg` och gör allt fram till och med `upload-artifact`, oförändrat. `rulla-ut` har `needs: bygg` och `environment: staging`, och kör `actions/checkout`, `actions/download-artifact` och steget *Rulla ut*, oförändrat.
- **`actions/download-artifact` från v8 kontrollerar artefaktens digest** och fäller körningen vid avvikelse. Någon egen kontrollsumma behövs inte.
- **`production.yml` ändras inte.** Den kör redan bara `actions/checkout`, `gh` och `ssh`, och hämtar artefakten från stagingkörningen med samma namn som förut.
- **Ett prov i `ArbetsflodenTest` håller regeln:** varje jobb med en miljö som bär `DEPLOY_KEY` får bara ha `uses:` under `actions/`, och inga `composer`- eller `npm`-kommandon i sina `run:`-block.

## Konsekvenser

- **En extra jobbminut per stagingkörning**, ungefär 60–90 minuter i månaden i decembers takt. Det är gratis så länge repot är publikt, och räknas mot 2 000-minutersbudgeten den dag repot stängs.
- **Det skyddar nycklarna, inte artefaktens innehåll.** Ett komprometterat bygge kan fortfarande lägga in kod i tarbollen, och den körs på servern som `s174280`. Skillnaden är att intrånget måste gå genom en release och syns där, i stället för att ge skal på servern när som helst.
- **Reglerna i beslut 2 måste läsas av igen innan repot stängs.** På ett privat repo på Free saknades required reviewer och grenskydd (se [[Pipeline]] § Kontoplanen tar bort tre av spärrarna). Försvinner reglerna för miljöerna med dem öppnas hålet igen, och då måste det vara ett val och inte en upptäckt.
- **Kvar, inte i den här milstolpen:** deploynycklarna låses med `command=` i `authorized_keys`, som `claude-retro`, så att en stulen nyckel bara kan lämna över en tarboll. Det kräver att `deploy.sh` ligger på servern i förväg. Nycklarna på utvecklings-VPS:en ses över i samma svep.
- **Tonys handgrepp, utanför kön:** skapa en ny Sentry-token med `org:ci`, lägg den i miljön `bygg` och ta bort `SENTRY_AUTH_TOKEN` ur `staging`. Den gamla token har legat i ett jobb med tredjepartskod och dras tillbaka i Sentry. Saknas token i `bygg` laddas inga källkartor upp, men bygget fälls inte.

## Alternativ

- **Behålla ett jobb och lita på att hemligheterna bara står i stegets `env:`.** Förkastat: runnern håller dem i minnet för hela jobbet.
- **Required reviewer på `production`.** Inte nu: publiceringen av releasen är redan det mänskliga godkännandet, och det skyddar inte stagings nyckel.
- **Ett eget unix-konto per miljö.** Går inte hos inleed, där kontot är ett.

Rad: *Byggs som issue 803 i [[M179 Hemligheterna och tredjepartskoden]].*
