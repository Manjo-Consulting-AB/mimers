# Pipeline

Teknisk uppsättning för CI och deploy. **Varför** det ser ut så här står i [[ADR-0018 Utvecklingsprocess och deploy]] — läs den först om du undrar över en avvägning.

Det här dokumentet är underlaget för **issue 0** i [[Backlog]]. Sökvägar och versioner nedan är **verifierade på servern 2026-08-23**, inte gissningar — se [[ADR-0018 Utvecklingsprocess och deploy]] § Verifierat hos inleed för vad som testades och hur.

Produkten heter Mimers och domänen är `mimers.app` — se [[ADR-0020 Plattformsidentitet och frontendgräns]]. Kontot är `s174280` på `prime5.inleed.net`, SSH-port **2020**. Produktionen bor i `~/mimers` och svarar på `mimers.app`; staging bor i `~/mimers-staging` och ska svara på `staging.mimers.app`. Användarfilerna på `files.mimers.app`. Båda miljöerna ligger alltså på samma konto och hålls isär av `DEPLOY_PATH`, aldrig av att dela katalog.

Eftersom `.app` är HSTS-preloadad måste alla tre värdnamnen ha certifikat innan de svarar alls; det finns ingen HTTP-fallback att felsöka mot.

Webbfrontenden bor i samma Laravel-app enligt [[ADR-0021 Frontendteknik]], så pipelinen bygger både PHP-beroenden och frontend-assets i CI och skeppar dem i samma artefakt.

Tillbaka till [[00 Index]].

## Överblick

```
gren "issue-11"
   │
   ├─ PR ──────────► ci.yml            lint, analys, tester, processgrindar
   │                 migreringar.yml   bara när en migrering ändras
   │                 audit.yml         bara när en låsfil ändras, + varje dag
   │
   └─ merge till main                  (ingenting körs här)
        │
   tagg vX.Y.Z vid stängd milstolpe
        │
        └────────► staging.yml         bygger release.tar.gz
                        │              rullar ut på staging
                        │              artefakten sparas
                        │
                   release publiceras när staging är grön
                        │
                   production.yml      hämtar SAMMA artefakt
                                       rullar ut i produktion
```

Taggen sätts **en gång i veckan**, inte när det råkar passa — se § Releaseritualen och [[ADR-0018 Utvecklingsprocess och deploy]] § Befordranstakt.

**Merge till `main` startar ingenting sedan 2026-09-07.** Staging byggde tidigare på varje push till `main`; med agentkön blev det ~80 utrullningar i veckan, och GitHub-kvoten sprack. Så länge inga testare är ombord och ingen milstolpe är utrullad behöver staging bara spegla det som ska befordras — se § Minutbudgeten. Behöver du staging på en otaggad commit, kör `staging.yml` för hand med `workflow_dispatch`.

## Kataloglayout på servern

Identisk på staging och produktion, bara olika konto eller sökväg.

```
~/mimers/
  incoming/                     inkommande paket, töms efter uppackning
  releases/
    2026-08-04-a3f19c/
    2026-08-11-77bd02/
  shared/
    .env                        skapas för hand, en gång
    storage/                    uppladdade filer, loggar, cache
  current -> releases/2026-08-11-77bd02
```

`shared/` rörs aldrig av en deploy. Det är därför en trasig utrullning inte kan ta med sig kundernas filer.

### Engångsuppsättning

Gjord för båda miljöerna 2026-08-23. Står här för att kunna göras om på en ny server.

```bash
for APP in ~/mimers ~/mimers-staging; do
  mkdir -p "$APP"/{incoming,releases}
  mkdir -p "$APP"/shared/storage/{app/public,logs}
  mkdir -p "$APP"/shared/storage/framework/{cache/data,sessions,views}
done

# .env skapas här och bara här, en per miljö. APP_KEY och databasuppgifterna
# finns BARA på servern. De sju mejlnycklarna sätts däremot i GitHub och skrivs
# in av utrullningen - se ADR-0030.
nano ~/mimers/shared/.env
nano ~/mimers-staging/shared/.env

# document root: public_html ersätts av en symlänk in i releasen
mv ~/domains/mimers.app/public_html ~/domains/mimers.app/public_html.orig-placeholder
ln -s /home/s174280/mimers/current/public ~/domains/mimers.app/public_html

# filoriginet (issue 61a): samma app, samma katalog, ett annat värdnamn.
# public_html pekas om till releasen precis som appdomänens, så symlänken
# public/_protected och .htaccess-regeln gäller oförändrat på båda
# värdnamnen — deploy.sh behöver ingen ny rad, en release är en katalog och
# inte ett värdnamn. En per miljö, annars testas staging mot produktionens
# filer. Se [[ADR-0019 Filleverans]] § Uppföljning 2026-09-15.
mv ~/domains/files.mimers.app/public_html ~/domains/files.mimers.app/public_html.orig-placeholder
ln -s /home/s174280/mimers/current/public ~/domains/files.mimers.app/public_html
mv ~/domains/files.staging.mimers.app/public_html ~/domains/files.staging.mimers.app/public_html.orig-placeholder
ln -s /home/s174280/mimers-staging/current/public ~/domains/files.staging.mimers.app/public_html

# schemaläggaren, en rad per miljö
crontab -e
* * * * * cd /home/s174280/mimers/current && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
* * * * * cd /home/s174280/mimers-staging/current && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

**Symlänken fungerar** — LiteSpeed följer den genom `current` hela vägen till releasen. Testat med en attrapprelease på `mimers.app`, som just nu svarar 503 från den i väntan på första riktiga utrullningen.

**Cron är per konto, inte per site.** Det är en enda crontab och den delas med övriga domäner på kontot. Använd absolut sökväg till PHP: crontabens egen `PATH` börjar med `/usr/local/php81/bin`, så ett naket `php` blir fel version. `/usr/local/bin/php` är 8.5.

**Uppgifter som schemaläggs är `->call()` eller `->job()`.** `proc_open` är öppen sedan 2026-11-06, men bara genom en panelinställning per PHP-version, så `->command(...)` används bara där en ADR beslutat det. Se [[ADR-0070 Subprocesser hos inleed]].

**Kön behöver ingen egen rad här.** `QUEUE_CONNECTION=database` i båda miljöerna, och arbetaren är schemalagd i `routes/console.php` — minutcronen ovan kör den, som allt annat. Det finns alltså ingen `queue:work` att starta för hand, ingen daemon att hålla vid liv, och inget som behöver göras om på en ny server utöver cron-raden. Talen och skälet står i [[ADR-0031 Köarbetaren körs av schemaläggaren]].

Att den faktiskt drar kön läses av med `retro-fakta`: avsnittet **Kön** skriver ut `jobs`, `failed_jobs` och raden `köarbetare:`. Står det *INGEN hittad* med jobb i tabellen är kön död, och exportknappen levererar inte.

**Agentens läsnyckel.** Retron läser servern genom ett skript som är låst till en egen nyckel — inget skal, ingen skrivrättighet. Motiveringen och de två villkoren på skriptet står i [[ADR-0029 Agentens läsåtkomst till servern]]. Nyckelparet genereras av Tony; privathalvan passerar aldrig genom en agent.

```bash
# skriptet, från repot, utanför current/ - se ADR-0029 om varför det inte
# installeras av deploy.sh
mkdir -p ~/bin
cp <repo>/deploy/retro-fakta.sh ~/bin/retro-fakta
chmod 700 ~/bin/retro-fakta

