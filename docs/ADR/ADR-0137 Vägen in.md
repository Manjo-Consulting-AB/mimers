# ADR-0137 Vägen in

**Status:** Antagen 2026-12-23 · Ändrar [[ADR-0011 Autentisering]] på punkten om när webbens konton skapas · Ändrar [[ADR-0119 Startsidan och prissidan]] på punkten om planen i registreringen · Bygger på [[ADR-0132 Startsidans nya uttryck]] · [[ADR-index]]

## Kontext

*Get started for free* leder till en registrering som ser ut som en annan produkt, börjar om med nya argument och slutar på inloggningssidan med ett meddelande. Den som skrivit fel adress får ett konto som hen inte kan komma tillbaka till.

Tony beslutade vägen 2026-12-23. Tekniska val är utformade av Claude.

## Beslut

### 1. Alla börjar med Free

Registreringen har tre steg: konto, bekräftad adress, första containern. Den frågar inte efter plan eller kort. Köpet av Pro och Pro+ sker inifrån, när kontot finns. Det byggs i Paddle-milstolpen, som också avgör vad `?plan=` betyder.

### 2. Kontot skapas när adressen är bekräftad

Webbens registrering sparas i `pending_registration` i högst en timme. Först när adressen är bekräftad skapas användaren och kontot. Därför kan ingen webbregistrering ge ett konto på en felstavad adress. API:ets registrering ändras inte.

Mejlet har en knapp och en sexsiffrig kod som gör samma sak. Knappen är huvudvägen. Koden är till för den som läser mejlet på en annan enhet, och den fungerar bara i webbläsaren där registreringen började.

Knappens sida skriver ingenting när den öppnas, eftersom mejlfilter öppnar länkar. I webbläsaren där registreringen började fortsätter sidan av sig själv. I en annan webbläsare trycker man på en knapp. Bekräftelsen loggar in.

### 3. Svaret avslöjar inte vem som är kund

En adress som redan har ett konto ger samma sida och samma svar. Mejlet säger att kontot finns, och innehåller ingen kod.

### 4. Den första containern är sista steget

Användaren väljer en sorts sak och ger den ett namn. Finns en av Mimers mallar för sorten används den. Steget går att hoppa över. Den som kommer genom en inbjudan går till inbjudan i stället.

### 5. Samma uttryck som startsidan

Inloggningen och registreringen har startsidans färger och rubriker. Bredvid formuläret ligger startsidans karta, tom. När den första containern väljs fylls den första cirkeln.

### 6. Ingen inloggning med länk till en obekräftad adress

En adress som inte är bekräftad kan tillhöra någon annan. Den får därför ingen inloggningslänk, och svaret på sidan är detsamma som alltid. Det gäller äldre konton och konton som skapats genom API:et. De loggar in med lösenord och bekräftar adressen inifrån. Tony beslutade det 2026-12-24.

## Alternativ

**Välja plan och betala i registreringen.** Valdes bort: nästan ingen köper innan de provat, och det gör vägen längre för alla.

**Skapa kontot direkt och bekräfta senare.** Valdes bort: en felstavad adress låser ute användaren vid nästa inloggning, och den som äger adressen kan ta över kontot.

**Bara en länk i mejlet.** Valdes bort: den som läser mejlet i mobilen skulle fortsätta på fel enhet.
