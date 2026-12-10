# ADR-0121 Sökningens omfång och filter

**Status:** Antagen 2026-12-08 · Ordningen ändrad av [[ADR-0122 Relevans i sökningen]] · § 8:s länk är ett förstoringsglas i hjältens meny sedan [[ADR-0050 Desktopdesignen]] § Uppföljning 2026-12-09 · [[ADR-index]]

## Kontext

`/search` söker i varje container användaren når och visar alla träffar i en lista utan sidor (issue 59b). Det räcker när man har två containers. Den som äger många, eller är inbjuden till många, får träffar från ställen där hon inte letar, och listan växer utan gräns. Den globala sökningen kan inte smalna av till en container, och inte skilja det man äger från det andra har delat.

Dokumentlistan har redan ett containerfilter (`container[]`, M28 · issue 255), och containerns itemlista har kategori, taggar och en löpande sökning ([[ADR-0062 Kartans luft, listans ruta och den löpande sökningen]] § 7). `App\Actions\Item\SearchAccessibleItems` tar redan emot en lista med containrar att begränsa till.

## Beslut

### 1. Omfånget: alla, mina eller delade med mig

`/search` tar `scope` med värdena `all` (förval), `owned` och `shared`.

- **`owned`** är containrar vars `account_id` hör till ett av användarens konton.
- **`shared`** är containrar hon når genom en grant (`container_access`) men inte äger.
- Ett okänt värde är samma sak som `all` och ger inget fel, samma regel som ett okänt fältfilter på sidan.

Omfånget **smalnar bara av**. Åtkomstvillkoren i `SearchAccessibleItems` gäller oförändrade, och omfånget läggs ovanpå dem som ett snitt. En container hon inte når blir aldrig synlig genom ett omfång.

### 2. Containerurvalet

`/search` tar `container[]=<ULID>`, samma form som dokumentlistan. Urvalet tas i snitt med omfånget. Inget urval betyder alla containrar i omfånget.

En ULID som användaren inte når, eller som ligger utanför omfånget, **faller bort utan fel**. Svaret är detsamma som för en ULID som inte finns, så adressen avslöjar inget om andras containrar. Inboxen ingår inte, som i dag (`listable()`).

### 3. Antal träffar per container

Bredvid listan står en kolumn med containrarna i omfånget, sorterade på namn. När en fråga har körts står antalet träffar efter varje namn. En container utan träffar står utan tal.

- Antalet räknas med **alla filter utom containerurvalet**. Då syns var träffarna finns innan man kryssar i.
- Antalet räknas över **samma urval som listan**: bara items användaren når. Talet säger därför inget hon inte redan kan se.
- Rubriken över träfflistan säger hur många träffar det blev totalt.
- Tomläget är oförändrat (issue 59b § Beslut 6 och issue 563). Dess text nämner sökordet och inget om omfånget. Kolumnen står kvar, så att man kan vidga urvalet.
- Har användaren **fler än 8 containrar** får kolumnen ett eget fält, *Filter containers*, som sållar listan på namn i webbläsaren. Fältet ställer ingen fråga till servern.

### 4. Sidindelning

Träfflistan visar **50 träffar åt gången**, sorterade på `name` och sedan `id`. *Show more* hämtar nästa sida med en markör (`cursor`), samma mönster som papperskorgen. Träffarna läggs till under de som redan står.

`SearchAccessibleItems` får en metod som returnerar frågan utan att köra den. `handle()` behåller sitt kontrakt. `GET /api/items?q=…` och uppslaget i `ItemLookupController` ändras inte i den här milstolpen.

### 5. Kategori och taggar, på namn

Taggar och kategorier hör till en container (`tag.container_id`, `category.container_id`). Samma ord i två containrar är två rader. `/search` filtrerar därför på **namn**, inte på ULID:

- `tags[]=<namn>` matchar en tagg med det namnet i varje container. Flera taggar kombineras med OCH, som i itemlistan.
- `category=<namn>` matchar kategorin med det namnet och dess underkategorier, i varje container ([[ADR-0012 Sök]] § Konsekvenser).
- Alternativen är namnen som finns i containrarna i omfånget och urvalet, sorterade och utan dubbletter. Bara containrar användaren når bidrar med namn.
- Ett namn som inte finns faller bort utan fel.
- Jämförelsen följer databasens kollation. MariaDB jämför utan skiftlägeskänslighet och SQLite med. Testerna dokumenterar glappet och produktionskoden grenar inte på drivrutinen.