# raden i authorized_keys, tillagd additivt med en backup före - aldrig genom
# DirectAdmins SSH Keys-sida, se § En röjd nyckel
cp ~/.ssh/authorized_keys ~/.ssh/authorized_keys.bak
printf 'command="/home/s174280/bin/retro-fakta",restrict %s\n' "$(cat claude-retro.pub)" >> ~/.ssh/authorized_keys
```

Anropet, från utvecklings-VPS:en:

```bash
ssh -4 -p 2020 -i ~/.ssh/id_ed25519_retro -o IdentitiesOnly=yes s174280@prime5.inleed.net production
ssh -4 -p 2020 -i ~/.ssh/id_ed25519_retro -o IdentitiesOnly=yes s174280@prime5.inleed.net staging
```

`command=` gör att servern kör skriptet oavsett vad klienten ber om — klientens kommando hamnar i `SSH_ORIGINAL_COMMAND`, och skriptet läser bara miljönamnet ur det. `restrict` stänger portforwarding, agentforwarding, X11 och pty. Skriptet skriver ut sin egen version, så att ett glapp mellan serverns kopia och repots syns i utdatan.

**`-o IdentitiesOnly=yes` behövs.** Utan den erbjuder `ssh` först nycklarna i ssh-agenten och först därefter nyckeln efter `-i`. Ligger en nyckel med fullt skal till samma konto i agenten, som på utvecklings-VPS:en, så godtar servern den i stället. Då körs `production` som ett vanligt skalkommando och svarar `bash: production: command not found`, och det ser ut som att `retro-fakta` är trasig. Den är det inte, den kördes aldrig. Flaggan gör att bara den nyckel som anges med `-i` erbjuds. Verifierat 2026-09-24 vid releasen av v0.11.0.

## Repo och organisation

Koden bor i **`Manjo-Consulting-AB/mimers`**. Orgen bär bolagsnamnet och får ett repo per app; produktidentiteten sitter i domänen, inte i org-sluggen. En egen org per app hade inte gett någon ytterligare avskärmning — secrets, environments och branch protection är per repo — men hade dubblat det som faktiskt administreras på org-nivå: 2FA-policy, medlemmar, rulesets och app-installationer.

Dokumentationen låg först i `yachting-earth/storage` och förs över med `Transfer ownership`, inte som en kopia: ADR-historiken och PR-diskussionerna är en del av värdet och följer inte med en filkopiering.

**Det som inte följer med en flytt eller ett nytt repo** och alltså måste läggas upp igen:

- branch protection på `main`, inklusive **inkludera administratörer**
- de två miljöerna och deras `DEPLOY_*`-secrets
- required reviewer på `production`
- installationen av GitHub-appen på orgen, med åtkomst till repot

## Miljöer och secrets i GitHub

Lägg upp två *Environments* i repots inställningar: `staging` och `production`. Varje miljö får egna secrets med samma namn, så att workflow-filerna kan se likadana ut.

| Secret | Innehåll | Värde |
|---|---|---|
| `DEPLOY_HOST` | serverns värdnamn | `prime5.inleed.net` |
| `DEPLOY_PORT` | SSH-port | `2020` |
| `DEPLOY_USER` | kontonamn hos inleed | `s174280` |
| `DEPLOY_KEY` | privat nyckel, **egen nyckel per miljö** | sätts inte i förväg |
| `DEPLOY_KNOWN_HOSTS` | utdata från `ssh-keyscan -p 2020 prime5.inleed.net` | tre rader: ed25519, rsa, ecdsa |
| `DEPLOY_PATH` | appkatalogen för miljön | `/home/s174280/mimers` respektive `/home/s174280/mimers-staging` |
| `MAIL_MAILER` | `mailgun` i båda miljöerna | skrivs in i `shared/.env` vid utrullning |
| `MAIL_FROM_ADDRESS` | `info@mimers.app` | ⇑ |
| `MAIL_FROM_NAME` | avsändarnamnet | ⇑ |
| `MAILGUN_DOMAIN` | `mg.mimers.app` respektive `mg-staging.mimers.app` | ⇑ |
| `MAILGUN_SECRET` | Mailguns sändnings-API-nyckel, olika per miljö | ⇑ |
| `MAILGUN_ENDPOINT` | `api.eu.mailgun.net` vid EU-region | ⇑ |
| `MAILGUN_WEBHOOK_SIGNING_KEY` | nyckeln HMAC-signaturen verifieras med | ⇑ |
| `SENTRY_LARAVEL_DSN` | DSN för Sentry-projektet `mimers-php`, olika per miljö. Tom eller saknad betyder att Sentry är avstängt | ⇑ |
| `SENTRY_JS_DSN` | DSN för Sentry-projektet `mimers-js` (webbläsaren). En DSN för webbläsaren är offentlig | ⇑ |
| `SENTRY_ENVIRONMENT` | `staging` eller `production` | ⇑ |
| `OPS_EMAIL` | driftadressen som får veckosammanställningen av prestandaloggen | ⇑ |
| `SENTRY_AUTH_TOKEN` | Sentry-token med `org:ci`, för uppladdning av källkartor i bygget. Finns bara i `staging` och används bara i workflowen | transporteras **inte** till servern |

De sju `MAIL*`-raderna och de fyra första övervakningsraderna (`SENTRY_LARAVEL_DSN`, `SENTRY_JS_DSN`, `SENTRY_ENVIRONMENT` och `OPS_EMAIL`) transporteras till serverns `shared/.env` av utrullningen, `SENTRY_AUTH_TOKEN` gör det inte, se [[ADR-0030 Miljövariabler ur GitHubs secrets]]. **Listan som avgör vilka som transporteras står i `env:`-blocket i `staging.yml` och `production.yml`** — en secret som läggs upp här men inte där når aldrig appen, tyst. Det var precis den luckan som gjorde att M5 låg utrullad i produktion utan att kunna skicka ett mejl; `retro-fakta` är motmedlet, den visar vad som faktiskt hamnade i filen.

`production` sätts dessutom upp med **required reviewer: Tony**. Det är den inställningen som gör att GitHub stannar och frågar innan produktionsdeployen kör — se begränsningen nedan.

`DEPLOY_KNOWN_HOSTS` läggs som secret istället för att köra `ssh-keyscan` i workflowen. Att keyscanna vid varje körning är att lita på vem som helst som svarar på adressen. Keyscanna en gång, och **jämför fingeravtrycken mot en uppkoppling du redan litar på** innan du klistrar in dem — annars har du bara flyttat samma godtrogenhet från körningen till uppsättningen.

### Kontoplanen tar bort tre av spärrarna

Repot är privat och orgen ligger på GitHubs **Free**-plan. Där finns tre av mekanismerna i [[ADR-0018 Utvecklingsprocess och deploy]] helt enkelt inte — API:et svarar `Upgrade to GitHub Pro or make this repository public`:

- **branch protection på `main`** — 403
- **repository rulesets** — 403, alltså inte heller vägen runt
- **required reviewer på en environment** — 422

*Environments* och *environment secrets* fungerar däremot, och `environment: production` ger fortfarande en spårbar deployhistorik. Men den stannar inte och frågar.

Konsekvensen är att **"ingen pushar direkt till `main`" och "produktion kräver ett godkännande" är överenskommelser, inte spärrar.** Tre vägar ur det:

1. **Uppgradera orgen till GitHub Team.** Ger tillbaka alla tre, och är det minsta ingreppet i processen som redan är beslutad.
2. **Flytta godkännandet in i workflowen.** Produktionsjobbet körs bara via `workflow_dispatch` med en bekräftelseinput. Svagare, eftersom den som startar körningen också är den som godkänner.
3. **Låt det stå som en överenskommelse** tills det finns fler än en person med skrivrättigheter.

Vilket det än blir ska det vara ett val. Skillnaden mot [[ADR-0018 Utvecklingsprocess och deploy]] får inte bli något man upptäcker den dag någon pushar fel.

**Läget 2026-12-20:** repot är publikt, och då ger Free både grenskydd, rulesets och required reviewer. Miljöerna `staging`, `production` och `bygg` får sedan 2026-12-20 bara användas från taggar `v*` (och `staging` och `bygg` även från `main`), se [[ADR-0129 Hemligheterna och tredjepartskoden]]. Innan repot stängs ska det läsas av vilka av reglerna som finns kvar på ett privat repo med den plan orgen då har.

## `.github/workflows/ci.yml`

Körs på varje PR. Grön här är förutsättningen för att merge-knappen ska gå att trycka.

**En PR som bara rör `docs/` kör ett kort varv** (sedan 2026-10-19). Steget *Bara dokumentation?* jämför diffen mot baskommiten. Ligger varje fil under `docs/` hoppas Node, bygget, Pint, PHPStan och *Nya tester är röda på baskommiten* över. Steget `Tester` kör då bara de prov som nämner en sökväg under `docs/`, valda med `--filter` på klassnamnet så att hjälparna i de andra provfilerna laddas. Processkontrollerna körs som vanligt. Ett ADR eller en milstolpefil har ingen anledning att gå igenom hela sviten, men de prov som jämför valvet mot koden ska fortfarande fälla en trasig rad.

Filen har **ett jobb**, `test`. Processgrindarna — omfångsrutan, PR-kroppen och ordbudgeten för `AGENTS.md` — låg i ett eget `process`-jobb fram till 2026-09-07 och är nu steg i samma jobb, märkta `if: ${{ !cancelled() }}` så att ett rött testutfall inte döljer ett rött processutfall. Skälet är minutbudgeten: de tre grindarna kör tillsammans på sju sekunder, och ett eget jobb debiteras som en hel minut. Se § Minutbudgeten.

```yaml
name: CI

on:
  pull_request:
    branches: [main]

permissions:
  contents: read

concurrency:
  group: ci-${{ github.head_ref }}
  cancel-in-progress: true

jobs:
  test:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4

      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.5'
          extensions: fileinfo, mbstring, pdo_sqlite, sqlite3, zip
          coverage: none

      - uses: actions/setup-node@v4
        with:
          node-version: '22'
          cache: npm

      - name: Installera beroenden
        run: |
          composer install --prefer-dist --no-interaction --no-progress
          npm ci

      # Bygget körs före testerna: en av dem läser public/build/manifest.json
      # och bevisar därmed att artefakten faktiskt produceras.
      - name: Bygg frontend
        run: npm run build

      - name: Kodstandard
        run: composer lint

      - name: Statisk analys
        run: composer analyse

      - name: Tester
        run: |
          cp .env.example .env
          php artisan key:generate
          composer test
