# Mimers – designbrief för landningssidan

**Status:** Underlag för design och implementation  
**Målgrupp:** Privatpersoner  
**Primärt språk:** Engelska  
**Primärt mål:** Få besökaren att förstå Mimers värde och starta ett konto  
**CTA:** Get started for free  
**Positionering:** A place for everything that matters.

*Ändrat 2026-12-22: sidans uttryck, avsnittens ordning och flera texter är nya. Där briefen säger emot [[ADR-0132 Startsidans nya uttryck]] gäller ADR:en. Sakpåståendena i § 7 och avgränsningarna i § 9 gäller fortfarande.*

## 1. Strategisk riktning

Mimers ska beskrivas som en plats där användaren samlar och organiserar information kopplad till sådant som är viktigt: saker man äger, använder, underhåller, planerar eller vill bevara.

Mimers ska inte positioneras som molnlagring, en generell anteckningsapp eller en branschspecifik lösning för exempelvis båtägare.

### Kärnbudskap

**A place for everything that matters.**

Det emotionella huvudbudskapet ska kompletteras med en konkret beskrivning av vad produkten gör. H1 och den konkreta H2:an ska båda ha tydlig visuell tyngd. H2 får inte behandlas som en diskret grå underrubrik.

### Konkurrensfördelar som ska synas

1. **Information connected to things, not just documents.** Strukturerade objekt, fält och information som kan användas i sammanhang.
2. **Time and reminders.** Mimers hjälper användaren att komma ihåg vad som behöver göras och när.
3. **Controlled sharing.** Användaren kan dela med andra med avgränsade behörigheter.
4. **Records that go with an object.** Vid ägarbyte kan objekt, dokument, scheman och fält följa med. Versionshistorik och agentregler följer inte med.

## 2. Sidstruktur och färdig engelsk copy

Varje sektion ska hållas kort: en tydlig rubrik, högst två korta meningar och en relevant bild, skärmbild eller produktdemonstration. Undvik långa funktionslistor. Variera layouten så att sidan får rytm, särskilt i sektion 5 och 6.

### 01 – Hero

**Eyebrow:** A PLACE FOR EVERYTHING THAT MATTERS

**H1:** A place for everything that matters.

**H2:** Keep track of what you own, what it needs and everything that goes with it.

**Body:** Bring together documents, costs, service records and tasks for your home, vehicles, equipment and more. Mimers keeps the details organised and reminds you before anything is due.

**Primary CTA:** Get started for free  
**Secondary CTA:** See how it works

**Visuellt:** En bred, neutral och licensierad livsstilsbild eller en delad hero med verklig produktvy. Undvik att låta en viss kategori, särskilt båtar, dominera. H2 ska vara visuellt nästan lika stark som H1.

**Skärmbild behövs:** En liten men tydlig verklig produktvy som visar flera typer av containrar/objekt, om layouten använder delad hero.

### 02 – Use cases

**H2:** What matters to you?  
**Intro:** Explore how Mimers can fit into your world.

**Valbara områden:**
- Home
- Vehicles
- Boat
- Business
- Projects
- Something else

*Ändrat 2026-12-11: Business ersätter Summer house, och korten och panelen bär bilder. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11.*

Korten ska vara sammanhang/användningsområden, inte funktionskategorier. Vid klick expanderar ett innehåll direkt under korten. Visa ett område åt gången; klick på valt kort stänger det. På mobil ska valen fungera som horisontellt scrollbara chips eller kort.

*Ändrat 2026-12-17: Home är förvald och ett område är alltid valt, så ett klick på det valda kortet stänger det inte längre. Adressen kan välja området med `/?use={område}`. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17.*

**Knapparnas utseende** följer förlagan nedan (Tony 2026-12-08): kort med en linjeikon ovanför etiketten, och det valda kortet med en pil som pekar ner mot panelen. Bilden gäller bara knapparna och deras ikoner. Områdena och texterna är listan ovan och inte bildens, panelen är som mallen nedan, och länken *Discover Mimers for your …* ritas inte förrän sidorna finns. Ikonernas roller står i [[ADR-0057 Ikoner och typsnitt]] § 1.

