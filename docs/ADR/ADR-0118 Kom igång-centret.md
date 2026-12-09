# ADR-0118 Kom igång-centret

**Status:** Antagen 2026-12-06 · Bygger vidare på [[ADR-0094 Hjälpcentret]], [[ADR-0079 Övervakning]] och [[ADR-0043 Tre loggar]] · Ersätter tipsytan från [[M19 Dashboarden]] § 128 · [[ADR-index]] · Tillägg 2026-12-08: brickan i hjälten

Tonys beslut 2026-12-06, efter ett designförslag om ett *Getting Started Center* och ett tekniskt förslag från Claude samma dag. Tony svarade ja på förslagets fyra frågor, med ett undantag: agentsteget visas som teaser på Free i stället för att döljas. Det som står som *utformat av Claude* har Tony inte godkänt uttryckligen. Allt annat är Tonys.

## Kontext

- En ny användare möter en tom dashboard och en tipsyta med tre tips (`App\Support\Tips`: `containers`, `structure`, `schedules`). Ingenting visar vad hon har gjort och vad som är nästa steg.
- Förslaget bad om ett permanent kom igång-center: moduler som lär ut, en knapp till rätt ställe i appen, och ett klart-läge som servern räknar ur befintlig data. Det fick inte bli en spärrande guide eller ett andra system som bokför vad det första gör.
- Allt som behöver prövas finns redan som rader med mjukradering och ett åtkomstomfång. Hjälpcentret ([[ADR-0094 Hjälpcentret]]) har artiklar med bilder och video, och tipsytan har redan en tabell för det personen kryssat bort (`dismissed_tip`).

## Beslut

### 1. Klart-läget räknas, det sparas inte (Tony 2026-12-06)

Varje steg prövas mot databasen när sidan eller dashboarden visas. Ingen ny tabell, ingen händelse, ingen cache. Raderas det sista som uppfyllde ett steg är steget inte klart längre, och återställs det ur papperskorgen är det klart igen.

### 2. Stegen är en lista i koden (utformat av Claude)

`App\Support\GettingStarted\Steps` håller stegen i ordning, i samma form som `App\Support\Tips`. Varje steg har `key`, `section` (`basics`, `first_workspace`, `make_it_yours`, `advanced`), `type` (`learn` eller `do`), `articles` (id:n ur hjälpcentret) och, för ett `do`-steg, sitt mål i appen. Ordningen i listan är rekommendationens ordning. Ett nytt steg är en ändring i listan, ingen migrering.

Två typer och inga fler: `learn` lär ut och har inget klart-läge, `do` har ett villkor som servern prövar.

### 3. Stegen i första versionen (Tony 2026-12-06)

Två definitioner håller villkoren korta:

- **Egen container:** `account_id` är personens konto, `inbox_user_id IS NULL` och `deleted_at IS NULL`.
- **Räknat item:** ett item som inte är raderat och som antingen ligger i en egen container, eller som personen skapat (`created_by_user_id`) i en container hon fortfarande når genom `Container::scopeAccessibleBy()`. Item i inboxen räknas inte.

| Nyckel | Avsnitt | Typ | Klart när | Målet |
|---|---|---|---|---|
| `containers_and_items` | basics | learn | — | — |
| `structure` | basics | learn | — | — |
| `create_container` | first_workspace | do | Minst en egen container finns | `/containers/create` |
| `add_item` | first_workspace | do | Minst ett räknat item finns | Nytt item i den egna container som skapades senast |
| `upload_document` | first_workspace | do | En bilaga som inte är raderad, med `item_id` satt, på ett räknat item eller på personens inbox-item | Filfliken på det första räknade itemet, annars inboxen |
| `create_task` | make_it_yours | do | Ett `schedule` som inte är raderat, på ett räknat item eller på inbox-itemet. Pausade och avslutade engångsuppgifter räknas | `/tasks/create` |
| `add_field` | make_it_yours | do | Ett `item_field` som inte är raderat, i en egen container. Fält ur en mall räknas | Fälten i en egen container |
| `costs` | make_it_yours | learn | — | — |
| `secure_account` | make_it_yours | do | `user.totp_confirmed_at` är satt, eller en rad i `passkey` finns | `/settings/security` |
| `share_container` | advanced | do | På en egen container: en `container_access` med `revoked_at IS NULL` och `expires_at` tom eller framtida, eller en `invitation` med `status = 'pending'` och `expires_at` i framtiden | Delningsfliken i en egen container |
| `connect_agent` | advanced | do | En rad i `agent` med personens `user_id`; pausad räknas | `/settings/agents` |