```

Stegen anropar composer-skript i stället för binärerna direkt. `composer lint` är `pint --test`, `composer analyse` är `phpstan analyse --no-progress` och `composer test` är `artisan test` — samma kommandon som [[AGENTS.md]] listar, men med ett namn som går att köra likadant lokalt. `composer fix` kör Pint utan `--test` och rättar i stället för att larma.

**Tre steg kör inte composer-skripten** sedan [[M106 Snabbare CI]] ([[ADR-0107 Snabbare CI utan att belasta agentmaskinen]]). *Tester* kör `artisan test --parallel` direkt, och Laravel väljer en process per kärna på runnern. *Statisk analys* återställer PHPStans resultatcache före körningen, och cachen värms på `main` av `mariadb.yml`. *Kodstandard* kör Pint bara mot PR:ens filer, utom när PR:en ändrar `pint.json` eller `composer.lock`. Lokalt är skripten oförändrade. Agentmaskinen har 2 kärnor och 2 GB RAM och klarar inte en parallell svit, så `composer test` kör fortfarande två skarvar efter varandra. Prov som skriver under `storage/` isoleras med `ParallelTesting::token()` bara när token finns. En seriell körning beter sig alltså som förut.

Extensionlistan i `setup-php` är inte kosmetik. `ext-fileinfo` är ett hårt krav från Flysystem, och testsviten kör SQLite in-memory — utan `pdo_sqlite` och `sqlite3` faller allt, och felmeddelandet pekar inte på orsaken.

Testerna kör mot SQLite in-memory, konfigurerat i `phpunit.xml`. Ett `services:`-block med `mariadb:11.4` finns, men i `.github/workflows/migreringar.yml`, inte i testjobbet: det kör migreringarna och tre testfiler mot MariaDB.

**Semgrep** är ett steg i samma jobb sedan issue 1117: `semgrep scan` med `p/php`, `p/javascript` och `p/secrets` mot `app/`, `routes/`, `config/` och `resources/js/`. Steget har `continue-on-error: true` och fäller inte bygget än. En enda körning skriver både text till loggen och SARIF (`--sarif-output=semgrep.sarif`), som laddas upp med `github/codeql-action/upload-sarif` (kategori `semgrep`, kräver `security-events: write`). Fynden syns under Security → Code scanning tillsammans med CodeQL:s och Psalms, där de kan stängas som falska tills undantagen beslutats. Steget och uppladdningen hoppas över för en docs-only-PR.

**Psalm taint-analys** är ett steg i samma jobb direkt efter Semgrep (issue 1846): `vendor/bin/psalm --taint-analysis --no-progress --threads=1` mot `app/`, `routes/` och `config/` (`psalm.xml`, med `psalm/plugin-laravel`). Psalm följer indata från request till sänkor som SQL, HTML, redirect och filsystem, vilket varken Larastan (typer) eller Semgrep (mönster) gör. Psalm används bara för detta; typkontrollen är Larastan. Steget har `continue-on-error: true` och fäller inte bygget, och hoppas över för en docs-only-PR. Rapporten skrivs som SARIF och laddas upp med `github/codeql-action/upload-sarif` (kategori `psalm`, kräver `security-events: write`), så fynden syns under Security → Code scanning tillsammans med CodeQL:s. Lokalt: `composer taint`, aldrig parallellt med PHPStan eller testsviten.

**`ci.yml` granskar inte beroendena**, och det är ett beslut, inte en lucka. Se § `.github/workflows/audit.yml`.

## `.github/workflows/migreringar.yml`

Kör migreringarna mot en riktig MySQL 8. Testsviten kör SQLite in-memory; produktionen och staging kör MySQL, och den skillnaden har kostat två gånger. Issue 12 (M1) betalade den i en skiftlägeskänslig jämförelse. Issue 23b (M3) betalade den dyrare: två indexnamn som Laravel härleder till 67 respektive 66 tecken går rakt igenom SQLite och faller på MySQLs 64-teckengräns. 660 gröna tester, grön CI, och staging nere efter merge.

Jobbet bevisar `up()` mot en tom databas — exakt det utrullningen gör. Det säger ingenting om `down()` och ingenting om en migrering mot befintliga rader.

Det låg i `ci.yml` fram till 2026-09-07 och flyttade ut i en egen fil för att kunna sökvägsfiltreras: `paths` går bara att sätta per workflow, aldrig per jobb.

```yaml
on:
  pull_request:
    branches: [main]
    paths:
      - 'database/migrations/**'
      - 'composer.lock'
      - '.github/workflows/migreringar.yml'
```

`composer.lock` är med för att en ny Laravel-version kan ändra hur schemanamn härleds utan att en enda fil under `database/migrations/` rörs.

Att filtret inte kan blockera en merge på en check som aldrig rapporterades beror på att repot saknar branch protection (se § Branch protection): kön läser `gh pr checks`, som bara bedömer de workflows som faktiskt startade. Skulle branch protection någon gång slås på måste den här checken läggas upp som *required* med en tom motsvarighet, annars fastnar varje PR som inte rör en migrering.

## `.github/workflows/mariadb.yml`

Kör hela testsviten mot `mariadb:11.4`, den version produktionen kör. `ci.yml` kör SQLite i minnet, och grön CI bevisar därför inte att schemat och frågorna fungerar på MariaDB. Skillnaderna som kan bita är bland annat `CHAR(26)` med längdkontroll, CHECK-villkor, främmande nycklar och jämförelser som skiljer på versaler. `migreringar.yml` bevisar bara `up()`; den här kör alla tester. Issue 504.

```yaml
on:
  schedule:
    - cron: '43 2 * * *'
  push:
    tags:
      - 'v*'
  workflow_dispatch:
```

**När den körs** (Tonys beslut 2026-12-18, ersätter triggern från 2026-11-25): en gång per natt på `main`, när en versionstagg pushas och för hand. Taggkörningen gör att varje release prövas mot MariaDB innan den publiceras, och det var skälet till beslutet 2026-11-25. Den startar samtidigt med staging-bygget i steg 2 i § Releaseritualen. Fram till 2026-12-18 kördes den vid varje push till `main`. Den stod då för 44 % av Actions-minuterna, ~20 körningar per dygn à 12 minuter, utan att blockera något. Mätningen står i § Minutbudgeten. `workflow_dispatch` finns för att köra sviten för hand.

Den nattliga körningen värmer även PHPStans cache, se [[ADR-0107 Snabbare CI utan att belasta agentmaskinen]] Riktning 3. En PR träffar därför cachen från senaste natten via `restore-keys`, inte cachen från commiten före.

Jobbet blockerar ingenting: det är inget krav för en merge eller en utrullning, och ett rött resultat är ett fynd att följa upp. `migreringar.yml` står kvar och körs för PR:er som rör en migrering.

## `.github/workflows/audit.yml`

Beroendegranskningen (issue 1046). Kör `composer audit --locked --no-interaction` och `npm audit` mot låsfilerna. Flödet startar på tre sätt:

```yaml
on:
  schedule:
    - cron: '17 5 * * *'
  workflow_dispatch:
  pull_request:
    branches: [main]
    paths:
      - 'composer.lock'
      - 'package-lock.json'
      - '.github/workflows/audit.yml'
```

**Granskningen ligger medvetet utanför `ci.yml`.** En sårbarhet publiceras när den publiceras, inte när någon ändrar koden. Låg granskningen i `ci.yml` skulle varje PR fällas från den dagen en ny CVE dyker upp i ett paket vi inte rört, och kön skulle stå still tills någon lyft versionen. Här fäller granskningen bara en PR som själv ändrar en låsfil, och schemakörningen varje dag fångar det som publicerats sedan dess. Tony bekräftade beslutet 2026-11-12, när M51 (issue 1117) bad om motsatsen. M51 hade skrivits utan vetskap om flödet.

`tests/Feature/Drift/BeroendegranskningTest.php` vaktar beslutet med provet `lämnar ci.yml fri från beroendegranskning`. Det provet ska inte rivas för att en issue ber om audit i `ci.yml`. Frågan går tillbaka till Tony.

**Dependabot** (`.github/dependabot.yml`, issue 1117) bevakar `composer`, `npm` och `github-actions` varje dag ([[ADR-0104 Säkerhetslöften]] § 3), med högst fem öppna PR:er per ekosystem. Minor och patch samlas i en PR per ekosystem, medan major och säkerhetsuppdateringar kommer var för sig. Dess PR:er bär ingen `review:approved` och mergas inte av kön.

**`npm audit` körs med `--audit-level=high`, utan `--omit=dev`.** Vue, Inertia och de andra paketen som byggs in i `public/build/` står bland `devDependencies`, så `--omit=dev` hade hoppat över dem (issue 1134). Flödet fälls bara av *high* och *critical* i npm. `composer audit` fäller på alla nivåer.

## `.github/workflows/staging.yml`

Bygger artefakten och rullar ut den på testmiljön. **Körs på versionstaggen**, inte på merge till `main` (ändrat 2026-09-07, se § Minutbudgeten).

Bygge och utrullning ligger i **två** jobb sedan [[ADR-0129 Hemligheterna och tredjepartskoden]]. `bygg` har miljön `bygg`, som bara bär `SENTRY_AUTH_TOKEN`, och gör allt fram till `upload-artifact`. `rulla-ut` har miljön `staging` och kör bara `actions/checkout`, `actions/download-artifact` och utrullningen. Ett jobb som bär deploynyckeln kör ingen tredjepartskod, och `ArbetsflodenTest` håller regeln. Mellan 2026-09-07 och 2026-12-20 låg de i ett jobb för att spara en debiterad minut per körning. Kodblocket nedan visar fortfarande ett jobb. Det är arbetsflödet som gäller.

```yaml
name: Staging

on:
  push:
    tags:
      - 'v*'
  workflow_dispatch:

