# Incidentplan

Det här är vad som görs från larm till efterarbete när ett intrång är bekräftat. Den är skriven för den som följer den under press — Tony, eller en agent klockan två på natten — och i samma ton som [[Återläsning]]: stegen kommer i den ordning de görs, och varje steg har en punkt där det är klart. Besluten bakom står i [[ADR-0104 Säkerhetslöften]] § 5 och § 12.

Två klockor styr allt: **24 timmar** till besked till kunderna och **72 timmar** till anmälan till IMY. Båda börjar i steg 1.

Kommandona körs över SSH på produktionsservern hos inleed, i `~/mimers/current` (se [[Pipeline]]). Inget här körs av en agent utan att Tony sagt att intrånget är bekräftat.

## 1. Bekräfta

Ett intrång är **bekräftat** när det finns belägg för att någon obehörig har läst, ändrat eller raderat uppgifter i systemet, eller har haft möjlighet att göra det med en nyckel eller en inloggning som inte var deras. Ett larm, en misstanke eller ett konstigt loggmönster är inte det — det är anledning att undersöka. Läcker en nyckel, men ingenting tyder på att den använts, räknas det som ett intrång tills motsatsen är visad om nyckeln gav läsning av kunduppgifter.

**Tony avgör.** Ingen annan sätter klockan i gång, och agenten som följer planen frågar honom innan den går vidare till steg 2.

- [ ] Skriv ner tidpunkten, i UTC och med datum, i ärendet och i första raden av anteckningarna: `Bekräftat: 2026-MM-DD HH:MM UTC`.
- [ ] Räkna ut de två tidsgränserna och skriv ner dem: besked senast `+24 h`, IMY senast `+72 h`.

**Klar när:** tidpunkten och de två gränserna är nedskrivna.

## 2. Begränsa

Stäng vägarna in, i den här ordningen. Gör steg 3 (spåren) *innan* du återställer något, men det hindrar inte att du stänger dörrar först.

**a. Ta ner sajten vid behov.** Pågår intrånget fortfarande, eller är koden misstänkt ändrad:

```bash
php artisan down --secret="<engångsord>"   # du kommer in med /<engångsord>; andra får 503
```

Generera ett nytt slumpord vid varje tillfälle. Skriv det inte i incidentanteckningarna eller i någon commit. Nedstängningsläget ligger under `storage/`, som är delad, så det överlever en utrullning under incidenten. Avsluta med `php artisan up` när steg 6 är klart.

**b. Gör varje inloggning ogiltig.**

```bash
php artisan security:revoke-all           # visar antalen och frågar
php artisan security:revoke-all --force   # utan fråga
```

Kommandot raderar alla webbsessioner, alla API-token (`personal_access_tokens`) och alla agenters OAuth-token. Agenterna och deras rättigheter står kvar och ansluter igen med ett nytt godkännande. Användarna får **inget** mejl av kommandot — beskedet går i steg 4. Raden `system.revoke_all` i säkerhetsloggen bär antalen.

**c. Byt de nycklar som kan vara röjda.** Byt varje nyckel angriparen kan ha nått, och byt hellre en för mycket. Ändrar du bara `shared/.env` för en nyckel som kommer från en GitHub-secret får du tillbaka den röjda nyckeln vid nästa utrullning ([[Pipeline]] § Miljöer och secrets i GitHub, [[ADR-0030 Miljövariabler ur GitHubs secrets]]):

