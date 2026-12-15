# ADR-0126 Översiktens fria rutnät

**Status:** Antagen 2026-12-15 · Ersätter [[ADR-0073 Översiktens ordning]] · Rör inte panelernas innehåll i [[ADR-0050 Desktopdesignen]] § 7 · [[ADR-index]]

Tonys beslut 2026-12-15, efter två skärmbilder av översikten med panelerna i olika ordning.

## Kontext

[[ADR-0073 Översiktens ordning]] lät personen välja ordning och bredd, `narrow` eller `wide`, i ett rutnät om tre kolumner med `grid-flow-dense`. Panelerna har ingen höjd av sig själva, så varje rad blir lika hög som sin högsta panel. Står *Recent activity* bredvid två korta paneler blir det ett stort hål under dem, och det går inte att flytta bort, bara flytta någon annanstans. En panel i en smal kolumn ritar dessutom sitt innehåll som i en bred: på skärmbilderna bryts uppgiftsraderna ord för ord, och *Upcoming tasks* blir över 1 000 px hög.

**Tonys fynd (2026-12-15):** panelerna går att flytta så att det inte blir stora tomrum, men översikten känns fortfarande extremt statisk.

ADR-0073 § 6 valde bort ett dragpaket, bland annat för att CI inte skannade beroenden. Sedan [[M51 Sårbarhetsskanning]] kör CI `npm audit`, och Dependabot bevakar paketen.

## Beslut

**1. Layouten är personens och gäller alla containrar.** Oförändrat från ADR-0073 § 1: en person har en layout, den gäller varje container hon öppnar och sparas på servern, inte i webbläsaren.

**2. Ett fritt rutnät från `lg:` (Tony 2026-12-15).** Varje panel har en plats och en storlek, `x`, `y`, `w` och `h`, i ett rutnät om **12 kolumner**. En rad är 24 px hög, och avståndet mellan panelerna är 24 px åt båda hållen. En panel som är `h` rader hög är alltså `24·h + 24·(h−1)` px. Personen väljer både bredd och höjd fritt inom panelens gränser (beslut 4) och lägger panelen var hon vill.

**3. Kompaktering alltid (Tony 2026-12-15).** Panelerna flyter uppåt tills de möter en annan panel eller rutnätets överkant. Ett hål ovanför en panel kan därför inte finnas kvar. Ordningen uppifrån och ned och sidan om varandra är personens, men det går inte att lämna tomrum med flit.

**4. Panelerna och deras förval (utformat av Claude).** Sex paneler, med en stabil nyckel var. *Recent images* blir en egen panel, `images`: i ett rutnät med fasta höjder går det inte längre att ha den under itemen i samma panel, som ADR-0073 § 3 bestämde.

| Nyckel | Panel | Förval `x, y, w, h` | Minst `w × h` |
|---|---|---|---|
| `tasks` | *Upcoming tasks* | 0, 0, 8, 8 | 4 × 5 |
| `activity` | *Recent activity* | 8, 0, 4, 11 | 3 × 5 |
| `costs` | *Costs* | 0, 8, 4, 6 | 3 × 5 |
| `details` | *Container details* | 4, 8, 4, 6 | 3 × 4 |
| `items` | *Items* | 0, 14, 8, 7 | 4 × 5 |
| `images` | *Recent images* | 8, 11, 4, 10 | 3 × 4 |

Största storleken är 12 × 20 för alla. Listan med nycklar, förval och minsta storlek står på ett ställe på servern, `App\Support\Frontend\OverviewPanels`.

**5. Under `lg:` staplas panelerna i läsordning (Tony 2026-12-15).** Utan rutnät ritas panelerna i en kolumn, sorterade på `y` och sedan `x`, med den höjd innehållet behöver. Det finns ingen egen mobillayout, och layouten går inte att ändra under `lg:`. Knappen *Customize overview* ritas inte där.

