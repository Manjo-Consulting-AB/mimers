# ADR-0138 Vilande containrar

**Status:** Antagen 2026-12-24 · Utökar [[ADR-0009 Kvoter och livscykel]] · Bygger på [[ADR-0014 Prismodell]] och [[ADR-0081 All lagrad data räknas mot kvoten]] · [[ADR-index]]

## Kontext

Free har en container. Taket prövas bara när en container skapas eller tas emot. Ett konto som går från Pro till Free behåller därför alla sina containrar och kan arbeta i dem som förut, så länge innehållet ryms i utrymmet. Inget beslut säger att det ska vara så: ADR-0009 och ADR-0081 handlar om utrymme, inte om antal.

Tony beslutade reglerna 2026-12-24. Det som står under *Utformat av Claude* är tekniska val.

## Beslut

### 1. Inget raderas, men det som är över taket vilar

Har ett konto fler containrar än planen tillåter är en av dem aktiv och de andra vilande. En nedgradering raderar fortfarande aldrig en container. Uppgraderar kontot vaknar alla direkt.

### 2. Valet görs en gång

Ägaren väljer själv vilken container som är aktiv. Valet går inte att ändra så länge kontot är kvar på Free. Raderas den aktiva containern får ägaren välja igen, och återställs den sedan vilar den.

### 3. I en vilande container går det att läsa och ta bort, men inte att lägga till eller ändra

Dokument, objekt, uppgifter, kostnader och utlåningar går att radera, och hela containern också. Export fungerar. Ingen ska behöva betala för att få bort eller få ut sina egna uppgifter.

### 4. En vilande container är tyst

Den ger inga påminnelser, varken i appen, i mejl eller i kalenderflödet. En påminnelse som inte går att ändra eller stänga av är bara i vägen. Mejl om själva kontot, till exempel om säkerhet, betalning och radering, går ut som vanligt.

### 5. En vilande container syns inte i någon sammanställning

Innehållet saknas på dashboarden, i uppgiftslistan, i Finances, i dokumentöversikten, i historiken över alla containrar, bland favoriter och senast besökta, och i sökningen. Det gäller också containerns egna sammanställningar: fliken *Tasks*, fliken *Finances*, siffrorna på dess översikt och summorna för ett objekts underliggande objekt. Ett objekts egna uppgifter och kostnader syns på objektets sida. Containerns dokumentlista finns kvar, eftersom den behövs för att ta bort dokument.

Containern står kvar i listan över containrar med märket *Paused*. Den som vill se att bilen ska ha vinterdäck går till bilen och öppnar däcken. Sökningen säger hur många containrar som inte är med.

### 6. Ägarens plan avgör, för alla

En delad container vilar för alla som når den, även för den som själv har Pro.

### 7. Kunden får veta det

Ägaren och de som delar containern får ett meddelande när den börjar vila. Ägarens säger vilka containrar det gäller och vilka uppgifter som ligger närmast. När en tid med Pro från en kod eller ett ägarbyte tar slut går ett meddelande ut sju dagar innan.

### 8. Ingen flod när containern vaknar

Uppgifter som förföll under vilan visas som försenade. De ger inga meddelanden i efterhand.

## Utformat av Claude

- **Vilan räknas fram och lagras inte.** Planen löper ut med klockan utan att någon rad ändras ([[ADR-0055 Inbjudningskoder och stängd registrering]] § Konsekvenser). Regeln bor i `App\Support\Plan\DormantContainers` och formuleras bara där.
- **Ordet i koden är `dormant`, i gränssnittet *Paused* och på svenska *Vilande*.** `locked` är redan upptaget av tvåfaktorkravet ([[ADR-0092 Tvåfaktor som krav för delade containrar]]) och av dödsfall.
- **Innan valet är gjort är den äldsta containern aktiv.** *Senast använd* hade gått att styra genom att öppna en annan container, och då hade den aktiva gått att byta.
- **Valet står i `account.active_container_id`** och gäller bara så länge containern tillhör kontot och inte ligger i papperskorgen. Valet nollas också när planen inte längre har något tak, så att nästa nedgradering ger ett nytt val.
- **Återställning ur papperskorgen prövar inte taket.** En container för mycket vilar i så fall. Att neka hade gjort en radering av misstag slutgiltig.
- **Inboxen räknas inte och vilar aldrig** ([[ADR-0054 Inboxen]]).
- **Påminnelserna skapas utan leverans** medan containern vilar. Dedupe-nyckeln finns då redan när den vaknar, och § 8 följer av det.

## Konsekvenser

- Free-konton som redan har fler än en container får vilande containrar när koden rullas ut.
- Hjälpartikeln om nedgradering och texterna på plansidan skrivs om.
- Varningen före en uppsagd, betald prenumeration byggs i Paddle-milstolpen. Först där går en uppsägning att skilja från en förnyelse.
- Reglerna ska vara på plats innan köpet öppnas.

## Alternativ

**Låta alla containrar vara öppna.** Valdes bort: skillnaden mellan Free och Pro försvinner för den som en gång betalat.

**Radera eller tvinga fram radering av containrar.** Valdes bort: det bryter löftet i ADR-0009 och förstör skälet att komma tillbaka.

**Låta påminnelserna fortsätta.** Valdes bort: de går inte att stänga av i en skrivskyddad container.

**Byta aktiv container en gång i månaden.** Valdes bort: man roterar bara mellan dem.
