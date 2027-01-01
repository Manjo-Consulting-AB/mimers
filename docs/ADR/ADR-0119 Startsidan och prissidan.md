# ADR-0119 Startsidan och prissidan

**Status:** Antagen 2026-12-06 · Bygger på [[ADR-0014 Prismodell]] och [[ADR-0086 Pro, Pro+ och grundarpris]] · Tillägg 2026-12-11: användningsområdena med bilder och Business · Tillägg 2026-12-11 (2): berättelserna i From real life · Tillägg 2026-12-11 (3): panelerna med egen text och bevis · Tillägg 2026-12-11 (4): Something else blir förslag · Tillägg 2026-12-13: skärmbilden i Reminders and time · Tillägg 2026-12-14: rundturen i Everything connected · Tillägg 2026-12-16: bilderna i delningen och ägarbytet · Tillägg 2026-12-16 (2): startsidans komposition · Tillägg 2026-12-16 (3): kolumnerna och karusellen i Everything connected · Tillägg 2026-12-17: valet i adressen, delarna i större skala och två behållna item · Ändrad på enskilda punkter av [[ADR-0132 Startsidans nya uttryck]] · Tillägg 2026-12-23: grundarpriset först på korten · Uttrycket på /pricing ändrat av [[ADR-0136 De öppna sidornas uttryck]] · Planen i registreringen ändrad av [[ADR-0137 Vägen in]] · Svensk version enligt [[ADR-0133 Svenska som andra språk]] § Tillägg 2026-12-26 · [[ADR-index]]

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

## Tillägg 2026-12-11 (3) — panelerna får egen text och ett eget bevis

Tonys beslut 2026-12-11, [[M151 Panelerna för användningsområdena]]. Det som står som *utformat av Claude* har Tony inte godkänt uttryckligen. Gäller panelen under korten i avsnittet *02 – Use cases* i [[Landningssida]], och tar vid där punkt 3 och 7 i Tillägg 2026-12-11 lät texten och *allt extra* vänta.

Alla sex panelerna bar samma mall, *Everything about your … In one place.*, och samma brödtext. Klickade man mellan flikarna byttes bara ett ord, och ögat såg ingen skillnad. Textkolumnen bredvid bilden var dessutom till hälften tom.

1. **Varje panel har en egen text (Tony 2026-12-11).** En liten rubrik i versaler, en rubrik och en krok. Kroken är konkreta frågor som en ägare faktiskt ställer sig, och beviset under svarar på dem. Mallen och den gemensamma brödtexten `panel_body` utgår för Home, Vehicles, Boat, Business och Projects. Rubrikerna har medvetet olika form, så att serien inte blir en ny mall.
2. **Texterna (Tony 2026-12-11).** Engelska med brittisk stavning, som resten av sidan:

   | Flik | Liten rubrik | Rubrik | Krok |
   |---|---|---|---|
   | Home | Your home, always in order | Know your home. Take care of it. | When did you last change the filter? Where's the dishwasher receipt? Is the warranty still valid? |
   | Vehicles | Your vehicle, fully documented | Know your vehicle. Keep it running. | When is the next service due? Where's the receipt for the tyres? |
   | Boat | Your boat, season by season | Ready for the season, every season. | When was the impeller last changed? Are the flares still in date? What did winter storage cost last year? |
   | Business | Your business, shared right | Everyone sees what they need. Nothing more. | Does the new colleague have access? Has the supplier got the latest drawings? When does the consultant's access end? |
   | Projects | Your project, every cost counted | From the first sketch to the final invoice. | What has the bathroom cost so far? Where's the plumber's invoice? Where are the drawings? |

3. **Varje panel bär ett eget bevis ur Mimers, med en egen form (Tony 2026-12-11).** Ramen är densamma — bilden till vänster, liten rubrik, rubrik och krok på samma plats — men beviset under kroken skiljer sig, så att ögat ser att något hände när fliken byttes. Varje bevis visar en egen förmåga, så att den som klickar igenom flikarna har fått en rundtur i produkten utan en funktionslista:

   | Flik | Bevis | Förmåga |
   |---|---|---|
   | Home | Två kort: *Coming up* med tre uppgifter, och itemet *Dishwasher* med kvitto, garanti och manual | Uppgifter och dokument på itemet |
   | Vehicles | Ett rutnät 2 × 2 med ikon, rubrik och en rad: *The full history*, *Service on time*, *Papers in one place*, *What it really costs* | Historik, påminnelser, dokument, kostnader |
   | Boat | Säsongerna *Spring*, *Summer*, *Autumn* och *Winter* med sina uppgifter, och *You are here* på sommaren | Scheman över året |
   | Business | Åtkomstlistan för hyllplatsen *Rack B3 · Spare pumps*: en kollega som redigerar, en leverantör som läser och en konsult vars åtkomst tar slut | Åtkomst på itemnivå och gäståtkomst med slutdatum |
   | Projects | Kostnaderna för *Bathroom renovation* per post, som staplar med summan och en ikon för kvittot | Kostnader och rapporten per item |

   Bevisen byggs som komponenter av designsystemets klasser och texten i `lang/`, inte som bilder (Tony 2026-12-11): de blir skarpa i alla upplösningar, går att översätta och följer designen när den ändras.
