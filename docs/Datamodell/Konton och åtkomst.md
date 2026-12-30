# Konton och åtkomst

Vem äger vad och vem får se det. Läs [[Datamodell – översikt]] först för gemensamma konventioner.

Beslut bakom detta: [[ADR-0002 Konto äger container]], [[ADR-0003 Åtkomstmodell]], [[ADR-0011 Autentisering]].

## account

Ägarenheten i systemet. **Ett konto har exakt en användare, och en användare har exakt ett konto.** Det är Tonys regel, 2026-11-18 (*"EN ANVÄNDARE PER KONTO!"*), och den gäller produkten, inte bara läget i dag. `account_user` står kvar som tabell, men att den är många-till-många är ingen öppning för flera konton per person eller flera personer per konto. Ändras regeln krävs en ADR. Planer, kvoter och fakturering hänger här, aldrig på användaren.

**En familj i Pro+ ändrar inte regeln.** Familjen delar abonnemang, inte konto. Varje medlem har sitt eget konto med en användare. Medlemskapet ger ingen åtkomst till något i betalarens eller de andra medlemmarnas konton, och betalaren ser bara medlemmarnas förbrukning. Se [[ADR-0128 Pro+ Familj]] och [[Planer och kvoter]] § family_member.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| ulid | CHAR(26) UNIQUE | |
| type | VARCHAR(20) | `personal` \| `organisation` |
| name | VARCHAR(255) | |
| locale | VARCHAR(10) | `sv_SE`, `en_GB`. Sätts från dag ett, se [[ADR-0013 Språk och i18n]] |
| timezone | VARCHAR(64) | IANA, t.ex. `Europe/Stockholm` |
| unit_system | VARCHAR(10) | `metric` \| `imperial` |
| currency | CHAR(3) | Kontots valuta, förval `SEK`; den globala summan uttrycks i den ([[ADR-0037 Valutans arv]]). En aktiv ISO 4217-kod, se [[ADR-0078 Valutor ur ISO 4217]]. |
| status | VARCHAR(20) | `active` \| `read_only` \| `closed` |
| read_only_reason | VARCHAR(40) NULL | `payment_failed`, `over_quota`, `inactivity` |
| deceased_status | VARCHAR(20) NULL | CHECK: `reported` \| `confirmed`. `NULL` = inget dödsfall anmält. Sätts bara av `estate:*`-kommandona. Se [[ADR-0112 Konto efter dödsfall]] § 9 och § Konto efter dödsfall nedan |
| deceased_reported_at | TIMESTAMP NULL | När ett dödsboärende öppnades för kontot |
| deceased_confirmed_at | TIMESTAMP NULL | När personalen prövade handlingen om dödsfallet. Taket på sex månader räknas härifrån |
| versioning_max_versions | TINYINT UNSIGNED | Högsta antal versioner per item, 0–20, där 0 är av. Förval 3, även för befintliga konton. Se [[ADR-0088 Versionshistorik för items]] Riktning 1 |
| require_two_factor | BOOLEAN NOT NULL DEFAULT false | Kräver bekräftad tvåfaktor av den som når någon av kontots containrar via en `container_access`. Bara en ägare med bekräftad tvåfaktor slår på det. Se [[ADR-0092 Tvåfaktor som krav för delade containrar]] |
| registration_ip | VARCHAR(45) NULL | IP:n registreringen kom från, IPv6 ryms i textform. Sätts vid registrering, nollas av `prune-registration-ips` — se [[Registerförteckning]] |
| active_container_id | FK → container NULL | Den container ägaren valt som aktiv när kontot har fler än planen tillåter. `ON DELETE SET NULL`, ett medvetet undantag från RESTRICT. Se [[ADR-0138 Vilande containrar]] § 2 |
| paddle_customer_id | VARCHAR(40) NULL | UNIQUE. Kundens id hos Paddle, `ctm_…`. Se [[ADR-0139 Betalningen genom Paddle]] § Köpet |
| founder_price_until | TIMESTAMP NULL | Så länge kan kontot köpa till grundarpriset efter ett avslutat grundarabonnemang. Se [[ADR-0086 Pro, Pro+ och grundarpris]] § 2 |
| discount_code | VARCHAR(32) NULL | Rabattkoden kontot kom med, `NULL` efter första betalningen. Se [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-30 |
| created_at, updated_at | | |

**Vid registrering** skapas kontot av den som registrerar sig: `type` blir `personal`, `status` blir `active`, och `name` sätts till **användarens namn**, som formuläret frågar efter tillsammans med e-post och lösenord. Ett personkonto är den personen, och kontonamnet syns för andra i deltagarlistan — där vore en e-postadress en läcka snarare än en identitet. Kontot döps om på profilsidan ([[ADR-0085 Profilen bär personkontot]]). Övriga fält får defaultvärden: `locale` `sv_SE`, `timezone` `Europe/Stockholm`, `unit_system` `metric`. Kontot får samtidigt en `account_user`-rad med `role` `owner` — utan den äger den nya användaren ingenting, se [[ADR-0002 Konto äger container]].

## user

En person. Tillhör ett konto via `account_user` — modellerat som många-till-många i schemat, men en användare har exakt ett konto och ett konto exakt en användare (Tony 2026-11-18, se § account ovan). Tabellformen öppnar inte för flera konton per person.

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| name | VARCHAR(255) | Personens namn, som hon skrev det. Obligatoriskt, precis som `email` — en användare utan läsbar identitet är inget systemet har användning för. Det här är vad andra ser: deltagarlistan (§ Behörighetsregler), notiser, revisionsloggen. |
| email | VARCHAR(255) UNIQUE | |
| email_verified_at | TIMESTAMP NULL | Krävs innan användaren kan ta emot delning |
| password_hash | VARCHAR(255) NULL | NULL om användaren bara använder magic link |
| remember_token | VARCHAR(100) NULL | Laravels remember-token för *Remember me*, en per användare. Byts när en session tas bort, när lösenordet byts, vid utloggning, när ett dödsfall bekräftas och av `security:revoke-all`. Lämnar aldrig servern. Se [[ADR-0116 Känd webbläsare och Kom ihåg mig]] |
| totp_secret | VARBINARY(512) NULL | Krypterad. Bredden är inte godtycklig: Laravels `encrypted`-cast lägger IV, MAC, JSON och base64 runt klartexten, så en hemlighet på 32 tecken blir 256 byte. 255 räckte inte. Se [[ADR-0023 TOTP-bibliotek]] |
| totp_confirmed_at | TIMESTAMP NULL | |
| locale, timezone, unit_system | | Åsidosätter kontots värden för den här personen |
| format_locale | VARCHAR(10) NULL | Personens format för tal och datum, en BCP 47-tagg ur `config('formats.locales')`. `NULL` betyder att webben följer webbläsaren. Formatet är personens och har inget konto som reserv. Se [[ADR-0114 Format för tal och datum]] |
| quiet_hours_start, quiet_hours_end | TIME NULL | Se [[Notiser]] |
| last_active_at | TIMESTAMP | **Uppdateras av aktivitet i webben, i API:et eller av en agents verktygsanrop via MCP**, inte bara inloggning. Skrivs av `App\Http\Middleware\UpdateLastActiveAt` på både `web`- och `api`-gruppen, och av `App\Mcp\Tools\McpTool` när ett verktygsanrop har passerat spärrarna, i båda fallen genom `App\Actions\User\RecordActivity`. Skrivs bara när värdet är `NULL` eller äldre än ett dygn — livscykeln räknar i månader och en UPDATE per sidvisning ger den ingenting. Driver livscykeln i [[Planer och kvoter]] § Kontolivscykel |
| notifications_read_at | TIMESTAMP NULL | Klockans oläst, se [[M19 Dashboarden]] § 127. Antalet olästa är raderna i `notification` med personens `user_id` skapade **efter** den här tidpunkten; `NULL` betyder att klockan aldrig öppnats och att alla räknas. En tidsstämpel här och ingen `read_at` per notisrad: `notification` är outboxen, och klockan är ingen kanal ([[ADR-0010 Notisarkitektur]] § Beslut). Sätts av `POST /notifications/read` |
| notifications_cleared_at | TIMESTAMP NULL | Klockans rensning, se issue 647. Panellistan filtreras på rader i `notification` med personens `user_id` skapade **efter** den här tidpunkten; `NULL` betyder att ingenting rensats och att allt visas. En tidsstämpel och ingen DELETE — `notification` är outboxen och raderna står kvar ([[ADR-0010 Notisarkitektur]] § Beslut) — och siffran styrs alltjämt av `notifications_read_at`. Sätts av `POST /notifications/clear`, som sätter båda |
| show_upcoming_tasks | BOOLEAN NOT NULL DEFAULT TRUE | Växeln på todo-listan, se [[M21 Uppgifterna i vardagen]] § 134. `TRUE` visar alla synliga uppgifter — dagens beteende — och `FALSE` bara det som är aktuellt nu: försenat och i dag. Valet följer personen och inte webbläsaren, och läses av `App\Actions\Schedule\ListTodo`; `ScheduleOccurrence::scopeDueTodayOrEarlier()` är villkoret. Sätts av `PUT /settings/tasks` |
| show_read_only_tasks | BOOLEAN NOT NULL DEFAULT TRUE | Växeln i dashboardens uppgiftspanel, se [[ADR-0052 Uppgifternas listor och uppgifter utan datum]] § Uppföljning 2026-12-08 — dashboardens uppgiftspanel. `TRUE` visar alla rader, som är dagens beteende. `FALSE` döljer rader användaren inte kan bocka av, alltså där `ItemPolicy::update()` är falsk. Läses av `App\Actions\Schedule\ListTodo` för dashboarden. `/tasks` och containrarna läser den inte. Sätts av `PUT /settings/tasks` |
| search_filter | JSON NULL | Sökningens sparade omfång och containerurval, se [[ADR-0121 Sökningens omfång och filter]] § 7. Formen är `{"scope": "all"\|"owned"\|"shared", "containers": [ULID, …]}`; `NULL` när inget är sparat. Valet följer personen och inte webbläsaren. Skrivs och läses av `App\Http\Controllers\SearchController` |
| terms_accepted_at | TIMESTAMP NULL | När personen kryssade i rutan för 18 år och villkoren vid registreringen. `NULL` = registrerad före rutan. Se [[M91 Villkoren och den rättsliga spärren]] issue 499 |
| agent_rules | TEXT NULL | Användarens regler till sina agenter, högst 2 000 tecken ren text. `NULL` = inga. Skrivs bara i appen. Se [[ADR-0100 Agentregler]] |
| avatar_attachment_id | FK → attachment NULL, `RESTRICT` | Profilbilden, en av personens **egna** bilagor (en rad i `attachment` vars `user_id` är den här personen). Att den är egen upprätthålls i `SetUserAvatar`, som för `container.cover_attachment_id`. Se [[ADR-0076 Profilbilden]] |
| avatar_focus_x | TINYINT UNSIGNED NULL | Fokuspunkten på bilden, x i procent (0–100). `NULL` = mitten |
| avatar_focus_y | TINYINT UNSIGNED NULL | Fokuspunkten på bilden, y i procent (0–100). `NULL` = mitten |
| avatar_zoom | SMALLINT UNSIGNED NULL | Zoomen runt fokuspunkten, i procent (100–300). `NULL` = 100 |
| hero_attachment_id | FK → attachment NULL, `RESTRICT` | Dashboardens hjältebild, en av personens **egna** bilagor, med samma regler som `avatar_attachment_id`. `NULL` ritar den inbyggda standardbilden. Se [[ADR-0090 Dashboardens hjälte]] |
| hero_focus_x | TINYINT UNSIGNED NULL | Fokuspunkten på hjältebilden, x i procent (0–100). `NULL` = mitten |
| hero_focus_y | TINYINT UNSIGNED NULL | Fokuspunkten på hjältebilden, y i procent (0–100). `NULL` = mitten |
| hero_zoom | SMALLINT UNSIGNED NULL | Zoomen runt fokuspunkten, i procent (100–300). `NULL` = 100 |
| created_at, updated_at | | |

`avatar_focus_x`/`avatar_focus_y` sätts alltid TILLSAMMANS (ett CHECK-villkor för paret, i samma form som `container_cover_focus_pair`; en halv punkt finns inte). Beskärningen är icke-destruktiv: originalet lagras orört och utsnittet ritas med CSS, så ändringen skapar ingen ny fil och påverkar inte kvoten. Alla tre kolumnerna nollställs när bilden byts eller tas bort, och `DeleteUser` rensar bilden. Se [[ADR-0076 Profilbilden]].

`hero_*` följer samma regler som `avatar_*`: paret sätts tillsammans (ett eget CHECK-villkor), de tre värdena nollställs när bilden byts eller tas bort, och `DeleteUser` rensar bilden. Se [[ADR-0090 Dashboardens hjälte]].

### account_user

Ingen `ulid` — medlemskapet exponeras aldrig som egen resurs i API:et, det nås via kontot eller användaren.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| account_id, user_id | FK | UNIQUE tillsammans |
| role | VARCHAR(20) | `owner` \| `admin` \| `member` |
| created_at, updated_at | | Medlem sedan, och när rollen senast ändrades |

### Personradering

En person kan radera sig själv, och raderingen sker när länken i bekräftelsemejlet öppnas — ingen ångerfrist. Verktyget är `App\Actions\User\DeleteUser`, ytan är inställningarna (issue 145), och beslutet står i [[ADR-0045 Radering av konto och person]] § Beslut 3.

`DeleteUser` har två ingångar: `blockers()` ger det som står i vägen och `handle()` raderar. **Tre spärrar**, var och en med en maskinläsbar kod i `App\Support\User\DeletionBlocker`:

| Kod | Vad den gäller |
|---|---|
| `user.deletion_blocked.sole_owner` | Personen är enda `owner` i ett konto som har andra medlemmar |
| `user.deletion_blocked.shared_container` | Ett konto där personen är enda medlem äger en container med aktiva medlemmar |
| `user.deletion_blocked.legal_hold` | En rättslig spärr ([[ADR-0043 Tre loggar]]) täcker ett av personens konton |

En spärrad radering gör ingenting. **En aktiv prenumeration spärrar inte** — den avslutas utan återbetalning när kontot raderas.

Kontona avgörs först, i samma transaktion: ett konto där personen är enda medlem raderas med `DeleteAccount` (med samma innehåll, kvoter och prenumeration som i livscykeln), ett konto med andra medlemmar lämnas orört och personens `account_user`-rad tas bort. Därefter, i den ordning de främmande nycklarna kräver:

1. författarkolumnerna mot `user` nollställs — `item`, `attachment`, `schedule_occurrence`, `cost_entry`, `container_access` och `export` (ADR-0045 § Beslut 2), och dessutom `schedule.assignee_user_id` ([[ADR-0123 Ansvarig för en uppgift]] § 8); raderna är någon annans innehåll och står kvar utan avsändare,
2. personens egna rader raderas: `account_user`, `container_access` som mottagare, `calendar_feed`, `notification` och `notification_preference`, `favorite`, `recent_visit`, `attachment_open`, `dismissed_tip`, `overview_panel`, `overview_tile`, `magic_link_token`, `totp_recovery_code`, `passkey`, `email_change`, `password_change`, `user_deletion`, `sessions` och `personal_access_tokens`,
3. väntande inbjudningar och ägarbyten som personen startat dras tillbaka (`status = 'revoked'`), och författarkolumnen nollställs på dem alla — besvarade behåller sin rad,
4. säkerhetsloggen får en rad `user.deleted`, utan e-postadressen,
5. `user`-raden raderas **på riktigt**. Ingen mjukradering: en mjukraderad person vore en person som inte är raderad. `email` blir ledig och kan registreras igen som ett nytt konto.

`audit_log.user_id` och `security_log.user_id` är identifierare utan främmande nyckel (issue 107) och står kvar — raderna lever sin frist ut och gallras som vanligt.

**Ytan är inställningarna** (issue 145), och den följer samma två steg som lösenordsbytet: profilsidan visar vilka konton som raderas och vilka som lämnas — uppdelningen kommer ur `DeleteUser` själv och räknas inte om i vyn — och vad som i så fall spärrar. Begäran (`POST /settings/delete-user`) skriver en rad i [`user_deletion`](#user_deletion) och skickar en länk till `user.email`; **ingenting raderas förrän länken öppnas**, och spärrarna prövas en gång till då. En spärr som uppstått mellan begäran och länken stoppar raderingen, och ingenting har då hänt — länken är fortfarande lösbar inom sin timme. Raderas personen avslutas sessionen, och hon hamnar på `/account-deleted`, som säger vad som raderats. Formuläret flyttar från Säkerhet till Profil i [[M188 Inställningarna i ordning]], se [[ADR-0135 Inställningarnas indelning]] § 4.

## pending_registration

En webbregistrering som väntar på att adressen bekräftas. Se [[ADR-0137 Vägen in]] § 2 och 3.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid`: raden exponeras aldrig |
| email | VARCHAR(255), index | |
| name | VARCHAR(255) | |
| password_hash | VARCHAR(255) | Hashad redan här. Klartexten lagras aldrig |
| voucher_code | TEXT NULL | Krypterad |
| invitation_token | TEXT NULL | Krypterad. Bär inbjudan till en annan webbläsare |
| terms_accepted_at | TIMESTAMP | När rutan kryssades i |
| registration_ip | VARCHAR(45) NULL | Flyttas till `account` när kontot skapas |
| locale | VARCHAR(10) NULL | Språket sidan visades på när det var ett annat än engelska. Blir användarens `locale` när kontot skapas ([[ADR-0133 Svenska som andra språk]] § Tillägg 2026-12-26) |
| discount_code | VARCHAR(32) NULL | Rabattkoden ur kampanjlänken, flyttas till `account` när kontot skapas. Se [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-30 |
| token_hash | CHAR(64) UNIQUE | SHA-256 av slumpen i knappens länk |
| code_hash | VARCHAR(255) | `Hash::make()` av den sexsiffriga koden |
| attempts | TINYINT UNSIGNED, förval 0 | Felaktiga koder. Vid fem gäller koden inte längre |
| sent_count | TINYINT UNSIGNED, förval 1 | Skickade mejl. Högst fem |
| last_sent_at | TIMESTAMP | |
| expires_at | TIMESTAMP | En timme efter registreringen. Flyttas inte av ett nytt mejl |
| created_at, updated_at | | |

En rad skapas också när adressen redan har ett konto, så att svaren är lika. Mejlet innehåller då ingen kod. Raden raderas när kontot skapas, och utgångna rader raderas varje timme. Ingen `deleted_at`, samma undantag som `magic_link_token`.

## magic_link_token

Ett utfärdat magic link-token — engångslänken som loggar in en användare utan lösenord. Se [[ADR-0011 Autentisering]] § Konsekvenser.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid` — raden exponeras aldrig som egen resurs i API:et |
| email | VARCHAR(255), index | Token binds till **adressen**, inte till `user_id`: adressen ingår i verifieringen, och ett e-postbyte mellan utfärdande och inlösen ändrar inte vad ett redan utfärdat token gäller för |
| token_hash | CHAR(64) UNIQUE | SHA-256 av slumpen i länken. Klartexten lagras aldrig |
| expires_at | TIMESTAMP | |
| used_at | TIMESTAMP NULL | Satt = förbrukad — engångsanvändning utan en separat borttagning |
| created_at, updated_at | | |

Ingen `deleted_at`: en kortlivad säkerhetsartefakt, inte användarskapat innehåll, samma undantag som `personal_access_tokens`.

## email_change

En begärd adressändring. Adressen byts aldrig i samma steg som den begärs: `user.email` står kvar tills länken i mejlet till den nya adressen öppnas, och det är den här raden som bär begäran fram till dess. Se [[M20 Kontot]] § 130.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid` — raden exponeras aldrig som egen resurs i API:et |
| user_id | FK → user, RESTRICT | **Raden binds till personen och inte till adressen**, till skillnad från `magic_link_token`: den som bekräftar bytet måste vara samma användare som begärde det, och länken får inte kunna flytta kontot när en session kapats. En annan inloggad användare får `404`, lika som för ett okänt token |
| new_email | VARCHAR(255) | Adressen bytet gäller. Lagras i klartext — den är bytets subjekt och måste kunna jämföras och skickas till — och är det enda fält en vy någonsin skulle behöva |
| token_hash | CHAR(64) UNIQUE | SHA-256 av slumpen i länken. Klartexten lagras aldrig, samma teknik som `magic_link_token` |
| expires_at | TIMESTAMP | En timme efter begäran. **En ny begäran sätter en tidigare obekräftad rads `expires_at` till nu** i stället för att radera den: den gamla länken slutar gälla direkt, och raden ligger kvar som bevis på att begäran gjordes |
| confirmed_at | TIMESTAMP NULL | Satt = förbrukad. Bytet genomfördes, och en andra öppning av samma länk är ett återanrop av ett engångstoken. Sätts med en villkorlig UPDATE, så två samtidiga klick aldrig båda lyckas |
| created_at, updated_at | | |

Unikheten mot `user.email` prövas **två gånger**: när begäran tas emot, och igen när länken öppnas. En adress som tas under timmen mellan de två ger ett fel vid bekräftelsen och ändrar ingenting.

`confirmed_at` och inte `used_at`, som `magic_link_token` har: ett magic link är förbrukat av en inloggning, men ett adressbyte är inte förbrukat förrän adressen faktiskt skrivits om — kolumnen är kvittensen på att den skrivningen skedde.

Ingen `deleted_at`: samma skäl som `magic_link_token`, en kortlivad säkerhetsartefakt och inte användarskapat innehåll. Raden gallras av `prune-account-changes` senast ett dygn efter att den blev obrukbar, [[Registerförteckning]].

## password_change

En begärd lösenordsändring. Lösenordet byts aldrig i samma steg som det begärs: `user.password_hash` står kvar tills länken i mejlet till `user.email` öppnas, och det är den här raden som bär begäran fram till dess. Se [[M20 Kontot]] § 140 och [[ADR-0011 Autentisering]] § Uppföljning 2026-09-26.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid` — raden exponeras aldrig som egen resurs i API:et |
| user_id | FK → user, RESTRICT | **Raden binds till personen och inte till adressen**, som `email_change`: den som bekräftar bytet måste vara samma användare som begärde det, och länken får inte kunna sätta ett lösenord när en session kapats. En annan inloggad användare får `404`, lika som för ett okänt token |
| password_hash | VARCHAR(255) | **Det nya lösenordet, hashat med `Hash::make()`.** Klartexten lagras aldrig — den finns bara i mejlets länk, och den bär den inte. Samma bredd som `user.password_hash`, och samma hash skrivs dit när länken öppnas: `User::$casts['password_hash']` är `hashed`, och det castet hashar inte om ett värde som redan är en hash |
| token_hash | CHAR(64) UNIQUE | SHA-256 av slumpen i länken. Klartexten lagras aldrig, samma teknik som `magic_link_token` och `email_change` |
| expires_at | TIMESTAMP | En timme efter begäran. **En ny begäran sätter en tidigare obekräftad rads `expires_at` till nu** i stället för att radera den: den gamla länken slutar gälla direkt, och raden ligger kvar som bevis på att begäran gjordes |
| confirmed_at | TIMESTAMP NULL | Satt = förbrukad. Lösenordet skrevs, och en andra öppning av samma länk är ett återanrop av ett engångstoken. Sätts med en villkorlig UPDATE, så två samtidiga klick aldrig båda lyckas |
| created_at, updated_at | | |

Ett nuvarande lösenord krävs **inte**, varken när kontot har ett eller inte: det kravet tog bort den enda vägen ut för den som glömt sitt, och beviset flyttas i stället till inkorgen. Har kontot tvåfaktor påslagen krävs fortfarande en giltig kod, eller en återställningskod, när bytet begärs.

`confirmed_at` och inte `used_at`, som `magic_link_token` har: samma skäl som `email_change` — ett lösenordsbyte är inte förbrukat förrän kolumnen faktiskt skrivits, och `confirmed_at` är kvittensen på att den skrivningen skedde.

Ingen `deleted_at`: samma avvägning som `email_change` — en kortlivad säkerhetsartefakt, inte användarskapat innehåll. Raden gallras av `prune-account-changes` senast ett dygn efter att den blev obrukbar, [[Registerförteckning]].

## user_deletion

En begärd personradering. Personen raderas aldrig i samma steg som raderingen begärs: hon finns kvar tills länken i mejlet till `user.email` öppnas, och det är den här raden som bär begäran fram till dess. Se [[M22 Redo för testare]] § 145 och [[ADR-0045 Radering av konto och person]] § Beslut 3.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid` — raden exponeras aldrig som egen resurs i API:et |
| user_id | FK → user, RESTRICT | **Raden binds till personen och inte till adressen**, som `password_change` och `email_change`: den som bekräftar måste vara samma användare som begärde raderingen, och länken får inte kunna radera ett konto när en session kapats. En annan inloggad användare får `404`, lika som för ett okänt token |
| token_hash | CHAR(64) UNIQUE | SHA-256 av slumpen i länken. Klartexten lagras aldrig, samma teknik som `magic_link_token`, `email_change` och `password_change` |
| expires_at | TIMESTAMP | En timme efter begäran, samma timme som de andra engångslänkarna i mejl. **En ny begäran sätter en tidigare obekräftad rads `expires_at` till nu** i stället för att radera den: den gamla länken slutar gälla direkt, och raden ligger kvar som bevis på att begäran gjordes |
| confirmed_at | TIMESTAMP NULL | Satt = förbrukad. Sätts med en villkorlig UPDATE, så två samtidiga klick aldrig båda lyckas. **Rullas tillbaka om en spärr fäller raderingen** — ingenting har då hänt, och länken är fortfarande lösbar |
| created_at, updated_at | | |

**Raden bär ingen nyttolast.** `password_change` lagrar det nya lösenordet och `email_change` den nya adressen; en personradering har ingenting att komma med. Vad som ska raderas står i `user`-raden och i medlemskapen, och `DeleteUser` räknar om det när länken öppnas — en kopia här hade kunnat glida isär från det den beskrev.

**Spärrarna ligger inte i raden.** De prövas av `DeleteUser` vid begäran (för ytan) och en gång till när länken öppnas (auktoritativt). En spärr som uppstått mellan de två stoppar raderingen, och `App\Support\User\UserDeletionBlocked` fäller då hela transaktionen — förbrukningen av raden med den.

**Raden raderas med personen.** Den är en av personens egna rader i `DeleteUser`, och `ON DELETE RESTRICT` är därför inget hinder: raden tas bort före `user`-raden, i samma transaktion. En personradering som fastnade på sitt eget bekräftelsetoken vore en spärr ingen kunde häva.

Ingen `deleted_at`: en kortlivad säkerhetsartefakt, inte användarskapat innehåll, samma undantag som `magic_link_token` och `password_change`.

## totp_recovery_code

En utfärdad TOTP-återställningskod, en rad per engångskod. Se [[ADR-0011 Autentisering]].

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid`: raden exponeras aldrig som egen resurs i API:et |
| user_id | FK → user, RESTRICT | Koden binds till kontot — till skillnad från `magic_link_token` har den ingen mening frikopplad från det |
| code_hash | VARCHAR(255) | Alltid `Hash::make()` (bcrypt), aldrig klartext. Koden är kort nog att skrivas av, så en läckt tabell ska kräva samma kostsamma offline-gissning som ett läckt lösenord — därför inte `magic_link_token`s snabba hash. Ingen unik nyckel: bcrypt saltar varje hash olika, så uppslaget sker mot kontots oförbrukade rader |
| used_at | TIMESTAMP NULL | Satt = förbrukad |
| created_at, updated_at | | |

Index: `(user_id, used_at)`.

Ingen `deleted_at`: samma skäl som `magic_link_token`. En omgenerering raderar kontots hela raduppsättning och skriver en ny.

## passkey

En passkey som användaren registrerat för webbinloggning, en rad per nyckel. Se [[ADR-0105 Passkeys]].

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid`: raden exponeras aldrig som egen resurs i API:et |
| user_id | FK → user, RESTRICT | Raderas med personen i `DeleteUser` |
| credential_id | VARBINARY(1024) | Nyckelns id från enheten. Unik |
| public_key | TEXT | Den publika nyckeln. Aldrig nyckelmaterial som kan logga in utan enheten |
| sign_count | INT UNSIGNED | Räknaren från senaste inloggningen |
| name | VARCHAR(60) | Användarens eget namn på nyckeln |
| last_used_at | TIMESTAMP NULL | |
| created_at, updated_at | | |

Index: UNIQUE `(credential_id)`, `(user_id)`. Högst 10 rader per användare. Relying party-id är värden i `app.url`, så en nyckel från staging gäller inte i produktion.

Ingen `deleted_at`: en borttagen passkey ska sluta fungera direkt. Raden tas med i svaret på art. 15, utan nyckelmaterial.

## dismissed_tip

Ett tips användaren kryssat bort i informationsytan, en rad per tips och person. Se [[M19 Dashboarden]] § 128 och [[ADR-0039 Containerns översikt]] § Konsekvenser.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid`: raden syns aldrig i API:et, och ingen rutt, resurs eller vy identifierar en enskild rad |
| user_id | FK → user, RESTRICT | **Tillståndet hör till personen och inte till webbläsaren** — ett tips som kryssats bort är borta i nästa webbläsare också. `RESTRICT` och inte `CASCADE`: tabellen hör till personen, och personraderingen finns inte än (se [[Registerförteckning]]). En kaskad hade inte rört något i dag men dolt att raden är personens |
| tip_key | VARCHAR(60) | Nyckeln på tipset, t.ex. `containers`. **Nyckeln är också strängens adress**: rubriken och brödtexten ligger i `lang/en/ui.php` under `tips.{nyckel}.title` och `tips.{nyckel}.body`. Vilka nycklar som finns och i vilken ordning de visas står i `App\Support\Tips::KEYS` — ingen tabell håller tipsen |
| created_at, updated_at | | |

Uniknyckeln `(user_id, tip_key)` är det som gör doldmarkeringen till ett par: att kryssa samma tips två gånger ger ingen andra rad. Den är också hela skillnaden mot en flagga för ytan — **tillståndet är per tips**, så ett tips som läggs till senare har ingen rad och visas även för den som dolt allt som fanns förut.

Ingen `deleted_at`: ett dolt tips är inget användarskapat innehåll att återställa, ingen papperskorg listar typen, och en mjukraderad rad hade legat kvar i det unika indexet och blockerat en ny rad för samma nyckel.

Nyckeln `getting_started` är kortet på dashboarden, inte ett tips ([[ADR-0118 Kom igång-centret]] § 9). Raden skrivs av kortets kryss och tas bort när personen visar kortet igen. Sedan ADR-0118 är det den enda nyckeln i `Tips::KEYS`.

## overview_panel

*Läses inte längre efter issue 738 ([[ADR-0126 Översiktens fria rutnät]]). Tabellen raderas i en senare milstolpe. Till dess städas den av `DeleteUser` som förut.*

En panel på containerns översikt, i den ordning och med den bredd personen valt. En rad per panel och person. Se [[ADR-0073 Översiktens ordning]].

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid`: raden syns aldrig i API:et, och ingen rutt identifierar en enskild rad. Ordningen sparas och återställs som helhet |
| user_id | FK → user, RESTRICT | **Ordningen hör till personen och gäller alla containrar hon öppnar** (ADR-0073 § 1). `RESTRICT` och inte `CASCADE`, som `dismissed_tip`: raderna städas av `DeleteUser` |
| panel_key | VARCHAR(40) | Panelens nyckel, t.ex. `activity`. Vilka nycklar som finns, deras förvalda ordning och bredd står i `App\Support\Frontend\OverviewPanels` — ingen tabell håller panelerna |
| position | SMALLINT UNSIGNED | Panelens plats, från 0. Läses i stigande ordning |
| width | VARCHAR(10) | `narrow` eller `wide`, med CHECK-villkor |
| created_at, updated_at | | |

Uniknyckeln `(user_id, panel_key)`. **Saknar personen rader gäller förvalet.** En nyckel som finns i panellistan men saknar rad står sist med sin förvalda bredd, och en rad vars nyckel tagits bort ur listan hoppas över när ordningen läses (ADR-0073 § 8). En sparning skriver om personens alla rader i en transaktion, och återställningen raderar dem.

## overview_tile

En panel på containerns översikt, med den plats och storlek personen valt i översiktens rutnät om 12 kolumner. En rad per panel och person. Se [[ADR-0126 Översiktens fria rutnät]].

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid`: raden syns aldrig i API:et, och ingen rutt identifierar en enskild rad. Layouten sparas och återställs som helhet |
| user_id | FK → user, RESTRICT | **Layouten hör till personen och gäller alla containrar hon öppnar** (ADR-0126 § 1). `RESTRICT` och inte `CASCADE`, som `dismissed_tip`: raderna städas av `DeleteUser` |
| panel_key | VARCHAR(40) | Panelens nyckel, t.ex. `activity`. Vilka nycklar som finns, deras förval och minsta storlek står i `App\Support\Frontend\OverviewPanels`, och ingen tabell håller panelerna |
| x | TINYINT UNSIGNED | Kolumnen panelen börjar i, från 0. `x + w ≤ 12` |
| y | SMALLINT UNSIGNED | Raden panelen börjar i, från 0, högst 200 |
| w | TINYINT UNSIGNED | Bredden i kolumner, inom panelens gränser |
| h | TINYINT UNSIGNED | Höjden i rader, inom panelens gränser |
| hidden | BOOLEAN, default false | Personen har dolt panelen (ADR-0126 § 15). Raden behåller plats och storlek, så att panelen kommer tillbaka som den var |
| created_at, updated_at | | |

Uniknyckeln `(user_id, panel_key)`. **Saknar personen rader gäller förvalet.** En nyckel som finns i panellistan men saknar rad läggs längst ned med sin förvalda storlek, och en rad vars nyckel tagits bort ur listan hoppas över när layouten läses (ADR-0126 § 12). Servern godtar bara en layout där inga synliga paneler överlappar och alla ligger inom rutnätet (ADR-0126 § 11). En sparning skriver om personens alla rader i en transaktion, och återställningen raderar dem. Inga CHECK-villkor: gränserna är panelens och står i koden, inte i schemat.

## recent_visit

Personens senast besökta items — en rad per item hon öppnat, med tiden för besöket. Se [[ADR-0049 Nyligen besökta]] och [[M23 Mobilen och kartan]] § 160.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid`: raden syns aldrig utåt, och ingen rutt, resurs eller vy identifierar en enskild besöksrad — listan visar itemets ULID och namn |
| user_id | FK → user, RESTRICT | **Raden är personens och bara hennes**, som `favorite` och `dismissed_tip`. `RESTRICT` och inte `CASCADE`: raden städas av `DeleteUser` (issue 144), och en kaskad hade varit en radering ingen action har bett om |
| item_id | FK → item, RESTRICT | Itemet besöket gäller. Kolumnen är itemets och inte besökarens: när itemet gallras ur papperskorgen försvinner ALLA personers rader på det, genom `PurgeContent::item()` |
| visited_at | TIMESTAMP | UTC. Flyttas fram vid varje nytt besök — se upserten nedan |
| created_at, updated_at | | |

Uniknyckeln `(user_id, item_id)` är det som gör besöket till ett PAR: skrivningen är en upsert på den, så att öppna samma item igen flyttar `visited_at` i stället för att lägga en andra rad. Indexet `(user_id, visited_at)` bär både läsningen och taket — de tjugo senaste för en person.

**Taket är tjugo rader per person, och det upprätthålls vid skrivningen.** `App\Actions\Item\RecordRecentVisit` raderar det som ligger utanför de tjugo senaste i samma förfrågan som upserten, så tabellen är begränsad per person utan ett gallringsjobb. Listan visar de tio översta (`App\Actions\Item\ListRecentVisits`); de tio emellan finns kvar som buffert, så att en lista som filtrerats av omfånget fortfarande har något att fylla på ur.

**Skrivningen sker när itemsidan visas, i `ItemController::show` och efter `ItemPolicy::view`.** En nekad visning skriver ingenting, och ingen middleware gör det här: containerns sidor, sökträffar och kartan räknas inte som besök.

**Läsningen filtreras, och den filtreras när den läses.** Listan går genom `ResolveItemScope` som favoritlistan (issue 106): ett item man förlorat åtkomsten till, eller som ligger i papperskorgen, försvinner ur listan utan att en räknare avslöjar det. Raden står kvar och blir synlig igen om åtkomsten eller itemet kommer tillbaka.

Ingen `deleted_at`: raden är inget innehåll att återställa, papperskorgen listar fyra typer (issue 76 § Beslut 3), och en mjukraderad rad hade legat kvar i det unika indexet och blockerat ett nytt besök på samma item.

## container

Det ägda objektet. Se [[Översikt]] för vad ordet betyder.

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| account_id | FK → account | Ägaren. Exakt ett konto. |
| inbox_user_id | FK → user NULL UNIQUE | Personens inbox. Det ENDA som gör containern till en inbox, se [[ADR-0054 Inboxen]]. |
| name | VARCHAR(255) | |
| kind | VARCHAR(40) | `boat`, `caravan`, `house`, `car`, `other`. Endast för presentation och mallval — systemet beter sig inte olika. |
| currency | CHAR(3) NULL | Containerns egen valuta; `NULL` ärver kontots ([[ADR-0037 Valutans arv]]). En aktiv ISO 4217-kod. Containerns urval av tillåtna valutor ligger i `container_allowed_currency`, se [[Items och organisation]] och [[ADR-0078 Valutor ur ISO 4217]]. |
| template_source_id | FK → container NULL | Om utstämplad från mall, se [[ADR-0002 Konto äger container]] |
| cover_attachment_id | FK → attachment NULL | Containerns bild, se [[ADR-0047 Containerns bild]] och [[Filer och lagring]] § attachment |
| cover_focus_x | TINYINT UNSIGNED NULL | Fokuspunkten på bilden, x i procent (0–100). `NULL` = mitten. Se [[ADR-0047 Containerns bild]]. |
| cover_focus_y | TINYINT UNSIGNED NULL | Fokuspunkten på bilden, y i procent (0–100). `NULL` = mitten. Se [[ADR-0047 Containerns bild]]. |
| cover_zoom | SMALLINT UNSIGNED NULL | Zoomen runt fokuspunkten, i procent (100–300). `NULL` = 100. Nollställs med fokuspunkten. Se [[ADR-0090 Dashboardens hjälte]] § 5 |
| icon | VARCHAR(64) NULL | Ett Lucide-namn i kebab-case, som `item.icon`. Servern kontrollerar formatet, inte att ikonen finns. Se [[ADR-0064 Containerns ikon]] |
| icon_color | VARCHAR(16) NULL | En av paletten i `Item::ICON_COLORS`. `NULL` ritas som `slate` |
| versioning_max_versions | TINYINT UNSIGNED NULL | `NULL` följer kontot, 0 stänger av versionshistoriken i containern, och ett tal får inte överstiga kontots. Se [[ADR-0088 Versionshistorik för items]] Riktning 1 |
| require_two_factor | BOOLEAN NOT NULL DEFAULT false | Kräver bekräftad tvåfaktor av den som når just den här containern via en `container_access`. Kravet gäller när kontots eller containerns flagga är satt. Se [[ADR-0092 Tvåfaktor som krav för delade containrar]] |
| agent_rules | TEXT NULL | Ägarens regler till varje agent som når containern, högst 2 000 tecken. Skrivs bara av ägarkontots medlemmar, nollställs vid ägarbyte, kan sättas ur en mall när containern skapas. Se [[ADR-0100 Agentregler]] |
| dormant_notified_at | TIMESTAMP NULL | När meddelandet om att containern vilar gick ut. `NULL` när den inte vilar. Se [[ADR-0138 Vilande containrar]] § 7 |
| deleted_at | | |

Index: `(account_id, deleted_at)`.

`cover_attachment_id` är en pekare till en av containerns **egna** bilagor — en rad i `attachment` vars `container_id` är den här containerns. Ett CHECK-villkor kan inte uttrycka "egen", så regeln upprätthålls i `SetContainerCover`, den enda vägen som sätter pekaren. Pekaren är nullbar och frivillig: en container utan bild har ingen, och det finns ingen upplösning med återfall som för itemets omslag — en container har högst en bild.

Nyckeln är `ON DELETE SET NULL`, en medveten avvikelse från husets RESTRICT och samma som `item.cover_attachment_id`: en preferens får aldrig hindra papperskorgens gallring. Gallringen rensar bilden först och nollställer pekaren själv.

`cover_focus_x`/`cover_focus_y` är fokuspunkten — den del av bilden som ska synas när en yta beskär den (`object-position: x% y%`) — och de två kolumnerna sätts alltid TILLSAMMANS (CHECK-villkoret `container_cover_focus_pair`; en halv punkt finns inte), med `NULL` som mitten. De nollställs, tillsammans med `cover_zoom`, när bilden byts eller tas bort: en punkt vald på en bild säger ingenting om nästa.

`inbox_user_id` är det **enda** som gör containern till en inbox: en pekare till personen som äger den, med ett unikt index. Är den satt är containern en personlig inkorg och ingenting annat — den nås av `inbox_user_id` och av ingen annan, den syns aldrig i en lista över containrar, och den kan inte döpas om, raderas, delas eller överlåtas. Den räknas inte mot planens containertak ([[ADR-0054 Inboxen]] § 3), och dess item är den plats där uppgifter och bilagor som saknar hemvist fångas. Container och item skapas första gången de behövs, av `ResolveInbox`, och det unika indexet är skyddet mot två samtidiga skapanden. En container utan pekaren är en vanlig container, och `NULL` är värdet för varje container som fanns före inboxen. Raden raderas med personen, även när ägarkontot står kvar ([[ADR-0054 Inboxen]] § 9).

## container_access

De fyra åtkomstformerna utöver ägarskap. En rad per beviljad åtkomst — och **flera rader per mottagare** när åtkomsten är avgränsad: en container-bred rad plus en rad per item, med olika nivå. Att samma mottagare inte får två giltiga rader för samma `(container, item)` upprätthålls i applikationslagret; villkoret går inte att uttrycka som UNIQUE när `revoked_at` ska ingå.

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| container_id | FK | |
| item_id | FK → item NULL | `NULL` = hela containern. Satt = **bara det itemet** och dess ättlingar, se [[ADR-0028 Åtkomst på itemnivå]] |
| grantee_type | VARCHAR(20) | `user` \| `account` |
| grantee_id | BIGINT UNSIGNED | Polymorf: en person, eller en hel organisation |
| level | VARCHAR(20) | `read` \| `create` \| `write` \| `delete`. En ladder, inte fria flaggor |
| kind | VARCHAR(20) | `member` \| `managed` \| `guest` |
| agent_level | VARCHAR(20) NULL | Ägarens tak för medlemmens agenter, på samma ladder och aldrig högre än `level`. `NULL` = inga av medlemmens agenter når containern. [[ADR-0087 MCP-server för agenter]] Riktning 6 |
| expires_at | TIMESTAMP NULL | Krävs för `guest` och går inte att ta bort där. Valfritt för `member` och `managed`, och `NULL` betyder tills vidare. Se [[ADR-0003 Åtkomstmodell]] § Tillägg 2026-12-11. Utgången access nekas i kod, raderas av städjobb. |
| granted_by_user_id | FK NULL | `NULL` när personen raderats |
| revoked_at | TIMESTAMP NULL | |

Index: `(container_id, revoked_at)`, `(grantee_type, grantee_id, revoked_at)`, `(item_id, revoked_at)`.

**Skillnaden mellan `member` och `managed`:** en medlem är en person — sambon, delägaren. En managed-rad är en *organisation* med en servicerelation, typiskt ett varv. Poster som varvet skapar tillskrivs organisationen, inte den anställde som råkade vara inloggad, så att relationen överlever personalomsättning. Ägaren ser den alltid listad och kan återkalla den med ett klick. Se [[ADR-0003 Åtkomstmodell]].

## invitation

Delning med någon som inte har konto.

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| container_id | FK | |
| item_id | FK → item NULL | Speglar `container_access.item_id` — `NULL` = hela containern |
| email | VARCHAR(255) | |
| level | VARCHAR(20) | Samma ladder som `container_access.level` |
| agent_level | VARCHAR(20) NULL | Taket för den inbjudnas agenter. `AcceptInvitation` för över det till `container_access.agent_level`. `NULL` = ingen agentåtkomst |
| token_hash | CHAR(64) | SHA-256 av token. Klartexten skickas i mejlet och lagras aldrig. |
| status | VARCHAR(20) | `pending` \| `accepted` \| `rejected` \| `expired` \| `revoked` |
| expires_at | TIMESTAMP | |
| access_expires_at | TIMESTAMP NULL | När åtkomsten ska dras in, inte när inbjudan går ut. Förs över till `container_access.expires_at` vid accept. `NULL` = tills vidare. Se [[ADR-0003 Åtkomstmodell]] § Tillägg 2026-12-11 |
| invited_by_user_id | FK NULL | `NULL` när personen raderats |

`revoked` är avsändarens ånger — inbjudan drogs tillbaka innan den besvarades, typiskt för att den skickades till fel adress. Raden raderas aldrig; utestående och tillbakadragna inbjudningar är underlaget för [[ADR-0017 Missbruksvektorer]] och M9.

Mottagaren måste skapa konto och verifiera sin e-post för att acceptera. Det är avsiktligt: alla som läser något i systemet ska vara identifierade.

## voucher

Inbjudningskoden in i betan. Bygger [[ADR-0055 Inbjudningskoder och stängd registrering]]; se även `config/konton.php` § Registreringens läge.

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| code_hash | CHAR(64) UNIKT | SHA-256 av den normaliserade koden. Koden själv sparas aldrig. |
| label | VARCHAR(191) NULL | Vem eller vad koden gavs till |
| plan_id | FK → plan | Planen koden ger vid inlösen |
| duration_days | INT UNSIGNED | Hur länge planen gäller från inlösen |
| max_uses | INT UNSIGNED | Antal konton som får lösa in koden |
| used_count | INT UNSIGNED | Räknas upp i inlösens transaktion |
| grants_registration | BOOLEAN | Släpper koden in i läget `invite_only`? |
| expires_at | TIMESTAMP NULL | Sista tidpunkten koden kan lösas in |
| revoked_at | TIMESTAMP NULL | Återkallad — sätts av `voucher:revoke`, raden raderas aldrig |

Koden normaliseras före hashningen (versaler, utan bindestreck och mellanslag, `O`/`I`/`L` läses som `0`/`1`/`1`) och visas en enda gång, när den skapas. `isRedeemable()` — inte återkallad, inte utgången, uttag kvar — är den enda formuleringen av villkoret.

**En voucher är inte samma sak som en inbjudan.** `invitation` ger åtkomst till en container; en voucher ger ett konto och en plan. Den som registrerar sig med en utestående `invitation` behöver ingen voucher och får Free.

### voucher_redemption

En rad per inlösen: vem som kom in, på vilken kod, i vilket konto.

| Kolumn | Typ | Not |
|---|---|---|
| id | | |
| voucher_id | FK → voucher, RESTRICT | |
| account_id | FK → account NULL, SET NULL | `NULL` när kontot raderats |
| user_id | FK → user NULL, SET NULL | `NULL` när personen raderats |

Unikt index på (`voucher_id`, `account_id`): en kod får lösas in högst en gång per konto — `max_uses` > 1 betyder flera konton. `SET NULL` är ett medvetet undantag från RESTRICT: en raderad person eller ett raderat konto ska inte hindras av en inlösen, och raden står kvar som historik över att koden använts ([[ADR-0045 Radering av konto och person]]).

## ownership_transfer

Ägarbyte. Täcker nybyggnadsvarv → kund, mäklare → köpare och privat försäljning med samma mekanism.

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| container_id | FK | |
| from_account_id | FK | |
| to_account_id | FK NULL | `NULL` när mottagaren ännu saknar konto — då bär `to_email` adressen. Exakt en av de två är satt. |
| to_email | VARCHAR(255) NULL | Om mottagaren saknar konto |
| excluded_item_ids | JSON | Items säljaren behåller — inköpspris, försäkringsbrev |
| retain_access_level | VARCHAR(20) NULL | Varvet behåller ofta `write` efter överlämning |
| status | VARCHAR(20) | `pending` \| `accepted` \| `rejected` \| `expired` \| `revoked` |
| accepted_at | TIMESTAMP NULL | |
| grants_bonus | BOOLEAN | Sätts vid erbjudandet, se [[ADR-0093 Ägarbytets bonus till nya kunder]] |
| bonus_granted_at | TIMESTAMP NULL | När accepten faktiskt gav bonusen |
| initiated_by_user_id | FK NULL | Speglar `invitation.invited_by_user_id`; accepten sätter den som `granted_by_user_id` på en kvarhållen åtkomst. `NULL` när personen raderats |

`revoked` är avsändarens ånger, av samma skäl som på `invitation`: en överlåtelse som skickats till fel adress måste gå att dra tillbaka. Raden raderas aldrig när ett ägarbyte dras tillbaka — **men den raderas när dess container gallras eller när ett av kontona raderas.** Två `RESTRICT`-nycklar pekar på containern och kontona, och en rad som redan spelat ut sin roll ska inte hindra en gallring eller en personradering ([[ADR-0045 Radering av konto och person]] § Beslut 3). Historiken går inte förlorad: accepten finns kvar i `audit_log` utan främmande nyckel. Utgången härleds ur `created_at` i kod — `status` står kvar på `pending` när tiden passerat, samma princip som `container_access` och `invitation`. **Ingen `token_hash`:** en inbjudan ger läsrätt, ett ägarbyte överlåter hela pärmen, och en bärartoken i ett mejl till en overifierad adress vore en kapabilitet att ta emot någon annans pärm. Mottagaren hittar sitt inkommande ägarbyte på identitet — konto eller verifierad adress — inte på hemlighet.

**Vid accept** ska implementationen, i en transaktion: kontrollera att mottagarens plan rymmer containern (annars nekas överlåtelsen med felkod, inte tyst), flytta `container.account_id`, flytta förbrukat utrymme mellan `usage_counter`-rader, återkalla åtkomster som inte ska följa med, skapa den kvarhållna åtkomsten om sådan begärts, och skriva en `audit_log`-rad. Mottagaren får tolv månader Pro när `grants_bonus` är satt och kontot saknar betald plan, och kvoten prövas då mot Pro, se [[ADR-0093 Ägarbytets bonus till nya kunder]].

**Det säljaren behåller.** Items i `excluded_item_ids` flyttas till en ny container som säljaren äger. Den får en kopia av originalets levande kategorier, taggar och containerfält, och de behållna itemens kategori, taggar, fältvärden, serier, egna fält och transaktioner följer med och pekar på kopiorna. Köparens container är orörd. Se [[ADR-0125 Det säljaren behåller vid ägarbyte]] och [[M156 Transaktionerna vid ägarbyte]].

## audit_log

Krävs av B2B och av ägarbyten — i en mäklarsituation är det ett värde i sig att kunna visa varifrån pärmen kommer.

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | Loggen är läsbar genom API:et, så raden bär ULID som allt annat |
| account_id, user_id | Identifierare NULL | `account_id` är kontot raden rör: containerns ägarkonto när händelsen skedde, och på en rad utan container kontot händelsen rör. `user_id` är den handlande användaren, `NULL` när ett jobb orsakat händelsen |
| container_id | Identifierare NULL | |
| item_id | Identifierare NULL | Itemet händelsen hör till, oavsett subjekt |
| action | VARCHAR(60) | `container.transferred`, `access.revoked`, `container.purged`, … Öppet namnrum, inget CHECK |
| subject_type | VARCHAR(40) NULL | Domännamn (`container_access`), aldrig ett klassnamn |
| subject_id | CHAR(26) NULL | Subjektets ULID |
| agent_id | BIGINT UNSIGNED NULL | Agenten som gjorde handlingen för `user_id`s räkning. Identifierare utan främmande nyckel, som `user_id`. [[ADR-0087 MCP-server för agenter]] Riktning 3 |
| meta | JSON | Aldrig e-postadresser — loggen läses av hela ägarkontot |
| created_at | | |

Index: `(container_id, created_at)`, `(item_id, created_at)`, `(user_id, created_at)`.

**De fyra id-kolumnerna är identifierare, inte främmande nycklar** ([[ADR-0043 Tre loggar]] § Händelseloggen, issue 107). `account_id`, `user_id` och `container_id` bar `ON DELETE RESTRICT` fram till dess, och en enda loggrad fällde därför den nattliga gallringen: `PurgeContainer` tar hårt bort en container efter trettio dagar i papperskorgen men rensar inte loggen — och ska inte göra det. Nycklarna släpptes i migreringen `2026_09_23_000000`; kolumnerna finns kvar med samma värden, och `item_id` kom till på samma villkor som `subject_id`: utan nyckel, skrivs och läses bara som identifierare, aldrig som join. Raden överlever alltså det den beskriver, och ett id i loggen kan peka på något som inte finns längre.

**Livslängden följer subjektet.** `PurgeContainer` skriver `container.purged` och `DeleteAccount` skriver `account.deleted`, båda i sina befintliga transaktioner. Tolv månader efter den raden tar gallringen i issue 115 bort subjektets rader — containerns rader efter `container.purged`, raderna utan container efter kontots `account.deleted`. `meta` bär aldrig fritext. Säkerhetsloggen och mätningen är egna tabeller, se [[ADR-0043 Tre loggar]].

**Append-only.** Ingen `updated_at`, ingen `deleted_at`, ingen rutt som ändrar eller raderar en rad. Det är den enda avvikelsen från [[Datamodell – översikt]]:s tidsstämpel- och soft delete-krav som är motiverad av vad tabellen är: en logg som går att skriva om är inget bevis.

## legal_hold

Den rättsliga spärren. Ett konto är spärrat när det har en rad utan `lifted_at` — frågan ställs av `LegalHold::covers()`, som de hårdraderande jobben anropar. Se [[ADR-0043 Tre loggar]] § Den rättsliga spärren och [[Registerförteckning]].

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid`: ingen rutt, ingen resurs och ingen vy identifierar en spärrrad |
| account_id | BIGINT UNSIGNED | **Identifierare utan främmande nyckel**, samma avvägning som `audit_log`: raden överlever kontot — annars hade varje konto som någonsin varit spärrat fällt kontoraderingen för alltid — och den får aldrig kaskadraderas, för spärren är just det bevis som ska bevaras |
| case_number | VARCHAR(120) | Ärendenumret |
| reason | TEXT | Varför spärren sattes |
| confidential | BOOLEAN NOT NULL DEFAULT false | `true` = en myndighet har ålagt tystnad. Bara då utelämnas spärren ur svaret på art. 15 ([[ADR-0095 Integritetsbegäranden]] § 12). Se [[M91 Villkoren och den rättsliga spärren]] issue 501 |
| lifted_at | TIMESTAMP NULL | `NULL` = spärren gäller. Att häva är att sätta den här, inte att städa |
| created_at, updated_at | | `created_at` är när spärren sattes — ingen egen `held_at`; `updated_at` rör sig när den hävs |

Index: `(account_id, lifted_at)` — `covers()` läsväg.

Ingen `deleted_at`: en rad tas aldrig bort. En hävd spärr lämnar sin rad kvar, för att en spärr en gång funnits är i sig en uppgift värd att bevara. Ingen yta i webben och inget API.

## privacy_request

Ett ärende om en begäran från en registrerad enligt art. 15–21. Personalen sköter det med `privacy:*`-kommandon, och det finns ingen yta i webben eller i API:et. Se [[ADR-0095 Integritetsbegäranden]] och [[Registerförteckning]].

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| ulid | CHAR(26) | Unikt index. Bilagornas sökväg på disken börjar med den |
| reference | VARCHAR(11) | Unik. `PR-` och åtta tecken ur Crockfords base32, slumpade. Inget löpnummer, eftersom det hade läckt hur många begäranden vi fått |
| type | VARCHAR(30) | CHECK: `access`, `rectification`, `erasure`, `restriction`, `portability`, `objection`, `consent_withdrawal`, `other` |
| status | VARCHAR(30) | CHECK: `received`, `verification_required`, `under_assessment`, `in_progress`, `awaiting_requester`, `completed`, `partially_completed`, `rejected`, `closed` |
| priority | VARCHAR(10) | CHECK: `low`, `normal`, `high`. Förval `normal` |
| requester_name | VARCHAR(255) | Den som begär. Gallras med ärendet |
| requester_email | VARCHAR(255) | Dit svaret går. Gallras med ärendet |
| on_behalf_of | VARCHAR(255) NULL | Huvudmannen när ett ombud begär |
| account_id, user_id | BIGINT UNSIGNED NULL | **Identifierare utan främmande nyckel**, som i `legal_hold`: ärendet överlever den radering det beställer. De sätts först när identiteten är prövad |
| role | VARCHAR(20) | CHECK: `controller`, `processor`, `both`, `undetermined`. Förval `undetermined`; sätts av bedömningen |
| assignee | VARCHAR(120) NULL | Handläggarens namn |
| description | TEXT | Vad personen begär, med hennes egna ord |
| received_at | TIMESTAMP | Dagen begäran kom in. Fristen räknas härifrån |
| deadline_at | TIMESTAMP | `received_at` plus en kalendermånad (`addMonthsNoOverflow()`) plus `extended_months` |
| extended_months | TINYINT UNSIGNED | Förval 0, högst 2 |
| restriction_scope | TEXT NULL | Vilka uppgifter och vilka ändamål en begränsning gäller. En markering, läses inte av någon kod |
| restricted_at, restriction_lifted_at | TIMESTAMP NULL | När begränsningen sattes och hävdes |
| outcome_reason | TEXT NULL | Skälet till ett avslutat läge utom `completed` |
| closed_at | TIMESTAMP NULL | `NULL` = ärendet är öppet. Gallringen räknar härifrån |
| created_at, updated_at | | |

Index: `(status, deadline_at)`, `(closed_at)`, `(account_id)` och `(user_id)`.

Ingen `deleted_at`: gallringen raderar på riktigt, 36 kalendermånader efter `closed_at`, och aldrig ett öppet ärende. Ärendet skriver inget till `audit_log` eller `security_log`, och mätningen läser inte tabellen.

## privacy_request_event

Ärendets händelser: allt som hänt med det, i tidsordning. Se [[ADR-0095 Integritetsbegäranden]] § 3 och § 7.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid`: ingen rutt, ingen resurs och ingen vy identifierar en händelse |
| privacy_request_id | BIGINT UNSIGNED | FK till `privacy_request`, `RESTRICT` |
| kind | VARCHAR(30) | CHECK: `created`, `viewed`, `status_changed`, `assigned`, `verification`, `linked`, `assessment`, `action`, `communication`, `deadline_changed`, `note`, `attachment_added`, `attachment_removed`, `restriction_placed`, `restriction_lifted` |
| actor | VARCHAR(120) | Handläggarens namn, ur `--by` |
| body | TEXT NULL | Fritext, till exempel en anteckning eller ett skäl |
| data | JSON | Det som hör till slaget: gamla och nya värden, metod och resultat, system och operation. Värdena kommer ur listorna i `config/privacy.php` |
| created_at | | |

Index: `(privacy_request_id, created_at)`.

**Append-only.** Ingen `updated_at`, ingen `deleted_at`: en händelse som kan ändras är inget bevis. Den enda vägen in är `RecordPrivacyEvent`. Raderna försvinner bara med ärendet.

## privacy_request_attachment

En fil på ärendet: svaret som skickades, en sammanställning eller en fullmakt. Se [[ADR-0095 Integritetsbegäranden]] § 10.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| ulid | CHAR(26) | Unikt index |
| privacy_request_id | BIGINT UNSIGNED | FK till `privacy_request`, `RESTRICT` |
| original_name | VARCHAR(255) | Filnamnet när den lades till |
| size_bytes | BIGINT UNSIGNED | |
| sha256 | CHAR(64) | Räknas på servern, aldrig tagen från klienten |
| added_by | VARCHAR(120) | Handläggarens namn |
| created_at, updated_at | | |

Filen ligger på disken `privacy` under `{ärendets ulid}/{bilagans ulid}`. Disken är `storage/app/private/privacy` med filer i läge `0600`, och den hör inte till den innehållsadresserade lagringen ([[Filer och lagring]]): ingen `stored_file`-rad, ingen kvot och ingen rutt som levererar filen.

## Konto efter dödsfall

Två vägar till ett konto vars användare inte längre kan förvalta det: en **betrodd kontakt** som användaren själv utsett, och ett **dödsboärende** som personalen sköter med `estate:*`. Båda slutar i ägarbyte, läsrätt, kontoexport eller radering. Ingen loggar in i den avlidnes konto. Beslutet står i [[ADR-0112 Konto efter dödsfall]], underlaget i [[Digitalt arv – underlag]], och bygget i [[M119 Konto efter dödsfall]].

**`account.deceased_status`** styr låsningen i två steg:

- **`reported`**: kontot fungerar som vanligt, men `EstateCase::pauses($account)` svarar ja. Alla jobb som hårdraderar ställer frågan, med samma form som `LegalHold::covers()`: `DeletesDormantAccounts`, `EnforcesDowngrades` och de övriga.
- **`confirmed`**: sessioner, API-token, passkeys, agentbehörigheter och kalenderflöden återkallas, och inloggning nekas med `auth.account_closed` i webben, API:et, MCP och kalenderflödet. Prenumerationen avslutas utan ny debitering. Gentemot medlemmarna gäller regel 4 i § Behörighetsregler som för `read_only`: de läser men skriver inte. Sex månader efter `deceased_confirmed_at`, eller när ärendet stängs, raderas det som är kvar med `DeleteAccount`. Medlemmarna får ett besked tre månader före. Kontots väntande ägarbyten (`ownership_transfer` med `status = 'pending'`) blir `revoked`.

### trusted_contact

En betrodd kontakt som en användare utsett. Högst fem per konto.

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| account_id | FK → account, `RESTRICT` | Kontot vars containrar det gäller |
| contact_user_id | FK → user NULL, `RESTRICT` | Kontakten. `NULL` tills inbjudan accepterats |
| email | VARCHAR(255) NULL | Adressen inbjudan gick till. Nollas när inbjudan accepteras |
| token_hash | CHAR(64) NULL | SHA-256 av inbjudans token. Nollas vid accept |
| scope | VARCHAR(20) | CHECK: `all` \| `selected`. `selected` läser `trusted_contact_container`. Inboxen ingår aldrig |
| permission | VARCHAR(20) | CHECK: `transfer` \| `read` |
| wait_days | TINYINT UNSIGNED | CHECK: 7, 14, 30 eller 60. Förval 30 |
| accepted_at | TIMESTAMP NULL | |
| revoked_at | TIMESTAMP NULL | Användaren tog bort kontakten, eller kontakten avböjde. En väntande begäran avbryts |
| created_at, updated_at | | |

Index: `(account_id, revoked_at)`, `(contact_user_id, revoked_at)`.

En container kan ha `transfer` till **högst en** levande kontakt. Det prövas i actionen och nekas med `trusted_contact.transfer_conflict`. Att lägga till eller ändra kräver en nyligen bekräftad inloggning, skriver `trusted_contact.added` i säkerhetsloggen och mejlar användaren. Raderas kontot eller kontaktens person raderas raderna med `DeleteUser` och `DeleteAccount`.

#### trusted_contact_container

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid`; nås via kontakten |
| trusted_contact_id | FK → trusted_contact, `CASCADE` | |
| container_id | FK → container, `CASCADE` | En container som gallras tas ur valet |
| created_at, updated_at | | |

UNIQUE `(trusted_contact_id, container_id)`.

### trusted_contact_request

Kontaktens begäran om åtkomst.

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| trusted_contact_id | FK → trusted_contact, `RESTRICT` | |
| status | VARCHAR(30) | CHECK: `pending`, `approved`, `rejected`, `cancelled`, `awaiting_approval`, `blocked_by_quota`, `executed` |
| requested_at | TIMESTAMP | |
| due_at | TIMESTAMP | `requested_at` plus `wait_days` |
| last_reminded_at | TIMESTAMP NULL | Påminnelse var sjunde dag och en sista ett dygn före `due_at` |
| decided_at | TIMESTAMP NULL | När användaren godkände eller nekade |
| executed_at | TIMESTAMP NULL | |
| created_at, updated_at | | |

Index: `(status, due_at)` för jobbet som verkställer.

- Högst en öppen begäran per kontakt. Efter `rejected` kan kontakten begära igen tidigast 30 dagar senare.
- När `due_at` passerats verkställs en `pending` begäran, **om inte** användaren har varit aktiv efter begäran. Eftersom `last_active_at` skrivs strypt till ett dygn (se `user.last_active_at`) räknas användaren som aktiv när `last_active_at` är senare än `requested_at` minus 24 timmar (`ExecuteTrustedContactRequest::ACTIVITY_RESOLUTION_HOURS`). Det felar åt det säkra hållet: ett ägarbyte går inte att ångra. Begäran går då till `awaiting_approval` och väntar på att användaren uttryckligen godkänner eller nekar ([[ADR-0112 Konto efter dödsfall]] § 4). Samma prövning gäller ett nytt försök från `blocked_by_quota` som användaren inte har godkänt.
- `transfer` verkställs med samma regler som `AcceptOwnershipTransfer`, utan bonus och med `meta.via = 'trusted_contact'` i `audit_log`. Räcker inte kvoten går begäran till `blocked_by_quota` och kan försökas igen.
- `read` skapar en `container_access` med `read` och användaren som `granted_by_user_id`. Den lever så länge kontot lever.

### estate_case

Ett dödsboärende. Personalen sköter det med `estate:*`-kommandon, och det finns ingen yta i webben eller i API:et, samma avvägning som `privacy_request` ([[ADR-0095 Integritetsbegäranden]] § 1).

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| ulid | CHAR(26) | Unikt index |
| reference | VARCHAR(11) | Unik. `EC-` och åtta tecken ur Crockfords base32, slumpade |
| account_id, user_id | BIGINT UNSIGNED NULL | **Identifierare utan främmande nyckel**, som i `privacy_request`: ärendet överlever den radering det kan beställa. Sätts när kontot är identifierat |
| status | VARCHAR(30) | CHECK: `received`, `death_verified`, `authority_verified`, `awaiting_requester`, `disputed`, `in_progress`, `completed`, `rejected`, `closed` |
| requester_name | VARCHAR(255) | Den som skriver till oss |
| requester_email | VARCHAR(255) | Dit svaret och en eventuell export går. Aldrig den avlidnes adress |
| jurisdiction | CHAR(2) NULL | ISO 3166-1 alpha-2, landet vars handlingar prövades |
| death_document | VARCHAR(255) NULL | Dokumenttyp, utfärdare och datum för handlingen om dödsfallet. **Ingen kopia sparas** |
| authority_document | VARCHAR(255) NULL | Detsamma för handlingen om behörigheten |
| death_verified_at, authority_verified_at | TIMESTAMP NULL | |
| objection_at | TIMESTAMP NULL | En företrädare har invänt. Inget verkställs medan den gäller |
| received_at | TIMESTAMP | |
| closed_at | TIMESTAMP NULL | `NULL` = ärendet är öppet |
| created_at, updated_at | | |

Index: `(status)`, `(account_id)`, `(closed_at)`.

Kraven på underlaget är trappade efter vad som begärs ([[ADR-0112 Konto efter dödsfall]] § 7): ingen handling för att pausa, handlingen om dödsfallet för att låsa, och dessutom behörigheten för en export eller ett ägarbyte. **Gallringsfristen är inte satt**. Den bestäms efter den juridiska granskningen, och till dess gallras inga ärenden.

### estate_case_event

Append-only, samma form som `privacy_request_event`.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| estate_case_id | FK → estate_case, `CASCADE` | Försvinner med ärendet när det gallras |
| type | VARCHAR(40) | `opened`, `viewed`, `death_verified`, `authority_verified`, `objection`, `exported`, `transferred`, `deleted`, `reverted`, `note`, `closed` |
| by | VARCHAR(120) | Handläggaren, från `--by` |
| note | TEXT NULL | |
| meta | JSON | Aldrig en kopia av en handling |
| created_at | | |

## security_log

Säkerhetsloggen: systemets anteckning om missbruk, intrång och olagligt innehåll. Den läses av oss, utom användarens egna inloggningar. Se [[ADR-0043 Tre loggar]] § Säkerhetsloggen.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid`: ingen rutt, ingen resurs och ingen vy identifierar en rad |
| account_id, user_id | BIGINT UNSIGNED NULL | **Identifierare utan främmande nycklar**, som i `audit_log`: en nyckel hade fällt kontoraderingen varje natt för varje konto som någon gång loggat in |
| action | VARCHAR(60) | Öppet namnrum, inget CHECK — fler händelser följer med loggen utan en migrering |
| ip_group | CHAR(16) NULL | Pseudonymen: de sexton första hexatecknen av `hash_hmac('sha256', $ip, config('app.key'))`. **Ingen rå IP-adress sparas**, och formeln delas med missbruksrapporten så att de två aldrig kan glida isär |
| device_name | VARCHAR(60) NULL | Webbläsarsträngen tolkad till ett kort namn när raden skrivs; strängen själv kastas |
| device_key | CHAR(16) NULL | Pseudonymen för kakan `mimers_device`: de sexton första hexatecknen av `hash_hmac('sha256', $värde, config('app.key'))`. Kakans värde sparas aldrig. `NULL` utan kaka, till exempel för API-token. Se [[ADR-0116 Känd webbläsare och Kom ihåg mig]] |
| meta | JSON | Data om händelsen. **Aldrig ett lösenord, en kod eller ett token, inte ens hashad**, och aldrig en e-postadress |
| created_at | | Raden tas bort hel eller inte alls — av gallringen tolv månader efter `created_at` |

Index: `(user_id, created_at)`, `(ip_group, created_at)`, `(created_at)`.

**Append-only.** Ingen `updated_at`, ingen `deleted_at`: en logg som kan ändras är inget bevis. Den enda vägen in är `RecordSecurityEvent`.

## agent

En ansluten AI-agent, en MCP-klient som användaren godkänt via OAuth. Se [[ADR-0087 MCP-server för agenter]] Riktning 3, 6 och 12. Agenten börjar utan åtkomst: en saknad rättighetsrad betyder ingen åtkomst.

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| user_id | FK | Cascade |
| account_id | FK | Personkontot. Cascade |
| oauth_client_id | | Passports klient. Ett nytt godkännande från samma klient återanvänder raden; ersätts klienten byts värdet |
| name | VARCHAR(100) | Klientens namn vid registreringen. Användaren kan byta det |
| create_containers | BOOLEAN | Standard falsk. Rätten att skapa containrar |
| paused_at | TIMESTAMP NULL | Satt = pausad, varje anrop avvisas |
| last_used_at | TIMESTAMP NULL | Skrivs högst en gång per minut |
| read_audience_until | TIMESTAMP NULL | Slutet på fönstret för `agent_read_audience` |
| created_at, updated_at | | |

UNIQUE `(user_id, oauth_client_id)`. När raden raderas återkallas klientens tokens.

### agent_account_grant

Vad agenten får göra, per grupp. Grupperna är `items`, `schedules`, `costs`, `loans`, `files` och `containers`.

| Kolumn | Typ | Not |
|---|---|---|
| agent_id | FK | Cascade |
| group | VARCHAR(20) | |
| level | VARCHAR(20) | `read` \| `create` \| `write` \| `delete`, samma ladder som `container_access.level`. Ingen rad = ingen åtkomst |

UNIQUE `(agent_id, group)`.

### agent_container_grant

Var agenten får göra det, en ögonblicksbild från containerns inställningar.

| Kolumn | Typ | Not |
|---|---|---|
| agent_id | FK | Cascade |
| container_id | FK | Cascade |
| group | VARCHAR(20) | |
| level | VARCHAR(20) | Aldrig högre än kontots. Ingen rad = ingen åtkomst i containern |

UNIQUE `(agent_id, container_id, group)`.

För en inbox (`container.inbox_user_id`) finns rader bara i grupperna `schedules` och `files`, och de skrivs från `/settings/agents` i stället för från containerns inställningar ([[ADR-0087 MCP-server för agenter]] § Tillägg 2026-11-25: agenten i inboxen).

### agent_read_audience

Snittet av de personer som når allt agenten har läst under fönstret. Ligger i databasen, aldrig i cachen. Se Riktning 10, *Kopiering*.

| Kolumn | Typ | Not |
|---|---|---|
| agent_id | FK | Cascade |
| user_id | FK | Cascade |

UNIQUE `(agent_id, user_id)`. Fönstret är `agent.read_audience_until`.

**Upplösningen.** Agentens nivå är den lägsta av kontots, containerns, ägarens tak och användarens egen, och ingen alls när agenten är pausad eller när användarens eller ägarens plan inte är Pro eller Pro+, se [[ADR-0087 MCP-server för agenter]] Riktning 4 och 6.

### agent_rules_revision

Varje ändring av `user.agent_rules` eller `container.agent_rules`, med hela texten. Se [[ADR-0100 Agentregler]].

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| user_id | FK → user NULL | Vems regler, för användarens fält. Cascade: raden följer personraderingen |
| container_id | FK → container NULL | För containerns fält. `RESTRICT`; `PurgeContainer` raderar containerns revisioner före containern |
| author_user_id | FK → user NULL | Vem som skrev. `ON DELETE SET NULL`; `NULL` vid ägarbytets nollställning |
| rules | TEXT NULL | Hela texten efter ändringen. `NULL` = tömd |
| revision | INT UNSIGNED | Löpnummer per fält, börjar på 1. Ett fält som aldrig satts har revision 0 |
| created_at | | |

CHECK: exakt en av `user_id` och `container_id` är satt (på sqlite görs inget med villkoret, samma drivrutinsgrening som i befintliga migrationer). UNIQUE `(user_id, revision)` och UNIQUE `(container_id, revision)`.

**Append-only, som `audit_log`.** Ingen `updated_at`, ingen `deleted_at`.

## usage_metric

Mätningen: anonyma summor över vad som görs, en rad per dag, källa, handling och plan. Den läses bara av oss och sparas för evigt. Se [[ADR-0043 Tre loggar]] § Mätningen.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid` |
| date | DATE | Mätdagen |
| source | VARCHAR(20) | `audit` \| `security` \| `route` \| `feature` — vilken logg eller råkälla (`usage_event_daily`) raden räknats ur. CHECK-villkor i databasen |
| action | VARCHAR(60) | Handlingens namn ur respektive logg, eller `other` — dit grupper under fem slås ihop, så att en enskild person inte kan pekas ut |
| plan | VARCHAR(40) | Kontots plankod. `unknown` när kontot inte längre finns, `mixed` när en `other`-grupp slagits ihop över planerna — de två är olika fakta och får inte blandas |
| count | INT UNSIGNED | |
| created_at, updated_at | | |

UNIQUE `(date, source, action, plan)` — det **är** idempotensen: en andra körning för samma dag skriver om mängden i stället för att lägga till.

**Ingen kolumn pekar på en person, ett konto eller en container** — ingen `user_id`, ingen `account_id`, ingen `container_id`, ingen IP-adress och inget `ulid`. En rad som kan knytas till en användare vore personuppgifter med evig livslängd. Ingen främmande nyckel mot `plan`: mätningen överlever planen den räknades på, precis som loggen överlever sitt subjekt.

## usage_event_daily

Mellanlagringen för sidvisningar och funktionsanvändning, [[ADR-0079 Övervakning]] § 4. Nattjobbet `AggregatesUsageMetrics` flyttar gårdagens rader till `usage_metric` (tröskel fem, samma sammanslagning) och tömmer dem.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid` |
| date | DATE | Räknedagen |
| source | VARCHAR(20) | `route` \| `feature`. CHECK-villkor i databasen |
| name | VARCHAR(60) | Ruttnamnet, eller en konstant ur `App\Support\Usage\Features` |
| plan | VARCHAR(40) | Planens kod, eller `guest` |
| count | INT UNSIGNED | |
| created_at, updated_at | | |

UNIQUE `(date, source, name, plan)` — uppräkningen är en enda upsert. **Ingen kolumn pekar på en person, ett konto eller en IP-adress.**

## help_event_daily

Hjälpens mätning, [[ADR-0094 Hjälpcentret]] § 8, i samma form som `usage_event_daily`: anonyma summor per dag över vad som görs i hjälpen. Rapporten läser raderna, och de gallras efter 400 dagar av `PrunesHelpData`.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid` |
| date | DATE | Räknedagen |
| event | VARCHAR(30) | `article_view` \| `search` \| `search_click` \| `context_open` \| `context_unknown`. CHECK-villkor i databasen |
| article_id | VARCHAR(80) NOT NULL DEFAULT '' | Artikelns id. Tom sträng när händelsen inte gäller en artikel |
| context | VARCHAR(100) NOT NULL DEFAULT '' | Sammanhanget vid `context_open` och `context_unknown`. Tom sträng annars |
| count | INT UNSIGNED | |
| created_at, updated_at | | |

UNIQUE `(date, event, article_id, context)` — uppräkningen är en enda upsert. **Tom sträng i stället för NULL med flit:** MySQL släpper igenom dubbletter av NULL i ett unikt index, så en nullbar kolumn hade gjort upserten till en ny rad varje gång. **Ingen kolumn pekar på en person, ett konto eller en IP-adress**, och det finns ingen `ulid` och ingen `deleted_at`: raden är en räknare utan användarinnehåll.

## help_search_gap_daily

Sökfrågor som gav noll träffar, avidentifierade och per dag, [[ADR-0094 Hjälpcentret]] § 8. Frågan normaliseras och får e-postadresser och sifferföljder borttagna innan den sparas, och det finns ett tak på 1000 nya frågor per dag. Gallras efter 90 dagar av `PrunesHelpData`.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | Ingen `ulid` |
| date | DATE | Sökdagen |
| query | VARCHAR(60) | Den avidentifierade frågan, normaliserad och kapad på ordgräns |
| count | INT UNSIGNED | |
| created_at, updated_at | | |

UNIQUE `(date, query)` — en fråga räknas upp i stället för att läggas till igen. Ingen koppling till person, konto eller IP, och ingen `deleted_at`: gallringen raderar på riktigt.

## help_feedback

*Was this helpful?* på artikelsidan, [[ADR-0094 Hjälpcentret]] § 7. Ja/Nej och orsaken sparas för alla, fritexten bara för inloggade. Raden gallras efter 90 dagar av `PrunesHelpFeedback` och raderas med användaren av `DeleteUser`.

| Kolumn | Typ | Not |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| ulid | CHAR(26) | Unikt index. Identifieraren utåt |
| article_id | VARCHAR(80) | Artikelns id |
| locale | VARCHAR(10) | Språket artikeln lästes på |
| helpful | BOOLEAN | Ja eller Nej |
| reason | VARCHAR(20) NULL | `unclear` \| `incomplete` \| `outdated` \| `incorrect` \| `missing`. CHECK-villkor i databasen. Bara när `helpful` är falskt |
| comment | TEXT NULL | Fritext, högst 1000 tecken, bara från en inloggad |
| user_id | BIGINT UNSIGNED NULL | FK till `user`, `ON DELETE RESTRICT`. Raderas av `DeleteUser` |
| created_at, updated_at | | |

INDEX `(article_id, created_at)` för rapporten och `(user_id)` för personraderingen. **Ingen `deleted_at`:** ingen kan radera en rad i gränssnittet, och gallringen raderar på riktigt efter 90 dagar. Ingen IP-kolumn — strypningen sker i begränsaren.

## Behörighetsregler

Sammanfattat, att implementera som en policy och inte utspritt i controllers:

1. Ägarkontots medlemmar har full behörighet till containern.
2. Övriga får behörighet via `container_access` där `revoked_at IS NULL` och `expires_at` inte passerats.
3. `level` är en **ladder**, inte fria flaggor: `read` < `create` < `write` < `delete`. `read` läser. `create` lägger till — bilagor, kostnader, scheman, nya barn-items — men rör aldrig något som redan finns. `write` ändrar därtill befintligt. `delete` mjukraderar och återställer ur papperskorgen. Ingen nivå får **radera containern, hantera åtkomster eller initiera ägarbyte**, och fysisk gallring är alltid ägarkontots. **Undantag: en mottagare kan alltid lämna**, det vill säga återkalla sina egna rader på containern, både den som gäller hela containern och raderna för enskilda items. Det gäller oavsett nivå och även när kontot är `read_only`, av samma skäl som i regel 4: att lämna minskar exponeringen. Att lämna ger ingen rätt att se eller ändra någon annans åtkomst. Regeln bor i `ContainerPolicy::leave()`, och ägarkontots ägare får notisen `access.left` bara i appen ([[ADR-0003 Åtkomstmodell]], tillägget 2026-11-22).

    Är `item_id` satt gäller accessen **bara det itemet och dess ättlingar** via `item_link`-relationen `parent`/`child` — transitivt, aldrig uppåt, och `sibling` bär ingen behörighet alls. Itemets `attachment`, `cost_entry`, `schedule` och `loan` följer itemets nivå. När flera grants når samma item vinner **den högsta nivån**. Se [[ADR-0028 Åtkomst på itemnivå]].
4. Är kontot `read_only` nekas allt skrivande oavsett behörighet — **utom två saker: att återkalla en åtkomst, och att rensa lagring**. Båda minskar exponeringen i stället för att öka den, och ett fruset konto ska varken vara utlåst från att klippa en relation det inte längre vill ha eller från att ta sig under sin nya gräns. Rensningen går via `DELETE /api/accounts/{account}/storage` (issue 28a) och prövas mot `AccountPolicy` utan `read_only`-kontroll; det är just den vägen ur en nedgradering som `read_only` finns till för att framtvinga. Att bevilja eller bjuda in är däremot fortfarande spärrat. Detsamma gäller mottagarens sida: åtkomst som ett fryst konto har fått räknas som `read`, både på containern och på dess items, tills kontot är aktivt igen. En rad till personen själv påverkas inte. Regeln sitter i `ResolveItemScope` och `ContainerPolicy`.
5. Uppladdningar räknas mot **den uppladdande användarens konto**, inte ägarkontot.
6. En `container_access` ger ingenting när kravet gäller (`account.require_two_factor` eller `container.require_two_factor`) och mottagaren saknar bekräftad tvåfaktor. Ägarkontots medlemmar och inboxen berörs inte, och samma gäller mottagarens agenter och token. Regeln sitter i `ResolveItemScope`, `ContainerPolicy` och `Container::scopeAccessibleBy()`. Se [[ADR-0092 Tvåfaktor som krav för delade containrar]].

**Regel 1 har ett undantag, och det är en inbox.** En container med `inbox_user_id` når **bara** den personen, oavsett roll i ägarkontot: en inkorg är där man fångar tankar innan de är färdiga, och den som delar sitt konto med en sambo ska inte dela sina halvfärdiga anteckningar ([[ADR-0054 Inboxen]] § 2). Undantaget är den enda regeln som prövas för en inbox — en `container_access`-rad mot den ger ingenting. Ägaren får `view` på containern och `view`, `create`, `update` och `delete` på dess item; ingen, inte ens ägaren, får döpa om, radera, dela, överlåta eller lägga nya items i den, och ingen ser dess åtkomst- eller överlåtelsehistorik. Den bor i `App\Actions\Access\ResolveItemScope` regel 0 och i `App\Policies\ContainerPolicy`.

**Att hantera åtkomster och att se dem är två olika saker.** Regel 3 spärrar det första: bara ägarkontots medlemmar beviljar, bjuder in och återkallar, och de är också de enda som ser åtkomsternas förvaltningsvy — nivåer, utgångsdatum, vem som beviljade, historiken av återkallade rader och de inbjudningar som ännu inte besvarats. Att lämna sin egen åtkomst är den enda handling på åtkomster som en mottagare har.

Det andra är **deltagarlistan**: vilka som har åtkomst till containern *just nu*. Den läser varje deltagare, inte bara ägaren. Den som bjudits in med `write` och överväger att lägga in något känsligt ska kunna se att hon inte är ensam — utan att för den skull få veta vem som beviljade vad, vem som haft åtkomst tidigare, eller vilka adresser som har en obesvarad inbjudan ute. Listan visar deltagarna som de är modellerade: ägarkontot som en post, och en post per giltig `container_access`-rad — en organisation räknas som **en** deltagare, aldrig som sina anställda. Identiteten är `user.name` respektive `account.name`, **aldrig en e-postadress**: deltagare ska känna igen varandra, inte kunna kontakta varandra utanför systemet.
