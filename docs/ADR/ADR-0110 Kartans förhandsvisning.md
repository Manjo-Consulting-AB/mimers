# ADR-0110 Kartans förhandsvisning

**Status:** Antagen 2026-12-01 · Löser den pausade rutan vid hovring i [[ADR-0083 Grannskapet är itemets släkt]] § Konsekvenser · Ändrar hovringens etikett i [[ADR-0083 Grannskapet är itemets släkt]] § 6 och [[ADR-0084 Hela containern med itemets ikon]] § 2, och trycket på pekskärm i [[ADR-0059 Kartan med en mitt]] § 2 · Statusmodellen i [[ADR-0061 Kartans kort och kanter]] § 4 och [[ADR-0040 Underträdets summor]] gäller · Fungerar i helskärmen i [[ADR-0111 Kartan i helskärm]] · [[ADR-index]]

Tonys beslut 2026-12-01, på ett förslag från designern och användare som arkitekten granskade i flera rundor. Kodarbetet ligger i [[M115 Kartans förhandsvisning och helskärm]].

## Kontext

- Kartans hovring visar i dag två rader text i SVG:n, namnet och statusen, och bara i *Neighbourhood* och *Whole container*. Texten går inte att peka i. *Focus* har ingen hovring alls.
- Användare och designern vill kunna använda kartan som översikt: se vad som är försenat, vad som kommer, vad itemet innehåller och om någon har rört det, utan att öppna varje item.
- Kartans data är smal med flit. `ResolveContainerGraph` och `ResolveItemNeighbourhood` ger varje nod `ulid`, `name`, `icon`, `icon_color` och `status`, med upp till 500 noder och ett fast antal frågor. Att lägga till uppgifter, fält, bilagor, kostnader och logg för varje nod hade kostat mycket för noder ingen tittar på.
- Statusen har två värden, `ok` och `overdue`, räknade över underträdet av `ItemStatus`. [[ADR-0061 Kartans kort och kanter]] § 4 visar bara `overdue`, eftersom `ok` bara säger att ingenting har hänt.

## Beslut

### 1. En egen läsväg, hämtad när den behövs

`GET /containers/{container}/items/{item}/preview` returnerar förhandsvisningen för ett item som JSON. Den prövas med `ItemPolicy::view` och användarens `ItemScope`, alltså samma grind som itemets sida. Förhandsvisningen kan därför aldrig visa mer än detaljvyn. Svaret byggs av `App\Actions\Item\ResolveItemPreview` med ett fast antal frågor, oavsett hur stort underträdet är.

Kartans data ändras inte. Noden har redan namn, ikon och status, och det är det enda förhandsvisningen kan visa innan svaret kommer.

### 2. Varje del har sitt eget omfång

| Del | Omfång | Källa |
|---|---|---|
| Status | itemet och dess ättlingar | `ItemStatus::forItems()`, samma som pricken |
| Uppgifter | itemet och dess ättlingar | `ListItemTasks` med ättlingarna, grupperade av `ListTodo::group()` |
| Kostnader och intäkter | itemet och dess ättlingar | `CostReport::forItem()`, per valuta |
| Fält | itemet | containerns fält efter `position`, därefter itemets egna |
| Bilagor | itemet | antalet levande bilagor, samma tal som flikens räknare |
| Aktivitet | itemet | `ListAuditEvents::forItem()` med läsregeln i [[ADR-0043 Tre loggar]] |

Delarna har olika omfång eftersom de betyder olika saker. Status, uppgifter och kostnader svarar på hur det står till med itemet och det som sitter under det ([[ADR-0040 Underträdets summor]]). Fält, bilagor och aktivitet beskriver själva itemet. Rutan säger uttryckligen att uppgifterna och kostnaderna gäller itemet och det som ligger under det.

### 3. Ingen ny status

Statusmodellen ändras inte. Varken *On track* eller *Due soon* blir statusvärden. Pricken och rubrikens status är `overdue` eller ingenting, som i dag.

Uppgiftsdelen använder grupperna i `ListTodo`: `overdue`, `today`, `this_week` och `upcoming`, plus `no_date`. Den visar antalet i varje grupp som har rader och högst två rader:

- Finns försenade uppgifter visas de två äldsta försenade, och försenat visas tydligt i `danger`.
- Annars visas de två närmaste kommande.
- En rad bär uppgiftens namn, förfallodagen och, när uppgiften hör till en ättling, ättlingens namn.

Ett item utan öppna uppgifter i underträdet visar *No scheduled tasks*. Rutan säger aldrig något som låter som att allt är skött.

### 4. Fälten

- De första **fem** fälten med ett värde visas, i fältordningen: containerns fält efter `position`, därefter itemets egna ([[ADR-0089 Egna fält på items]] § Riktning 9). Ett fält utan värde visas inte.
- **Ett ja/nej-fält räknas som ett värde bara när det är ja.** [[ADR-0099 Kryssrutefält]] visar alltid ett ja/nej-fält på itemets sida. I en ruta med fem platser hade en rad *No* tagit platsen från ett fält som säger något, så här gäller undantaget (utformat av Claude).
- Ett textvärde avkortas med ellips och ritas som text, inte som länk. Ett datum och ett tal formateras som på itemets sida.
- Det finns ingen inställning för vilka fält som visas. Fältordningen är inställningen. En egen konfiguration per container kan läggas till senare.