jobs:
  slapp:
    runs-on: ubuntu-latest
    environment: staging
    steps:
      - uses: actions/checkout@v4

      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.5'

      - uses: actions/setup-node@v4
        with:
          node-version: '22'
          cache: npm

      - name: Bygg backend
        run: composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction

      - name: Bygg frontend
        run: |
          npm ci
          npm run build

      - name: Paketera
        run: |
          # Arkivet skrivs utanför trädet och flyttas in efteråt. Skrivs det
          # direkt i katalogen det läser ändras "." medan tar läser den, och
          # GNU tar avslutar med kod 1 och "file changed as we read it". Det
          # slår till sporadiskt, beroende på tajmning, så felet ser ut som en
          # flakighet i CI i stället för det det är. Se Pipeline.md § Paketering.
          tar -czf ../release.tar.gz --exclude='./.git' --exclude='./tests' --exclude='./node_modules' .
          mv ../release.tar.gz release.tar.gz

      - name: Spara artefakten
        uses: actions/upload-artifact@v4
        with:
          name: release-${{ github.sha }}
          path: release.tar.gz
          retention-days: 90

      - name: Rulla ut
        env:
          HOST: ${{ secrets.DEPLOY_HOST }}
          PORT: ${{ secrets.DEPLOY_PORT }}
          USER: ${{ secrets.DEPLOY_USER }}
          PATH_REMOTE: ${{ secrets.DEPLOY_PATH }}
        run: |
          mkdir -p ~/.ssh
          echo "${{ secrets.DEPLOY_KEY }}" > ~/.ssh/id_ed25519
          chmod 600 ~/.ssh/id_ed25519
          echo "${{ secrets.DEPLOY_KNOWN_HOSTS }}" > ~/.ssh/known_hosts

          RELEASE=$(date +%Y-%m-%d)-$(echo "${{ github.sha }}" | cut -c1-7)
          case "$PATH_REMOTE" in
            /*) ;;
            *) echo "DEPLOY_PATH är inte en absolut sökväg. Sätt secreten från PowerShell eller GitHubs webbgränssnitt, inte från Git Bash."; exit 1 ;;
          esac

          ssh -p "$PORT" "$USER@$HOST" "mkdir -p $PATH_REMOTE/incoming && cat > $PATH_REMOTE/incoming/$RELEASE.tar.gz" < release.tar.gz
          ssh -p "$PORT" "$USER@$HOST" "bash -s -- $PATH_REMOTE $RELEASE" < deploy/deploy.sh
```

Frontendbygget körs **här**, inte på servern. `public/build` ligger i arbetskatalogen när `tar` körs och följer därför med i artefakten, medan `node_modules` exkluderas. Servern behöver fortfarande varken git, composer eller node — se [[ADR-0018 Utvecklingsprocess och deploy]] och [[ADR-0021 Frontendteknik]]. Bygger CI inte frontenden på varje PR upptäcks ett trasigt Vue-bygge först vid utrullning, vilket är därför samma steg finns i `ci.yml`.

## Paketering

`tar` skriver arkivet i katalogen ovanför och flyttar in det efteråt. Skrivs det direkt i arbetskatalogen ändras `.` medan tar läser den, och GNU tar avslutar med kod 1:

```
tar: .: file changed as we read it
```

`--exclude='./release.tar.gz'` räcker inte, vilket är hela poängen med att skriva ned det här — det är katalogens mtime som ändras, inte filen som råkar komma med. Det slår till beroende på tajmning: samma steg gick igenom i körningen före den som föll. Ett fel som kommer och går ser ut som en flakighet i CI, och den gissningen kostar mer än raden gör.

## Vägen in på servern

`DEPLOY_PATH` var i tre utrullningar i rad fel, på ett sätt som ingen kunde se. Secreten hade satts från Git Bash, och MSYS skriver om en absolut POSIX-sökväg till en Windows-sökväg med Git-installationen som rot. `/home/s174280/mimers-staging` blev alltså:

```
C:/Users/tony/AppData/Local/Programs/Git/home/s174280/mimers-staging
```

En GitHub-secret går inte att läsa tillbaka, och sökvägen maskeras till `***` i loggen. Felet visade sig därför tre gånger i tre olika förklädnader: först som `scp: dest open "***/...": No such file or directory`, sedan — när ett `mkdir -p` lagts till — som en katalog vid namn `C:` i hemkatalogen, och till sist som

```
tar (child): Cannot connect to C: resolve failed
```

eftersom `tar` tolkar `C:` som ett fjärrvärdnamn.

**Sätt aldrig en secret som innehåller en sökväg från Git Bash.** Använd PowerShell eller GitHubs webbgränssnitt. Det gäller alla `DEPLOY_*`-secrets, inte bara den här.

Steget vägrar därför tidigt om `PATH_REMOTE` inte börjar med `/`:

```bash
case "$PATH_REMOTE" in
  /*) ;;
  *) echo "DEPLOY_PATH är inte en absolut sökväg. Sätt secreten från PowerShell eller GitHubs webbgränssnitt, inte från Git Bash."; exit 1 ;;
esac
```

Poängen är att felet ska ha ett namn. Ett `mkdir -p` utan den kontrollen gör saken sämre, inte bättre: det förvandlar ett tydligt "sökvägen finns inte" till en tyst felaktig katalog som utrullningen sedan skriver 5 MB skräp i.

Paketet skickas med `ssh` och `cat` i stället för `scp`, av ett besläktat skäl: `scp` går sedan OpenSSH 9 över SFTP, som inte har något skal bakom sig och därför varken expanderar `~` eller beter sig som raden efter. `ssh ... "cat > fil" < release.tar.gz` går genom samma skal som `bash -s`-raden. **Skriv inte tillbaka det till `scp`** utan att sätta `-O`.

### Kör `ssh` med `-4`

`mimers.app` och `staging.mimers.app` har **både** en A-post (`185.189.49.45`) och en AAAA-post (`2001:67c:750::30`). Utvecklings-VPS:en har ingen default-route för IPv6, och `ssh` provar AAAA först. Utan `-4` blir felet därför:

```
ssh: connect to host staging.mimers.app port 22: Network is unreachable
```

Det ser ut som att servern är nere. Den är det inte — routen saknas i andra änden av kabeln. Hela raden som fungerar:

```bash
ssh -4 -p 2020 -i ~/.ssh/id_ed25519_retro -o IdentitiesOnly=yes s174280@prime5.inleed.net production
```

Sista ordet är miljövalet som `retro-fakta` läser, och `-o IdentitiesOnly=yes` hör till nyckelvalet. Inget av dem är en del av lösningen på routeproblemet — se § Engångsuppsättning.

Två saker som gör felet svårare än det borde vara:

- **`curl` döljer det.** `curl https://staging.mimers.app/` faller tillbaka till A-posten och svarar 200. En grön `curl` bevisar alltså ingenting om huruvida `ssh` kommer fram.
- **Port 22 timeoutar tyst.** SSH lyssnar på **2020**; ett anrop mot 22 hänger tills `ConnectTimeout` löper ut, vilket är ännu en förklädnad för samma "servern verkar nere".

`DEPLOY_HOST` i utrullningen är värdnamnet, och GitHubs runners har IPv6 — därför har utrullningen aldrig sett det här. Felet finns bara på vägen in från VPS:en.

Verifierat 2026-09-03, när staging skulle tas ur underhållsläge efter issue #136.

## Uppladdningsgränser

Serverns standard är `upload_max_filesize = 2M` och `post_max_size = 8M`, vilket är meningslöst för en produkt som samlar manualer och kvitton. `php_value` i `.htaccess` slår igenom hos inleed — verifierat 2026-08-23 — och `public/.htaccess` följer med i artefakten. Gränserna bor därför **i repot**, inte som handpåläggning på servern:

```apache
php_value upload_max_filesize 64M
php_value post_max_size 72M
php_value memory_limit 256M
```

`.user.ini` fungerar också i princip, men slog inte igenom inom `user_ini.cache_ttl` på 300 sekunder vid testet. `.htaccess` gäller direkt och är därför valet.

Behöver gränsen höjas över vad `.htaccess` tillåter finns CloudLinuxs PHP Selector i DirectAdmin-panelen som andra väg.

Pro-planens `max_file_bytes` är bundet till talet ovan och ligger på 64 MB. Höjs eller sänks `upload_max_filesize` ska plangränsen och `config/files.php` följa med i samma ändring — varför står i [[ADR-0014 Prismodell]].

**Serverns WAF läser PUT-kroppar med formulärtyp.** Imunify360:s WAF framför appen tolkar en kropp med `Content-Type: application/x-www-form-urlencoded` som formulärfält, också när den är en binär fil. Bytes som råkar bilda ett misstänkt fältnamn ger 403 från LiteSpeed och grålistar avsändarens IP, så att nästa anrop får botkontrollen "One moment, please…". Inget av det når `laravel.log`. Loggen finns i inleeds WAF-panel, inte i Imunify360-vyn i DirectAdmin. Verifierat 2026-12-13, se [[ADR-0087 MCP-server för agenter]] § Tillägg 2026-12-13. Botkontrollen kan också möta ett anrop med rätt `Content-Type` (rapporterat av en agent 2026-12-26, orsaken inte utredd), se [[ADR-0087 MCP-server för agenter]] § Tillägg 2026-12-26.

`retention-days: 90` är inte kosmetik. Går artefakten ut går det inte längre att skeppa den commiten till produktion utan att bygga om, och då är bygg-en-gång-principen bruten.

## `.github/workflows/production.yml`

Bygger ingenting. Hämtar artefakten som redan testats på staging.

Sedan staging bygger på taggen i stället för på varje merge (2026-09-07) är **ordningen i releaseritualen bindande**: taggen pushas först, staging bygger och rullar ut, och först när den körningen är grön publiceras releasen. Skapas taggen och releasen i samma andetag — `gh release create --target` — hinner staging inte bli klar, och artefakthämtningen felar. Det är en utebliven utrullning, inte en trasig: kör om jobbet när staging blivit grön.

