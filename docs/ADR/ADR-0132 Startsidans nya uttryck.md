# ADR-0132 Startsidans nya uttryck

**Status:** Antagen 2026-12-22 · Ändrar [[ADR-0119 Startsidan och prissidan]] på de punkter som står under Beslut, och lägger ett andra typsnitt till [[ADR-0057 Ikoner och typsnitt]] § 4 · Uttrycket på /pricing ändrat av [[ADR-0136 De öppna sidornas uttryck]] · [[ADR-index]]

## Kontext

Startsidan är komplett men känns som en välskött mall (Tony 2026-12-22). En genomgång visade varför:

- `font-serif` är aldrig definierad, så rubrikerna får det typsnitt som råkar finnas på besökarens dator.
- Ytorna är blåvita, medan [[Landningssida]] § 4 säger varm, neutral bas och skogsgrönt.
- Hjälten har en platshållare.
- *Everything connected* visar sju separata rutor, och relationerna sist.
- Avsnitten har samma komposition och samma tyngd, så inget känns viktigast.

Tony godkände riktningen i en klickbar skiss samma dag. Skissen är förlagan för bygget: `docs/Design/startsida-skiss.html`.

## Beslut

Tonys beslut 2026-12-22, efter skissen. Mått och tekniska val är utformade av Claude.

### 1. Typsnitt och färger

Rubrikerna är Newsreader (SIL OFL 1.1), från vår egen server. Startsidan har skogsgrönt, varmvitt och gult, det sista från bilen på bilden. Färgerna gäller bara startsidan och binds om under `.landing-page`. Appen och `/pricing` ändras inte.

### 2. Hjälten är en karta

Kartan visar olika sorters saker och går att klicka i. Den vandrar själv tills besökaren tar över. **Inget enskilt motiv bär hjälten**: Mimers är mer än ett verktyg för hus. Brödtexten tas bort, eftersom H2 och kartan säger samma sak.

### 3. What matters to you

Sex höga foton där det valda breder ut sig, med dagens texter och bevis på en öppen yta under. **Vehicles är vald från start**, inte Home. **Filmerna under *Something else* tas bort**, och förslagen är text. Det ersätter ADR-0119 § Tillägg 2026-12-17 punkt 1 (bara förvalet) och § Tillägg 2026-12-18. Vill vi ha film senare blir det en ny issue.

### 4. Påminnelserna är ett år

En linje från januari till december, där varje uppgift bär bilden av sin sak. Skärmbilden och korten tas bort. De sa emot varandra om samma uppgift. Det ersätter ADR-0119 § Tillägg 2026-12-13 och § Tillägg 2026-12-16 (2) punkt 7.

### 5. Everything connected har bilen i mitten

Ytan är gul. Sex delar runt bilen öppnar skärmbilden större, och relaterade saker hänger runt om. Det ersätter ADR-0119 § Tillägg 2026-12-16 (2) punkt 6 och § Tillägg 2026-12-16 (3). I dialogen går det nu att byta del.

**Bilen heter Volvo V60 men bilden är en annan bil. Det är medvetet**, och en rad på sidan säger det med glimten i ögat.

### 6. Ägarbytet är en obruten historia

Båtens historia ritas som en linje som fortsätter hos den nya ägaren. Det ersätter kortet i ADR-0119 § Tillägg 2026-12-16 (2) punkt 9. Kroken och fotnoten är oförändrade. Versionshistorik och agentregler följer inte med och nämns inte. Raden *The full history* under Vehicles står kvar: den gäller sakens service, reparationer och ägare, som följer med.

### 7. Delning, AI och förtroende är ett avsnitt

Assistenten är ännu ett namn i listan över vem som har åtkomst. Det förklarar behörigheten och håller AI:n mindre än grundfunktionerna. Sidan får åtta avsnitt, och ägarbytet står före delningen.

### 8. Priserna, avslutet och sidfoten

Samma innehåll i det nya uttrycket. Belopp och gränser kommer ur `plan` som förut.

### 9. Delningsbild och beskrivning

Startsidan får beskrivning, kanonisk adress och en delningsbild som visar kartan.

## Konsekvenser

- Ett typsnitt till laddas på startsidan, cirka 130 kB. Appens sidor använder det inte och hämtar det därför inte.
- Kartan ritas i webbläsaren och står still utanför skärmen, i en dold flik och med reducerad rörelse.
- *From real life* (issue 696) ligger kvar som egen issue och behöver anpassas till det nya uttrycket innan den byggs.

## Alternativ

**Ett stort foto av ett hus i hjälten.** Ger en stark bild men gör Mimers till ett husverktyg. Valdes bort av Tony.

**En inspelad film av kartan**, som på thebrain.com. Enklare att bygga, men går inte att klicka i och blir gammal när gränssnittet ändras.

**En knapp som flyttar uppgifterna till den nya ägaren.** Prövades i skissen och kändes krystad.

Byggs som issue 823–831 i [[M183 Startsidans nya uttryck]].