### 5. Kostnaderna

- Antalet transaktioner och summorna per valuta, utgifter och intäkter, med samma regel som den fasta summeringen på itemets flik. **Valutor slås aldrig ihop.**
- Den som får läsa itemet får läsa dess transaktioner ([[ADR-0028 Åtkomst på itemnivå]]). Den fasta summeringen är fri ([[ADR-0038 Gränsen för Pro i kostnaderna]]). Ingen ny behörighetsregel behövs.
- Delen syns inte när underträdet saknar transaktioner.

### 6. Aktiviteten

- Rutan visar den senaste händelse i itemets logg som användaren får läsa: vad som hände, vem som gjorde det och när, i samma ord som historikfliken.
- Saknas en läsbar händelse visas `updated_at` som *Updated …*. Det är ett datum, inte två.
- Läsregeln i [[ADR-0043 Tre loggar]] gäller. Den som inte är medlem i ägarkontot ser bara sina egna rader, så två användare kan se olika senaste aktivitet. Det är avsiktligt.

### 7. Rutans form och länkar

Rutan har fyra delar i den här ordningen: rubriken (ikon, namn, kategori när den finns, statusen när den är `overdue`), uppgifterna, fälten och en rad med antal och aktivitet. En del utan innehåll ritas inte, och inga platshållare visas.

Länkarna:

| Klick | Mål |
|---|---|
| Namnet, *Open item* | itemets sida |
| Uppgifterna | `?tab=schedules` |
| Bilagorna | `?tab=attachments` |
| Kostnaderna | `?tab=costs` |
| Aktiviteten | `?tab=history`, när rutan visar en händelse ur loggen; reservdatumet `updated_at` är ingen länk |
| *Centre here* | nodens befintliga adress, alltså samma som ett klick på noden i dag |

Rutan är ingen redigeringsyta. Den har inga knappar som ändrar något.

### 8. En komponent på alla tre nivåerna

`ItemPreview.vue` ritar innehållet och vet inte var den visas. `useItemPreview` sköter hämtning, cache och avbrott. Varje karta har en ruta: `ItemGraph.vue` (*Neighbourhood* och *Whole container*) och `ItemMap.vue` (*Focus*) äger var sin, och korten i `ItemMapNode.vue` meddelar bara hovring och fokus.

Korten i *Focus* ändras inte. Mer information direkt i kortet hade krävt antingen att kartans data växer eller ett anrop per kort, och det minsta kortet ([[ADR-0072 Kartan fyller bredden]]) rymmer inte mer. Kortet öppnar samma förhandsvisning.

Den nuvarande etiketten vid hovring i SVG:n, namnet och statusen, ersätts av rutan.

### 9. Laddningen

Kartan får inte kännas trög när man drar musen över den.

- **Vänta innan något händer.** Med mus skickas varken ruta eller anrop förrän pekaren stått stilla på noden i 150 ms. Tangentbordsfokus och tryck hämtar direkt.
- **Rutan är aldrig tom.** Ikonen, namnet och statusen finns i kartans data och visas genast. Resten tonar in, och fram till dess står diskreta skelettrader.
- **Ett anrop i taget.** Ett nytt anrop avbryter det förra med `AbortController`. Ett sent svar för en nod man lämnat ritas aldrig.
- **Cache per item så länge sidan lever.** En nod man återvänder till visas direkt. Cachen töms vid varje Inertia-navigering.
- **Rutan stänger inte direkt.** Den väntar 250 ms innan den stänger, och det finns en osynlig brygga mellan noden och rutan, så att pekaren kan gå in i rutan.
- **Fel stör inte.** Ett misslyckat anrop, också 429, ger en kort rad i rutan. Ingen notis och ingen omladdning.
- Rutan placeras efter nodens skärmposition och hålls inom fönstret.

### 10. Pekskärm: ett bottenark

Var rutan visas avgörs av pekaren och inte av skärmbredden (`pointerType`, och `(hover: hover)` för att avgöra om hovring finns).

- **Ett tryck på en nod öppnar ett bottenark** med samma innehåll. *Open item* är huvudåtgärden och *Centre here* den andra.
- Arket stängs om man drar ned det, trycker utanför eller trycker *Close*.
- Ett tryck centrerar alltså inte längre kartan direkt på pekskärm, och ändrar därmed [[ADR-0059 Kartan med en mitt]] § 2 för pekskärm. *Centre here* gör det i stället, så ingen förmåga går förlorad. Modellen där första trycket visar och andra trycket navigerar valdes bort.
- En panorering som slutar på en nod öppnar inte arket.
- Ögat i *Focus*-kortet öppnar itemet direkt, som i dag.
- **Med mus ändras ingenting.** Ett klick gör det det gör i dag, och rutan kommer bara vid hovring.

