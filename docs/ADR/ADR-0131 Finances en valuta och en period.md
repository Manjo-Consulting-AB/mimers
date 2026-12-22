# ADR-0131 Finances en valuta och en period

**Status:** Antagen 2026-12-22 · Ändrar [[ADR-0050 Desktopdesignen]] § 9, [[ADR-0038 Gränsen för Pro i kostnaderna]] och [[ADR-0103 Finances över hela kontot]] Riktning 3, 4 och 6 på de punkter som står under Beslut · [[ADR-index]]

## Kontext

En genomgång 2026-12-22 av containerns flik *Finances*, med fem valutor i containern, visade tre problem:

- **Valutan styr layouten.** Varje del upprepas per valuta: 20 brickor, 5 stapeldiagram, 5 kategoriblock och 5 ringar. En valuta med 720 i utgifter får lika mycket plats som en med 5,6 miljoner.
- **Två perioder blandas.** Brickorna och ringen räknar all tid, medan grafen, kategorierna och tabellen följer filtret. Ringen står under filtret och ser filtrerad ut.
- **Kategorierna ser dubbelräknade ut.** En kategori räknar in sina underkategorier ([[ADR-0040 Underträdets summor]]), men förälder och barn ritas som likvärdiga rader.

Förvalet är dessutom innevarande månad, så grafen över tid har en enda stapel. Ringen för SEK hade 28 bitar i åtta färger.

## Beslut

Tonys beslut 2026-12-22:

1. Sidan görs om enligt nedan, både containerns flik och `/finances`.
2. **Hjälten rörs inte.** Hjälten är gemensam genom hela strukturen. Allt i den här ADR:n ligger i sidans innehåll, under hjälten och containerns meny.
3. **Behövs en ny flikrad någon gång görs den som på itemets sida:** `UiTabs` under hjälten, enligt [[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-18. Den här omgången behöver ingen.

## Utformat av Claude

### En valuta i taget

- Har underlaget flera valutor får sidan en valutaväljare. Brickorna och diagrammen visar den valda valutan. Med en enda valuta ritas ingen väljare.
- Förvalet är containerns egen valuta när den finns i underlaget, annars valutan med flest transaktioner. På `/finances` är det alltid valutan med flest transaktioner. Vid lika antal vinner den som kommer först i bokstavsordning.
- **Ingenting räknas om mellan valutor** ([[ADR-0016 Kostnadsregistrering]]). En kompakt tabell, *By currency*, visar alla valutor med en rad var, så att ingen summa göms.
- Valutan väljs i webbläsaren bland tal servern redan skickat. Den är ingen fråga till servern och därför fri på alla planer. Den filtrerar inte transaktionstabellen, där varje rad bär sin valuta.

### En period för hela sidan

- **Pro:** brickorna, diagrammen, valutatabellen och transaktionstabellen följer samma period. Valen är *This month*, *This year*, *Last 12 months*, *All time* och *Custom dates*. Förvalet är *Last 12 months*.
- Perioderna slutar i dag, så att jämförelsen med en lika lång föregående period blir rättvis. En rad med ett framtida datum syns under *All time* eller med egna datum.
- **Free:** den fasta summeringen är kvar, alltså all tid plus *This year*, med rubriken *All time*. Ingen fråga ställs, så gränsen i [[ADR-0038 Gränsen för Pro i kostnaderna]] ligger kvar. Det som ändras är att en Pro-användare ser rapportens tal i stället för de fasta brickorna.
- **`/finances`:** Pro-brickorna räknar bara containrar som ingår i rapporten. Meddelandet om containrar utanför rapporten står därför före brickorna. Tabellen utan filter visar fortfarande rader ur alla containrar användaren når, avgränsade till förvalsperioden. Plangrinden per container ([[ADR-0103 Finances över hela kontot]] Riktning 5) är oförändrad.

### Diagrammen

- **Över tid:** ett diagram i full bredd med en stapel per månad. Månader utan rader ritas som tomma, så att luckor syns.
- **Per kategori:** rader med namn, belopp och stapel tillsammans. Underkategorier dras in under sin förälder. Kategorier utan belopp i valutan ritas inte. Ingen andel i procent, eftersom raderna överlappar ([[ADR-0040 Underträdets summor]]).
- **Per item** (och per container på `/finances`): sorterade staplar i stället för ringen, med belopp och andel. De åtta största visas, resten blir en rad *Other* som går att fälla ut. Andelen är sann här, eftersom varje transaktion hör till exakt ett item.
- Ringen är kvar på containerns översikt.

### Ordningen

Verktygsraden (period, valuta, *Add cost*), hopfällda filter, brickorna, valutatabellen, grafen över tid, kategori och item sida vid sida från `lg:`, transaktionerna. Formuläret står kvar som rad noll i listan ([[ADR-0074 Registrering i vyn]] § 2). Knappen i verktygsraden öppnar det, som plusknappen gör.

## Konsekvenser

- Rapporten bär fler tal: periodens totaler oberoende av riktning, och nedbrytningen per item.
- API:et och MCP ändras inte.

## Alternativ

**Räkna om till en valuta.** Kräver växelkurser och datum för dem. Valdes bort av samma skäl som i [[ADR-0016 Kostnadsregistrering]].

**Flikar för översikt och transaktioner.** Hade gett en kortare sida, men två flikrader nära varandra och filter som gäller över flikgränsen. Valdes bort så länge sidan blir kort nog utan.

**Behålla ringen.** Fungerar för en handfull bitar men inte för 28. Valdes bort här.

Byggs som issue 818–821 i [[M182 Finances blir läsbar]].