```yaml
name: Produktion

on:
  release:
    types: [published]

jobs:
  deploy:
    runs-on: ubuntu-latest
    environment: production
    steps:
      - uses: actions/checkout@v4

      - name: Hämta artefakten som testades på staging
        env:
          GH_TOKEN: ${{ github.token }}
        run: |
          SHA=$(git rev-parse HEAD)
          RUN=$(gh run list --commit "$SHA" --workflow staging.yml \
                  --status success --limit 1 --json databaseId -q '.[0].databaseId')
          if [ -z "$RUN" ]; then
            echo "Ingen grön staging-körning för $SHA. Taggen pekar på en commit som aldrig rullats ut på staging."
            exit 1
          fi
          gh run download "$RUN" -n "release-$SHA"

      - name: Rulla ut
        env:
          HOST: ${{ secrets.DEPLOY_HOST }}
          PORT: ${{ secrets.DEPLOY_PORT }}
          USER: ${{ secrets.DEPLOY_USER }}
          PATH_REMOTE: ${{ secrets.DEPLOY_PATH }}
        run: |
          mkdir -p ~/.ssh
          echo "${{ secrets.DEPLOY_KEY }}" > ~/.ssh/id_ed25519
          chmod 600 ~/.ssh/id_ed25519
          echo "${{ secrets.DEPLOY_KNOWN_HOSTS }}" > ~/.ssh/known_hosts

          RELEASE=${{ github.event.release.tag_name }}-$(date +%Y%m%d%H%M)
          case "$PATH_REMOTE" in
            /*) ;;
            *) echo "DEPLOY_PATH är inte en absolut sökväg. Sätt secreten från PowerShell eller GitHubs webbgränssnitt, inte från Git Bash."; exit 1 ;;
          esac

          ssh -p "$PORT" "$USER@$HOST" "mkdir -p $PATH_REMOTE/incoming && cat > $PATH_REMOTE/incoming/$RELEASE.tar.gz" < release.tar.gz
          ssh -p "$PORT" "$USER@$HOST" "bash -s -- $PATH_REMOTE $RELEASE" < deploy/deploy.sh
```

Kontrollen i mitten är värd att lägga märke till: **taggar man en commit som aldrig varit grön på staging avbryts deployen.** Utan den raden är hela resonemanget i ADR-0018 bara en överenskommelse.

## `deploy/deploy.sh`

Körs på servern. Ligger i repot så att den versioneras med koden.

```bash
#!/usr/bin/env bash
set -euo pipefail

APP="$1"          # t.ex. /home/tony/mimers
RELEASE="$2"      # katalognamn för den nya releasen
KEEP=5

DIR="$APP/releases/$RELEASE"

mkdir -p "$DIR"
tar -xzf "$APP/incoming/$RELEASE.tar.gz" -C "$DIR"
rm "$APP/incoming/$RELEASE.tar.gz"

# delade resurser in i releasen
ln -sfn "$APP/shared/.env" "$DIR/.env"
rm -rf "$DIR/storage"
ln -sfn "$APP/shared/storage" "$DIR/storage"

# filleverans (issue 19b): bytena ligger i shared/storage/files, webbroten får
# en _protected-symlänk in i dem. Länken läggs per release — en ny
# releasekatalog har ingen — och före flippen av current nedan, så webbroten
# pekar aldrig på en release utan skydd. .htaccess-regeln kopieras från repot
# vid varje utrullning: en handpåläggning på servern skrivs över, och regeln
# kan inte glida isär mellan miljöerna.
mkdir -p "$APP/shared/storage/files"
ln -sfn "$APP/shared/storage/files" "$DIR/public/_protected"
# Skriv via en punktfil i samma katalog och byt med mv: cp trunkerar målet
# först, och ett avbrutet anrop lämnar datakatalogen utan regler medan förra
# releasen servar. mv är en rename inom samma filsystem och därmed atomiskt.
cp "$DIR/deploy/protected.htaccess" "$APP/shared/storage/files/.htaccess.ny"
mv -f "$APP/shared/storage/files/.htaccess.ny" "$APP/shared/storage/files/.htaccess"

cd "$DIR"
php artisan config:cache
php artisan route:cache
php artisan view:cache

# underhållsläge på den nuvarande releasen
if [ -L "$APP/current" ]; then
  php "$APP/current/artisan" down --retry=30 || true
fi

php artisan migrate --force

ln -sfn "$DIR" "$APP/current"
php "$APP/current/artisan" up
php "$APP/current/artisan" changelog:announce || true

# städa
cd "$APP/releases"
ls -1dt */ | tail -n +$((KEEP + 1)) | xargs -r rm -rf

echo "Utrullad: $RELEASE"
```

**Kontroll av `intl`.** Allra först, före uppackningen, Passport-nycklarna, `artisan down`, migreringarna och länkbytet, kör skriptet `php -r 'exit(extension_loaded("intl") ? 0 : 1);'`. `App\Support\Sort\NameOrder` använder `Collator`, och `composer.json` kräver `ext-intl`. Saknas tillägget skrivs ett fel till stderr som nämner `intl` och att det slås på i panelens PHP Selector för rätt PHP-version, och skriptet avslutas med koden 1. Den gamla releasen ligger då kvar orörd och underhållsläget har aldrig slagits på. Kontrollen prövar kommandoradens PHP; webbens PHP använder panelens inställning för samma version. Att tillägget finns på servern är inte verifierat — det vet vi först efter en utrullning.

Ordningen är medveten:

- **Cacherna byggs före underhållsläget.** Det tunga arbetet sker medan siten fortfarande svarar.
- **`down` körs på den gamla releasen.** Underhållsflaggan hamnar i `shared/storage` och gäller därför båda — det är just därför `storage` är delad.
- **Migrationerna körs innan flippen**, medan ingen trafik finns. Med expand/contract tål den gamla koden det nya schemat, så ordningen är säker även om något går fel.
- **`ln -sfn` är atomiskt.** Det finns inget ögonblick där `current` pekar på ingenting.
- **Versionsnotisen skapas efter `up`** (`changelog:announce`). Den fäller aldrig utrullningen, eftersom releasen redan är live (`|| true`), och steget körs på staging också. Se [[ADR-0106 Ändringsloggen]] § Tillägg 2026-11-30.

## Filleverans

Nedladdningsrutten i issue 19a svarar med `X-LiteSpeed-Location: /_protected/…`, och LiteSpeed levererar bytena med `sendfile()` — se [[ADR-0019 Filleverans]]. Katalogen som URI:n pekar på finns inte i repot; den läggs av `deploy.sh` i varje ny release:

```
$DIR/public/_protected                     →  $APP/shared/storage/files   symlänk
$APP/shared/storage/files/.htaccess           från deploy/protected.htaccess
```

`public_html` är redan en symlänk till `current/public` (§ Engångsuppsättning), så webbroten får en pekare in i `shared/storage/files`, där bytena ligger kvar när releasen städas bort. Länken läggs före flippen av `current`; en ny releasekatalog har ingen `_protected`, och ett fönster där webbroten pekar på en release utan den vore en öppen katalog.

`.htaccess`-regeln kopieras från `deploy/protected.htaccess` vid varje utrullning, av samma skäl som uppladdningsgränserna i `public/.htaccess`: den versioneras med koden och kan inte glida isär mellan miljöerna. En handpåläggning på servern skrivs över nästa gång — det är avsikten.

Regeln är en tillåt-lista som nekar direkt åtkomst men tillåter intern omdirigering:

```apache
RewriteEngine On
RewriteCond %{ORG_REQ_URI} !^/files/[A-Za-z0-9]+(\?.*)?$
RewriteRule ^ - [F,L]

Options -Indexes
```

`%{ORG_REQ_URI}` håller URI:n från det ursprungliga anropet och ändras inte av LiteSpeeds interna omdirigering: ett direkt anrop mot `/_protected/…` har inte formen `/files/{ulid}` och nekas, medan ett anrop mot `/files/{ulid}` behåller den sökvägen och passerar. Regeln är en tillåt-lista, inte en neka-lista på URI:ns textform — filuppslaget görs på en normaliserad sökväg, så en neka-lista på `^/_protected/` hade missat kringgångar som `//_protected/…` eller `/./_protected/…`. En ULID innehåller varken `/`, `.` eller `%`, så ingen sådan variant kan tillfredsställa villkoret. `Options -Indexes` är bältet utöver hängslet: skulle regeln sluta gälla ska en katalogförfrågan ändå inte räkna upp innehållet.

`(\?.*)?` kom med issue 61a: den signerade leveranslänken bär `?expires=…&signature=…`, och innehåller `%{ORG_REQ_URI}` querysträngen nekar villkoret varje signerad nedladdning. Det felet syns bara på servern, aldrig i testsviten — därav att formen är tolerant och att verifieringsskriptet nedan körs för hand.

`FILES_INTERNAL_REDIRECT=true` sätts av Tony i `shared/.env`, en gång per miljö — ingen kod sätter den. Utan den strömmar appen filerna genom PHP med samma headers: allting fungerar, och det enda som märks är att processpoolen tar slut den dag någon laddar ner mycket.

`FILES_URL=https://files.mimers.app` sätts på samma sätt, en gång per miljö, och är det som slår på filoriginet: den registrerar rutten `files.deliver` och gör att `files.download` svarar 302 i stället för att leverera bytena själv. Osatt är appen oförändrad och allt är `attachment`, se [[ADR-0019 Filleverans]] § Uppföljning 2026-09-15. Eftersom rutten registreras när ruttabellen byggs slår raden igenom först vid nästa utrullning — `deploy.sh` kör `config:cache` och `route:cache` i varje release.