Containerns itemlista behåller sina ULID:er.

### 6. Sidans fält söker medan man skriver

Fältet på `/search` (`SearchField`, varianten `page`) följer [[ADR-0062 Kartans luft, listans ruta och den löpande sökningen]] § 7: 300 ms efter den senaste tangenttryckningen, Enter direkt, en ny sökning avbryter den förra och sökningar från fältet ersätter den senaste posten i historiken. Kolumnens val skickar direkt och lägger till en historikpost.

Skalets fält (varianten `header`) söker fortfarande vid Enter. Det byter sida, och ett sidbyte per bokstav vore fel. Det ändrar ADR-0062 § 7:s sista stycke för sidans fält.

### 7. Valet kommer ihåg

Omfånget och containerurvalet sparas på användaren, i `user.search_filter` (JSON, `NULL` när inget är sparat). Sökord, taggar och kategori sparas inte, eftersom de hör till en enskild fråga.

- **Skrivs** när `/search` öppnas med `scope` eller `container[]` i adressen. Det som sparas är det som gällde efter § 1 och § 2, alltså utan ULID:er som föll bort. `scope=all` utan urval sparar `NULL` (utformat av Claude: en GET som sparar en inställning är ett avsteg, men den sparar bara vad sidan just visade, och ett separat anrop hade kunnat komma i otakt med visningen).
- **Läses** när `/search` öppnas utan `scope` och `container[]`. En sparad container som användaren inte längre når faller bort när värdet läses.
- **Syns.** Ett aktivt omfång eller urval står som chips ovanför listan, och *Clear filters* går till `/search?scope=all` och tömmer det sparade. Ingen sökning får smalna av utan att det syns.
- Valet följer personen och inte webbläsaren, som `show_upcoming_tasks`.

### 8. Sök i den här containern

Containerns hjälte (`ContainerHero`) får länken *Search in this container* till `/search?container[]=<ULID>`. Sidans fält får fokus när sidan öppnas med ett urval men utan sökord.

## Motivering

Omfånget och urvalet är det användaren efterfrågade. Antalet per container gör urvalet till ett verktyg i stället för en gissning: man ser var träffarna ligger innan man väljer. Sidorna behövs oavsett, eftersom en obegränsad lista blir långsam när containrarna blir många.

Namn i stället för ULID för kategori och taggar är det enda som fungerar över containrar. Taggar och kategorier är fria ([[ADR-0004 Fria taggar och kategorier]]), och samma ord betyder i praktiken samma sak.

Att spara valet på servern gör att det följer med mellan enheter. Chipsen gör att det aldrig döljer träffar i tysthet.

## Konsekvenser

- Åtkomstvillkoren bor fortfarande på ett ställe, i `SearchAccessibleItems`. Omfång, urval, kategori och taggar läggs ovanpå och aldrig i stället för dem ([[ADR-0012 Sök]] § Konsekvenser).
- Ny kolumn `user.search_filter`, JSON, nullable. Raderas med användaren.
- `/api/items?q=…` får inte omfånget, urvalet eller sidorna nu. Agenterna kan få det i en egen issue om det efterfrågas.
- Skalets fält söker vid Enter som förut. Det tar med sig det sparade valet, eftersom `/search` utan filter i adressen läser det.

## Alternativ

**Filtrera i webbläsaren.** Valdes bort. Servern skulle fortfarande skicka alla träffar, och antalet per container kräver hela listan.

**Kategori och taggar bara när en container är vald.** Enklare, men det är just över många containrar som filtret behövs.

**Spara valet i webbläsaren.** Valdes bort. Det följer inte med till mobilen, och inställningar följer personen i övrigt.

## Uppföljning 2026-12-09 — relevansordningen

Träfflistan i § 4 sorteras på rang, namn och id i stället för på namn och id, och markören bär rangen. En markör i den gamla formen ger första sidan. Se [[ADR-0122 Relevans i sökningen]] § 3–4.