![[what-matters.png]]

*Ändrat 2026-12-11: alla sex panelerna har egen text. Home, Vehicles, Boat, Business och Projects har var sitt bevis, och Something else har sex förslag som länkar till `/use-cases`. Mallen nedan gäller inte längre. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (3) och (4).*

*Ändrat 2026-12-18: korten under Something else länkar inte längre till `/use-cases`, som är borttagen. Ett kort med film visar en kort film om förslaget där bilden står, och filmen öppnas större i en dialog. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-18.*

**Expanderat innehåll – copy-mall:**
- Rubrik: Everything about your [home/boat/vehicle/project]. In one place.
- Text: Keep the documents, details, costs, schedules and records related to it together.
- Länk: Discover Mimers for your [use case] →

Varje användningsområde får en egen landningssida senare. På startsidan ska den expanderade panelen vara kort och visa ett konkret scenario.

**Bildbehov:** En licensierad bild per användningsområde eller egna bilder. Inga bilder får hämtas från andra webbplatser utan verifierade rättigheter. Undvik identifierbara produkt-/båtmodeller om rättigheterna är oklara.

### 03 – Reminders and time

**H2:** Never lose track of what needs attention.

**Body:** Mimers connects tasks and schedules to the things they belong to. Get reminders before maintenance, renewals and other important dates are due.

**Visuellt:** En enkel, verklighetsnära tidslinje eller kalender-/uppgiftsvy med tydliga exempel, exempelvis kommande underhåll och förnyelser. Exempeldata i mockup ska tydligt vara demonstrationsdata, inte verkliga kunduppgifter.

**Skärmbild behövs:** En riktig vy som visar uppgifter, scheman, förfallodatum och påminnelser. Visa bara beteenden som finns i produkten.

*Ändrat 2026-12-13: bilden är en riktig skärmbild av uppgiftslistan med demonstrationsdata, som panorerar i sin ram när man scrollar. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-13.*

*Ändrat 2026-12-16: tre uppgiftskort, vart och ett med sitt item, överlappar skärmbilden. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2).*

*Ändrat 2026-12-22: avsnittet heter "What matters to you" och visar sex höga foton där det valda breder ut sig, med texter och bevis på en öppen yta under. Vehicles är vald från start, och filmerna under "Something else" är borta så att förslagen är text. Se [[ADR-0132 Startsidans nya uttryck]] § 3.*

### 04 – Product overview

**H2:** Everything connected.

**Body:** Organise the things you own with documents, structured details, costs, tasks and records in one place. Mimers gives each item its own context, so information is useful when you need it.

**Visuellt:** En verklig produktbild med flera olika containrar, exempelvis home, boat, vehicle och project. Produktens bredd ska framgå utan att sidan ser ut som en funktionskatalog.

**Skärmbild behövs:** Dashboard/containeröversikt med flera olika typer av containrar samt en detaljvy av ett item. Använd verkliga UI-komponenter, inte en påhittad dashboard.

*Ändrat 2026-12-14: bilden är en rundtur genom ett och samma item, åtta skärmbilder som tonar över i varandra och slutar i relationskartans tre nivåer. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-14.*

*Ändrat 2026-12-16: avsnittet är mörkt och visar itemets huvud och sex utsnitt i verklig storlek i stället för rundturen. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2).*

*Ändrat 2026-12-16 (3): delarna står i två kolumner med olika höjder på dator och i en karusell som sveps för hand på mobil, och relationerna visas som kartans fokusnivå i stället för hela containern. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (3).*

*Ändrat 2026-12-17: varje utsnitt öppnas i en dialog i högst 150 % av appens storlek. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17.*

*Ändrat 2026-12-22: avsnittet är en linje från januari till december där varje uppgift bär bilden av sin sak. Skärmbilden och uppgiftskorten är borta. Se [[ADR-0132 Startsidans nya uttryck]] § 4.*

### 05 – Sharing and permissions

**H2:** Share without losing control.