**Tre felmoder ser ut som appens egen 404.** Saknas `_protected`-symlänken svarar LiteSpeed 404 på en `X-LiteSpeed-Location` appen själv kallade 200, och svaret är identiskt med appens 404 — utan ett spår i appens logg. Sedan issue 167 prövar `App\Support\Files\AttachmentDelivery` att sökvägen finns innan svaret byggs, så en bilaga vars byten är borta svarar 404 ur appen i båda grenarna; före den kontrollen blev den strömmande grenen ett 500 (filens storlek hämtas när svaret byggs, och ett saknat filuppslag kastar) och den interna omdirigeringen ett 200 utan täckning. Den tredje är behörigheterna: disken `files` i `config/filesystems.php` skapar katalogerna `0711` (issue 651), och en katalog med `0700` — Flysystems ärvda standard — når appen men inte LiteSpeed, vars egen 404 då blir svaret. En 404 på en leverans är alltså fortfarande värt att skilja åt: punkt 4 nedan fångar en `files.deliver` som inte finns, och punkt 7 en leverans som inte kommer fram.

Skyddet bevisas mot en utrullad miljö med `deploy/verifiera-filleverans.sh <app-url> <filorigin-url> <ulid-bild> <ulid-svg>`, som gör nio anrop med `curl` och avslutar med kod 1 så fort något avviker:

1. `GET <app>/_protected/` → **403**
2. `GET <app>/_protected/ab/cd/<känd hash>` → **403**
3. `GET <app>//_protected/ab/cd/<känd hash>` → **403** (kringgångsform)
4. `GET <app>/files/{ulid-bild}` med en giltig token → **302** till filoriginet
5. `GET <filorigin>/_protected/ab/cd/<känd hash>` → **403** (samma tillåt-lista där)
6. `GET <filorigin>/login` → **404** (middlewaren som håller filoriginet till leveransen)
7. den signerade länken för bilden → **200**, icke-tom kropp, `inline`, `X-Content-Type-Options: nosniff` och ett `Content-Type` som inte är `text/html`
8. den signerade länken för svg:en → **200**, men `attachment` — en SVG får inte visas inline
9. samma länk med ett förflutet `expires` → **403**

De tre första anropen kräver ingen inloggning; de övriga behöver en bilaga som kontot får läsa och ett sanctum personal access token. Bilagan i fall 4–7 ska vara en bild vars typ står i tillåt-listan, och svg:en i fall 8 en riktig SVG. `text/html` vore ett korrekt svar för en `.html`-bilaga men kan inte skiljas från appens standardsvar, därav kravet att typen inte är den. Fall 9 vrids fram ur den giltiga länken genom att `expires` sätts till ett förflutet värde — signaturen täcker querysträngen, så den manipulerade länken är ogiltig både som förlängd och som utgången, och det är vad skriptet bevisar. Token sätts hellre i `FILES_TOKEN` än som argument: ett argument syns i `ps` på den delade servern och hamnar i skalhistoriken. Kört mot staging efter att filoriginet slagits på, med utdata klistrad i PR-tråden (issue 19b § Beslut 7).

## Rollback

```bash
ls -1dt ~/mimers/releases/       # hitta den förra
ln -sfn ~/mimers/releases/2026-08-04-a3f19c ~/mimers/current
ln -sfn ~/mimers/shared/storage/files ~/mimers/current/public/_protected
php ~/mimers/current/artisan up
```

Tio sekunder. **Databasen rullas inte tillbaka** — se expand/contract i [[ADR-0018 Utvecklingsprocess och deploy]].

Raden med `_protected` återskapar symlänken för filleverans: en release som rullades ut före issue 19b saknar `public/_protected`, och utan raden ger samtliga nedladdningar 404 tills nästa deploy — utan att något i proceduren antyder varför. Länken pekar in i `shared/storage/files`, där bytena och `.htaccess` bor.

**Provad på staging 2026-08-23**, med två releaser av samma kod. `current` flippades till föregående release, sajten kontrollerades, och `current` flippades tillbaka. Sajten svarade 200 i alla tre lägena.

Att mäta att flippen faktiskt togs är knepigare än det låter: två releaser av samma kod ger identiska asset-hashar och identisk Inertia-`version`, så utifrån ser de likadana ut. Provet gjordes därför med en fil som bara fanns i den gamla releasens `public/` — den gav 404 före flippen, 200 efter, och 404 igen efter återställningen.

**LiteSpeed följer den omflippade symlänken direkt**, utan omstart och utan cache-rensning. Det var den tysta risken: cachar webbservern den upplösta sökvägen ser en rollback ut att lyckas utan att ha bytt något.

## Återläsning från backup

När något ska tillbaka ur en backup — en hårdraderad rad, en trasig databas, saknade filer eller hela kontot hos inleed — finns runbooken i [[Återläsning]]. Den börjar i papperskorgen, tar scenarierna i den ordning de inträffar och samlar installationsstegen för hela driftkedjan (42a, 42b, 43 och återläsningstestet). Stegen upprepas inte här.

## Releaseritualen

**En release per vecka** — takten och skälet står i [[ADR-0018 Utvecklingsprocess och deploy]] § Befordranstakt. Här står bara handgreppen.

Steg 1–3 görs på fredagen och ger staging. Steg 4–6 görs på måndagen och ger produktionen. Helgen är Tonys testfönster.

Publiceringen är utrullningen: `production.yml` triggas på `release: published`, och produktionsmiljön har **inga protection rules** på nuvarande kontoplan. Det finns alltså inget godkännandesteg mellan `gh release create` och en flippad `current`. Bocka av listan före kommandot, inte efter.

**1. Fredag: påfyllningen står still och de påbörjade milstolparna är stängda.** Tony sätter inte Build på någon ny milstolpe förrän taggen är satt. Kön bygger färdigt det som redan har Build. När ingen påbörjad milstolpe har öppna issues kvar mergas ändringsloggens post och taggen sätts på `main`.

```bash
gh issue list --state open -L 100
```

Det är milstolparna i releasen som ska vara stängda, inte alla issues. En milstolpe är en fil under `docs/Backlog/`, och den ingår när en PR sedan förra taggen bär ett av dess `Issue NNN` i rubriken. En öppen issue som inte står i någon sådan fil hindrar inte taggen. Handgreppen står i `/staging` (`.claude/commands/staging.md`).

**1b. Ändringsloggens post är mergad.** Den publika sidan `/changelog` hämtar en post per release ur `resources/changelog/` ([[ADR-0106 Ändringsloggen]]). Samla `**Användartext:**`-raderna från varje issue sedan förra taggen. Det är varje milstolpe i releasen plus issuer som bara finns i GitHub, där raden står i en kommentar. Skriv `resources/changelog/vX.Y.Z.md` enligt [[ADR-0106 Ändringsloggen]] § Tillägg 2026-12-26, hur en post skrivs. Där står reglerna, formatet, vem som skriver och när releasen är tyst. Varje release har en fil, också en tyst. Lägg posten i en PR från grenen `changelog-vX.Y.Z`, lista i PR-kroppen vilka användartexter som utelämnats, och merga den före steg 2. PR:en behöver ingen issue och ingen `Closes`-rad: omfångsgrinden räknar inte `resources/changelog/` som kod. `staging.yml` fäller bygget på en tagg som saknar sin post.

```bash
git log --oneline v0.1.0..origin/main -- resources/changelog/
```

**2. Pusha taggen — det är den som bygger staging.** Sedan 2026-09-07 kör `staging.yml` på taggen, inte på merge till `main`. Taggen skapas alltså här, utan release, och releasen publiceras först i steg 5.

**Versionen** är en minor när någon användartext i releasen har slaget `new`, och annars en patch. Den kan inte läsas ur postens rubriker. Förra taggen ger `git tag -l 'v*' --sort=-v:refname | head -1`.

```bash
SHA=$(git rev-parse origin/main)
git tag v0.2.0 "$SHA"
git push origin v0.2.0
```

**3. Staging är grön på taggen.** Bygget och utrullningen ligger i samma jobb, så grön betyder både att artefakten finns och att den gick att rulla ut. Ingen grön körning här betyder ingen artefakt för produktionen att hämta.

```bash
gh run list --workflow staging.yml -L 5 \
  --json databaseId,headSha,status,conclusion \
  -q "[.[] | select(.headSha==\"$SHA\")][0]"
```

Läs av staging på riktigt innan du går vidare — det är hela poängen med att den byggs före releasen och inte samtidigt:

```bash
curl -sS -o /dev/null -w "%{http_code}\n" https://staging.mimers.app
```

Artefakten har 90 dagars retention. Det är gott om tid mellan steg 3 och steg 5, men står taggen kvar obefordrad i månader får den byggas om — kör `staging.yml` på nytt med `workflow_dispatch`.

En agent som ska leverera till staging kör steg 1–3 med `/staging` och stannar efter steg 3. Steg 4–6 är Tonys.

**4. Miljöskillnaderna är genomgångna.** Diffa `.env.example` mot förra taggen och kontrollera att varje ny nyckel antingen har rätt standardvärde i `config/` eller är satt i produktionens `shared/.env`. Punkten går inte att verifiera från GitHub — `shared/.env` finns bara på servern — men sedan [[ADR-0029 Agentens läsåtkomst till servern]] går den att läsa av utan att någon loggar in för hand. `retro-fakta` listar vilka nycklar som är satta, och skriver ut värdet för de ofarliga.

