# M115 · Kartans förhandsvisning och helskärm

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-01. Efter milstolpen visar kartan en förhandsvisning av itemet vid hovring, fokus och tryck, och kartan kan visas i helskärm. Besluten står i [[ADR-0110 Kartans förhandsvisning]] och [[ADR-0111 Kartan i helskärm]]. Hela milstolpen släpps i **en** release.

**Ordningen:** en rak följd, 574, 575, 576, 577. Helskärmen byggs före förhandsvisningens komponent, så att rutan byggs för lagret den ska visas i. Issuerna är skapade i GitHub (#1976–#1979) och sammanfattade här. GitHub-issuerna är bindande.

---

### 574. Förhandsvisningens läsväg

GitHub #1976. Efteråt svarar `GET /containers/{container}/items/{item}/preview` med itemets förhandsvisning som JSON: status, uppgifter och kostnader över underträdet, fält, bilagor och senaste aktivitet för itemet, med ett fast antal frågor och itemets grind.

**Läs:** [[ADR-0110 Kartans förhandsvisning]] § 1–7

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** —

**Beror på:** docs-issuen #1975

### 575. Kartan i helskärm

GitHub #1977. Efteråt har kartan knappen *Full screen* på alla tre nivåerna från `md:`, samma kartinstans flyttas till ett lager över skalet med `full=1` i adressen, och grafnivåerna har *Fit to screen*.

**Läs:** [[ADR-0111 Kartan i helskärm]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `new` The item map can fill the whole screen, and a Fit to screen button shows the whole map at once.

**Beror på:** 574

### 576. Förhandsvisningen på kartans tre nivåer

GitHub #1978. Efteråt visar hovring och tangentbordsfokus på en nod eller ett kort förhandsvisningen i *Focus*, *Neighbourhood* och *Whole container*, med laddningen, cachen och skärmläsarens sammanfattning enligt ADR-0110.

**Läs:** [[ADR-0110 Kartans förhandsvisning]] § 7–9, 12 och 13

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `new` Hover over an item on the map to see its tasks, details, documents, finances and latest activity without opening it.

**Beror på:** 574, 575

### 577. Bottenarket och rutans tangentbordsläge

GitHub #1979. Efteråt öppnar ett tryck på pekskärm ett bottenark med *Open item* och *Centre here*, Shift+F10 och Menu-tangenten öppnar rutans länkar, och Escape stänger ett lager i taget.

**Läs:** [[ADR-0110 Kartans förhandsvisning]] § 10–13, [[ADR-0111 Kartan i helskärm]] § 6 och 7

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` On touch screens, tapping an item on the map opens its preview with Open item and Centre here. Keyboard users can reach the preview's links with Shift+F10.

**Beror på:** 576
