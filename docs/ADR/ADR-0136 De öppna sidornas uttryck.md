# ADR-0136 De öppna sidornas uttryck

**Status:** Antagen 2026-12-23 · Bygger på [[ADR-0132 Startsidans nya uttryck]] och ändrar dess § 1 för `/pricing` · [[ADR-index]]

## Kontext

Startsidan har fått ett nytt uttryck, men sidorna bakom dess sidfot har kvar appens skal. En gäst möter en tom mörkblå sidopanel, blå knappar och ingen väg vidare till priser eller registrering. Raderna är omkring 120 tecken långa, villkoren saknar innehållsförteckning, sidfoten saknas på mobilen och tabellen på `/subprocessors` klipps.

Tony godkände riktningen 2026-12-23. Tekniska val är utformade av Claude.

## Beslut

### 1. Gästen får startsidans skal

En gäst får startsidans meny och sidfot på informationssidorna, prissidan, kontaktsidan, hjälpen, ändringsloggen och på de sidor ett mejl eller *Forgot your password?* leder till. En inloggad behåller appens skal på samma adresser. Valet görs på ett ställe, `resources/js/layouts/publicLayout.js`.

Felsidan behåller appens skal, eftersom den kan ritas utan uppgift om vem som är inloggad. Inloggningen och registreringen har ett eget skal och ändras inte här.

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