| Nyckel | Var den finns | Så byts den |
|---|---|---|
| Databaslösenordet | `shared/.env` (`DB_PASSWORD`) och inleeds panel | Nytt lösenord i panelen, samma värde i `.env` |
| Deploynyckeln | GitHub-secret och `authorized_keys` på servern | Ny nyckel, ta bort den gamla på servern och i GitHub ([[Pipeline]]) |
| Backupnyckeln | `backup.env` på VPS:en och `command=`-raden på servern | Ny nyckel, ta bort den gamla ([[Återläsning]] § Installation av driftkedjan) |
| Mailgun | GitHub-secret i miljöerna `staging` och `production` (`MAILGUN_SECRET`, `MAILGUN_WEBHOOK_SIGNING_KEY`); utrullningen skriver dem till `shared/.env` | Skapa nya nycklar i Mailguns panel, uppdatera secreten i båda miljöerna och rulla ut igen. Rulla ut innan den gamla nyckeln dras in |
| Sentry | GitHub-secret (`SENTRY_LARAVEL_DSN`) | Ny nyckel i Sentry, sedan secret och utrullning som för Mailgun. `SENTRY_JS_DSN` är offentlig och behöver inte bytas. `SENTRY_AUTH_TOKEN` finns bara som secret i `staging` och når aldrig servern; byt den bara om GitHub-kontot kan vara röjt |
| Paddle | GitHub-miljöns secret | Samma väg som övriga: GitHub-miljöns secret, som utrullningen för till `shared/.env`. Listan som avgör vad som förs över är `env:`-blocket i `production.yml` |
| `DRIFT_TOKEN` | `shared/.env` och VPS:ens `backup.env` | Nytt värde på båda ställena |
| `APP_KEY` | `shared/.env` | Se nedan |

**d. Rotera `APP_KEY` — med den gamla kvar.** Två kolumner är krypterade med nyckeln: `user.totp_secret` och `webhook_endpoint.secret`. Sätt den nya nyckeln i `APP_KEY` och den gamla i `APP_PREVIOUS_KEYS` (kommaseparerad lista), så att de fortfarande går att läsa:

```bash
php artisan key:generate --show           # skriver den nya nyckeln, ändrar ingenting
# I shared/.env:  APP_KEY=<ny>   APP_PREVIOUS_KEYS=<gammal>
php artisan config:clear
```

Kryptera sedan om värdena med den nya nyckeln, eller be användarna slå på TOTP igen och skapa om sina webhookar. Ta bort den gamla nyckeln ur `APP_PREVIOUS_KEYS` först när allt är omkrypterat. Är den gamla borta helt gäller [[Återläsning]] § Om APP_KEY är borta.

**Klar när:** `security:revoke-all` har körts och `system.revoke_all` finns i säkerhetsloggen, varje nyckel i tabellen är bytt och bockad av, och `APP_KEY` är roterad.

## 3. Säkra spåren

**Före** något återställs, och före en ny release skriver över kodkatalogen: kopiera loggarna till en plats angriparen inte når.

```bash
mkdir -p ~/incident-$(date -u +%Y%m%dT%H%M)
cp -a ~/mimers/shared/storage/logs/. ~/incident-*/        # laravel.log och performance.log
# Webbserverns åtkomst- och fellogg: se raden om overifierat nedan
# Säkerhetsloggen är en databastabell, ingen fil, och följer inte med storage/logs/:
mysqldump --defaults-extra-file=<fil med uppgifterna> <databas> security_log audit_log > ~/incident-*/loggar.sql
```

Laravel- och prestandaloggarna ligger i `shared/storage/logs/` ([[Pipeline]] § Kataloglayout på servern och § Prestandaloggen). **Overifierat:** webbserverns loggar hos inleed — inleeds panel (Loggar) eller `~/logs/`. Kontrollera vid första övningen och rätta sedan. Exporten av säkerhetsloggen måste vara gjord före steg 6, annars skriver återläsningen över spåren.

Hämta kopiorna till VPS:en och rör dem inte mer. Säkerhetsloggen gallras efter tolv månader; en dump av den hindrar att bevisen faller bort under utredningen.

**Klar när:** laravel.log, prestandaloggen, säkerhetsloggen och webbserverns loggar är kopierade och hämtade.

## 4. Besked till kunderna inom 24 timmar

Från tidpunkten i steg 1. Beskedet går till varje kontoägare med `owners:notify`, och det skrivs med det vi *då* vet — hellre ett kort och sant besked i tid än ett fullständigt för sent ([[ADR-0104 Säkerhetslöften]] § 5).

1. Kopiera mallen nedan till en fil, fyll i och läs igenom.
2. Prova först: `php artisan owners:notify incident incident.md --dry-run` skriver antalet mottagare och ämnet, men skickar ingenting.
3. Skicka: `php artisan owners:notify incident incident.md`
4. Kompletteringar går med samma kommando och en ny fil, när det finns något nytt att säga.

Kommandot skriver `system.owners_notified` i säkerhetsloggen med antalet och filens SHA-256, aldrig innehållet. Spara filen tillsammans med loggkopiorna.

