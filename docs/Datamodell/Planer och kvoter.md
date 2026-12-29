# Planer och kvoter

Vad varje plan tillåter, hur förbrukning räknas, och vad som händer när någon slutar betala. Läs [[Datamodell – översikt]] först.

Beslut bakom detta: [[ADR-0014 Prismodell]], [[ADR-0086 Pro, Pro+ och grundarpris]], [[ADR-0009 Kvoter och livscykel]], [[ADR-0081 All lagrad data räknas mot kvoten]].

## Varför det här byggs i MVP fast betalning inte gör det

Begränsningarna måste sitta i API:et, aldrig i klienten — webbfrontenden, B2B-integrationer och kommande mobilappar delar samma backend, och den som skriver en egen klient ska inte kunna kringgå kvoten. Att retroaktivt införa kvoter i ett system som aldrig räknat förbrukning är dessutom obehagligt: du vet inte vad som redan finns.

Rättighetslagret byggs alltså nu. Betalflödet kopplas på när det finns någon att fakturera.

## plan

| Kolumn | Typ |
|---|---|
| id | |
| code | VARCHAR(40) UNIQUE — `free`, `pro`, `pro_plus`, `pro_founder`, `pro_plus_founder`, `broker`, `yard`, `charter` |
| name | VARCHAR(100) |
| price_amount | BIGINT — minsta valutaenhet, i euro |
| price_currency | CHAR(3) |
| billing_period | VARCHAR(10) — `year` \| `month` |
| limits | JSON |
| is_public | BOOLEAN |

`limits` innehåller nycklarna: `containers`, `storage_bytes`, `max_file_bytes`, `shared_users_per_container`, `webhooks`, `pdf_binder`, `ownership_transfer`, `loan_reminders`, `cost_reports`, `versioning_max_versions`, `mcp_rate_factor`, `priority_support`, `family_members`.

Ett nytt B2B-erbjudande ska vara en ny rad i den här tabellen, inte ny kod. Det är hela poängen med att lägga gränserna i JSON.

## plan_price

Planens pris i en annan valuta än euro. Se [[ADR-0141 Priser i kronor och dollar]].

| Kolumn | Typ | Not |
|---|---|---|
| id | | |
| plan_id | FK | |
| currency | CHAR(3) | `SEK` \| `USD`. Unik tillsammans med `plan_id` |
| amount | BIGINT | Minsta valutaenhet |

## Gränserna i MVP

| | Free | Pro | Pro+ |
|---|---|---|---|
| Listpris per år | 0 | 39 €, 399 kr eller 39 $ | 69 €, 699 kr eller 69 $ |
| Grundarpris per år | — | 29 €, 299 kr eller 29 $ | 49 €, 499 kr eller 49 $ |
| Containers | 1 | obegränsat | obegränsat |
| Utrymme | 500 MB | 5 GB | 50 GB |
| Max filstorlek | 10 MB | 64 MB | 64 MB |
| Versioner per item, högsta tak | 3 | 10 | 20 |
| Agentanrop | ingen agent | normala gränser | dubbla gränser |
| Prioriterad support | nej | nej | ja |
| Personer som delar abonnemanget | 1 | 1 | upp till 5 |
| Delade användare per container | 1 | obegränsat | obegränsat |
| Påminnelser och ICS | ja | ja | ja |
| Export | ja | ja | ja |
| Registrera kostnader | ja | ja | ja |
| Kostnadsrapporter | nej | ja | ja |
| Webhooks | nej | ja | ja |
| PDF-pärm | nej | ja | ja |
| Ägarbyte | nej | ja | ja |
| Utlåningspåminnelser | nej | ja | ja |