Grafnivåerna finns från `md:` ([[ADR-0082 Kartan är relationernas yta]] § 7), så bottenarket gäller där surfplattor och i *Focus* på mobil.

### 11. Tangentbord

Befintlig navigering och webbläsarens standardbeteenden bevaras. Tab går mellan noderna och Enter följer nodens länk som i dag. Piltangenterna, `+`, `-` och `0` i grafnivåerna rörs inte.

- När en nod får fokus visas rutan, utan att ta fokus.
- **Shift+F10, och Menu-tangenten där den finns, öppnar rutans interaktiva läge.** Noden bär `aria-keyshortcuts="Shift+F10"`. Shift+Enter valdes bort: på en länk öppnar den ett nytt fönster i alla stora webbläsare.
- I läget är rutan en icke-modal dialog (`role="dialog"`, utan `aria-modal`). Fokus flyttas till den första åtgärden. Tab och Shift+Tab går mellan rutans länkar och stannar i rutan, och Enter följer länken. *Open item* och *Centre here* finns också här.
- Escape lämnar läget och för tillbaka fokus till noden.

### 12. Escape stänger det översta lagret

Ett tryck på Escape stänger ett lager, i den här ordningen:

1. det interaktiva läget
2. bottenarket
3. rutan som visas vid hovring eller fokus
4. helskärmen ([[ADR-0111 Kartan i helskärm]])

Fokus återställs vid varje steg: till noden efter 1–3 och till helskärmens knapp efter 4. Att rutan vid hovring stängs av Escape krävs av WCAG 1.4.13.

### 13. Skärmläsare

- Nodens `aria-label` behålls som den är, med namnet och statusen.
- När rutan har laddats för den nod som har fokus läses **en** kort mening upp i en `aria-live="polite"`-region, till exempel *2 overdue tasks, 1 today, in this item and below.* Meningen skrivs inte om fokus redan har lämnat noden.
- Live-regionen meddelar en nod högst en gång per fokus. När det interaktiva läget öppnas töms regionen, och inget skrivs dit medan läget är öppet.
- Dialogen har `aria-labelledby` på itemets namn och ingen `aria-describedby`, så sammanfattningen läses inte upp en gång till. Resten läser användaren själv.
- **Laddning:** rutan har `aria-busy="true"` medan den hämtar, och skelettraderna är `aria-hidden`. *Loading preview…* läses upp bara om hämtningen tar mer än en sekund.
- **Fel:** *Preview could not be loaded* står i rutan och läses upp av live-regionen, men inte för en nod som redan har lämnats.
- Öppnas läget innan datan har kommit, öppnas dialogen med `aria-busy`. När datan kommer läses *Preview loaded* upp en gång, men inte sammanfattningen.

## Medvetet utanför

- Ett eget statusvärde för *Due soon* eller *On track*.
- En inställning för vilka fält rutan visar.
- Antalet relaterade items. Kartan visar dem redan.
- Redigering i rutan.
- Mer information direkt i *Focus*-korten.
- En egen händelsetabell för aktiviteten.

## Motivering

En förhandsvisning tittar man på för ett item i taget. Att räkna allt för alla noder i förväg hade gjort kartans fråga dyrare för en nytta som bara gäller en nod. Ett anrop per item med ett fast antal frågor kostar lika mycket för en container med tio items som för en med femhundra.

Varje del hämtas ur samma kod som itemets sida använder. Statusen, uppgiftsgrupperna, kostnaderna och loggens läsregel får därför samma svar i rutan som på sidan, och rutan har ingen egen regel som kan glida isär från den.

## Konsekvenser

- [[ADR-0059 Kartan med en mitt]] § 2 får ett tillägg om pekskärm.
- [[ADR-0083 Grannskapet är itemets släkt]] § 6 och [[ADR-0084 Hela containern med itemets ikon]] § 2: etiketten vid hovring ersätts av rutan.
- [[ADR-0083 Grannskapet är itemets släkt]] § Konsekvenser: den pausade rutan är löst.
- [[ADR-0061 Kartans kort och kanter]] § 4 gäller oförändrad. Korten visar inte mer.
- Issue 574, 576 och 577 i [[M115 Kartans förhandsvisning och helskärm]].

## Alternativ som valts bort

- **Förhandsvisningen i kartans data.** Den gör varje kartfråga dyrare och skickar data för noder ingen tittar på.
- **Fyra statuslägen (*Attention needed*, *Due soon*, *On track*, *No tasks*).** De hade blivit en andra statusmodell bredvid `ItemStatus`, och *On track* påstår något systemet inte vet.
- **Första trycket visar, andra trycket navigerar.** Det är svårt att förutse vad ett tryck gör.
- **Shift+Enter för det interaktiva läget.** Den öppnar redan länken i ett nytt fönster.
- **Bilagor räknade över underträdet.** Talet hade inte stämt med flikens räknare som länken leder till.