4. **Bevisen är påhittade men trovärdiga, och visar bara det som finns (utformat av Claude).** Inga platshållare som *Task 1*. Namnen är påhittade, och företaget i Business är *Fjordlund Pumps*. Projects visar ingen budget, eftersom Mimers inte har någon. Home, Boat, Business och Projects är bilder av gränssnittet och dekorativa: roten bär `aria-hidden="true"`, och de har inga knappar, länkar eller fält, eftersom kroken redan säger samma sak i text. Vehicles rutnät är vanlig text och läses av skärmläsaren.
5. **Bevisen får visa det som ingår i Pro (Tony 2026-12-11).** Vehicles lovar att historiken lämnas över vid en försäljning, som är ägarbytet; Business visar tre delningar, där Free har en per container; Projects visar en kostnadsrapport. Lydelsen står kvar, och fördjupningssidorna förklarar vilken plan som krävs. Det ersätter förbehållet för Vehicles i M148:s utkast.
6. **Panelens fot (Tony 2026-12-11).** Berättelselänken ur Tillägg 2026-12-11 (2) står sist i textkolumnen, under en linje. Länken *Explore everything Mimers can do for your …* till fördjupningssidorna ritas först när sidorna finns, och står då i samma fot. En panel utan länk har ingen fot.
7. **Panelerna står på samma yta (utformat av Claude).** Bevisen har olika höjd, och med `v-show` hade sidan nedanför hoppat vid varje flikbyte. Panelerna staplas därför i samma rutnätscell, och de som inte är valda är `invisible`: ytan blir den högsta panelens, och bara innehållet byts. `invisible` tar dem ur tillgänglighetsträdet och fokusordningen, och målet för `aria-controls` finns kvar. Priset är att bilderna i alla paneler hämtas när den första öppnas.
8. **Something else väntar (Tony 2026-12-11).** Fliken behåller rubriken *Everything about the things you care about. In one place.* och den tidigare brödtexten, utan liten rubrik och utan bevis, tills Tony bestämt hur den ska se ut.