**Body:** Give family members, service professionals or other people access to the information they need. You decide what each person can see and do.

**Visuellt:** Visa två kolumner eller en delad komposition: text på ena sidan, verklig delnings-/behörighetsvy på den andra. Sektion 6 ska byta sida för att skapa visuell rytm.

**Skärmbild behövs:** En verklig vy för inbjudningar och behörighetsnivåer. Påstå inte att en mottagare kan utföra handlingar som dennes roll inte tillåter.

*Ändrat 2026-12-16: bilden är en AI-genererad illustration och ingen skärmbild. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16.*

*Ändrat 2026-12-16: illustrationen är ersatt av ett kort i HTML med appens roller och nivåer. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2).*

*Ändrat 2026-12-22: avsnittet "Everything connected" har bilen i mitten på en gul yta, med sex delar runt den som öppnar skärmbilden större och relaterade saker som hänger runt om. I dialogen går det att byta del. Se [[ADR-0132 Startsidans nya uttryck]] § 5.*

### 06 – Ownership transfer

**H2:** When it changes hands, its records go with it.

**Body:** When something changes owner, its documents, schedules and structured details can go with it. The new owner continues where you left off.

Det som byter ägare är hela containern (båten, bilen, huset), inte ett enskilt item. Säljaren kan välja att behålla vissa items, och versionshistorik och agentregler följer inte med ([[ADR-0088 Versionshistorik för items]], [[Konton och åtkomst]] § ownership_transfer).

**Visuellt:** Illustrera en överlämning mellan tidigare och ny ägare. Undvik att kalla detta “complete history” eller antyda att versionshistorik och agentregler överförs. *Records* i rubriken betyder dokument, scheman, fält, kostnader och serviceposter; varken bild, brödtext eller fotnot får antyda att varje ändring eller tidigare version följer med.

**Viktig planbegränsning:** Ägarbyte är en Pro-funktion. Ange detta tydligt i anslutning till länken/CTA eller med en diskret Pro-markering.

**Krok (beslutad, Tony 2026-12-06):** Selling? The buyer gets a year of Pro, on us.

**Fotnot direkt under kroken:** For buyers new to Mimers, from a paid Pro account. Up to two per year. Ownership transfer is included in Pro.

Erbjudandet visas från start; sidan byggs som om betalningen är aktiv. Villkoren i fotnoten är exakt de i [[ADR-0093 Ägarbytets bonus till nya kunder]] och får inte kortas bort.

**Skärmbild behövs:** Verkligt ägarbytesflöde och/eller vy för överförd container. Säkerställ att bilden inte antyder att versionshistorik eller agentregler följer med.

*Ändrat 2026-12-16: bilden är ett foto av en överlämning, inte ett ägarbytesflöde. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16.*

*Ändrat 2026-12-16: fotot är ersatt av ett kort i HTML som visar vad som följer med och vad säljaren behåller. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2).*

*Ändrat 2026-12-17: kortet visar två behållna item, *Purchase receipt* och *Private logbook*. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17.*

*Ändrat 2026-12-22: ägarbytet är en obruten historia, en linje som fortsätter hos den nya ägaren, och står före delningen. Kroken och fotnoten är oförändrade. Se [[ADR-0132 Startsidans nya uttryck]] § 6.*

### 07 – AI assistants and agents

**H2:** Make your information work for you.

**Body:** Connect AI assistants such as Claude to the Mimers information you choose to share. Access is off by default, is enabled per container and stays within the permissions you grant.

**Supporting copy:** Agents can never have more access than you do. Everything an assistant does is logged as its own action, and anything it deletes can be restored. Assistants cannot export your data or transfer ownership.

**Mikrotext:** Included in Pro and Pro+.

**Visuellt:** En konkret demonstration av en agent som arbetar med information från en container och återrapporterar resultatet. AI ska vara en kompletterande möjlighet, inte sidans huvudbudskap eller största visuella sektion.

**Planbegränsning (Tony 2026-12-06):** Agentåtkomst ingår bara i Pro och Pro+, inte i Free. Åtkomst till någon annans container via agent kräver Pro på båda sidor ([[ADR-0087 MCP-server för agenter]]).