Delade containrar räknas inte för `create_container`, och för `add_item`, `upload_document` och `create_task` bara för det personen själv skapat. Tillbakadragna, avböjda och utgångna inbjudningar räknas inte, och inte heller återkallad eller utgången åtkomst. Mimers har ingen arkivering, så ingen regel behövs för den.

Det finns inget steg för att fylla i profilen: namn och e-post krävs redan vid registreringen.

### 4. Fyra lägen (utformat av Claude)

Ett `do`-steg har ett av lägena `complete`, `incomplete`, `not_applicable` och `unverified`.

- `not_applicable`: planen ger inte funktionen. Gäller i dag bara `connect_agent` på Free, avgjort med `AgentLevels::planIncludesMcp()`.
- `unverified`: prövningen kastade ett undantag. Varje steg prövas för sig, så ett fel stoppar inte de andra. Undantaget rapporteras till Sentry med `report()`. Läget visas med samma vikt som `incomplete` och texten att det inte gick att kontrollera just nu. Det tolkas aldrig som klart.

### 5. Plangrindade steg visas som teaser (Tony 2026-12-06)

Ett steg i läget `not_applicable` döljs inte. Det visas med sin Learn-del, en rad om att det kräver Pro eller Pro+ och en knapp till `/settings/plan`. Det räknas inte i totalen, så Free ser *7 of 7*, och det rekommenderas aldrig.

Principen är bredare än centret: en Free-användare ska få se vad Pro och Pro+ kan, också i rapporter och andra vyer. Den här ADR:n beslutar bara om centret.

### 6. Rekommenderat nästa steg (Tony 2026-12-06)

Rekommendationen är det första `do`-steget i listans ordning som är `incomplete`. `complete`, `not_applicable` och `unverified` hoppas över. Den räknas i samma anrop som lägena, så sidan och dashboarden visar alltid samma rekommendation. Ett konto med `status = 'read_only'` får ingen rekommendation, eftersom varje mål är en skrivning. Är alla steg klara finns ingen.

### 7. Innehållet är hjälpcentrets artiklar (utformat av Claude)

Varje steg pekar på en eller flera artiklar under `lang/en/help/articles/`, och sidan ritar artiklarnas text med hjälpcentrets rendering. Bilder och video följer [[ADR-0094 Hjälpcentret]] § 4. Rubriken, inledningen och knappens text står i `lang/en/ui.php` under `getting_started.{nyckel}`. Samma artikel nås från `/help` och från `HelpLink`, så texten skrivs en gång. Texterna följer [[ADR-0033 Produktens omfång]]: exemplen spänner över bredden och ber aldrig användaren lägga till en båt.

### 8. Ytorna (Tony 2026-12-06)

- **`/getting-started`:** rekommendationen överst, sedan de fyra avsnitten med moduler som fälls ut. Flera kan vara öppna samtidigt. Avsnitt med ofärdiga steg är öppna från början, *Advanced* är stängt. Vad som är utfällt sparas inte.
- **Dashboarden:** ett kort med rekommendationen och hur många steg som är klara. Det ersätter tipsytan. Kortet har ett kryss och försvinner av sig självt när alla steg är klara.
- **Hjälpen:** `/help` har en länk till `/getting-started` som aldrig döljs.
- Ingen post i huvudnavigeringen.

### 9. Tipsytan försvinner (Tony 2026-12-06)

Tipsytan (`InfoPanel`) försvinner från dashboarden och från containerns översikt (*utformat av Claude*: båda, eftersom de bär samma lista). Texterna i `tips.containers`, `tips.structure` och `tips.schedules` flyttas in i Learn-modulerna. `Tips` och `dismissed_tip` står kvar: kortets kryss skriver raden `tip_key = 'getting_started'`, och att visa kortet igen tar bort raden.

### 10. Mätningen (utformat av Claude)