**6. En panel fyller sin ruta och anpassar sig efter den (utformat av Claude).** I rutnätet är panelens höjd fast. Kortet fyller rutan, och det som inte får plats visas inte:
- En lista visar så många hela rader som får plats och sedan en länk *+N more* till samma sida som *View all*. Det finns ingen rullist inuti en panel.
- Innehållet följer **panelens** bredd, inte skärmens, med container queries. En uppgiftsrad i en smal panel är en rad: cirkeln, titeln avkortad och datumet. Listväljaren, *Mark in progress*, etiketten och miniatyren ritas först när panelen är bred nog. *Items* har två kolumner först när panelen är bred nog.
- **Storleken avgör hur många rader som visas (Tony 2026-12-15).** Servern skickar upp till 20 rader per lista till översikten: uppgifter, items, händelser och bilder. En panel som är högst 20 rader hög rymmer inte fler. Panelen visar så många som får plats, och den som vill se fler gör panelen högre.
- Under `lg:`, där panelerna staplas utan fast höjd, visas lika många rader som före ADR-0126: 5 uppgifter, 6 items, 5 händelser och 5 bilder, och sedan *+N more*. Servern skickar de talen tillsammans med listorna, så att de bara står på ett ställe.

**7. Ändringar görs i ett redigeringsläge (Tony 2026-12-15).** *Customize overview* öppnar läget, som i ADR-0073 § 5. I läget:
- drar personen en panel i dess handtag, och de andra panelerna glider undan medan hon drar. En skugga visar var panelen hamnar.
- ändrar hon storlek i panelens nedre högra hörn.
- når hon samma sak med tangentbordet (beslut 8).

Läget har *Done* och *Reset to default*. Layouten sparas vid *Done*, inte vid varje flytt, och lämnas sidan utan *Done* sparas ingenting. Panelernas länkar och knappar går inte att använda i läget, så att ett drag aldrig blir ett klick.

**8. Tangentbordet (utformat av Claude).** Handtaget är en knapp. När den har fokus flyttar piltangenterna panelen och Skift med piltangenterna ändrar storleken:
- **Vänster och höger** flyttar en kolumn.
- **Upp** byter plats med närmaste panel ovanför som delar en kolumn med den, och **ned** med närmaste panel nedanför. Det är vad ett steg upp eller ned betyder när allt kompakteras.
- **Skift + vänster eller höger** gör panelen en kolumn smalare eller bredare, och **Skift + upp eller ned** en rad lägre eller högre, inom panelens gränser.

Efter varje steg läses panelens plats upp i en `aria-live`-yta: namn, kolumn, rad, bredd och höjd. Ett steg som inte ändrar något läses inte upp. Rörelsen följer samma regler som draget: panelerna som står i vägen trycks nedåt, och sedan kompakteras allt.

**9. Rörelse (utformat av Claude).** Panelerna glider till sin nya plats på 200 ms, både när de dras och när tangentbordet flyttar dem. Med `prefers-reduced-motion: reduce` byter de plats utan övergång.

**10. Rutnätet byggs med paketet `grid-layout-plus` (Tony 2026-12-15).** Paketet sköter drag, storleksändring, kollisioner och kompaktering, och det är byggt för Vue 3. Licensen är MIT, och det drar in `interactjs` och två små hjälppaket. Tangentbordet (beslut 8) och kompakteringen efter ett tangentsteg är vår egen kod, en ren funktion som kan provas i node, eftersom paketet inte exporterar sina hjälpfunktioner.

**11. Servern godtar bara en layout som går att rita.** Det enda som korsar förtroendegränsen är layouten personen sparar. Servern godtar den bara när den innehåller **varje** känd nyckel exakt en gång, varje värde är ett heltal, `x ≥ 0`, `x + w ≤ 12`, `0 ≤ y ≤ 200`, storleken ligger inom panelens gränser och inga två **synliga** paneler överlappar. En dold panel (beslut 15) behåller sin plats och storlek men prövas inte mot de andra. Allt annat avvisas som ett valideringsfel, och då skrivs ingenting. Servern kompakterar inte: klienten skickar en layout som redan är kompakterad. Raden hör alltid till den inloggade personen, och ingen rutt tar ett person-id.

**12. En ny panel läggs sist.** Har personen sparat en layout och en ny panel läggs till i listan senare, står den nya panelen längst ned, vid `x = 0` och under den lägsta panelen, med sin förvalda storlek. En nyckel som tagits bort ur listan hoppas över när layouten läses och raderas vid nästa sparning. Personer utan sparad layout får förvalet.