**Gränserna per plan (Tony 2026-12-17):** Pro+ har dubbla gränser för läsning, skapa och ändra och uppladdning. Raderingstaket är lika för alla. Se [[ADR-0087 MCP-server för agenter]] § Tillägg 2026-12-17 (2).

**Skriv inte** att varje agenthandling syns i itemets historik. Den loggas som agentens egen handling. Skriv inte heller att allt en agent gör kan ångras: det som garanteras är att det agenten raderat hamnar i papperskorgen, att agenten aldrig får tömma den och att allt från ett tillfälle kan återställas på en gång ([[ADR-0087 MCP-server för agenter]] Riktning 8).

**Skärmbild/video behövs:** Ett verkligt arbetsflöde som visar aktivering per container, behörighetskontroll och agentens resultat. Visa inte enbart en generisk AI-chatt. Nämn MCP om det hjälper en tekniskt kunnig målgrupp, men låt inte protokollnamnet bära huvudbudskapet.

*Ändrat 2026-12-16: platshållaren är ersatt av ett agentkort i HTML. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2).*

*Ändrat 2026-12-17: agentkortet är ersatt av en film från en riktig session i Claude-appen mot demonstrationskontot. Den visas i halv storlek och öppnas större i en dialog. Texten ovan ändras inte. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17 (2).*

*Ändrat 2026-12-22: delning, AI och förtroende är ett avsnitt, och assistenten är ännu ett namn i listan över vem som har åtkomst. Sidan har åtta avsnitt. Se [[ADR-0132 Startsidans nya uttryck]] § 7.*

### 08 – Trust, privacy and control

**H2:** Your information. Your control.

**Body:** Your data is stored in the EU, and you can export your information. Your content is not used to train AI models or analysed for advertising or profiling.

**Förtroendepunkter:**
- Stored in Sweden and France.
- Export your information, including on the Free plan.
- Your content is not used for AI training.
- No advertising or profiling based on your content.
- Access is controlled through permissions.

**Länkar:** Security (/security), Privacy (/privacy), Subprocessors (/subprocessors).

**Visuellt:** En ren, saklig sektion med få ikoner eller kort. Undvik obestyrkta certifieringsmärken eller formuleringar som antyder certifiering som inte finns.

**Skriv inte** "encrypted end-to-end", "zero-knowledge", "bank-grade security" eller något som antyder kryptering av innehållet. Innehållet är inte krypterat på applikationsnivå, och `/security` säger det rakt ut ([[ADR-0104 Säkerhetslöften]] § 11). Sektionen lovar bara det som står i § 7 där: ingen AI-träning, ingen reklam, profilering eller försäljning.

*Ändrat 2026-12-22: förtroendet ingår i det gemensamma avsnittet för delning, AI och förtroende. Se [[ADR-0132 Startsidans nya uttryck]] § 7.*

### 08b – From real life

*Tillagd 2026-12-11. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (2).*

**H2:** From real life

**Intro:** How people keep track of what matters to them with Mimers.

**Berättelser:** fyra kort i ett rutnät — ett hus med sitt nätverk, en båt med alla delsystem, Gentlemen of Sweden och en kund med husdjur. Varje kort bär en bild, en rad om vem det är, en siffra, ett citat och namnet. Texten och bilderna levereras av Tony med de medverkandes samtycke.

**Visuellt:** Riktiga människor och riktiga saker, inte stockfoton. En skärmbild ur ett konto får användas om den granskats enligt § 7.

**Skriv inte** siffror eller citat som inte kommer från den medverkande.

### 09 – Pricing

**H2:** Simple pricing.

**Body:** Start with the essentials and choose more room and capabilities as your needs grow.

Visa Free, Pro och Pro+ med aktuella priser och tydliga skillnader. Använd pris- och planinformation från den godkända pris-/checkout-konfigurationen; hårdkoda inte belopp i denna brief.