Inget nytt för det appen redan räknar: varje skapande står i `audit_log` och räknas in i `usage_metric`. Centret räknar bara sin egen användning i `usage_event_daily`, med konstanter i `App\Support\Usage\Features`:

- `getting_started.progress.{0–8}` när sidan visas, med antalet klara steg. Det ger trappan utan en rad per person.
- `getting_started.cta.{nyckel}` när en knapp används. Knappen går via `GET /getting-started/go/{nyckel}`, som räknar och skickar vidare till målet.
- `getting_started.dismiss` och `getting_started.reopen`.
- `getting_started.verify_failed` när en prövning kastar.

Tiden till första skapandet sparas inte. Den kan räknas ur `audit_log` (första `container.created` eller `item.created` per `user_id` minus `user.created_at`) om den behövs. Ett nattjobb som bara skriver en fördelning till `usage_metric` är en fråga i [[Tankar]], inte en del av det här beslutet.

## Alternativ som valts bort

- **En tabell med klara steg per person.** Den hade glidit isär från datan vid radering, återställning, gallring och återkallad delning, och hållits rätt bara med händelser på varje skrivning.
- **Cache av lägena.** Åtta `EXISTS`-frågor kostar mindre än dashboardens tal, och en cache kräver samma händelser som tabellen.
- **Sparad tidsstämpel för första gången.** `audit_log` har den redan.
- **Dölja plangrindade steg.** Valdes bort av Tony: Free ska se vad Pro och Pro+ kan.
- **Ett steg för att fylla i profilen.** Villkoret är sant för alla från registreringen.
- **En egen post i huvudnavigeringen.** Kortet och länken i hjälpen räcker.

## Konsekvenser

- Ingen migrering. `dismissed_tip` får nyckeln `getting_started`, och [[Konton och åtkomst]] § dismissed_tip säger det.
- `Tips::KEYS` blir `['getting_started']`, och `tips.containers`, `tips.structure` och `tips.schedules` försvinner ur `lang/en/ui.php`.
- Personradering, registerutdrag och export behöver ingen ändring: `DeleteUser` och `CollectPersonData` hanterar redan `dismissed_tip`, och lägena räknas ur data som redan exporteras.
- Räknarna i `usage_event_daily` saknar person, konto och IP och slås ihop under fem, som [[ADR-0079 Övervakning]] § 4. [[Registerförteckning]] får ingen ny rad.
- Fyra kodissuer i [[M130 Kom igång-centret]].

## Tillägg 2026-12-08 — brickan i hjälten

*Tony 2026-12-08.* Ändrar § 8, punkten om dashboarden. Inget annat i beslutet ändras.

Kortet stod sist i dashboardens högerkolumn och på mobilen sist på hela sidan. En ny användare, som behöver det mest, såg det därför minst. Det ersätts av en bricka i hjälten.

1. **Brickan står sist i dashboardens sifferrad**, efter *Storage* ([[ADR-0090 Dashboardens hjälte]] § Tillägg 2026-11-24). Den är tillfällig, och står den sist flyttar sig inte de fasta brickorna när den försvinner (*utformat av Claude*). Under `md:` står den sist i blocket under bandet, efter lagringskortet. Bara dashboarden ritar den, inte de andra sidorna med `AppHero`.
2. **Brickan har samma form som lagringskortet:** glaset i hjälten, rubriken *Getting started* med en pil, det rekommenderade stegets rubrik på en rad, raden *N of M steps done* och en tunn stapel för andelen klara steg (*utformat av Claude*).
3. **Hela brickan är en länk till `/getting-started`.** Den har ingen knapp till stegets mål. Sidan börjar med rekommendationen och dess knapp, så omvägen kostar ett klick.
4. **Brickan har inget kryss.** Den döljs och visas med knapparna på `/getting-started`, som i § 9. Raden i `dismissed_tip` och skrivningarna är oförändrade.
5. **Brickan ritas i samma fall som kortet:** när servern skickar en rekommendation, alltså inte när den är dold och inte när allt är klart.

Mätningen i § 10 är oförändrad. `getting_started.cta.{nyckel}` räknas fortfarande via `/getting-started/go/{nyckel}`, men klicken kommer nu bara från sidans knappar, så talen före och efter 2026-12-08 är inte jämförbara.