```bash
git diff v0.1.0..origin/main -- .env.example
ssh -4 -p 2020 -i ~/.ssh/id_ed25519_retro -o IdentitiesOnly=yes s174280@prime5.inleed.net production
ssh -4 -p 2020 -i ~/.ssh/id_ed25519_retro -o IdentitiesOnly=yes s174280@prime5.inleed.net staging
```

Läs samtidigt av avsnittet **Kön** i utdatan. `köarbetare:` ska säga *schemalagd i routes/console.php*, och `jobs` ska inte ha rader som ligger kvar mellan två körningar. Kön dras av schemaläggaren sedan [[ADR-0031 Köarbetaren körs av schemaläggaren]] — en tom `jobs` med en arbetare betyder att kön töms, samma tabell utan arbetare betyder att exporten aldrig blir klar.

**5. Publicera.** Taggen finns redan från steg 2, så `--verify-tag` används i stället för `--target`: det får kommandot att vägra om taggen mot förmodan saknas, i stället för att skapa en ny och starta ett staging-bygge som produktionen sedan kapplöper. Release notes grupperas per milstolpe.

```bash
gh release create v0.2.0 --verify-tag \
  --title "v0.2.0 — M4 i produktion" --notes-file notes.md
```

Publiceringen är utrullningen. Felar `production.yml` på *"Ingen grön staging-körning"* betyder det att steg 3 inte var klart — inget är utrullat, kör om jobbet när staging blivit grön.

**6. Följ utrullningen och verifiera.** Migrationerna körs av `deploy.sh` med underhållsläge runt sig; loggen är det enda stället de syns.

```bash
gh run list --workflow production.yml -L 1
gh run view RUN_ID --log | grep -E "DONE|Utrullad|error"
curl -sS -H "Accept: application/json" -w "\nHTTP %{http_code}\n" https://mimers.app/api/containers
```

Sista raden ska ge `401 auth.unauthenticated`, inte `404`. En `404` betyder att rutterna är gamla — `current` pekar på fel release, eller `route:cache` kördes mot en halv utrullning.

Går något fel: se § Rollback, och kom ihåg att databasen inte följer med tillbaka.

### Patchrelease och rättning under helgen

En patch byggs från förra releasens tagg, aldrig från `main`: `main` bär köarbete som ingen har testat. Se [[ADR-0018 Utvecklingsprocess och deploy]] § Tillägg 2026-12-20.

```bash
git switch -c release/v0.80 v0.80.0      # finns grenen redan: git switch release/v0.80
git cherry-pick <rättningens commit på main>   # PR:erna squash-mergas, så det är en vanlig commit
git push origin release/v0.80
git tag -a v0.80.1 -m "v0.80.1" && git push origin v0.80.1
```

Ändringsloggens post för `v0.80.1` måste finnas i den taggade commiten. Plocka därför in postens commit på grenen före taggen, på samma sätt som rättningen. Sedan gäller steg 3–6 som vanligt. Under helgen betyder det att Tony testar `v0.80.1` på staging och publicerar den på måndagen i stället för `v0.80.0`.

## Minutbudgeten

GitHub Actions-kvoten sprack 2026-09-07: förbrukningen låg över 100 % av kvoten på en org som ligger på Free-planen (2 000 minuter i månaden). Mätt på september månads 404 körningar, som täcker sju dagar och 80 mergade PR:er:

| Jobb | Körningar | Debiterat | Faktisk tid | Per månad |
|---|---:|---:|---:|---:|
| CI / test | 134 | 280 min | 217 min | 1 200 |
| Granskning | 181 | 185 min | **18 min** | 793 |
| CI / process | 134 | 134 min | **16 min** | 574 |
| CI / migreringar | 88 | 114 min | 89 min | 489 |
| Staging / build | 81 | 81 min | 43 min | 347 |
| Staging / deploy | 81 | 81 min | 22 min | 347 |
| **Summa** | **702** | **878 min** | 406 min | **~3 760** |

**Diagnosen är inte att något kör för länge — det är att för mycket kör som eget jobb.** GitHub debiterar lägst en hel minut per *jobb*, oavsett om det tog sex sekunder. 878 debiterade minuter mot 406 faktiska betyder att 54 % av notan var avrundning. Granskningsgrinden ensam kostade 793 minuter i månaden för 18 minuters arbete.

Fem ändringar, alla gjorda 2026-09-07:

1. **Processgrindarna blev steg i `test`** i stället för ett eget `process`-jobb. −574 min/mån. `if: ${{ !cancelled() }}` bevarar det parallella jobbets enda verkliga fördel: att båda utfallen syns i samma körning.
2. **Granskningsgrinden flyttade in i kön.** `granskning.yml` är borttagen; kön läser granskningsutfallet i samma andetag som mergen (sedan [[ADR-0108 Agentkön som tillståndsmaskin]] ur tillståndskommentaren på PR:en, bundet till den granskade commiten). −793 min/mån, och spärren blev starkare — se § Granskningsgrinden nedan.
3. **`migreringar` blev en egen, sökvägsfiltrerad workflow.** Bara 18 av 80 PR:er rörde en migrering. −380 min/mån.
4. **Staging bygger och rullar ut i ett jobb.** −347 min/mån.
5. **Staging kör på versionstaggen, inte på merge till `main`.** −347 min/mån, och beslutet är uttryckligen tillfälligt: så länge inga testare är ombord och ingen milstolpe är utrullad behöver staging inte spegla varje mellansteg. Återinförs när produkten har testare.

Kvar: ~1 400 min/mån mot 2 000 i kvot.

### Mätningen 2026-12-18

Repot är publikt, så Actions-minuterna på GitHubs vanliga runners kostar ingenting. Kvoten ovan gällde ett privat repo. December låg ändå på 9 815 debiterade minuter efter 18 dagar, alltså ~20 000 i månaden. Blir repot privat blir det ~$90 i månaden på både Free och Team. Team ingår med 3 000 minuter och Free med 2 000, och överskottet kostar $0.006 per minut på båda.

| Workflow, 15–18 december | Minuter | Andel |
|---|---:|---:|
| `MariaDB / sviten`, vid varje push till `main` | 865 | 44 % |
| CodeQL, GitHubs default setup (js/ts, python, actions) vid push och PR | ~570 | 29 % |
| `CI / test` | 481 | 25 % |
| Övrigt | ~40 | 2 % |

Avrundningen till hel minut per jobb stod för 13 %, mot 54 % i september. Åtgärden var att köra `mariadb.yml` per natt och på versionstaggen ([[M176 MariaDB-sviten per natt och per release]]). Det ger ~30–40 körningar i månaden i stället för ~600. CodeQL får stå kvar: det är gratis så länge repot är publikt, och för ett privat repo krävs GitHub Code Security. Förbrukningen läses av igen 14 dagar efter att ändringen mergats.

### Granskningsgrinden

`granskning.yml` gjorde `review:approved` till ett merge-hinder genom att vara en röd check. Två skäl till att den flyttade in i kön i stället för att bara köras mer sällan:

**Den var dyr för vad den gjorde.** En API-fråga om en etikett, sex sekunder, 181 gånger i veckan, en debiterad minut styck.

**Den var svagare än den såg ut.** En check speglar etikettläget vid *körningen* — togs etiketten bort efteråt syntes det inte, vilket är precis varför kön hade ett omläsningsknep med 20 sekunders paus inbyggt. Och verkställigheten satt aldrig i checken: repot saknar branch protection, så det enda som någonsin stoppat en merge är kön själv. Att läsa etiketten i samma andetag som mergen är alltså både billigare och mer korrekt.

Kravet är ovillkorligt i kön, till skillnad från i workflowen. Den fick undanta retro-, process- och skuldgrenar eftersom den körde på varje PR, även dem Tony mergar för hand; kön mergar bara sina egna implementations-PR:er.

### Om det spricker igen

Nästa steg är en **självhostad runner** — självhostade minuter är gratis, och repot är privat, så risken med otillförlitliga fork-PR:er finns inte. Den kan inte bo på VPS:en som kör agentkön: 2 kärnor, 2 GB RAM och ~2,7 GB ledigt disk räcker inte för `test` plus en MySQL-tjänst vid sidan av kön. Det skulle behöva en egen gäst på Proxmox-värden.

## Övervakning

Beslutet står i [[ADR-0079 Övervakning]]; kodarbetet i [[M61 Övervakning]]. Hemligheterna står i tabellen under § Miljöer och secrets i GitHub. Utan `SENTRY_LARAVEL_DSN` är Sentry avstängt, och en saknad hemlighet fäller aldrig utrullningen.

### Uppsatt i Sentry (2026-11-14)

Tony har gjort det här för hand:

- **Organisationen `mimers` ligger i EU-regionen** (`de.sentry.io`). Regionen väljs vid kontoskapandet och går inte att byta senare.
- **Två projekt:** `mimers-php` (Laravel) och `mimers-js` (Vue). De har var sin DSN, som ligger i `SENTRY_LARAVEL_DSN` respektive `SENTRY_JS_DSN`.
- **DPA:n är godkänd.** Sentry är personuppgiftsbiträde, se [[Registerförteckning]].
- **Tillgänglighetskoll** mot `https://mimers.app/up` (var 60:e sekund, environment `production`) och `https://staging.mimers.app/up` (var 300:e sekund, environment `staging`). Båda ligger i `mimers-php`, och larmet går efter tre missar i rad. Kollarna är inställda i Sentry, inte i koden.
- **GitHub-miljöerna** `staging` och `production` har `SENTRY_LARAVEL_DSN`, `SENTRY_JS_DSN` och `SENTRY_ENVIRONMENT`. `staging` har dessutom `SENTRY_AUTH_TOKEN` (`org:ci`) för källkartorna.
- **Larmen** går som e-post till kontots adress, som vidarebefordras hos inleed. Gratisnivån tillåter bara en användare i organisationen, så det finns ingen att fördela larmen på.

