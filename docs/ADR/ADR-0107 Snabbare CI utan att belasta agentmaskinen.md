# ADR-0107 Snabbare CI utan att belasta agentmaskinen
**Status:** Antagen 2026-11-29 · Gör ett undantag från [[ADR-0022 Testramverk och statisk analys]] § Konsekvenser, att composer-skripten är samma kommandon i CI och lokalt · Bygger på [[Pipeline]] § Minutbudgeten · [[ADR-index]]

Tonys beslut 2026-11-29: CI ska gå fortare, och allt som gör den fortare görs på GitHub. Agentmaskinen kör som förut.

## Kontext

- En vanlig implementations-PR tar ungefär 8½ minut i `ci.yml`. Fördelningen i PR #1861 (issue 547, 2026-11-29): *Tester* 5 min 40 s, *Kodstandard* 1 min, *Statisk analys* 1 min, allt annat tillsammans ungefär 50 s.
- `composer test` kör sviten i två skarvar **efter varandra** (`--shard=1/2`, sedan `--shard=2/2`). Uppdelningen kom i #1475 och finns bara för att varje Composer-process ska hålla sig under `process-timeout` på 300 s. Den ger ingen fart.
- Agentmaskinen, VPS:en med kön, har 2 kärnor och 2 GB RAM ([[Pipeline]] § Om det spricker igen). Den klarar inte att köra sviten parallellt. Samma `composer test` körs där en gång före varje PR ([[AGENTS.md]] § Sessionshygien).
- GitHubs vanliga runner för ett privat repo har 2 vCPU och 7 GB RAM. Den första kärnan står i dag oanvänd under hela testsviten.
- Parallella körningar har redan gett falska röda: fem PR:er under M69–M99 krockade i `storage/framework/testing` ([[Lärdomar]], M69–M99-retron). Det var två helsviter som körde samtidigt, men en parallell svit krockar på samma sätt inom en enda körning.
- GitHub debiterar varje jobb uppåt till hel minut. Det var de många jobben som fick kvoten att spricka 2026-09-07 ([[Pipeline]] § Minutbudgeten).
- `ci.yml` körs bara på `pull_request`. En cache som sparas i en PR-körning kan bara läsas av samma PR, så en PR som pushas första gången får aldrig någon träff.

## Beslut

### Riktning 1, CI kör sviten parallellt och agentmaskinen kör den seriellt

Steget *Tester* i `ci.yml` kör `php artisan test --parallel` direkt, i stället för `composer test`. Laravel väljer antalet processer efter runnerns kärnor. Före körningen gör steget samma förberedelser som `composer test`: `.github/scripts/testforutsattningar.php` och `config:clear`.

`composer test` ändras inte. Den behåller sina två skarvar, och `TestsvitensTidsgransTest` låser dem som förut. Steget anropar `artisan` direkt och inte genom Composer, så Composers `process-timeout` gäller inte i CI.

Steget behåller namnet `Tester`, eftersom `process_next_issue.py` läser det (`CI_STEG_TESTER`). Grenen för en ren docs-PR, som väljer prov med `--filter`, behålls som den är och körs seriellt. Detsamma gäller *Nya tester är röda på baskommiten*.

Det kräver dev-paketet `brianium/paratest`. Det installeras också på agentmaskinen men gör ingenting där, eftersom ingen skickar `--parallel` lokalt. Tony godkänner paketet när han mergar PR:en som lägger in den här ADR:en (AGENTS.md § Nya beroenden).

### Riktning 2, isoleringen slår bara till när sviten körs parallellt

Det som ett prov skriver till en fast sökväg under `storage/` får ett suffix med `ParallelTesting::token()` när token finns. Utan token är sökvägen exakt som i dag. En seriell körning, på agentmaskinen eller i docs-grenen, beter sig alltså som förut.

`Storage::fake()` gör redan så i Laravel. Det som behöver rättas är de prov och hjälpare som skriver till `storage_path(...)` själva, och de som delar något annat tillstånd mellan processer. Vilka det är syns först när sviten körs parallellt. Därför har issuen omfångsläget `spårad`.

### Riktning 3, PHPStans resultatcache sparas mellan körningarna

`ci.yml` återställer PHPStans resultatcache med `actions/cache` före *Statisk analys*. Nyckeln innehåller hashen av `composer.lock` och `phpstan.neon`. PHPStan analyserar då bara ändrade filer och de filer som beror på dem.