Pro sänktes från 10 GB till 5 GB 2026-12-06, se [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-06.

Free sänktes från 1 GB till 500 MB 2026-12-17, och Pro+ skiljer sig från Pro i tre nycklar i `limits` till: `versioning_max_versions` (3, 10, 20, antal versioner per item), `mcp_rate_factor` (0, 1, 2, faktorn på agentgränserna, 0 betyder ingen agent) och `priority_support` (sant bara för Pro+). Se [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-17, [[ADR-0087 MCP-server för agenter]] § Tillägg 2026-12-17 (2) och [[ADR-0088 Versionshistorik för items]] § Tillägg 2026-12-17.

Pro-taket på 64 MB är satt av servern, inte av prismodellen: `upload_max_filesize` hos inleed står på 64M, se [[Pipeline]] § Uppladdningsgränser. Det tekniska taket i `config/files.php` är samma tal, och `max_file_bytes` ska aldrig ligga över det — en plangräns som aldrig hinner slå i blir ett HTTP-fel istället för ett förklarat kvotmeddelande. Byter vi hostingplattform kan talet justeras om kunderna efterfrågar det.

Grundarpriserna höjdes från 19 € och 39 € 2026-12-23, innan betalningen öppnat, se [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-23.

Grundarpriserna är egna rader, `pro_founder` och `pro_plus_founder`, med `is_public = false` och samma `limits` som `pro` och `pro_plus`. Ett pris byts genom en ny rad, aldrig genom att en befintlig skrivs om, så att en löpande prenumeration behåller sitt pris. Påminnelser och export är fria på alla nivåer. Se [[ADR-0086 Pro, Pro+ och grundarpris]].

B2B-nivåerna finns i [[ADR-0014 Prismodell]] och byggs inte i MVP.

## subscription

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| account_id | FK | |
| plan_id | FK | |
| status | VARCHAR(20) | `active` \| `past_due` \| `cancelled` |
| current_period_end | TIMESTAMP | En `active`-rad bär sin plan bara före detta ögonblick; därefter gäller Free. `past_due` bär sin plan oavsett. Se [[ADR-0055 Inbjudningskoder och stängd registrering]] § Konsekvenser. |
| grace_until | TIMESTAMP NULL | Sätts vid nedgradering, se nedan |
| source | VARCHAR(20) | `paid` \| `transfer_bonus` \| `voucher` \| `internal` — vad som gav kontot dess nuvarande plan. Bara `paid` ger bonus vid ägarbyte, se [[ADR-0093 Ägarbytets bonus till nya kunder]] |
| external_ref | VARCHAR(191) NULL | Abonnemangets id hos Paddle (`sub_…`) för `paid`. En rad från en kod bär texten `voucher` |
| cancels_at | TIMESTAMP NULL | När ett uppsagt betalt abonnemang tar slut. `NULL` när det förnyas |
| paddle_updated_at | TIMESTAMP NULL | Paddles `updated_at` på det senast skrivna svaret. Ett äldre svar skrivs inte |
| price_currency | CHAR(3) NULL | Valutan abonnemanget betalas i, ur Paddles svar. NULL räknas som euro |

Betalningen sker genom **Paddle** som merchant of record. Paddle är säljare gentemot kunden och hanterar momsen. Ett betalt abonnemang som inte är uppsagt bär sin plan i tre dygn efter `current_period_end`, eftersom en förnyelse kan dröja. Se [[ADR-0139 Betalningen genom Paddle]].

### paddle_checkout

Köp som Mimers har startat. Bara de ger en plan.

| Kolumn | Typ | Not |
|---|---|---|
| id | | |
| account_id | FK | Raderas med kontot |
| plan_id | FK | |
| user_id | FK NULL | Den som startade köpet |
| transaction_id | VARCHAR(40) | UNIQUE. Paddles id, `txn_…` |

### paddle_event

Händelser från Paddle, utan innehåll. Raderas 90 dagar efter behandlingen.

| Kolumn | Typ | Not |
|---|---|---|
| id | | |
| event_id | VARCHAR(40) | UNIQUE |
| event_type | VARCHAR(60) | |
| subscription_id, transaction_id, adjustment_id | VARCHAR(40) NULL | Paddles id:n |
| occurred_at | TIMESTAMP | |
| processed_at | TIMESTAMP NULL | `NULL` tills händelsen är behandlad |
| attempts | INT | |

### paddle_cancellation

Uppsägningar som ska göras hos Paddle. Raden har ingen koppling till kontot, eftersom den ska finnas kvar när kontot är raderat. Raderas 90 dagar efter `done_at`.

| Kolumn | Typ | Not |
|---|---|---|
| id | | |
| subscription_id | VARCHAR(40) | UNIQUE. Paddles id, `sub_…` |
| reason | VARCHAR(20) | `account_deleted` \| `death` \| `refund` \| `chargeback` |
| done_at | TIMESTAMP NULL | |
| attempts | INT | |

## family_member

En medlem i en familj i Pro+. Familjen är betalarens konto och raderna som pekar på det. Betalaren är ingen rad. Se [[ADR-0128 Pro+ Familj]].

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| payer_account_id | FK → account, `CASCADE` | Betalarens konto. Familjen hänger på kontot och inte på `subscription`-raden, så att ett planbyte inte bryter den |
| account_id | FK → account UNIQUE, `CASCADE` | Medlemmens konto. Ett konto är med i högst en familj |
| storage_cap_bytes | BIGINT UNSIGNED NULL | Betalarens tak för medlemmen. `NULL` betyder att bara potten gäller |
| joined_at | TIMESTAMP | |
| created_at, updated_at | | |

Index: `(payer_account_id)`.

Antalet medlemmar plus obesvarade inbjudningar får inte överstiga `limits.family_members` på betalarens plan: 4 för `pro_plus` och `pro_plus_founder`, 0 för alla andra. Ett konto med egna medlemmar kan inte självt vara medlem.

**Planen.** `Account::currentPlan()` svarar med betalarens plan för en medlem, så länge betalarens egen plan har `family_members` över 0. Annars svarar den med medlemmens egen plan.

**Potten.** För ett konto i en familj prövas kvoten mot summan av hela familjens `usage_counter` (betalaren och alla medlemmar), mot planens `storage_bytes`. Betalarens räknarrad låses först. Därefter prövas medlemmens `storage_cap_bytes` mot medlemmens egen förbrukning, och ett överskridet tak nekas med `quota.family_cap_exceeded`. Bytena belastar fortfarande det konto som skapade dem, så ingenting flyttas när någon går med eller lämnar.

**Utträdet** tar bort raden, skriver `family.member_left` i säkerhetsloggen och skickar notisen `family.membership_ended`. Ligger medlemmen därefter över sin egen plans `storage_bytes` startar nedgraderingen med `over_quota`. Utträdet körs när medlemmen lämnar, när betalaren tar bort hen, när betalarens plan inte längre har `family_members` över 0 (nattligt jobb) och när ett av kontona raderas.

### family_invitation

En obesvarad inbjudan till en familj. Formen är densamma som för en betrodd kontakt.

| Kolumn | Typ | Not |
|---|---|---|
| id, ulid | | |
| payer_account_id | FK → account, `CASCADE` | |
| invited_by_user_id | FK → user NULL, `SET NULL` | |
| email | VARCHAR(255) | |
| token_hash | CHAR(64) UNIQUE | SHA-256 av inbjudans token |
| storage_cap_bytes | BIGINT UNSIGNED NULL | Taket som följer med till `family_member` vid accept |
| expires_at | TIMESTAMP | 14 dagar efter skapandet |
| accepted_at | TIMESTAMP NULL | |
| revoked_at | TIMESTAMP NULL | Betalaren drog tillbaka inbjudan, eller mottagaren avböjde |
| created_at, updated_at | | |

Index: `(payer_account_id, accepted_at, revoked_at)`.

## usage_counter

Förbrukning per konto. Uppdateras **transaktionellt** vid varje uppladdning, varje skrivning som ändrar en räknad rads storlek, och varje radering — aldrig räknat om vid behov, då blir det fel så fort en beräkning avbryts.

| Kolumn | Typ | Not |
|---|---|---|
| account_id | FK UNIQUE | |
| storage_bytes | BIGINT UNSIGNED | Filer: summan av `byte_size` för kontots bilagor |
| metadata_bytes | BIGINT UNSIGNED | Text: summan av kontots räknade rader, se nedan |
| container_count | INT UNSIGNED | |
| updated_at | | |

**Kvoten prövas mot summan** `storage_bytes + metadata_bytes`, och planens gräns `storage_bytes` i `limits` gäller summan. Kolumnerna hålls isär så att lagringsvyn kan visa filer och text var för sig, och så att avstämningen kan rätta dem var för sig.

Ett avstämningsjobb bör räkna om summorna nattetid och larma vid avvikelse. Räknare driver alltid isär till slut.

**Bytena belastar det uppladdande kontot** via `attachment.billed_account_id`, inte containerns ägare. Se [[Filer och lagring]].

**Så räknas en rad i `metadata_bytes`:** antalet byte (UTF-8) i radens fritextkolumner plus ett fast påslag på **256 byte per rad**. De räknade tabellerna är `container`, `category`, `tag`, `item`, `item_version`, `schedule`, `cost_entry` och `loan`. `schedule_occurrence` räknar bara `completion_note`, utan påslag. Systemets egna tabeller räknas inte (notiser, loggar, besök, favoriter), och inte heller kopplingsrader utan text (`item_tag`, `item_link`, beroenden).

Raden belastar kontot som skapade den, via radens `billed_account_id` — utom containerraden, som belastar ägaren (`container.account_id`), och utom `item_version`, som belastar containerns ägare genom `billed_account_id` satt vid skapandet ([[ADR-0088 Versionshistorik för items]] Riktning 3). Slängda rader räknas tills de raderas för gott, precis som bilagor.

Kvoten mäter logisk storlek — vad användaren upplever sig lagra. Faktisk diskförbrukning är lägre tack vare dedup. Fakturera på det första, kapacitetsplanera på det andra.

## Kontrollpunkter

Rättigheter kontrolleras server-side vid: skapande av container, uppladdning av fil (både styckstorlek och totalkvot), **skapande av en räknad rad och ändring som gör den större** (totalkvot), inbjudan av användare, registrering av webhook, generering av PDF-pärm, initiering av ägarbyte, och **anrop mot kostnadsrapporten**.

En räknad rad som skulle ta summan över gränsen nekas med `quota.storage_exceeded`. Att krympa, slänga eller radera nekas aldrig. Se [[ADR-0081 All lagrad data räknas mot kvoten]] § 5.

Kostnadsrapporten är den enda kontrollpunkten som inte rör en gräns utan en funktion: att *registrera* kostnader är fritt, att få dem summerade kräver Pro. Kontrollen måste därför sitta på rapportendpointen, inte på skrivningen. Se [[ADR-0016 Kostnadsregistrering]].

Vid nekande returneras en maskinläsbar felkod med vilken gräns som slog i — klienten formulerar meddelandet. Se [[ADR-0013 Språk och i18n]].

## Nedgradering

Det centrala beslutet: **bilagor raderas först, items sist.** Items, och kostnadsraderna med dem, raderas bara när bilagorna inte räcker för att komma ner till gränsen, och bara i kontots egna containrar. Kvittona kan försvinna med bilagorna, siffrorna står kvar.

För en vanlig användare är texten liten — raden "impellerbyte utfört 2024-06-12" tar några hundra byte — och filerna är det som kostar, så det är bilagorna som går. Strippar man bilagorna behåller användaren hela sin logg, ser att posten står kvar med "manual saknas", och har en konkret anledning att komma tillbaka. Items raderas sist för att det är dem som gör att någon betalar igen. Att de alls kan raderas är för att ett skript annars kunde fylla databasen gratis. Se [[ADR-0009 Kvoter och livscykel]] och [[ADR-0081 All lagrad data räknas mot kvoten]] § 6.

Förloppet:

1. Kontot går till Free och ligger över utrymmet där: abonnemanget är uppsagt, betalningen har uteblivit i 30 dagar, eller en period från en kod eller ett ägarbyte är slut. Kontot sätts till `read_only` med `over_quota`. Ett konto som ryms i Free förblir öppet. Ägarna till andra containrar där kontot betalar för innehåll får en notis, så att de hinner städa före steg 4.
2. Användaren får en lista över sina bilagor sorterad på storlek och väljer själv vad som ska bort. Hon vet vilka fyrtio semesterbilder som kan gå och vilken besiktningsrapport som inte kan det. Utrymme frigörs först när bilagan raderas för gott i lagringsvyn — en slängd bilaga räknas i kvoten tills den gallras.
3. Frist på **tre månader** att betala eller exportera.
4. Sker inget:
   - **Andra containrar.** Innehåll som kontot betalar för i andra containrar raderas inte. Bilagor och räknade rader flyttas till respektive containers ägarkonto, utan kvotprövning, som vid kontoradering (se § Kontolivscykel).
   - **Egna containrar.** Innehåll tas bort i den här ordningen tills kontot ligger på eller under gränsen: slängda bilagor (äldst slängd först), levande bilagor (**nyast först**), slängda items (äldst slängd först), levande items (nyast först). Allt raderas för gott. Inget går till papperskorgen.
5. Kontot återgår till `active` på gratisnivån.

Varningar går ut vid steg 1, samt en månad och en vecka innan steg 4.

Versionstaket och agentgränserna följer planen från det ögonblick planen byter. Ett lägre versionstak tar inte bort något i förväg, överskottet rensas vid nästa skrivning, och gränserna för agenten påverkar inget som redan finns. Se [[ADR-0088 Versionshistorik för items]] § Tillägg 2026-12-17.

En medlem som lämnar en familj, eller vars betalare inte längre har Pro+, går till sin egen plan eller till Free. Ligger hen då över planens `storage_bytes` startar nedgraderingen vid steg 1 med `over_quota`, som för vilket konto som helst. Se [[ADR-0128 Pro+ Familj]] § 4 och [[ADR-0128 Pro+ Familj]] § 5.

**Antalet containrar är en egen fråga.** Har kontot fler containrar än planens `containers` raderas ingen, och ingen frist startar. En container är aktiv och de andra vilar: de går att läsa, exportera och radera men inte ändra, och de ger inga påminnelser. Det gäller från det ögonblick planen byter. Se [[ADR-0138 Vilande containrar]].

## Kontolivscykel

| Tid sedan `last_active_at` | Händelse |
|---|---|
| 12 mån | Påminnelse om att logga in |
| 15 mån | Kontot stängs (`closed`), data behålls |
| 18 mån | Kontot raderas |

Villkor som **måste** kontrolleras innan något raderas:

**Delade containrar spärrar inte.** Ett inaktivt konto raderas efter 18 månader med sina containrar, oavsett medlemmar. Skälet är GDPR: används kontot inte av ägaren får vi inte behålla det hur länge som helst. Medlemmarna förlorar åtkomsten och får notisen `container.deleted`. Se [[ADR-0045 Radering av konto och person]] § Uppföljning 2026-11-14.

**Aktiv prenumeration undantar alltid.** Hur sällan någon än loggar in. En medlem i en familj vars betalare har en aktiv prenumeration räknas som ett konto med aktiv prenumeration, se [[ADR-0128 Pro+ Familj]].

**Ett dödsboärende pausar.** Har kontot `deceased_status` satt raderas det inte av livscykeln. Ett bekräftat dödsfall har ett eget tak: sex månader efter bekräftelsen, se [[Konton och åtkomst]] § Konto efter dödsfall och [[ADR-0112 Konto efter dödsfall]] § 9.

**Aktivitet är aktivitet i webben, i REST-API:et eller ett verktygsanrop från användarens agent via MCP**, inte bara inloggning. Det som inte räknas: anrop från en pausad agent, från ett konto utan plan med MCP, anrop som stoppas av rate limit och protokollanrop som `tools/list`.

**Innehåll i någon annans container hindrar inte raderingen.** Ett item, en kostnadsrad eller en avbockad förekomst i en främmande container står kvar, med författarkolumnen mot kontot nollställd. Bilagor och räknade rader kontot betalar för i en främmande container får **containerns ägarkonto** som `billed_account_id`, och bytena flyttar mellan kontonas `usage_counter` i samma transaktion. Kvoten kontrolleras inte vid flytten: hamnar ägarkontot över sin gräns gäller samma regel som för en vanlig överskriden kvot — nya uppladdningar och växande skrivningar nekas med `quota.storage_exceeded`, ingen nedgradering startar. Samma flytt sker vid nedgradering och när kontot förlorar sin sista giltiga åtkomst till containern. Se [[ADR-0045 Radering av konto och person]] § Beslut 1 och 2 och [[ADR-0081 All lagrad data räknas mot kvoten]] § 4.

Skicka fler än en varning. Radering av flera års dokumentation efter ett enda mejl som fastnade i skräpposten blir en riktigt dålig historia.

## Ägarbyte och kvot

Kvoten prövas mot mottagarens nuvarande plan vid accept, utom när ägarbytet ger bonusen: då prövas den mot Pro. Ryms inte containern nekas överlåtelsen med felkod.

Bonusen är tolv månader Pro till en mottagare som saknade konto när ägarbytet skickades, från en avsändare med betald Pro, högst två per avsändare på tolv månader. Ingen förlängning för befintliga konton. Motiveringen står i [[ADR-0093 Ägarbytets bonus till nya kunder]] och upprepas inte.
