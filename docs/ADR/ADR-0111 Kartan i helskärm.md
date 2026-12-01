# ADR-0111 Kartan i helskärm

**Status:** Antagen 2026-12-01 · Bygger vidare på [[ADR-0059 Kartan med en mitt]] (kartans tillstånd i adressen), [[ADR-0072 Kartan fyller bredden]] och [[ADR-0082 Kartan är relationernas yta]] § 7 · Lägger `full` till adressen i ADR-0059 · Samspelar med [[ADR-0110 Kartans förhandsvisning]] · [[ADR-index]]

Tonys beslut 2026-12-01, på återkoppling från användare som arkitekten granskade. Kodarbetet ligger i [[M115 Kartans förhandsvisning och helskärm]].

## Kontext

- Användare med många items och relationer vill ha mer yta för kartan. I dag är ramens höjd `clamp(32rem, 100dvh − 14rem, 56rem)`, och sidomenyn och toppmenyn tar resten av skärmen.
- Kartan har tre nivåer. *Neighbourhood* och *Whole container* ritas av `ItemGraph.vue` med zoom och panorering. Vyn `{k, x, y}` räknas i `viewBox`-enheter, och `viewBox` omsluter redan alla noder. *Focus* ritas av `ItemMap.vue` med kort som ställs upp efter ramens uppmätta bredd ([[ADR-0072 Kartan fyller bredden]]) och har ingen zoom.
- Nivå, mitt och filter står i adressen ([[ADR-0059 Kartan med en mitt]]). Ett nivåbyte och en centrering är Inertia-navigeringar som monterar om kartan.
- Tony vill inte ha en andra karta, utan samma karta i ett annat presentationsläge. Helskärmen och förhandsvisningen är två separata funktioner som ska fungera tillsammans.

## Beslut

### 1. Samma instans, flyttad med Teleport

Kartans yta, alltså filterraden (`ItemFilterBar`), träfflistan (`ItemMapHits`), nivåväxeln och kartan på alla tre nivåerna, läggs i `<Teleport to="body" :disabled="!fullscreen">`. När läget slås på flyttar Vue samma DOM-träd till ett lager med `fixed inset-0` ovanför skalet, utan att komponenterna monteras om. När läget slås av flyttas det tillbaka.

- Zoom, position, förhandsvisningens cache och fokus finns kvar, utan någon kod som sparar dem.
- `AppLayout` ändras inte. Lagret täcker sidomenyn och toppmenyn i stället för att dölja dem.
- Vyn räknas i `viewBox`-enheter, så samma utsnitt av kartan visas, bara större. Det är vad *zoomnivån och positionen bevaras* betyder här.

### 2. Webbläsarens Fullscreen API används inte

Läget är appinternt. Fullscreen API:et tar Escape åt sig, eftersom webbläsaren använder tangenten för att lämna helskärm, och det hade brutit ordningen i [[ADR-0110 Kartans förhandsvisning]] § 12.

### 3. `full=1` i adressen

Läget står i adressen som `full=1`, på samma sätt som `focus` och `depth`. Utan parametern hade helskärmen stängts vid varje nivåbyte och centrering, eftersom de är navigeringar.

- Kontrollern läser `full` och ger sidan proppen `fullscreen`. Parametern följer med varje adress kartan själv bygger: nivåväxeln, nodernas och kortens adresser, *+N till*, träfflistans länkar och filterradens `router.get`.
- Länkar som lämnar kartan, till itemets sida eller listan, bär den inte.
- En omladdning behåller läget. Zoom och position efter en centrering börjar om som i dag.
- Knappen ändrar adressen med `router.get` och `replace`, `preserveState` och `preserveScroll`. Svaret läggs på samma sidinstans, så kartan monteras inte om, och läget skapar ingen ny post i historiken. Läget slås på eller av direkt i klienten när man trycker, och väntar inte på svaret.

### 4. Bara från `md:`

Grafnivåerna finns bara från `md:` ([[ADR-0082 Kartan är relationernas yta]] § 7), och på mobil använder kartan redan hela bredden. Under `md:` finns ingen knapp, och `full=1` i adressen ignoreras. `Teleport` är avstängd när fönstret är smalare än `md:`, prövat med `matchMedia` som följer storleksändringar. Blir fönstret smalare medan läget är på återgår kartan till sidan, och adressen står kvar.

### 5. Kontrollerna

