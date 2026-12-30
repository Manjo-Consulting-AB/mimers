# ADR-0141 Priser i kronor och dollar

**Status:** Antagen 2026-12-29 · Ändrar [[ADR-0133 Svenska som andra språk]] § Tillägg 2026-12-26 punkt 8 · Bygger på [[ADR-0086 Pro, Pro+ och grundarpris]], [[ADR-0119 Startsidan och prissidan]] och [[ADR-0139 Betalningen genom Paddle]] · [[ADR-index]]

## Kontext

Priserna finns bara i euro. Köpare i Sverige och USA ska se och betala i sin egen valuta.

Upplägget är provat i Paddles sandlåda 2026-12-29:

- Ett pris kan ha ett eget belopp per land. Skapas transaktionen utan valuta byter Paddle till landets belopp när adressen blir känd.
- Anges valutan när transaktionen skapas låses den, och Paddle räknar om beloppet efter dagskursen. En svensk köpare fick då 26,64 € i stället för 299 kr.
- Med en svensk adress är rabatten i svaret från Paddle utan moms, men totalsumman med moms.

Det Tony beslutat står under *Beslut*. Resten står under *Utformat av Claude*.

## Beslut

Tony 2026-12-29.

1. **Beloppen är fasta** och räknas inte om efter kursen.

| Per år | Euro | Kronor | Dollar |
|---|---|---|---|
| Pro, grundarpris | 29 € | 299 kr | 29 $ |
| Pro, ordinarie | 39 € | 399 kr | 39 $ |
| Pro+, grundarpris | 49 € | 499 kr | 49 $ |
| Pro+, ordinarie | 69 € | 699 kr | 69 $ |

2. **Kronor gäller köpare i Sverige och dollar köpare i USA.** Alla andra betalar i euro.

## Utformat av Claude

1. **Landet avgör, inte språket.** Paddle bestämmer valutan i kassan efter köparens adress. En svensk som läser på engelska betalar i kronor.
2. **Mimers anger aldrig valutan i ett köp.** Annars räknar Paddle om beloppet efter kursen.
3. **Skatten ingår i alla tre valutorna.** Kunden betalar det belopp som visas, också i USA.
4. **Sidorna gissar valutan ur webbläsarens tidszon.** Svensk tidszon ger kronor, amerikansk ger dollar och allt annat euro. Gissningen görs i webbläsaren. Besökarens IP-adress slås inte upp och skickas inte till någon, och valet sparas inte.
5. **Besökaren kan byta valuta på sidan**, och en rad säger att landet avgör. Valet påverkar bara vad som visas.
6. **Beloppen bor i `plan_price`**, en rad per plan och valuta. Eurobeloppet står kvar på planraden. Samma belopp står i Paddle, och `paddle:check` jämför dem.
7. **Ett abonnemang behåller sin valuta.** Den sparas i `subscription.price_currency`, så att plansidan och mejlet före förnyelsen visar rätt belopp.

## Konsekvenser

- Beloppen läggs in i Paddle när koden är ute i samma miljö, först i sandlådan och sedan i det riktiga kontot. Tills dess är `paddle:check` röd. Därefter provas ett köp från Sverige och ett från USA på staging, innan produktionen.
- En ny valuta kräver rader i `plan_price`, ett land i `PriceCurrency` och ett belopp i Paddle.
- En rabatt på ett fast belopp nekas av Paddle när köpet är i en annan valuta. En kampanjrabatt läggs därför upp i procent, se [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-30.
- Beloppen i en löpande prenumeration ändras inte ([[ADR-0086 Pro, Pro+ och grundarpris]] § 5).

## Alternativ

**Låta Paddle räkna om euro automatiskt.** Valdes bort: beloppen blir ojämna och ändras med kursen.

**Valutan efter språket.** Valdes bort: språket säger inte var kunden betalar, och sidan hade oftare visat fel belopp.

**Slå upp landet ur IP-adressen.** Valdes bort: det kräver en databas att underhålla eller att varje besökares adress skickas till Paddle.

**Webbläsarens språk.** Valdes bort: många utanför USA har amerikansk engelska i sin webbläsare.

## Tillägg 2026-12-30, valutan på plansidan

Tony 2026-12-30: valutan går inte att välja på plansidan. Besökaren skulle leta efter det lägsta priset, och Paddle bestämmer ändå valutan vid köpet.

Plansidan frågar därför Paddle (`Paddle.PricePreview`) vilken valuta som gäller, och visar bara den. Paddle utgår från IP-adressen, som alltså skickas dit när någon som kan köpa öppnar plansidan. Det står i integritetspolicyn. Svarar inte Paddle används tidszonen.

Tillägget ersätter punkt 4 och 5 under *Utformat av Claude* för plansidan. Startsidan och prissidan följer dem som förut: där går valutan att byta, och ingen IP-adress skickas.

## Tillägg 2026-12-30 (2), valutan på startsidan och prissidan

Tony 2026-12-30: valutan går inte att välja på startsidan och prissidan heller. Skälet är detsamma som på plansidan. Knapparna ser ut som ett val, men landet avgör vad kunden betalar.

De två sidorna visar valutan som tidszonen pekar ut, och raden om landet står kvar. Paddle frågas inte om valutan där, så ingen IP-adress skickas. Den som har en tidszon från ett annat land kan se fel valuta på de öppna sidorna, men rätt valuta på plansidan före köpet.

Tillägget ersätter punkt 5 under *Utformat av Claude* och den sista meningen i tillägget ovan om att valutan går att byta.
