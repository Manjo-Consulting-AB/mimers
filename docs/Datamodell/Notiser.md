# Notiser

Hur påminnelser når användaren. Läs [[Datamodell – översikt]] först.

Beslut bakom detta: [[ADR-0010 Notisarkitektur]].

## Grundprincipen

En notis **skapas som en rad**, levereras sedan av kön. Aldrig skickad synkront i ett request. Kanalerna är utbytbara adaptrar; att lägga till en ny ska inte röra något annat.

Det finns fyra utgångar: **e-post**, **ICS-kalenderfeed**, **webhooks** och **`in_app`**, en lista i appen ([[ADR-0077 Notislistan i appen]]). `in_app` skrivs direkt med status `sent` när notisen skapas och går inte genom kön.

## Vem får en uppgiftsnotis

En uppgiftsnotis går till den som kan bocka av uppgiften: mottagaren når itemet på minst `write`. Ägarkontots medlemmar når hela pärmen på `delete` och får därför allt som förut.

**Har uppgiften en ansvarig** (`schedule.assignee_user_id`) går påminnelsen bara till den ansvarige, och bara så länge hon når itemet på `write`. De andra ser uppgiften i todo-listan men påminns inte om den. Utan ansvarig gäller stycket ovan oförändrat. ICS-feeden och webhooks påverkas inte. Se [[ADR-0123 Ansvarig för en uppgift]] § 7.

En delegerad mottagare får notiser om de items hennes grant når på `write` eller `delete`, itemets ättlingar inräknade, och aldrig en rad som nämner ett item hon inte når. Med bara `read` eller `create` får hon ingen uppgiftsnotis alls — uppgiften syns i hennes todo-lista när hon loggar in, men produkten påminner henne inte om den. Detsamma gäller en container-bred grant: `write` ger påminnelser, `read` ger inga.

Kvotvarningar är kontots och inte pärmens och går bara till ägarkontots `owner` och `admin`, aldrig till en delegerad mottagare oavsett omfång. Utlåningsnotiser går bara till ägarkontots medlemmar.

Motiveringen står i [[ADR-0028 Åtkomst på itemnivå]] § Konsekvenser (uppföljning 2026-09-13).

## notification

Outboxen. Vad som hänt, till vem.

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| user_id | FK NULL | Mottagare. NULL för rena webhook-händelser till ett konto. |
| account_id | FK | |
| container_id | FK NULL | |
| type | VARCHAR(60) | `task.due`, `task.overdue`, `loan.due`, `quota.warning`, `transfer.requested`, `account.inactive`, `container.deleted`, `agent.connected`, `agent.deleted`, `agent.access_lost`, `binder.ready` (till beställaren, bara i appen, se [[ADR-0091 PDF-pärmen]] Beslut 9), `versioning.skipped` (till containerns ägare i appen, en gång per container och dygn när en version inte fick plats i kvoten, se [[ADR-0088 Versionshistorik för items]] Riktning 3), `access.left` (till ägarkontots ägare när en mottagare lämnat en container, bara i appen, se [[ADR-0003 Åtkomstmodell]] tillägget 2026-11-22), `release.published` (till varje aktiv användare när en version med en post i `resources/changelog/` som inte är tyst rullas ut, bara i appen, se [[ADR-0106 Ändringsloggen]] § Tillägg 2026-11-30 och 2026-12-26), `task.assigned` (till den som blir ansvarig för en uppgift, i appen och som mejl direkt, se [[ADR-0123 Ansvarig för en uppgift]] § 13) |
| subject_type, subject_id | | Vad notisen handlar om — oftast en `schedule_occurrence` |
| payload | JSON | Data för mallen. **Ingen färdig text.** Renderas per kanal och språk vid leverans. |
| dedupe_key | VARCHAR(191) UNIQUE NULL | Hindrar dubbletter när minutcronen kör om |
| available_at | TIMESTAMP | Tidigast leverans, efter tysta timmar |
| created_at | | |

Index: `(user_id, created_at)`.

`container.deleted` skickas till varje person med giltig åtkomst till en container som raderas med kontot, av [[ADR-0045 Radering av konto och person]] § Uppföljning 2026-11-14. Payload: containerns namn som ögonblicksbild, och skälet `owner_deleted` eller `account_inactive`. `container_id` är `NULL`, eftersom containern inte finns kvar.