- **En knapp, *Full screen* / *Exit full screen*,** står till höger i raden med nivåväxeln, som finns på alla tre nivåerna. Den har tillgängligt namn och verktygstips, med Lucides `maximize-2` och `minimize-2` ([[ADR-0057 Ikoner och typsnitt]]). Det är samma element i båda lägena, så fokus stannar på den när läget byts.
- ***Fit to screen*** är en ny knapp under `+` och `−` i `ItemGraph.vue`, med verktygstips. Den sätter vyn till `{k: 1, x: 0, y: 0}`, som visar hela `viewBox`. Den finns i båda lägena, eftersom den behövs lika mycket där.
- Tangenten `0` behåller sin betydelse, tillbaka till mitten. *Fit* får ingen tangent.
- I helskärm är ramens höjd `100dvh` minus raden med kontroller. I normalläget gäller den nuvarande begränsningen.
- *Focus* behåller sin uppställning efter bredd och får ingen zoom eller panorering. Den bredare ramen ger större kort av sig själv.

### 6. Tillgänglighet: `inert`, inte en modal dialog

Lagret är **inte** `role="dialog"` med `aria-modal="true"`. Skälen:

- En dialog säger *en tillfällig uppgift ovanpå sidan*. Helskärmen är samma sida i ett annat läge, där man arbetar länge och navigerar mellan nivåer.
- `aria-modal` har implementerats olika i skärmläsarna, och flera av dem stänger inte av innehållet bakom på ett pålitligt sätt. Tab-fällan måste då ändå skrivas för hand.
- Den inbyggda `<dialog>` med `showModal()` stänger sig själv på Escape, och Chrome låter inte sidan stoppa det upprepade gånger. Det bryter ordningen i ADR-0110 § 12.

I stället:

- Lagret är en `role="region"` med `aria-label` *Item map, full screen*.
- **Medan läget är på har `#app` attributet `inert`.** Lagret ligger i `body` utanför `#app`, så resten av appen är borta både för tabbordningen och för skärmläsaren. Det fungerar i alla webbläsare vi stöder, utan en egen fälla.
- Sidan bakom scrollar inte.
- När läget slås på stannar fokus på knappen, som nu heter *Exit full screen*. När läget stängs med Escape går fokus tillbaka till samma knapp.
- Förhandsvisningens live-region, dialog och bottenark ligger inuti kartans komponenter och följer därför med in i lagret. En live-region inuti `#app` hörs inte medan `#app` är `inert`, och därför får ingen del av kartan lägga sin uppläsning där.

### 7. Escape

Escape lämnar helskärmen först när inget av förhandsvisningens lager är öppet ([[ADR-0110 Kartans förhandsvisning]] § 12). Varje lager hanterar sin Escape och stoppar den, så att den inte når helskärmens lyssnare.

### 8. Förhandsvisningen i helskärm

Förhandsvisningen ([[ADR-0110 Kartans förhandsvisning]]) fungerar på samma sätt i båda lägena. Rutan placeras med `fixed` efter nodens skärmposition och hamnar därför rätt i båda. Helskärmen vet ingenting om förhandsvisningen utöver ordningen för Escape.

## Medvetet utanför

- Webbläsarens Fullscreen API, också som tillval.
- Helskärm under `md:`.
- Zoom och panorering i *Focus*.
- En tangent för *Fit to screen*.

## Motivering

Att flytta samma instans gör att *samma karta* är något koden garanterar, inte en regel som två implementationer måste hålla sig till. Att tillståndet bevaras följer av att ingenting monteras om. Med `full` i adressen beter sig helskärmen som resten av kartans tillstånd.

## Konsekvenser

- [[ADR-0059 Kartan med en mitt]] får ett tillägg om `full` i adressen.
- Issue 575 i [[M115 Kartans förhandsvisning och helskärm]]. Den byggs före förhandsvisningens komponent, så att rutan byggs för lagret den ska visas i.

## Alternativ som valts bort

- **En egen helskärmssida eller en andra kartkomponent.** Två kartor glider isär.
- **CSS `fixed` på kartans omslag utan Teleport.** En förälder med `transform`, `filter` eller `overflow` hade fångat lagret.
- **Fullscreen API.** Se § 2.
- **`role="dialog"` med `aria-modal`, eller `<dialog>` med `showModal()`.** Se § 6.
- **Läget som lokal state utan adress.** Det hade stängts vid varje centrering.