**Free-planens innehåll ska framgå tydligt:**
- 1 container
- 500 MB storage
- 10 MB maximum file size
- 1 shared user
- Reminders
- ICS
- Data export

Pro och Pro+ ska visa relevanta gränser och funktioner, bland annat ägarbyte och AI-assistenter (bara Pro och Pro+). Visa grundarpriset enligt gällande kommersiella villkor och märk det tydligt så att det inte kan förväxlas med ordinarie pris. Grundarpriset står störst på kortet och det ordinarie priset på en egen rad under, utan överstrykning ([[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-23).

**Startsidan informerar, `/pricing` säljer (Tony 2026-12-06).** Sektionen visar en sammanfattning av planerna men har inga köpknappar per plan. Kunden väljer Free, Pro eller Pro+ på `/pricing`.

**CTA:** See plans and pricing → (till `/pricing`)

*Ändrat 2026-12-22: samma innehåll i det nya uttrycket, med belopp och gränser ur `plan` som förut. Se [[ADR-0132 Startsidans nya uttryck]] § 8.*

#### Sidan /pricing

Paddle är merchant of record ([[ADR-0014 Prismodell]]) och granskar domänen innan betalningen öppnas. `/pricing` ska därför byggas före startsidan eller samtidigt, och innehålla:

- Free, Pro och Pro+ med hela jämförelsen av gränser och funktioner.
- En knapp per plan: Free leder till registreringen, Pro och Pro+ till Paddles checkout.
- Priser i euro, med moms efter köparens land.
- Länkar till villkoren, `/refund-policy` och `/privacy` i anslutning till knapparna.
- En kort FAQ (byte av plan, uppsägning, vad som händer med innehållet vid nedgradering).

### CTA:ernas mål

| CTA | Leder till |
|---|---|
| Get started for free | Registreringen, med Free förvald |
| See plans and pricing / Pricing i menyn | `/pricing` |

### 10 – Final CTA

**H2:** Keep what matters.

**Body:** Bring your important information together and make it easier to keep track of what needs attention.

**CTA:** Get started for free

**Visuellt:** Lugn, neutral bild eller ren typografisk avslutning. Ingen särskild bransch ska dominera.

*Ändrat 2026-12-22: samma innehåll i det nya uttrycket. Se [[ADR-0132 Startsidans nya uttryck]] § 8.*

## 3. Navigering

Rekommenderad primärmeny:
- Use cases
- Product
- Security
- Pricing
- Log in
- Get started

Håll navigeringen kort. Use cases kan öppna en meny eller leda till sektionen. Security leder till `/security`; förtroende väger tyngre i köpbeslutet än AI, som har sin egen sektion på sidan men ingen menylänk. Juridiska sidor placeras i sidfoten.

## 4. Visuell riktning

- Editorial & timeless med inslag av modern SaaS.
- Varm, neutral bas med skogsgrönt som signalfärg.
- Serif för stora rubriker; befintlig produkttypsnitt/komponenttypografi för UI och brödtext.
- Generöst med luft och tydlig typografisk hierarki.
- Riktiga produktbilder prioriteras i produktsektionerna.
- Licensierade eller egna fotografier används för användningsområden och stämningsbilder.
- Undvik att göra båtar, hem eller någon annan enskild kategori till sidans visuella huvudtema.
- Sektion 5 och 6 ska ha ett gemensamt visuellt mönster med växlande bild-/textplacering.
- AI-sektionen ska vara tydlig men visuellt mindre dominerande än produktens grundfunktioner.

*Ändrat 2026-12-16: avsnitten fördelas på fyra kompositioner, skärmbilder visas som utsnitt i verklig storlek, och gränssnitt som bara illustrerar en idé ritas i HTML. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2).*

## 5. Video och rörelse

Använd inte videoknappar eller tidsangivelser förrän motsvarande material finns producerat. Om film inte finns vid första publicering används en verklig skärmbild eller en kort, loopad MP4/GIF som visar ett verifierat arbetsflöde.

Föreslaget material:
- En kort produktöversikt för sektion 4.
- En separat agentdemonstration för sektion 7.

Det är bättre med en välgjord produktbild än en tom videoplatshållare.

*Ändrat 2026-12-17: agentdemonstrationen för sektion 7 finns och ersätter agentkortet. Se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17 (2).*

## 6. Bild- och skärmbildslista

**Fotografier som systemägaren levererar:**
- Neutral hero-bild.
- Home.
- Vehicles.
- Boat.
- Business.
- Projects / Something else.
- Eventuell bild för ägarbytessektionen.
- En bild per berättelse i *From real life* (08b), se [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (2).

**Skärmbilder som behöver tas från faktisk Mimers-miljö:**
- Containeröversikt med flera olika containertyper.
- Item-detalj med strukturerade fält och dokument.
- Uppgifter/scheman/påminnelser.
- Delning och behörigheter.
- Ägarbytesflöde.
- Agentaktivering per container och agentresultat.
- Eventuellt export-/säkerhetsrelaterad vy.

Alla skärmbilder ska använda demonstrationsdata utan verkliga personuppgifter, privata dokument eller identifierande kundinformation.

## 7. Sakpåståenden och publiceringskontroll

Följande ska verifieras mot aktuell produkt och konfiguration före publicering:
- Planbegränsningar och priser för Free, Pro och Pro+.
- Ägarbyte är Pro och vilka data som överförs.
- Erbjudandet om 12 månaders Pro till ny kund efter ägarbyte och dess villkor.
- Påminnelser och schemabeteende.
- Delningsbehörigheter.
- Agentåtkomst, avstängd standardinställning, containeraktivering och begränsningar.
- Pro-kravet för agentåtkomst till någon annans container på båda sidor.
- EU-lagring i Sverige och Frankrike.
- Export i Free-planen.
- Att innehåll inte används för AI-träning eller reklam/profilering.
- Att /security, /privacy och /subprocessors är publicerade och uppdaterade.
- Att varje berättelse i *From real life* har den medverkandes samtycke, att ingen skärmbild visar adresser, serienummer eller kvitton, och att siffrorna stämmer på publiceringsdagen.

Marknadsför inte funktioner eller säkerhetsnivåer utöver vad implementationen och godkända beslut stöder.

## 8. UX, responsivitet och tillgänglighet

- Högst två korta meningar per sektion, utöver rubrik och CTA.
- Tydlig kontrast mellan text och bakgrund; följ WCAG-kontrastkrav.
- H1 och hero-H2 ska båda ha tydlig visuell tyngd.
- Mobil: användningsområden ska vara horisontellt scrollbara och tydligt visa att fler val finns.
- Expanderat användningsområde ska fungera med tangentbord och skärmläsare, ha korrekt knappsemantik och synlig fokusmarkering.
- Animationer ska vara diskreta och respektera reduced motion.
- Undvik layoutskiften när bilder och expanderat innehåll laddas.
- CTA ska vara tydlig och konsekvent genom sidan.

## 9. Viktiga avgränsningar

- Landningssidan riktar sig primärt till privatpersoner. Separata sidor för varv, mäklare och andra professionella målgrupper kan tillkomma senare.
- Engelska är första språkversionen.
- Inga externa bilder får användas utan verifierade användningsrättigheter.
- Inga generiska AI-genererade produktgränssnitt får presenteras som riktiga skärmbilder.
- Undvik att beskriva Mimers som en molnlagringstjänst.
- Undvik att beskriva överförd information som fullständig versionshistorik.
- AI är en kompletterande fördel, inte huvudpositioneringen.

## 10. Föreslagen implementation

1. Bekräfta aktuella plan-/prisdata och publicerade säkerhets-/juridiksidor.
2. Ta fram riktiga skärmbilder enligt listan i avsnitt 6.
3. Bygg sidan med befintliga designtokens och komponenter i Laravel-appen.
4. Implementera expanderbara use-case-kort och mobilbeteendet.
5. Lägg in fotografier när systemägaren levererat material med rättigheter.
6. Granska alla produktpåståenden, planbegränsningar, CTA-länkar, kontrast och mobilflöden före publicering.