`access.left` går bara i appen, till ägarkontots ägare, och har ingen mejlkanal och ingen växel. `payload` bär containern och personens namn, aldrig en e-postadress.

`release.published` går bara i appen till varje aktiv användare, alltså en med verifierad e-postadress som är medlem i minst ett konto med status `active`. `account_id` är det första aktiva kontot där användaren är medlem, `container_id` och `subject` är `NULL`, och `payload` bär bara `version`. Typen går att stänga av. En tyst version (`quiet: true`) ger ingen notis. Se [[ADR-0106 Ändringsloggen]] § Tillägg 2026-11-30 och 2026-12-26.

`task.assigned` går till den som blir ansvarig för en uppgift, när någon annan sätter henne som ansvarig. Den går i appen och som mejl direkt, båda påslagna och med en växel under inställningarna. Ingen rad skapas när man tilldelar sig själv eller när ansvaret tas bort. `subject` är schemat, och `payload` bär uppgiftens titel, itemets och containerns namn och namnet på den som tilldelade, aldrig en e-postadress. Se [[ADR-0123 Ansvarig för en uppgift]] § 13.

Tre typer gäller agenter, [[ADR-0087 MCP-server för agenter]] Riktning 14. `agent.connected` går till användaren som mejl när en ny agent ansluts, och kan inte stängas av eller samlas i `digest`. `agent.deleted` går till agentens användare, och till containerns ägare när det är någon annan, i appen och som mejl; notisen i appen kan inte stängas av eftersom den släpper raderingstaket, mejlet kan det. `agent.access_lost` går till medlemmar vars agenter tappar åtkomst när en ägare nedgraderar, en gång per ägare.

`dedupe_key` är inte valfri. Cronen kör varje minut, och en generator som frågar "vilka förekommer förfaller idag" kommer att svara likadant sextio gånger i timmen.

## notification_delivery

En rad per notis **och kanal**. Det är här idempotensen bor.