Rad: *Byggs som issue 698–702 (#2331–#2335) i [[M151 Panelerna för användningsområdena]].*

## Tillägg 2026-12-11 (4) — Something else blir förslag med en sida bakom

Tonys beslut 2026-12-11, [[M152 Förslagen i Something else]]. Det som står som *utformat av Claude* har Tony inte godkänt uttryckligen. Tillägget ersätter punkt 8 i Tillägg 2026-12-11 (3) och lånet av Projects bild i punkt 4 i Tillägg 2026-12-11.

De andra fem flikarna svarar på frågan vad man äger. *Something else* är till för det som inte passar där, men med den allmänna meningen *Everything about the things you care about* sade fliken inget om vad det kunde vara.

1. **Fliken blir en samling förslag (Tony 2026-12-11).** Panelen visar sex kort. Varje kort är ett område som Mimers klarar, och varje kort länkar vidare till en beskrivning av konceptet. Förslagen är Tonys: Recipes, Pets, Network, Finances, Travel och Studies. Finanser håller, eftersom Mimers har både kostnader och inkomster ([[ADR-0102 Transaktioner på items]]).
2. **Texterna (utformat av Claude, Tony 2026-12-11).** Engelska med brittisk stavning, som resten av sidan:

| Del | Text |
|---|---|
| Liten rubrik | Your thing, your way |
| Rubrik | If you can name it, Mimers can keep it. |
| Krok | A recipe collection, a dog, a home network. Same tools, your structure. |

| Kort | Rad |
|---|---|
| Recipes | Your cookbook, with photos and notes in the margin. |
| Pets | Vet visits, vaccinations and the next reminder. |
| Network | Devices, configs and where everything lives. |
| Finances | Income and costs across everything you own. |
| Travel | Bookings, passports and packing lists. |
| Studies | Notes and sources, subject by subject. |

3. **Korten beskriver konceptet och är riktiga länkar (Tony 2026-12-11).** Bevisen i Tillägg 2026-12-11 (3) är bilder av gränssnittet. Korten här visar ingen påhittad data. De är vägar vidare, och därför nås de med tangentbordet och bär inte `aria-hidden`. Punkt 4 i (3) gäller alltså inte för dem. Ikonerna är Lucides chef-hat, paw-print, network, wallet, plane och graduation-cap, som nya roller i ikonlistan ([[ADR-0057 Ikoner och typsnitt]] § 1).
4. **En gemensam sida, `/use-cases` (Tony 2026-12-11).** Varje kort pekar på sitt avsnitt på samma sida: `/use-cases#recipes`, `#pets`, `#network`, `#finances`, `#travel` och `#studies`. Länkarna fungerar från första dagen, och en enda sida går fort att skriva. Delas sidan senare upp i egna sidor byts bara länkmålen. Den har samma form som informationssidorna `/about` och `/privacy`: titeln står i `info.use-cases`, texten i `lang/en/pages/use-cases.md`, och ankarna skrivs ut i rubrikerna med `{#…}`.
5. **Sidan byggs med platshållare (Tony 2026-12-11).** Varje avsnitt får rubrik, ankare och en platshållarrad. Tony skriver texterna och lägger in bilder och riktig data ur Mimers efteråt.
6. **Bilden (Tony 2026-12-11).** Fliken får en egen bild: en skål spaghetti med köttbullar. Tony har licensen. Bilden ligger i två storlekar, `use-something-else.webp` (1500×1000) och `use-something-else-thumb.webp` (480×300). Alt-texten är *A bowl of spaghetti with meatballs*.
7. **Sidan ligger inte bakom flaggan (utformat av Claude).** `/use-cases` är en informationssida som `/about` och nås utan `pricing.landing_enabled`. Så länge startsidan är avstängd länkar inget dit.

Rad: *Byggs som issue 704–706 (#2339–#2341) i [[M152 Förslagen i Something else]].*

## Tillägg 2026-12-13 — Reminders and time får en riktig skärmbild som panorerar

Tonys beslut 2026-12-13, [[M154 Skärmbilden i Reminders and time]]. Det som står som *utformat av Claude* har Tony inte godkänt uttryckligen.

Avsnitt 03 har ritat en neutral platshållare sedan startsidan byggdes. [[Landningssida]] § 03 ber om en riktig vy med uppgifter, förfallodatum och påminnelser, med demonstrationsdata.

1. **Bilden är en riktig skärmbild av uppgiftslistan (Tony 2026-12-13).** Den visar fliken *Active* med grupperna *Overdue*, *Today*, *This week*, *Upcoming* och *No date*. Datan är påhittad och kommer från demonstrationscontainern *Home*: hus, bil, försäkring, pass, vitvaror och en liten båt. Inga verkliga personuppgifter finns med ([[Landningssida]] § 6). Sidomenyn, sidhuvudet och högerkolumnen är bortskurna.
2. **Filen (utformat av Claude).** `public/images/landing/reminders.webp`, 1320×2324 i WebP. Den är tagen i dubbel upplösning med frusen klocka, så att grupperna har innehåll och bilden går att ta om likadant. Den ersätter platshållaren `reminders.svg`.
3. **Bilden panorerar i sin ram (Tony 2026-12-13, utformningen av Claude).** Ramen behåller avsnittets format 16:10 och bilden fyller ramens bredd. När avsnittet passerar genom fönstret glider bilden uppåt inuti ramen, från *Overdue* överst till *No date* nederst, i takt med scrollen. Ingen annan del av sidan rör sig, och inget bibliotek behövs.
4. **Ingen rörelse när den inte hjälper (utformat av Claude).** Med `prefers-reduced-motion: reduce` och under brytpunkten `md` står bilden still och visar sin överkant. Där är bilden för smal för att texten ska gå att läsa i rörelse.
5. **Alt-texten står kvar (utformat av Claude).** *Upcoming tasks and reminders* beskriver också den nya bilden, och `DashboardTest` håller den skild från växeln *Show upcoming tasks*.

Rad: *Byggs som issue 711 (#2360) i [[M154 Skärmbilden i Reminders and time]].*

## Tillägg 2026-12-14 — Everything connected visar ett item från flera håll

Tonys beslut 2026-12-14, [[M161 Rundturen i Everything connected]]. Det som står som *utformat av Claude* har Tony inte godkänt uttryckligen.

Avsnitt 04 har ritat platshållaren `product.svg` sedan startsidan byggdes. [[Landningssida]] § 04 bad om en containeröversikt och en detaljvy av ett item.

1. **Rundtur genom ett och samma item (Tony 2026-12-14).** Bilden byts mot en serie skärmbilder som tonar över i varandra i en loop utan slut. Alla visar **samma item** ur olika delar av Mimers, så att bilden visar det rubriken säger: allt hör ihop med saken det gäller. Blandade bilder från olika delar av tjänsten hade sett ut som en funktionskatalog, och det är vad [[Landningssida]] § 04 varnar för.
2. **Relationerna är med, med kartans tre nivåer (Tony 2026-12-14).** Rundturen slutar i relationskartan, i nivåerna *Focus*, *Neighbourhood* och *Whole container* ([[ADR-0082 Kartan är relationernas yta]]). Den sista bilden visar hela containern med alla relationer, och det är rubrikens poäng.
3. **Bilderna och ordningen (utformat av Claude).** Åtta skärmbilder av bilen i demonstrationscontainern *Home*, i den här ordningen: `product-details`, `product-documents`, `product-costs`, `product-tasks`, `product-history`, `product-relations-focus`, `product-relations-neighbourhood` och `product-relations-whole`. Var och en ligger i `public/images/landing/` som WebP i 1600×1000, alltså avsnittets format 16:10, och är tagen i dubbel upplösning med frusen klocka. Sidomenyn och sidhuvudet är bortskurna. På kartbilderna syns kartans nivåväljare, så att det framgår vilken nivå som visas. Datan är påhittad och innehåller inga verkliga personuppgifter ([[Landningssida]] § 6). Bilderna ersätter platshållaren `product.svg`.
4. **Etiketter under bilden (Tony 2026-12-14, utformningen av Claude).** Under bilden står sex etiketter: *Details*, *Documents*, *Costs*, *Tasks*, *History* och *Relations*. Det är brödtextens egna ord plus relationerna. Etiketten för bilden som visas är markerad, och *Relations* är markerad under alla tre kartbilderna. Etiketterna är knappar: ett klick visar den bilden (för *Relations* nivån *Focus*) och stoppar loopen. Då vet besökaren vad hen tittar på utan att behöva läsa skärmbilden.
5. **Tempot (utformat av Claude).** Varje bild visas i 5 sekunder och övertoningen tar 700 ms. Loopen startar först när bilden syns, och den pausar när den inte syns, när muspekaren är över bilden och när fokus är inne i den.
6. **Att stoppa loopen (utformat av Claude).** En textknapp, *Pause* eller *Play*, stoppar och startar loopen, så att rörelsen går att stänga av även med tangentbord och på pekskärm (WCAG 2.2.2). Med `prefers-reduced-motion: reduce` startar loopen inte av sig själv och bilderna byts utan övertoning. Etiketterna och knappen fungerar ändå.
7. **Alt-text per bild (utformat av Claude).** Varje bild har en egen alt-text under `landing.product.tour`. Bara bilden som visas läses upp, och de andra är `aria-hidden`. Nyckeln `landing.images.product` tas bort.

Rad: *Byggs som issue 730 (#2399) i [[M161 Rundturen i Everything connected]].*

## Tillägg 2026-12-16 — Share without losing control och When it changes hands får riktiga bilder

Tonys beslut 2026-12-16, [[M165 Bilderna i delningen och ägarbytet]]. Det som står som *utformat av Claude* har Tony inte godkänt uttryckligen.

Avsnitt 05 och 06 har ritat platshållarna `sharing.svg` och `ownership.svg` sedan startsidan byggdes. [[Landningssida]] § 05 bad om en verklig vy för inbjudningar och behörighetsnivåer, och § 06 om ett verkligt ägarbytesflöde.

1. **Share without losing control får en illustration, inte en skärmbild (Tony 2026-12-16).** En vy med behörigheter är svår att göra tilltalande, och bilden ska visa idén: en sak, flera personer och en nivå för var och en. Bilden är AI-genererad och visar en båt som delas med en partner, ett varv och ett försäkringsbolag. Den presenteras som illustration och aldrig som skärmbild ([[Landningssida]] § 9). Ansiktena är också AI-genererade och föreställer inga verkliga personer. Tony har rätt att använda bilden.
2. **Nivåerna i illustrationen (utformat av Claude).** Illustrationen skriver *Read only*, *Add only*, *Read & write* och *Delete*, medan appen säger *Read*, *Add*, *Edit* och *Delete*. Ingen mottagare påstås kunna mer än sin nivå tillåter ([[Landningssida]] § 05): varvet lägger till, försäkringsbolaget läser och ägaren har full åtkomst. Byts illustrationen ut ska den nya använda appens ord.
3. **When it changes hands får ett foto (Tony 2026-12-16).** En hand lämnar över en bunt pärmar till en annan. Fotot kommer från en bildbank, och Tony har rätt att använda det. Det antyder inte att versionshistorik eller agentregler följer med ([[Landningssida]] § 06).
4. **Filerna (utformat av Claude).** `public/images/landing/sharing.webp` och `public/images/landing/ownership.webp`, båda i 1600×1000 i WebP, alltså avsnittens format 16:10. Illustrationen är utfylld upptill och nedtill med sin egen bakgrundsfärg, och fotot är beskuret upptill och nedtill. De ersätter platshållarna `sharing.svg` och `ownership.svg`.
5. **Alt-texterna (utformat av Claude).** `landing.images.sharing` blir *An illustration of a boat shared with a partner, a service yard and an insurer, each with their own access level*, och `landing.images.ownership` blir *One hand passing a stack of folders to another*.

Rad: *Byggs som issue 743 (#2435) i [[M165 Bilderna i delningen och ägarbytet]].*

## Tillägg 2026-12-16 (2) — Startsidan får en varierad komposition

Tonys beslut 2026-12-16, [[M166 Startsidans komposition]]. Det som står som *utformat av Claude* har Tony inte godkänt uttryckligen.

Skärmbilderna i rundturen i avsnitt 04 visas i högst cirka 540 px bredd. Det är ungefär 68 % av appens storlek på dator och 43 % på mobil, och texten i dem går inte att läsa. En genomgång av hela sidan (Claude och en extern granskning, Tony 2026-12-16) visade att problemet är större än bildstorleken: avsnitt 03–07 använder samma tvåkolumnsrutnät med text och bild som byter sida, och det är det som ger sidan mallkänsla. Riktningen i [[Landningssida]] § 4 står kvar. Det som ändras är skala, variation och vad bilderna visar.

1. **Riktningen (Tony 2026-12-16).** Redaktionell premium med inslag av modern produktsajt. Färger, typsnitt och knappar ändras inte, och sidans avsnitt, ordning och texter står kvar om inget annat sägs nedan.
2. **Hela sidan före lansering, i sidans ordning (Tony 2026-12-16).** Avsnitten görs i ordningen 02–10, utan inbördes prioritering. Hjälten blir ett eget spår, eftersom produktdemon kräver material som tas fram utanför repot. Den får en egen milstolpe när materialet finns. I den här milstolpen ändras hjälten bara i rubrikskalan och den versala raden (punkt 3).
3. **Rubrikerna och rytmen (utformat av Claude).** H1 får `text-4xl md:text-6xl` och varje H2 på startsidan `text-4xl md:text-5xl`, alla med `leading-tight tracking-tight`. Avsnitten får `md:py-24` i stället för `md:py-20`. Den versala raden ovanför H1 (`landing.hero.eyebrow`) tas bort: den tillför inget som rubriken inte redan säger.
4. **Utsnitt i verklig storlek, inte hela skärmar (utformat av Claude).** En skärmbild visas som ett utsnitt av det som bär budskapet, i högst sin naturliga storlek. Bilderna är tagna i dubbel upplösning, så den naturliga storleken är halva källans pixlar, alltså 100 % av appen. Ett gränssnitt som bara illustrerar en idé ritas i HTML med designsystemets klasser och appens egna ord, på samma sätt som bevisen i användningsområdena (§ Tillägg 2026-12-11 (3)). Det är dekorativt (`aria-hidden`), eftersom texten bredvid redan säger samma sak. Ingen AI-genererad bild av ett gränssnitt används ([[Landningssida]] § 9).
5. **Fyra kompositioner (utformat av Claude).** *Delad* (text och bild sida vid sida), *fullbredd*, *redaktionell* (bara typografi) och *mörk*. Avsnitten fördelas så här:

| Avsnitt | Komposition | Bilden |
|---|---|---|
| 02 Use cases | delad i panelen | fotot går ut till panelens kant och tar 7/12 av bredden |
| 03 Reminders and time | delad | telefonbilden står kvar; tre uppgiftskort, vart och ett med sitt item, överlappar ramen |
| 04 Everything connected | mörk, fullbredd | itemets huvud och sex utsnitt i verklig storlek |
| 05 Sharing and permissions | delad, text till vänster | ett delningskort i HTML |
| 06 Ownership transfer | delad, kortet till vänster | ett ägarbyteskort i HTML |
| 07 AI assistants and agents | delad, text till vänster | ett agentkort i HTML |
| 08 Trust, privacy and control | redaktionell | punkterna som stor typografi, ingen bild |
| 09 Pricing | korten | Pro framhävt |
| 10 Final CTA | redaktionell | större rubrik |

05 och 06 behåller det gemensamma mönstret med växlande sida ([[Landningssida]] § 4).

6. **Everything connected blir mörk och visar delarna samtidigt (Tony 2026-12-16: mörk ur vår egen palett; utformningen av Claude).** Ytan är `bg-shell` med klassen `.shell-tone`, produktens befintliga mörka yta ([[ADR-0042 Designsystemet]] § Beslut), så ingen ny färg tillkommer. Rubriken och brödtexten står överst. Under dem kommer itemets huvud (Volvo V60 med kategori, tagg och flikar) och sedan sex rutor i två kolumner: *Details*, *Documents*, *Costs*, *Tasks*, *History* och *Relations*. Varje ruta är ett utsnitt ur rundturens bilder, och den sista är hela containerns relationskarta. Avsnittet rör sig inte. Principen i § Tillägg 2026-12-14 punkt 1 och 2 står kvar: samma item genom hela avsnittet, och relationerna sist. Övertoningen, loopen, etiketterna och pausknappen (§ Tillägg 2026-12-14 punkt 4–6) ersätts. `product-relations-focus.webp` och `product-relations-neighbourhood.webp` används inte längre och tas bort.
7. **Reminders and time visar vad uppgiften hör till (utformat av Claude).** Ingen vanlig att-göra-app knyter uppgiften till en sak, och det är det avsnittet ska visa. Tre kort överlappar telefonbildens ram: *Service the heat pump* (Heat pump, *In 5 days*), *Replace smoke alarm batteries* (The house, *In 2 weeks*) och *Renew the car insurance* (Car insurance, *Next month*). Itemen finns i demonstrationscontainern *Home*.
8. **Share without losing control i appens ord (Tony 2026-12-16: illustrationen ersätts; utformningen av Claude).** Illustrationen från § Tillägg 2026-12-16 använder nivåer som inte finns i appen, och den ser ut som en skärmbild av en flik som inte finns. Den ersätts av ett kort för containern *Freya* med tre personer: *Partner* (Member, Edit, och partnerns assistent på Read), *Service yard* (Organisation, Add) och *Insurer* (Guest, Read, *Until 31 Mar 2027*). Roller och nivåer läses ur appens egna nycklar `sharing.role.*` och `sharing.level.*.label`, och agentnivån ur `agents.level.*`, så att startsidan aldrig säger något annat än appen. Ingen mottagare påstås kunna mer än sin nivå ([[Landningssida]] § 05). `sharing.webp` tas bort, och § Tillägg 2026-12-16 punkt 1, 2, 4 och 5 gäller inte längre för delningen.
9. **When it changes hands som ett ägarbyteskort (Tony 2026-12-16: fotot ersätts; utformningen av Claude).** Kortet visar containern *Freya* som går från *You* till *New owner*. Under *Goes with it* står *Documents*, *Schedules*, *Fields* och *Costs*, och under *You keep* ett behållet item, *Purchase receipt* ([[Konton och åtkomst]] § ownership_transfer, `excluded_item_ids`). Kortet nämner inte historik: versionshistorik och agentregler följer inte med, och inget på sidan får antyda det ([[Landningssida]] § 06). Kroken och fotnoten står kvar ordagrant. `ownership.webp` tas bort, och § Tillägg 2026-12-16 punkt 3–5 gäller inte längre för ägarbytet.
10. **AI som ett agentkort (utformat av Claude).** Kortet visar frågan *When were the tyres on the Volvo last changed?*, en rad om vad assistenten gjorde, *Searched the container Home*, svaret *On 2 November 2026 at Tyre Centre, for 450 kr.* och en fot med *Claude*, *Home* och *Read*. Svaret är demonstrationsdatan i rundturens bilder. Foten visar att assistenten arbetar inom en container och en nivå, så att kortet inte blir en generisk AI-chatt ([[Landningssida]] § 07). Kortet visar varken radering eller export. Avsnittet hålls visuellt mindre än avsnitt 04 ([[Landningssida]] § 4). `ai.svg` tas bort.
11. **Trust utan bild (utformat av Claude).** De fem punkterna ritas som en lista i två kolumner, med serif i `text-2xl` och en tunn linje ovanför varje punkt, utan bockikoner. Länkarna till /security, /privacy och /subprocessors står kvar.
12. **Pricing och avslutet (utformat av Claude).** I startsidans sammanfattning får Pro-kortet en grön kant och etiketten *Recommended* överst. Grundarpriset visas som en pill i stället för en rad med grå text. Inga priser stryks över. Prissidan `/pricing` ändras inte. I avsnitt 10 får rubriken `text-4xl md:text-6xl`, och avsnittet får `md:py-32`.
13. **Mobil (utformat av Claude).** Varje delad komposition staplas med texten först. Utsnitten i 04 fyller bredden och skalas ned, och korten i 03 hamnar under telefonbilden. Ingenting skrollar i sidled utöver användningsområdenas band.

Rad: *Byggs som issue 745–753 i [[M166 Startsidans komposition]].*

## Tillägg 2026-12-16 (3) — Kolumnerna och karusellen i Everything connected

Tonys beslut 2026-12-16, [[M166 Startsidans komposition]]. Det som står som *utformat av Claude* har Tony inte godkänt uttryckligen.

Avsnittet som byggdes i issue 748 (#2445) ställde delarna i par i ett rutnät, och varje rad blev lika hög som sin högsta del. *Documents* och *Tasks* klipptes därför efter ett dokument och en uppgift, och hela containerns relationskarta var för rörig för att visa hur bilen hänger ihop med resten.

1. **Två kolumner med olika höjder (Tony 2026-12-16).** Från `md:` står delarna i två kolumner som inte följer varandra rad för rad. Till vänster står *Details*, *Costs*, *History* och *Relations*, till höger *Documents* och *Tasks*. Kolumnerna får sluta på olika höjd. Avsnittet slutar med dem, så det finns inget under dem som gör skillnaden till ett hål.
2. **Längre listor (Tony 2026-12-16).** *Documents* visar fyra dokument, två av dem med sin transaktion, och *Tasks* visar grupperna *Overdue*, *This week* och *Upcoming*. Källbilderna är tagna om för det (bild-PR #2466).
3. **Fokuskartan i stället för hela containern (Tony 2026-12-16).** *Relations* visar kartans fokusnivå: bilen i mitten, *Home* ovanför, de relaterade itemen vid sidorna och barnen under. Hela containerns karta tas bort ur avsnittet. `product-relations-focus.webp` återställs och `product-relations-whole.webp` tas bort. Principen i § Tillägg 2026-12-14 punkt 2 står kvar: relationerna kommer sist i läsordningen. § Tillägg 2026-12-16 (2) punkt 6 gäller inte längre i de här delarna.
4. **En karusell som sveps för hand på mobil (Tony 2026-12-16: karusell med cirka 1,2 kort synliga; utformningen av Claude).** Under `md:` står delarna på en rad som sveps i sidled. Ett kort tar 85 % av bredden, så att kanten på nästa kort syns och visar att det finns fler. Med 2,5 kort hade texten i utsnitten krympt till cirka 5 px, samma fel som rundturen hade. Ordningen är *Details*, *Documents*, *Costs*, *Tasks*, *History* och *Relations*. Raden har ingen automatik, inga pilar och inga prickar. Den fäster ett kort i taget, går att nå med tangentbordet och har en etikett för skärmläsare. Itemets huvud står kvar ovanför raden. Därmed ändras § Tillägg 2026-12-16 (2) punkt 13: utöver användningsområdenas band skrollar även delarna i 04 i sidled på mobil.

Rad: *Byggs som issue 755 i [[M166 Startsidans komposition]].*

## Tillägg 2026-12-17 — Valet i adressen, delarna i större skala och två behållna item

Tonys beslut 2026-12-17, [[M166 Startsidans komposition]]. Det som står som *utformat av Claude* har Tony inte godkänt uttryckligen.

Fem mindre ändringar efter Tonys genomgång av den byggda sidan.

1. **Home är förvald, och ett område är alltid valt (Tony 2026-12-17).** Sidan öppnas med Home vald och dess panel synlig. Ett klick på ett annat kort byter panel, och ett klick på det valda kortet gör ingenting. Det ersätter *klick på valt kort stänger det* i [[Landningssida]] § 02. Panelen försvinner aldrig, så sidan nedanför hoppar inte heller.
2. **Adressen kan välja området (Tony 2026-12-17).** `/?use={område}` öppnar sidan med det området valt, till exempel `/?use=boat`. Värdena är `home`, `vehicles`, `boat`, `business`, `projects` och `something-else`. Sidan skrollar inte dit. Ett okänt eller tomt värde ger Home. Ett klick på ett kort ändrar inte adressen (utformat av Claude), eftersom parametern är till för länkar in till sidan och inte ska spegla valet.
3. **Delarna i Everything connected öppnas större (Tony 2026-12-17: en lightbox i ungefär 150 %; utformningen av Claude).** Varje utsnitt i avsnitt 04 är en knapp som öppnar samma utsnitt i en dialog, och det gäller också itemets huvud. Där visas utsnittet i högst 150 % av appens storlek, alltså tre fjärdedelar av källans pixlar, och aldrig högre än 85 % av fönstrets höjd. Taket hindrar bilden från att bli stor och grynig på en stor skärm. Bilderna är tagna i dubbel upplösning, så 150 % är skarpt på en vanlig skärm och bara lätt mjukt på en skärm med dubbel täthet. På en telefon fyller utsnittet bredden och går att nypa. Dialogen är webbläsarens `<dialog>`. Den stängs med Esc och med en stängknapp, och med ett klick utanför där webbläsaren stöder `closedby="any"`. Fokus går tillbaka till knappen. Det går inte att bläddra mellan delarna i dialogen. Därmed ändras § Tillägg 2026-12-16 (2) punkt 4, men bara i dialogen: där visas utsnittet större än sin naturliga storlek.
4. **Säljaren behåller två item på ägarbyteskortet (Tony 2026-12-17).** Under *You keep* står *Purchase receipt* och *Private logbook*, så att det syns att säljaren kan behålla mer än en sak ([[Konton och åtkomst]] § ownership_transfer, `excluded_item_ids`). Kvittot behåller ikonen `document`. Loggboken får Lucides `notebook-pen` i den nya rollen `landing-logbook` ([[ADR-0057 Ikoner och typsnitt]] § 1). Det ändrar § Tillägg 2026-12-16 (2) punkt 9. Kortet nämner fortfarande inte historik.
5. **Sidfotens länkar står i mitten (Tony 2026-12-17).** Länkarna och deras ordning ändras inte.

Rad: *Byggs som issue 757–759 i [[M166 Startsidans komposition]].*

## Tillägg 2026-12-17 (2) — Agentkortet ersätts av en film

Tonys beslut 2026-12-17. Det som står som *utformat av Claude* har Tony inte godkänt uttryckligen.

Tony har spelat in en riktig session i Claude-appen på en telefon, mot demonstrationskontot. Någon frågar om Volvon (vinterdäcken, vem som bytte dem, oljebytet, reservnyckeln), och Claude svarar med data ur Mimers. Det visar mer än kortet gjorde: en verklig assistent som hämtar svar ur användarens egna saker.

1. **Filmen ersätter agentkortet helt (Tony 2026-12-17).** Filmen står där kortet står i dag, i högra kolumnen i avsnitt 07. Texten i vänstra kolumnen (rubrik, brödtext, stödtext och mikrotexten om Pro och Pro+) ändras inte. Kortets fot med assistent, container och nivå försvinner, och ingen bildtext kommer i dess ställe. Att assistenten arbetar inom en container och en nivå bärs från nu av texten till vänster. § Tillägg 2026-12-16 (2) punkt 10 gäller inte längre. `AgentCard.vue` och nycklarna `landing.ai.card.*` tas bort.
2. **Filmen visas som den är (Tony 2026-12-17).** Tangentbordet syns när användaren skriver, eftersom det visar hur det går till. Skrivandet och väntan på svar går redan i dubbel hastighet i källfilen, så filmen klipps inte. Svenska delar av gränssnittet (tangentbordet, *Använde Mimers*, *Fråga Claude*) får stå kvar på den engelska sidan. Claude och modellnamnet får synas. Datan kommer från demonstrationskontot och stämmer med bilderna i avsnitt 04.
3. **Hälften så stor på sidan (Tony 2026-12-17: 50 %; utformningen av Claude).** Filmen visas i ungefär 270 px bredd, halva den publicerade filens bredd, med samma rundade hörn och skugga som korten. Det håller avsnittet visuellt mindre än avsnitt 04 ([[Landningssida]] § 4), och texten i filmen behöver inte vara läsbar här. Under `md:` hamnar filmen under texten, centrerad och i samma storlek (punkt 13 i § Tillägg 2026-12-16 (2)).
4. **Filerna (utformat av Claude).** Källan är 882 × 1662 px, 30 bilder per sekund och 71,5 s lång, och väger 31 MB. Den kodas om till 540 px bredd och 24 bilder per sekund, utan ljud: `agent-demo.webm` (AV1, cirka 1,3 MB) som första källa och `agent-demo.mp4` (H.264 med `faststart`, cirka 1,6 MB) som reserv. Till det kommer en stillbild, `agent-demo-poster.webp` (cirka 13 kB), som visar första frågan. Samma filer används både på sidan och i förstoringen, eftersom en stående film i dialogen begränsas av fönstrets höjd och sällan blir bredare än cirka 450 px. Filerna läggs i `public/images/landing/` i en PR med bara filerna.
5. **Uppspelningen (utformat av Claude).** Filmen är tystad, loopar och har `playsinline` och `preload="none"`. Den hämtas och startar först när avsnittet syns, och pausar när det lämnar skärmen. Tills dess syns stillbilden. En liten pausknapp i filmens hörn stoppar och startar den (WCAG 2.2.2: rörelse som pågår längre än 5 s ska gå att pausa), eftersom ett klick på själva filmen öppnar förstoringen. Med `prefers-reduced-motion` startar filmen aldrig av sig själv. Då syns stillbilden med en uppspelningsknapp ([[Landningssida]] § 8).
6. **Ett klick förstorar filmen (Tony 2026-12-17; utformningen av Claude).** Filmen är en knapp som öppnar den i en dialog, på samma sätt som delarna i avsnitt 04 (§ Tillägg 2026-12-17 punkt 3): webbläsarens `<dialog>`, som stängs med Esc, med en stängknapp och med ett klick utanför där `closedby="any"` stöds, och fokus går tillbaka till knappen. I dialogen visas filmen i högst 85 % av fönstrets höjd, med webbläsarens egna kontroller, så att den går att pausa, spola och läsa. Den fortsätter från samma ställe som filmen på sidan, och filmen på sidan pausar medan dialogen är öppen. På en telefon fyller filmen höjden.
7. **Filmen bär innehåll (utformat av Claude).** Kortet var dekorativt (`aria-hidden`). Filmen är det inte. Knappen får en etikett som säger vad filmen visar och att den öppnas större, och dialogen en egen rubrik för skärmläsare. Texterna läggs i `lang/en/ui.php` under `landing.ai.video.*`.

Rad: *Byggs som issue 772 i [[M169 Filmen i AI-avsnittet]].*

## Tillägg 2026-12-17 (3) — prissidan och startsidan får de nya skillnaderna

Tonys beslut 2026-12-17, i [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-17: Pro+ skiljer sig från Pro i versionstak, agentgränser och support, och Free får 500 MB. Det som står som *utformat av Claude* har Tony inte godkänt punkt för punkt.

*Utformat av Claude:*

- **Jämförelsen på `/pricing` får tre rader**, alla ur `plan.limits` och ingen som fast text: *Version history* direkt efter *Largest file* (cellen *3 per item*, *10 per item*, *20 per item*), *Agent request limits* direkt efter *AI assistants* (*Not included* för 0, *Standard* för 1 och *2× standard* för 2) och *Priority support* sist (*Included* eller *Not included*).
- **Startsidans prissammanfattning** får raden *Version history* mellan *Containers* och *AI assistants*, med samma celler. Support och agentgränser står bara på `/pricing`, eftersom startsidan informerar och `/pricing` säljer (§ 2).
- **Frågan *Can I switch between Pro and Pro+?* får ett nytt svar**, eftersom det gamla, *the only difference is the storage space*, inte längre stämmer: *Yes. Pro+ adds more storage, a longer version history, higher limits for AI assistants and priority support. Everything else is the same.* En ny fråga läggs sist i listan: *What does priority support mean?* med svaret *Support requests from Pro+ accounts are answered first. We don't promise a specific response time.*
- **Planvyn i inställningarna** visar samma tre rader för kontots egen plan.
- **Inga siffror skrivs i en vy eller en språkfil.** Raderna följer `plan`, så att en ändring i planerna syns överallt utan ny kod (§ 7).

*Byggs som issue 779 i [[M171 Planerna får nya gränser]].*

## Tillägg 2026-12-18 — Förslagen i Something else visar en film

Tonys beslut 2026-12-18. Det som står som *utformat av Claude* har Tony inte godkänt uttryckligen. Tillägget ersätter punkt 3, 4, 5 och 7 i Tillägg 2026-12-11 (4).

Korten under *Something else* leder i dag till `/use-cases`, och besökaren lämnar startsidan. Sidan bakom har bara rubriker och platshållare. En kort film om förslaget säger mer, och den kan visas där bilden med köttbullarna står, utan att besökaren lämnar sidan.

1. **Korten visar en film i stället för att länka bort (Tony 2026-12-18).** Ett klick på ett kort visar en kort film om förslaget på bildens plats i panelen. Korten är knappar och inte länkar. Det valda kortet har samma `border-success` och `bg-success-soft` som det valda användningsområdet ovanför.
2. **Köttbullarna är förvalda (Tony 2026-12-18).** Panelen visar bilden tills besökaren klickar på ett kort. Ett klick på ett annat kort byter film. Ett nytt klick på det valda kortet gör ingenting, och filmen står kvar. Bilden kommer tillbaka när besökaren väljer ett annat användningsområde eller laddar om sidan.
3. **Ett kort utan film går inte att klicka på (Tony 2026-12-18; utformningen av Claude).** Koden byggs före filmerna. Rutten `/` ser efter vilka förslag som har alla tre filerna i `public/images/landing/` och skickar deras nycklar till sidan. Bara de korten blir knappar. De andra ser ut som i dag men har ingen hover och ingen fokus. När Tony levererar en film läggs filerna in i en PR med bara filerna, och kortet blir klickbart utan någon kodändring.
4. **Filmerna (Tony spelar in; formatet utformat av Claude).** Filmerna spelas in mot egna containers med demodata på demonstrationskontot, inte mot kunders containers. Så behövs inget samtycke och ingen granskning bild för bild (Tillägg 2026-12-11 (2) punkt 7), och filmen kan spelas in igen när gränssnittet ändras. Kundernas containers får vara förlaga. Varje film är 20–30 s, utan ljud och liggande i 3:2. Den spelas in i en webbläsare på datorn, med engelskt gränssnitt och gärna inzoomad till 125–150 %, och börjar och slutar helst på samma bild så att loopen inte hoppar. Filmen beskärs som bilden (`object-cover`) när panelen inte är exakt 3:2, så det viktiga hålls borta från kanterna. Per förslag publiceras `idea-{nyckel}.webm` (AV1), `idea-{nyckel}.mp4` (H.264 med `faststart`) och stillbilden `idea-{nyckel}-poster.webp`, i 1500 × 1000 px, 24 bilder per sekund och utan ljudspår. Nycklarna är `recipes`, `pets`, `network`, `finances`, `travel` och `studies`.
5. **Uppspelningen (utformat av Claude).** Filmen startar när kortet klickas, är tystad, loopar och har `playsinline`. Med `prefers-reduced-motion` startar den inte av sig själv: stillbilden syns och pausknappen visar play. En pausknapp i hörnet stoppar och startar filmen (WCAG 2.2.2). Filmen har ingen `IntersectionObserver` som agentfilmen: den startar först när besökaren bett om den, och den försvinner när besökaren byter användningsområde.
6. **Ett klick förstorar filmen (Tony 2026-12-18; utformningen som i § Tillägg 2026-12-17 (2) punkt 6).** Filmen är en knapp som öppnar den i webbläsarens `<dialog>`. Dialogen stängs med Esc, med en stängknapp och med ett klick utanför där `closedby="any"` stöds. Där visas filmen med webbläsarens kontroller, i högst 85 % av fönstrets höjd och högst 1500 px bred. Den fortsätter från samma ställe, och fokus går tillbaka till knappen när dialogen stängs.
7. **Mobilen (utformat av Claude).** Under `md:` står bilden ovanför korten, och ett klick längst ner i listan hade bytt film utanför skärmen. Filmen skrollas därför in i bild när den visas (`scrollIntoView` med `block: 'nearest'`), utan animering med `prefers-reduced-motion`. Över `md:` står filmen redan bredvid korten, och ingenting skrollar.
8. **Filmen bär innehåll (utformat av Claude).** Knappen som förstorar och dialogen får etiketter med förslagets titel. Texterna står i `lang/en/ui.php` under `landing.use_cases.items.something_else.video.*`.
9. **`/use-cases` tas bort (Tony 2026-12-18).** Ingenting länkar dit längre. Rutten `info.use-cases`, texten `lang/en/pages/use-cases.md` och `info.use-cases` i `lang/en/ui.php` tas bort, och adressen svarar 404.

Rad: *Byggs som issue 782 i [[M172 Filmerna i Something else]].*

## Tillägg 2026-12-23: Grundarpriset står först på korten

Tony godkände upplägget 2026-12-23. Tekniken är utformad av Claude. Tillägget ersätter i § 8 *står bredvid listpriset, aldrig i stället för det*, pillen i § Tillägg 2026-12-16 (2) punkt 12 och grundarbeloppen i § 4, som nu är 29 € och 49 € ([[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-23).

1. **Grundarpriset är det stora priset** på korten för Pro och Pro+, på startsidan och på `/pricing`. Det är det priset besökaren betalar. Det märks *Founder price*, och under det står *Yours for as long as you stay subscribed.*
2. **Det ordinarie priset står på en egen rad under**, *Regular price: €39*. Det stryks inte över. Ingen har betalat det än, så en överstrykning hade sett ut som en rea som inte finns.
3. **Texten under korten säger tack:** *A thank-you to our first customers. Subscribe during our first 12 months and keep your founder price for as long as your subscription runs. We won't raise it.* När betalningen öppnar byts *during our first 12 months* mot ett slutdatum, i Paddle-milstolpen. *Texten är ersatt 2027-01-01, se [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2027-01-01.*
4. **Med `PRICING_SHOW_FOUNDER=false`** är det ordinarie priset det stora, och ingen av de nya raderna visas.
5. **Beloppen på `/pricing` skrivs utan decimaler när de är jämna**, som på startsidan.
6. **Etiketterna står kvar** (Tony): *Recommended* på startsidan och *Most popular* på `/pricing`.
7. **Kampanjpriset visas inte här.** Det visas bara för den som kommer genom en kampanjlänk. Sedan 2026-12-30 visas det här för den som har en kod i sin session, se [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-30 (2).
