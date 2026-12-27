# ADR-0136 De öppna sidornas uttryck

**Status:** Antagen 2026-12-23 · Bygger på [[ADR-0132 Startsidans nya uttryck]] och ändrar dess § 1 för `/pricing` · Tillägg 2026-12-27: 404-sidan · Tillägg 2026-12-27: 404-sidan för objekt · Tillägg 2026-12-27: 404-sidan för containrar · [[ADR-index]]

## Kontext

Startsidan har fått ett nytt uttryck, men sidorna bakom dess sidfot har kvar appens skal. En gäst möter en tom mörkblå sidopanel, blå knappar och ingen väg vidare till priser eller registrering. Raderna är omkring 120 tecken långa, villkoren saknar innehållsförteckning, sidfoten saknas på mobilen och tabellen på `/subprocessors` klipps.

Tony godkände riktningen 2026-12-23. Tekniska val är utformade av Claude.

## Beslut

### 1. Gästen får startsidans skal

En gäst får startsidans meny och sidfot på informationssidorna, prissidan, kontaktsidan, hjälpen, ändringsloggen och på de sidor ett mejl eller *Forgot your password?* leder till. En inloggad behåller appens skal på samma adresser. Valet görs på ett ställe, `resources/js/layouts/publicLayout.js`.

Felsidan behåller appens skal, eftersom den kan ritas utan uppgift om vem som är inloggad. Ändrat för 404 2026-12-27, se § Tillägg 2026-12-27. Inloggningen och registreringen har ett eget skal och ändras inte här.

### 2. Samma färger och rubriker

De öppna sidorna har startsidans skogsgrönt, varmvitt och gult och rubriker i Newsreader för en gäst. Rollerna binds om i CSS, så komponenterna behåller sina klasser. Gult är bara för den viktigaste knappen på sidan. I appens skal ser sidorna ut som appen.

### 3. Texten går att läsa

Textspalten är högst 68 tecken bred. En sida med minst åtta avsnitt får en innehållsförteckning. På en smal skärm blir en tabellrad ett kort där varje värde bär sin rubrik. De juridiska texterna ändras inte.

### 4. Startsidans flagga gäller också menyn

När startsidan är avstängd (`pricing.landing_enabled`) visar menyn och sidfoten inga länkar till priserna eller startsidans avsnitt, eftersom de adresserna då inte finns.

### 5. About börjar med båten

Sidan börjar med varför Mimers byggdes. Tony godkänner texten innan den byggs.

## Alternativ

**Ge också inloggade det publika skalet.** Valdes bort: den som läser hjälpen mitt i ett arbete ska ha kvar sin meny.

**Flytta de öppna sidorna till en egen webbplats.** Valdes bort: två platser att underhålla, och hjälpen länkas från appen.

Se [[M189 De öppna sidorna]].

## Tillägg 2026-12-27: 404-sidan

Tony bad 2026-12-27 om en 404-sida som följer den grafiska profilen och som också säljer produkten. Tekniken är utformad av Claude.

1. **En gäst får en säljande sida** i startsidans skal: skogsgrön yta, rubrik i Newsreader, den tomma kartan från [[ADR-0137 Vägen in]] § 5, en gul knapp till registreringen och länkar vidare. § 4 gäller också här: är startsidan avstängd visas inga länkar till den eller till priserna.
2. **En inloggad får en hjälpsam sida utan reklam** i appens skal, med en väg hem och en till hjälpen.
3. **Sidan avslöjar ingenting.** Texten är densamma vad som än saknas, och säger aldrig att något finns som läsaren saknar åtkomst till.
4. **Svaret har fortfarande koden 404**, så att sökmotorer inte indexerar sidan.
5. **403, 429 och 500 ser ut som förut.** Den som möter ett serverfel ska inte få reklam.

Skälet i § 1, att felsidan kan ritas utan uppgift om vem som är inloggad, gäller inte längre 404: uppgifterna delas innan sidan ritas.

## Tillägg 2026-12-27: 404-sidan för objekt

Tony bad 2026-12-27 om en egen 404-sida för ett objekt som inte kan hittas, till exempel genom ett gammalt bokmärke. Tekniken är utformad av Claude.

1. **Ligger objektet i papperskorgen** och får användaren återställa det, visar sidan objektets namn, när det togs bort och en knapp som återställer det. Villkoret är detsamma som för knappen i papperskorgen: `ItemPolicy::delete`, och att tiden i papperskorgen inte har gått ut.
2. **I alla andra fall är sidan densamma**: objektet är borta för gott, har aldrig funnits, eller är något användaren saknar åtkomst till eller inte får återställa. Texten säger att objektet inte finns längre eller att läsaren saknar åtkomst.
3. **Saknad åtkomst svarar 404 och inte 403** på objektets sida i webben. Annars kan någon prova adresser och se på koden vad som finns. `/api` är oförändrat.
4. **Vägen vidare** går till containern när användaren får se den, annars till dashboarden.
5. Punkt 1 är det enda undantaget från punkt 3 i *Tillägg 2026-12-27: 404-sidan*, och avslöjar inget: den som får återställa objektet ser det redan i papperskorgen.

## Tillägg 2026-12-27: 404-sidan för containrar

Tony bad 2026-12-27 om samma lösning för borttagna containrar som för objekt. Tekniken är utformad av Claude.

1. **Ligger containern i papperskorgen** och får användaren återställa den, visar sidan containerns namn, när den togs bort och en knapp som återställer den och öppnar den. Villkoret är detsamma som i papperskorgen: `ContainerPolicy::delete`, alltså ägarkontots medlemmar, och att tiden inte har gått ut.
2. **Samma sida visas på adressen till ett objekt i en borttagen container.** Objektet kommer tillbaka med containern.
3. **I alla andra fall är sidan densamma**, vad orsaken än är, också för den som containern var delad med.
4. **Saknad åtkomst svarar 404 och inte 403** på containerns sida i webben. Sidan för en låst medlem ([[ADR-0092 Tvåfaktor som krav för delade containrar]]) och `/api` är oförändrade.
5. **Containerns undersidor**, till exempel dokument och uppgifter, svarar som förut. De får den allmänna 404-sidan när containern är borttagen.
6. **Planens tak prövas inte** vid återställningen. En container för mycket vilar ([[ADR-0138 Vilande containrar]]).