| Kolumn | Typ | Not |
|---|---|---|
| id | | |
| notification_id | FK | |
| channel | VARCHAR(20) | `email`, `in_app` eller `webhook`. `webhook` skrivs inte här i dag, eftersom webhookleveranserna bor i `webhook_delivery`. Värdet står kvar i CHECK-villkoret och i `NotificationDelivery::CHANNELS`, eftersom Pro-användare erbjuds webhooks och de ska kunna väljas per notistyp genom `notification_preference` (Tony 2026-11-18). |
| digest | BOOLEAN | Förval false. Sant för en rad som ingår i veckosammanfattningen i stället för ett direkt mejl. |
| status | VARCHAR(20) | `pending` \| `sent` \| `failed` \| `suppressed` |
| attempts | SMALLINT UNSIGNED | |
| last_error | TEXT NULL | |
| sent_at | TIMESTAMP NULL | |
| claimed_at | TIMESTAMP NULL | Se [[#claimed_at]]. |
| read_at | TIMESTAMP NULL | Bara för `in_app`: när personen såg raden. `NULL` = oläst. |

UNIQUE `(notification_id, channel)`. Index: `(status, channel)` och `(digest, status, channel)`.

Webhookleveranser har ingen rad här, de bor i [[#webhook_delivery]]. ICS har ingen rad här — kalenderfeeden är en läsendpoint som genereras vid hämtning, inte något som skickas.

## notification_preference

Vad användaren vill ha, per typ och kanal.

| Kolumn | Typ | Not |
|---|---|---|
| user_id | FK | |
| type | VARCHAR(60) | |
| channel | VARCHAR(20) | |
| enabled | BOOLEAN | |
| digest | BOOLEAN | Samla i veckosammanfattning istället för direkt |

UNIQUE `(user_id, type, channel)`. Saknad rad = förvalt värde i kod.

**Veckosammanfattning är standard för uppgiftspåminnelser.** Produkten är extremt säsongsbetonad — i april förfaller allting samtidigt, och tjugo separata mejl på en förmiddag ger en avprenumeration istället för en betalande kund.

**Uppgiftspåminnelserna syns också i appen.** `task.due` och `task.overdue` har kanalen `in_app`, påslagen som förval, medan e-posten är veckosammanfattningen. När förekomsten stängs, alltså bockas av eller hoppas över, får dess olästa `in_app`-rader ett `read_at` för alla mottagare. Se [[ADR-0077 Notislistan i appen]] § Tillägg 2026-12-10.

## Tysta timmar och tidszon

`available_at` sätts när notisen skapas, utifrån mottagarens `quiet_hours_start`, `quiet_hours_end` och `timezone` (se [[Konton och åtkomst]]). Kön plockar aldrig rader vars `available_at` ligger i framtiden.

**Undantag: `in_app`.** Tysta timmar gäller inte kanalen. En rad i listan stör ingen, så den skrivs direkt och listan läser `notification.created_at`.

**Gallring.** En `in_app`-notis visas i 90 dagar från att den skapades, läst eller inte. Det nattliga jobbet tar bort äldre `in_app`-rader; notisraden står kvar om den har andra leveranser. Det som ska sparas längre står i händelseloggen ([[ADR-0043 Tre loggar]]).

Seglare befinner sig ofta inte i sin hemtidszon. Tidszonen hör därför på användaren, inte härleds från något annat.

## E-post

Levereras via **Mailgun**. SPF, DKIM och DMARC måste sättas upp på avsändardomänen — transaktionsmejl från delad hosting hamnar annars i skräpposten, och en påminnelseprodukt vars påminnelser inte syns är värdelös. Leverantören var Postmark fram till 2026-09-05, se [[ADR-0010 Notisarkitektur]] § Motivering (uppföljning).

Mallar finns på svenska och engelska, valda utifrån mottagarens `locale`. Se [[ADR-0013 Språk och i18n]].

### email_suppression

Studsar och spamanmälningar tas emot via **Mailguns webhook**. Anropet autentiseras inte med lösenord utan med Mailguns HMAC-SHA256-signatur över `timestamp` + `token`, verifierad mot kontots webhook-signeringsnyckel.

Fyra händelsetyper prenumereras på, och `reason` faller ut ur dem:

| Mailgun-händelse | Blir |
|---|---|
| `permanent_fail` (`event: failed`, `severity: permanent`) | `hard_bounce` |
| `temporary_fail` (`event: failed`, `severity: temporary`) | ingen rad — en full inkorg är ett skäl att försöka igen imorgon |
| `complained` | `spam_complaint` |
| `unsubscribed` | `unsubscribe` |

Mailgun skickar ingen händelse när en undertryckning **tas bort**. En adress som spärrats av misstag släpps därför manuellt: kör `support:release-email` och ta bort adressen i Mailguns egen spärrlista ([[ADR-0140 Supportens kommandon]]).

| Kolumn | Typ |
|---|---|
| email | VARCHAR(255) UNIQUE |
| reason | VARCHAR(40) — `hard_bounce`, `spam_complaint`, `unsubscribe` |
| created_at | |

Undertryckta adresser ger `status = 'suppressed'` istället för leveransförsök. En adress som studsat hårt i tolv månader hör dessutom ihop med inaktivitetslogiken i [[Planer och kvoter]] — kontot går inte att nå.

Alla icke-transaktionella utskick behöver avregistreringslänk och en inställningssida.

## ICS-kalenderfeed

En hemlig prenumerationslänk per container som Apple Calendar eller Google Calendar hämtar själv. Kostar nästan ingenting att bygga, har ingen leveransproblematik, och hamnar i kalendern användaren redan tittar i varje dag.

### calendar_feed

En hemlig prenumerationslänk per **container och användare**, återkallbar.

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | Raden syns i API:et som en resurs man listar och återkallar |
| container_id | FK | |
| user_id | FK | Feeden visar bara det den här användaren får se |
| token_hash | CHAR(64) UNIQUE | SHA-256 av slumpen. Klartexten finns bara i URL:en |
| revoked_at | TIMESTAMP NULL | Måste gå att återkalla — URL:en är i praktiken ett lösenord |
| last_fetched_at | TIMESTAMP NULL | |
| created_at, updated_at | | |

Index: `(container_id, user_id)`.

**Ingen uniknyckel på `(container_id, user_id)`:** en användare får ha flera feeder till samma container — en i telefonen och en i datorn — så att den ena kan återkallas när telefonen tappas bort. Det är hela poängen med `revoked_at`. Ingen `deleted_at`: en feed som ska bort återkallas, den mjukraderas inte — historiken är poängen, man ska kunna se att en länk en gång fanns och stängdes.

Feeden innehåller öppna förekomster som `VEVENT` med `due_at` som datum och schemats titel som sammanfattning. Textinnehållet följer användarens `locale`.

## Webhooks

För B2B och för alla användare som vill koppla vidare själva. Med webhooks på plats behöver systemet aldrig bygga Telegram, Slack, Discord eller Home Assistant — det löser användaren med n8n eller Zapier. Se [[ADR-0010 Notisarkitektur]].

### webhook_endpoint

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| account_id | FK | |
| url | VARCHAR(500) | |
| secret | VARBINARY(255) | Krypterad. Används för HMAC-signatur. |
| event_types | JSON | |
| is_active | BOOLEAN | |
| consecutive_failures | SMALLINT UNSIGNED | Inaktiveras automatiskt efter tillräckligt många |

Varje leverans signeras med HMAC-SHA256 över kroppen, i en header tillsammans med tidsstämpel så att mottagaren kan avvisa återuppspelning. Omförsök med exponentiell backoff.

**Utgående URL:er måste valideras mot SSRF** — privata IP-intervall, `localhost` och molnens metadatatjänster ska avvisas både vid registrering och vid varje leverans, eftersom DNS kan ändras däremellan.

### webhook_delivery

En rad per endpoint och notis. Ett konto kan ha flera endpoints som alla ska få samma händelse, därför är kedjan egen och ligger inte i `notification_delivery`.

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| webhook_endpoint_id | FK | RESTRICT |
| notification_id | FK | RESTRICT |
| status | VARCHAR(20) | `pending` \| `sent` \| `failed` |
| attempts | SMALLINT UNSIGNED | |
| response_status | SMALLINT UNSIGNED NULL | |
| last_error | TEXT NULL | |
| next_attempt_at | TIMESTAMP NULL | |
| claimed_at | TIMESTAMP NULL | Se [[#claimed_at]]. |
| delivered_at | TIMESTAMP NULL | |
| created_at, updated_at | | |

UNIQUE `(webhook_endpoint_id, notification_id)`. Index: `(status, next_attempt_at)`. Ingen `deleted_at`: raden är drifttillstånd, vilket [[Datamodell – översikt]] redan undantar.

En körning slutar ta nya rader efter `notiser.webhook.max_seconds` (40). Resten tas nästa minut, de som väntat längst först.

### claimed_at

Gäller både `notification_delivery` och `webhook_delivery`. En arbetare tar raden i en kort transaktion och sätter `claimed_at = now()`. Anropet (SMTP eller HTTP) görs utanför transaktion, och utfallet bokförs i en andra kort transaktion som nollställer `claimed_at`. En rad med en claim yngre än tio minuter plockas inte. En äldre claim räknas som en död arbetare, och raden tas igen. Ändras raden under anropet så att den inte längre är `pending`, skrivs utfallet inte över. Garantin är fortfarande "minst en gång".

## Kön

Laravels scheduler hängd på inleeds minutcron. Generatorer som körs:

| Jobb | Frekvens | Gör |
|---|---|---|
| Skapa uppgiftsnotiser | var 15:e min | Förekomster som blivit synliga eller förfallit |
| Skapa utlåningsnotiser | dagligen | Öppna lån med `due_at` som närmar sig |
| Skicka väntande leveranser | varje minut | Plockar `pending` där `available_at` passerats |
| Veckosammanfattning | veckovis | Samlar det som markerats `digest` |
| Kvotvarningar | dagligen | 80 % och 100 % av taket |
| Livscykel | dagligen | Inaktivitet och nedgradering, se [[Planer och kvoter]] |

Övervaka att jobben faktiskt kör med en dead man's switch: uteblir pingen efter lyckad körning ska larm gå. Ett tyst havererat cronjobb är det vanligaste verkliga felet i den här typen av system.