Cachen värms på `main` för att en PR ska få träff redan i sin första körning. `mariadb.yml` körs vid varje push till `main` och får ett steg som kör `composer analyse` och sparar cachen, i det jobb som redan finns. Det kostar inget extra jobb.

`composer analyse` och `composer phpstan` ändras inte.

### Riktning 4, Pint prövar bara PR:ens filer

*Kodstandard* kör `vendor/bin/pint --test --diff` mot baskommiten, så att bara PR:ens filer prövas. Ändrar PR:en `pint.json` eller `composer.lock`, där en ny Pint-version kan ändra reglerna, prövas hela kodbasen som i dag.

`composer lint` ändras inte.

### Riktning 5, inga nya jobb

Allt ovan är steg i det jobb som redan finns, enligt [[Pipeline]] § Minutbudgeten. Sviten delas inte upp i en matris av jobb.

## Medvetet utanför

- **Att bara köra de prov som är relevanta för PR:en.** Det kan göras med en karta över täckningen, byggd med `pcov` på `main`. Det sparar mer, men ett urval som missar ett prov ger grönt utan att säga ifrån, och skyddsnätet (`mariadb.yml` på `main`) fångar felet först efter merge. Vi mäter igen efter den här milstolpen och tar upp frågan bara om CI fortfarande är för långsam.
- **En självhostad runner.** Står kvar som nästa steg om kvoten spricker igen ([[Pipeline]] § Om det spricker igen).
- **Att göra något snabbare på agentmaskinen.** Den har inga resurser att ge.

## Motivering

**Agentmaskinen ska inte bära kostnaden för att CI blir snabbare.** Ett parallellt `composer test` hade gjort varje sessions sista kontroll långsammare eller fått den att krascha på minnet. CI och det lokala kommandot skiljer sig nu åt, och det går emot ADR-0022. Men det ADR-0022 ville uppnå, att samma prov körs på båda ställena, gäller fortfarande. Det är bara antalet processer som skiljer.

**Parallellt före urval.** Parallellkörning hoppar inte över något prov, så risken att missa ett fel är noll. Ett urval sparar mer men kan missa. Det billiga och säkra görs först.

**Isoleringen villkoras på token.** Hade den alltid varit på hade varje seriell körning lämnat nya kataloger efter sig och betett sig annorlunda än i dag, utan att det gav något.

**Cachen värms på `main` och inte i en ny trigger på `ci.yml`.** En `push`-trigger i `ci.yml` hade kört hela sviten en gång till efter varje merge. `mariadb.yml` körs redan där.

## Konsekvenser

- `ci.yml`: steget *Tester* kör `artisan test --parallel`, *Statisk analys* har ett cachesteg före sig och *Kodstandard* kör Pint mot diffen.
- `mariadb.yml` får ett steg som kör PHPStan och sparar cachen.
- `composer.json` får `brianium/paratest` under `require-dev`. Skripten `test`, `lint`, `analyse` och `phpstan` ändras inte.
- Prov och hjälpare som skriver till en fast sökväg under `storage/` får ett suffix med token när sviten körs parallellt.
- [[Pipeline]] § `.github/workflows/ci.yml` säger att stegen *Tester*, *Kodstandard* och *Statisk analys* inte längre är exakt samma kommandon som lokalt, och varför.
- Förväntad tid för en implementations-PR: omkring 4 minuter i stället för 8½. Med 2 vCPU blir det inte bättre än en halvering av testtiden.
- Inget i appen, staging eller produktionen ändras.

## Alternativ som valts bort

- **`--parallel` i `composer test`.** Ett kommando på båda ställena, som ADR-0022 vill. Valdes bort på Tonys beslut 2026-11-29: agentmaskinen klarar det inte.
- **Ett eget composer-skript för CI, till exempel `test:ci`.** Ger ett namn att köra lokalt, men ingen ska köra det lokalt. Det hade bjudit in till precis den körning som agentmaskinen inte klarar.
- **En matris med två jobb.** Lika snabbt eller snabbare, men varje jobb debiteras uppåt till hel minut och installerar beroendena på nytt. Det var det mönstret som fick kvoten att spricka.
- **En `push`-trigger på `ci.yml` för att värma cachen.** Kör hela sviten en extra gång efter varje merge, för en cache som bara behöver PHPStan.