### Mall för beskedet

```markdown
# Security incident at Mimers

On [date] at [time] UTC we confirmed that [what happened, in one or two plain
sentences: who or what got access, and how it was found].

## What is affected

[Which data: for example account details, items and containers, uploaded files,
agent connections. Say what is NOT affected when we know that. If we do not
know yet, say so.]

## What we have done

- We signed out every device and revoked every API token and agent connection.
- We changed the keys that could have been exposed.
- [Other measures.]

## What you should do

- Change your password.
- Review your active sessions and your agent connections under Settings →
  Security, and remove anything you do not recognise.
- [If TOTP or webhooks are affected: turn two-factor authentication on again
  and recreate your webhooks.]
- Be careful with messages that claim to come from us.

You will be signed out and need to log in again. Agents reconnect with a new
approval.

We will write again when we know more. Questions: [address].
```

**Klar när:** beskedet är skickat, tidpunkten är noterad, och filen är sparad.

## 5. IMY inom 72 timmar

Ett intrång som rör personuppgifter anmäls till Integritetsskyddsmyndigheten (IMY) senast 72 timmar efter att vi fått kännedom om det, enligt GDPR art. 33 — om det inte är osannolikt att det medför en risk för de registrerades fri- och rättigheter.

- **Var:** IMY:s e-tjänst för anmälan av personuppgiftsincident på imy.se ("Anmäl personuppgiftsincident"), `https://www.imy.se`. Spara kvittot.
- **Vad som behövs:** vad som hänt och när; vilka kategorier av uppgifter och ungefär hur många registrerade och poster; kontaktuppgifter till den som kan ge mer; sannolika konsekvenser; vilka åtgärder vi vidtagit och planerar. Saknas något vid 72 timmar skickas anmälan ändå, med det vi vet, och kompletteras senare.
- **Biträdesrollen.** För det användare lagrar hos oss är Mimers personuppgiftsbiträde åt kunder som är personuppgiftsansvariga ([[Registerförteckning]] § Användarens innehåll). Vi underrättar dem **utan onödigt dröjsmål** — det är beskedet i steg 4, och det ska inte vänta på IMY-anmälan. Anmälan till IMY för *deras* behandling är deras, men vi ger dem det de behöver för den.
- Är en kunds uppgifter rörda och risken hög för de registrerade, kan IMY begära att även de registrerade informeras (art. 34). Ta det med Tony.

**Klar när:** anmälan är inskickad eller beslutet att inte anmäla är skrivet ner med skäl, och kvittot är sparat.

## 6. Återställ

Är koden eller datan ändrad — eller kan du inte visa att den inte är det — återställ från en **känd ren backup** enligt [[Återläsning]], scenario B (databasen) och C (filerna). Välj en dump från *före* första tecknet på intrånget, och låt koden komma från en ren release, inte från katalogen som angreps.

Efter återläsningen:

1. **Tillämpa raderingarna igen** ([[Återläsning]] § Efter varje återläsning). Raderad användardata lever kvar i backuper och kommer tillbaka med en återställning.
2. Kör `php artisan security:revoke-all --force` en gång till: en återställd databas kan innehålla sessioner och token som angriparen skapade eller stal.
3. Kontrollera att de nya nycklarna från steg 2 fortfarande gäller — en återställd `.env` är en gammal `.env`.
4. `php artisan up` (stänger nedstängningsläget från steg 2a).

**Klar när:** sajten svarar 200, inloggning fungerar, raderingarna är tillämpade och nycklarna är de nya.

## 7. Efterarbete

Inom en vecka, medan det är färskt:

- **Tidslinje:** från första tecknet till stängd dörr, med klockslag. Bekräftelsen, beskedet och anmälan är tre av raderna.
- **Orsak:** hur angriparen kom in, och varför vi inte såg det tidigare.
- **Åtgärder:** vad som gjordes, och vad som återstår.
- **En issue per lärdom.** Ingen lärdom stannar som en mening i en rapport. Skapa issuer enligt arbetssättet, och uppdatera den här planen om något i den visade sig vara fel eller saknas.
- Skicka en sista komplettering till kunderna när orsaken är känd (`owners:notify incident`, steg 4).

**Klar när:** rapporten finns, varje lärdom har en issue, och planen är uppdaterad.