**13. Den gamla ordningen följer inte med.** En ordning sparad efter ADR-0073 översätts inte. Alla får förvalet i beslut 4 och kan ändra det därifrån. En lista med två bredder säger inget om höjder, så en översättning hade ändå varit en gissning.

**14. Bara webben.** Oförändrat från ADR-0073 § 9: layouten sparas och läses genom webbens rutter. API:et får ingen yta för den.

**15. En panel kan döljas (Tony 2026-12-15).** I redigeringsläget har varje panel en knapp *Hide*. Panelen försvinner från översikten, på alla bredder, och de andra panelerna flyter upp i hålet. Den raderas inte: raden står kvar med `hidden` och sin senaste plats och storlek. Under rutnätet står *Hidden panels*, med en knapp *Add* per dold panel. *Add* lägger tillbaka panelen längst ned, vid `x = 0`, med den storlek den hade. *Reset to default* visar alla paneler igen. Är alla paneler dolda visar översikten ett tomt läge (utformat av Claude): det säger att panelerna är dolda och att de visas igen med *Customize overview*, som finns från `lg:`. Det går att dölja alla, och ingen panel är spärrad.

## Motivering

Hålen kom av att höjden var radens och inte panelens. När varje panel har sin egen höjd och allt kompakteras uppåt finns det ingen rad som kan lämna ett hål.

Fri storlek gör bara nytta om innehållet följer storleken. Därför är beslut 6 lika mycket en del av lösningen som rutnätet: en panel som ritar samma rader oavsett bredd blir ett nytt hål åt andra hållet.

Ett paket för draget är rätt nu men inte i ADR-0073. Kollisioner, kompaktering, storleksändring och touch är betydligt mer kod än att flytta en post i en lista, och beroendet bevakas numera i CI.

## Konsekvenser

- Issue 733–739 i [[M163 Översiktens fria rutnät]].
- En ny tabell, `overview_tile`, i [[Konton och åtkomst]] § overview_tile, med en rad per panel och person. Raderna städas av `DeleteUser` och följer med i `CollectPersonData`. Raden står i [[Registerförteckning]].
- `overview_panel` läses inte längre efter issue 738. Tabellen raderas i en senare milstolpe, efter en release, enligt expand/contract. Fram till dess städar `DeleteUser` och `CollectPersonData` den som förut.
- `ContainerController::show()` skickar proppen `layout`, en lista med `{key, x, y, w, h, min_w, min_h}`. Gränserna kommer alltid ur listan på servern. Listorna på översikten hämtas med en egen gräns, `OVERVIEW_ROW_LIMIT = 20`, och proppen `stackLimits` bär de gamla talen för den staplade vyn. `ACTIVITY_LIMIT`, som itemsidan delar, ändras inte. Proppen `panels` och rutterna `/settings/overview-panels` tas bort i issue 738.
- Ett nytt npm-paket, `grid-layout-plus`.
- `UiCard` får ett läge där kortet fyller sin höjd. `TodoRow` får ett kompakt läge för översikten. Båda är tillägg som andra ytor inte märker.

## Alternativ

**Två fasta kolumner, 2/3 och 1/3.** Inga hål och lite kod, men bara två bredder. Valdes bort: Tony ville ha fri storlek och placering.

**Sektioner med kolumner, som i Notion.** Tre bredder och hål bara i slutet av en sektion. Valdes bort av samma skäl.

**Tre kolumner med fritt spann.** Ett kort som spänner två kolumner måste börja under den längsta av dem, så hålen kommer tillbaka. Det går att packa automatiskt, men då hamnar korten inte där personen lade dem.

**Radera en panel i stället för att dölja den.** Valdes bort enligt beslut 15: en dold panel kommer tillbaka med den storlek den hade.

**Fri placering utan kompaktering.** Valdes bort: hål blir då ett val, men ett som är lätt att göra av misstag.

**En egen mobillayout.** Valdes bort: personen hade fått ordna allt två gånger.

**Egen kod för hela rutnätet.** Valdes bort enligt motiveringen.

**Översätta den gamla ordningen.** Valdes bort enligt beslut 13.
