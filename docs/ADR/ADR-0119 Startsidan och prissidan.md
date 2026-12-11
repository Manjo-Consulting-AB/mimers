# ADR-0119 Startsidan och prissidan

**Status:** Antagen 2026-12-06 · Bygger på [[ADR-0014 Prismodell]] och [[ADR-0086 Pro, Pro+ och grundarpris]] · Tillägg 2026-12-11: användningsområdena med bilder och Business · Tillägg 2026-12-11 (2): berättelserna i From real life · [[ADR-index]]

Tonys beslut 2026-12-06, efter designerns utkast och en granskning i två varv. Det som står som *utformat av Claude* har Tony ännu inte godkänt uttryckligen.

## Kontext

- `/` skickar i dag en gäst till `/login` och en inloggad till dashboarden. Mimers har ingen startsida och ingen prissida. `resources/js/pages/Welcome.vue` står kvar som förlaga.
- Paddle granskar domänen innan skarp checkout öppnas. Granskningen vill se en publik sajt över HTTPS med produktbeskrivning, synliga priser och lätt åtkomliga villkor, återbetalningspolicy och integritetspolicy. Sandbox kräver inget domängodkännande.
- [[ADR-0014 Prismodell]] § Tillägg 2026-11-25 säger att allt som gäller billing väntar tills avtalet med Paddle är signerat. Avtalet är inte signerat.
- Designbriefen [[Landningssida]] är granskad och mergad (#2130, #2131).

## Beslut

### 1. Sidan byggs som om tjänsten är igång (Tony 2026-12-06)

Startsidan och prissidan skrivs som om registreringen är öppen och betalningen aktiv. Kroken om ett års Pro vid ägarbyte visas från start, med villkoren ur [[ADR-0093 Ägarbytets bonus till nya kunder]].

### 2. Startsidan informerar, `/pricing` säljer (Tony 2026-12-06)

Startsidan visar en sammanfattning av Free, Pro och Pro+ men har inga köpknappar per plan. Dess CTA:er är *Get started for free*, till registreringen, och *See plans and pricing*, till `/pricing`. Planen väljs på `/pricing`, som har en knapp per plan.

### 3. AI-assistenter ingår bara i Pro och Pro+ (Tony 2026-12-06)

Båda sidorna säger att AI-assistenter ingår i Pro och Pro+, inte i Free. Det är vad [[ADR-0087 MCP-server för agenter]] redan gäller.

### 4. Priserna är inklusive moms (Tony 2026-12-06)

39 € och 69 €, och grundarpriserna 19 € och 39 €, är slutpriser för konsumenten. Paddle räknar momsen ur beloppet, så kassan visar samma pris som prissidan. Sidan säger *Prices include VAT*.

### 5. Paddle är en egen milstolpe (Tony 2026-12-06)

Checkout, prenumerationer, webhooks och synken mellan Paddle och `subscription` byggs i en senare milstolpe, när avtalet är signerat. Den här milstolpen rör inte `subscription` och innehåller ingen Paddle-kod. Publika knappar i produktion leder aldrig till en sandbox-checkout. Sandbox prövas i staging.

### 6. Knapparna för Pro och Pro+ före Paddle (Tony 2026-12-06)

Till dess Paddle är kopplat leder knapparna för Pro och Pro+ till registreringen med planen som parameter, `/register?plan=pro` och `/register?plan=pro_plus`. Kontot startar som Free, och registreringen ignorerar parametern än. Paddle-milstolpen använder den för att skicka den nya användaren vidare till checkouten.

### 7. Priser och gränser har en källa (utformat av Claude)

Båda sidorna läser priser och gränser ur tabellen `plan` ([[Planer och kvoter]]): `free`, `pro` och `pro_plus` för listpriserna och gränserna, `pro_founder` och `pro_plus_founder` för grundarpriserna. Raden om AI-assistenter följer `App\Support\Agent\AgentLevels::PLAN_CODES`. Inget belopp, ingen gräns och ingen planlista skrivs i en vy eller i en språkfil, så att en ändring i planerna, som Pro med 5 GB i M129, syns på båda sidorna utan ny kod.

Planinformationen byggs av en klass i `app/Support`, som både startsidan och `/pricing` använder.

### 8. Grundarpriset går att stänga av (utformat av Claude)

`config/pricing.php` får `show_founder_price`, från `PRICING_SHOW_FOUNDER` med `true` som förval. Med `false` visar båda sidorna bara listpriserna. Grundarpriset märks *Founder price* och står bredvid listpriset, aldrig i stället för det, med förklaringen ur [[ADR-0086 Pro, Pro+ och grundarpris]] § 2: priset gäller den som startar en prenumeration under de första tolv månaderna efter att betalningen öppnat, så länge prenumerationen löper.

### 9. `/` blir startsidan för en gäst (utformat av Claude)

En gäst på `/` får startsidan. En inloggad skickas till dashboarden som förut. Ruttnamnet `welcome` står kvar. `/pricing` ligger utanför `auth` och `guest`, som informationssidorna, och nås av både en gäst och en inloggad.

### 10. Paddles domängranskning är en kontrollpunkt, inte en issue (Tony 2026-12-06)

Domänen skickas in när `/pricing` och startsidan är i produktion med villkoren, `/refund-policy` och `/privacy` länkade från sidfoten. Skarp checkout aktiveras först när domänen är godkänd, i Paddle-milstolpen. Tony skickar in domänen.

### 11. Sidorna ligger bakom en flagga tills designen är klar (Tony 2026-12-08)

Startsidan och prissidan mergas till `main` och rullas ut till staging medan designen utvecklas, men visas i produktion först när Tony slår på dem. Staging och produktion kör samma artefakt, så skillnaden mellan miljöerna ligger i konfigurationen, inte i koden. En lång gren för designen hade glidit isär från `main`, och en patch från en tagg före startsidan hade krävt cherry-pick varje gång.

- **Nyckeln** är `LANDING_ENABLED` i `shared/.env`, läst i `config/pricing.php` som `pricing.landing_enabled` (utformat av Claude). Förvalet är `false`, så produktionen behöver inte sätta något och en miljö som glömmer nyckeln visar inte sidorna.
- **Av:** `/` beter sig som före M131. En gäst skickas med 302 till `/login` och en inloggad till dashboarden. `/pricing` svarar 404, för gäst och inloggad.
- **På:** § 9 gäller som den står.
- **Staging** sätter `LANDING_ENABLED=true` i sin `shared/.env`. **Produktion** lämnas orörd tills designen är klar. Tony sätter nyckeln, i en egen issue som också bär Användartext-raderna som M131 hade. Ingen utrullad release får tala om sidorna innan dess.
- **v0.58.0 publiceras aldrig.** Taggen saknar flaggan. Nästa release byggs på en commit som har den.
- Paddles domängranskning (§ 10) väntar tills sidorna är påslagna i produktion.

## Motivering

Paddles granskning kräver en sajt som visar vad som säljs och till vilket pris, men inte en färdig integration. Att dela upp milstolparna låter designen och sidorna bli klara medan avtalet förhandlas, och [[ADR-0014 Prismodell]] gäller som den står. En källa för priser och gränser gör att sidorna inte kan säga något annat än det kontot faktiskt får.

## Alternativ

- **Allt i en milstolpe med Paddle.** Valdes bort: ADR-0014 tillåter ingen billing-issue före avtalet, och prissidan behövs före granskningen.
- **Knapparna till sandbox-checkouten i produktion.** Valdes bort: sandbox är för test, inte för kundernas köpflöde.
- **Avstängda knappar med *Available soon*.** Valdes bort: sidan ska se ut som om betalningen är igång (§ 1).
- **Priser exklusive moms.** Valdes bort: ett konsumentpris i EU ska visas som totalpris, och kassan ska inte visa ett annat belopp än prissidan.
- **Priserna i språkfilen.** Valdes bort: två källor glider isär.

## Konsekvenser

- Registreringen är `invite_only` ([[ADR-0055 Inbjudningskoder och stängd registrering]]). Tills den öppnas möter *Get started for free* formuläret med inbjudningskoden. Det ändras inte här.
- `tests/Feature/SkeletonTest.php` slutar vänta sig att en gäst på `/` skickas till `/login`.
- Paddle-milstolpen skrivs när avtalet är signerat. Den tar `?plan=` från registreringen, Pro-knapparnas mål, *Manage billing* och synken till `subscription`.
- Bilderna levereras av Tony. Tills de finns står en neutral platshållare i samma format, så att layouten inte flyttar sig.

## Tillägg 2026-12-11 — användningsområdena får bilder, och Business ersätter Summer house

Tonys beslut 2026-12-10, [[M148 Användningsområdena med bilder]]. Det som står som *utformat av Claude* har Tony inte godkänt uttryckligen. Gäller avsnittet *02 – Use cases* i [[Landningssida]].

Korten under *What matters to you?* bar bara en ikon och en etikett, och panelen visade en platshållare. Förlagan visar ett foto på varje kort och samma foto större i panelen. Tony vill också att ett område visar hur Mimers hjälper ett företag, både internt och mot kunder och leverantörer, och fritidshuset rymdes redan i *Home*.

1. **Business ersätter Summer house (Tony 2026-12-10).** Nyckeln är `business`, etiketten *Business* och rubriken följer mallen: *Everything about your business. In one place.* Ordningen är Home, Vehicles, Boat, Business, Projects, Something else.
2. **Varje kort bär en miniatyr överst (Tony 2026-12-10).** Under bilden står ikonen och etiketten på samma rad, som i förlagan. Miniatyren är dekorativ: `alt=""` och `aria-hidden="true"`, eftersom etiketten står bredvid och knappen redan har sitt namn. Pilen mot panelen och valet med `border-success` och `bg-success-soft` gäller som förut.
3. **Panelen visar samma bild större, till vänster om texten (Tony 2026-12-10).** Över `md:` står bilden till vänster och texten till höger; under `md:` står bilden överst. Bilden har sin alt-text ur `landing.images.*`. Listan med exempel till höger i förlagan (*Home – 128 items* …) ritas inte (Tony 2026-12-10: copy och allt extra väntar).
4. **Bilderna (Tony 2026-12-10).** Home är stugan från `/login`, Vehicles den gula bilen, Boat båten från `/login`, Business ett lager med pallställ och Projects rullade ritningar. *Something else* lånar Projects bilder tills Tony valt en egen. Tony har rättigheterna till alla fem.
5. **Två filer per område (utformat av Claude).** `public/images/landing/use-{område}.webp` är panelens bild i 3:2, högst 1500 pixlar bred. `use-{område}-thumb.webp` är kortets miniatyr, 480 × 300 (16:10). Taket räcker för en panel som är halva sidans bredd på en skärm med dubbel täthet. Home och Boat är 752 och 896 pixlar breda, eftersom originalen från `/login` inte är större. Filerna ersätter platshållarna `use-*.svg`, och de övriga sektionernas platshållare står kvar.
6. **Ikonerna (utformat av Claude).** Business får rollen `landing-business` (`warehouse`), som bilden. Projects byter `briefcase` mot `drafting-compass`, som ritningarna: en portfölj läses som företag bredvid Business. `landing-summer-house` (`trees`) tas bort.
7. **Texten väntar till nästa runda (Tony 2026-12-10).** Panelens brödtext är fortfarande gemensam. Utkasten per område — en liten rubrik, en rubrik och en brödtext — står i M148 och är underlag, inte beslut.

Rad: *Byggs som issue 688 (#2301) i [[M148 Användningsområdena med bilder]].*

## Tillägg 2026-12-11 (2) — berättelserna i *From real life*

Tonys beslut 2026-12-11, [[M150 Berättelser från verkligheten]]. Det som står som *utformat av Claude* har Tony godkänt som väg, inte i detalj.

Flikarna under *What matters to you?* säger vad man kan hålla koll på. Sidan saknar belägg för att riktiga människor gör det. Tony föreslog att fliken *Something else* blir *From real life* med användarnas berättelser, som en karusell som kan fördjupas och breddas när fler berättelser kommer in.

1. **Berättelserna blir en egen sektion, inte en flik (utformat av Claude).** Flikarna svarar på frågan vad man äger. Berättelserna är en annan sorts innehåll, och de flesta hör till en befintlig flik: huset till Home, båten till Boat, företaget till Business. *Something else* står kvar som flik för det som inte passar någon annanstans.
2. **Sektionen står mellan 08 och 09 (utformat av Claude).** Den heter *08b – From real life* i [[Landningssida]], har `data-section="stories"` och ankaret `#stories`, och står nära priserna, där belägg gör mest nytta. Sidan har därmed elva sektioner.
3. **Fyra berättelser till en början (Tony 2026-12-11).** I ordning: `house` (en användare som lagt in allt om sitt hus och sitt nätverk), `boat` (en båtägare med båten och alla delsystem), `business` (Gentlemen of Sweden, som driver sitt företag i Mimers) och `pets` (en kund som ser till att hennes husdjur mår bra).
4. **Ett rutnät, inte en karusell (utformat av Claude).** Med fyra berättelser syns alla på en gång: en kolumn på mobil, två från `sm:` och fyra från `lg:`. En karusell döljer allt utom det första kortet. Frågan tas upp igen när berättelserna blir fler än åtta.
5. **Kortet (utformat av Claude).** Varje berättelse är ett `<figure>` med en bild, en rad om vem det är, en siffra som gör det konkret, ett citat i `<blockquote>` och namnet i `<figcaption>`. All text kommer ur `landing.stories.*` i `lang/en/ui.php`.
6. **Flikarna länkar till berättelsen (utformat av Claude).** Panelen för Home, Boat, Business och Something else får en länk under brödtexten till sin berättelse (`house`, `boat`, `business` respektive `pets`) via ankaret `#story-{nyckel}`. Vehicles och Projects har ingen berättelse ännu och ingen länk.
7. **Samtycke (Tony 2026-12-11).** Tony har samtycke från samtliga medverkande att använda det underlag de lämnar. Privatpersoner står med förnamn eller det namn de själva valt; företag står med sitt namn. Skärmbilder granskas så att adresser, serienummer och kvitton inte syns. Är en berättelse grundarens egen står det på kortet.
8. **Innehållet och bilderna levereras av Tony.** Bilderna är `public/images/landing/story-{nyckel}.webp`, 3:2, 960 × 640, och läggs in i en egen PR utan kod, som #2302. Siffrorna ska stämma på publiceringsdagen ([[Landningssida]] § 7).
9. **Egna sidor per berättelse är en senare milstolpe.** Fördjupningen under `/stories/{nyckel}` skrivs när berättelserna finns; inget länkar dit nu.

Rad: *Byggs som issue 696 (#2328) i [[M150 Berättelser från verkligheten]].*