Att göra om något av det måste göras om: kollarna och larmreglerna ligger bara i Sentry och finns inte i repot.

**Källkartorna löses bara upp om den uppladdade filen är byte för byte den som levereras** (issue 1371, MIMERS-JS-1). Sentry matchar på debug-id, men slår sedan upp rad och kolumn i den uppladdade kopian av bundlen. Pluginens CLI lägger in en egen debug-id-snutt överst i kopian, på en ny rad, om den inte känner igen den som redan finns. Rolldowns minifierare skriver snuttens strängar med baktick, och det känner CLI:n inte igen. Kartan skjuts då en rad i kopian men inte i filen vi levererar, och varje ram i appens bundle får `js_invalid_sourcemap_location`. `vite.config.js` har därför en liten plugin (`debugIdCitattecken`) som byter tillbaka de två strängarna till vanliga citattecken efter minifieringen. Tecknen är lika många, så kolumnerna stämmer. Kontrollen om det börjar gå fel igen: ladda ner artefaktpaketet (`sentry api "projects/mimers/mimers-js/artifact-lookup/?release=<tagg>&debug_id=<id>"`, sedan `?download=`-länken) och jämför radantalet i `.js` med bundlen på `https://mimers.app/build/assets/`. Skiljer de sig åt har CLI:n injicerat en gång till.

### Prestandaloggen

Förfrågningar över 1000 ms och databasfrågor över 200 ms skrivs till loggkanalen `performance` (`daily`, JSON, en rad per händelse). På servern ligger den i `shared/storage/logs/` (en fil per dag, `performance-ÅÅÅÅ-MM-DD.log`, via symlänken `storage/` i releasen) och sparas i **30 dagar**, sedan tar Laravel bort de äldre filerna. Loggen bär ruttnamn, tid och antal frågor, men ingen användare, IP eller URL med parametrar. Veckosammanställningen mejlas måndagar 06:00 till `OPS_EMAIL`.

## Branch protection

**Medvetet uppskjuten 2026-08-23** — kontoplanen tillåter det inte, och Tony valde att inte uppgradera för det. Se § Kontoplanen tar bort tre av spärrarna och [[ADR-0018 Utvecklingsprocess och deploy]] § Spärrarna är uppskjutna. Listan står kvar som specifikation för den dag den går att verkställa, och som beskrivning av vad som gäller på disciplin tills dess.

Under repots *Rules* eller *Branch protection* för `main`:

- kräv pull request före merge
- kräv en godkänd granskning
- kräv att `CI / test` är grön
- kräv att grenen är uppdaterad mot `main` före merge
- blockera force push och radering
- **inkludera administratörer** — annars gäller inget av ovanstående för Tony, och undantaget kommer att användas en sen kväll

## Vad issue 0 ska bevisa

**Avklarat 2026-08-23.** Alla sex punkterna nedan är bevisade; `v0.0.1` gick i produktion samma dag och `https://mimers.app` svarar. Produktionen står sedan 2026-09-03 på `v0.1.0` med M0–M3. Listan står kvar som beskrivning av vad kedjan gör, inte som en checklista att beta av igen.

En tom Laravel, utan en rad domänkod, som:

1. får en PR att bli grön i `ci.yml`
2. hamnar på staging automatiskt vid merge
3. svarar på `https://staging.mimers.app`
4. skeppas till produktion via en release `v0.0.1` med Tonys godkännande — som i dag är en handpåläggning, inte en spärr
5. kan rullas tillbaka med ett symlänkbyte
6. har en fungerande minutcron på båda miljöerna

Kedjan tog fem försök att få igenom första gången. Alla fem felen var av samma sort — sådana som bara syns skarpt — och de står dokumenterade i § Vägen in på servern och § Paketering, eftersom nästa person annars kommer att gissa på flakighet.

## Läget på GitHub och hos inleed

Avstämt 2026-08-23. Allt som går att förbereda innan det finns kod är gjort.

**Klart i repots inställningar**

- miljöerna `staging` och `production` finns, med alla sex `DEPLOY_*`-secrets i båda
- egen deploynyckel per miljö, ed25519, utan lösenfras. Båda verifierade genom en faktisk inloggning innan de sattes som secret. Privatnycklarna finns bara som GitHub-secrets — de går inte att läsa tillbaka, och behövs en ny genereras den om.
- `DEPLOY_KNOWN_HOSTS` innehåller serverns tre värdnycklar, med fingeravtrycken jämförda mot en uppkoppling som redan var betrodd

**Klart hos inleed**

- sajter och DNS för alla tre värdnamn: `staging.mimers.app`, `files.mimers.app` och `files.staging.mimers.app`. Filsubdomänen per miljö behövs för att [[ADR-0019 Filleverans]] ska gå att testa mot en utrullad staging och inte mot produktionens filer.
- webbroten för både `mimers.app` och `staging.mimers.app` är symlänkar till respektive `current/public`. Filsubdomänerna behåller sina riktiga kataloger — de pekas aldrig om, de får bara `_protected`-symlänken.
- `shared/.env` i båda miljöerna, `chmod 600`, med egen genererad `APP_KEY`. De finns bara på servern.
- en databas per miljö — `s174280_mimers` och `s174280_mimers-staging` — verifierade från servern: MariaDB 10.6.27 (historik — servern kör 11.4.13 sedan senast 2026-11-18), tomma, med rättigheter att skapa och ta bort tabeller. Kontot hade inget databastak i vägen.
- båda baserna ändrade från `latin1_swedish_ci` till `utf8mb4` / `utf8mb4_unicode_ci`, medan de var tomma. Laravel sätter teckenuppsättning per anslutning och per tabell ändå, men nu kan ingenting ärva fel standard.
- minutcron per miljö, med absolut sökväg till `/usr/local/bin/php`
- **LiteSpeed står framför PHP på samma maskin.** Det finns ingen proxy framför den och ingen lastbalanserare. `REMOTE_ADDR` för ett inkommande anrop är därför den riktiga klienten, inte en proxy, och LSAPI sätter schemat självt — `https://mimers.app` levererade korrekta absoluta URL:er redan i `v0.0.1`, innan `TrustProxies` fanns i kodbasen. Betrodd proxy är alltså loopbacken och ingenting annat: `trustProxies(at: ['127.0.0.1', '::1'])` i `bootstrap/app.php`. Litar appen på fler adresser än så kan vilken klient som helst sätta `X-Forwarded-Host` och styra vilken domän signerade länkar pekar på, och `X-Forwarded-For` och därmed vilken IP rate limiting räknar på. Fastställt i issue 4.

**Saknas**

- **branch protection och required reviewer.** Uppskjutet, inte bortglömt — se § Kontoplanen tar bort tre av spärrarna. Ska inte bockas av; ska tas upp igen om fler än agenten börjar pusha.

### En röjd nyckel, och vad den lärde oss om `authorized_keys`

En privat nyckel, `claude_rsa`, låg kvar i serverns egen `~/.ssh/`, och dess publika halva stod i `authorized_keys` — den låste alltså upp maskinen den låg på. Den hämtades hem, togs bort från servern, och raden ersattes 2026-08-23 av ett nytt nyckelpar. Verifierat: den nya nyckeln loggar in, den röjda raden är borta.

Två saker att ta med sig:

- **`authorized_keys` innehåller numera driftkritiska rader.** `github-actions-staging` och `github-actions-production` är deploykedjans enda väg in. Faller de bort slutar utrullningen fungera — och det märks först vid nästa release, inte när misstaget görs. Sedan [[ADR-0029 Agentens läsåtkomst till servern]] står där även `claude-retro`, som till skillnad från de två andra är låst med `command=` och inte kan rulla ut något. `retro-fakta` skriver ut filens radkommentarer — bara namnen, aldrig nyckelmaterial — så bortfallet går att upptäcka innan nästa release.
- **Redigera därför aldrig filen genom DirectAdmins SSH Keys-sida.** Den skriver om `authorized_keys` i sin helhet. Vid nyckelbytet ovan överlevde deployraderna, men ordningen i filen ändrades, vilket visar att hela filen skrevs om. Lägg till och ta bort additivt över shell, med en backup före.

## Testkontot

Tony testar på staging och vill köra samma tester i produktion. Det finns ingen import och ingen kloning av ett konto mellan miljöerna, så kommandot `testkonto:skapa` bygger **samma testkonto i båda**: tre containers, minst trettio items med kategorier, taggar, bilagor, lån, kostnader, schema, favorit och papperskorg. Namnen är fasta och datumen räknas från dagens datum. Allt skapas genom appens egna actions. Se issue 1107.

```bash
ssh -4 -p 2020 s174280@prime5.inleed.net
cd /home/s174280/mimers-staging/current && php artisan testkonto:skapa test@example.com   # staging
cd /home/s174280/mimers/current && php artisan testkonto:skapa test@example.com           # production
```

- Lösenordet frågas två gånger och är aldrig ett argument.
- I production frågar kommandot `confirm()` först; `--force` hoppar över frågan.
- Finns adressen redan, i någon skiftlägesform, avslutar kommandot med exit 1 och skriver ingenting. Det raderar aldrig något.
- Står adressen i `internal_pro_emails` får kontot internt Pro, annars den plan registreringen ger. Kommandot skriver ut vilken.
