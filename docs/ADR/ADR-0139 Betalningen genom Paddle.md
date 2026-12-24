# ADR-0139 Betalningen genom Paddle

**Status:** Antagen 2026-12-24 · Ersätter [[ADR-0014 Prismodell]] § Tillägg 2026-11-25 punkt 1 för staging · Bygger på [[ADR-0086 Pro, Pro+ och grundarpris]], [[ADR-0119 Startsidan och prissidan]] § 5, [[ADR-0137 Vägen in]] och [[ADR-0138 Vilande containrar]] · [[ADR-index]]

## Kontext

Pro och Pro+ går inte att köpa. ADR-0014 lät allt som gäller betalning vänta på avtalet med Paddle. Avtalet är inte klart, men Paddles sandlåda går att använda utan avtal och utan godkänd domän.

De publicerade texterna lovar redan saker som ingen kod håller: ett mejl minst en månad före varje förnyelse, uppsägning när som helst, och att en återbetalning avslutar abonnemanget.

Det Tony beslutat står under *Beslut*. Resten står under *Utformat av Claude*.

## Beslut

1. **Staging och sandlådan byggs först** (Tony 2026-12-24). Riktiga köp väntar på avtalet och på Paddles granskning av domänen.
2. **Betalningen är avstängd i produktionen** tills Tony slår på den. En sandlåda kan aldrig användas där ([[ADR-0119 Startsidan och prissidan]] § 5).
3. **Köpet sker inifrån**, från plansidan, när kontot finns ([[ADR-0137 Vägen in]] § 1).
4. **Kort, kvitton och uppsägning sköts i Paddles kundportal** ([[ADR-0014 Prismodell]] § Tillägg 2026-11-25).
5. **Kampanjer lägger Tony upp i Paddle**, med rabatter och koder.

## Utformat av Claude

### Köpet

- **Servern skapar köpet, inte webbläsaren.** Mimers skapar en transaktion hos Paddle med rätt pris, kund och konto, och webbläsaren öppnar bara kassan för den. Annars hade besökaren kunnat byta pris eller konto.
- **Bara köp som Mimers själv har startat ger en plan.** Varje transaktion sparas i `paddle_checkout`. Paddle-kontot kan ha andra produkter, och deras händelser ignoreras.
- **Kunden hos Paddle skapas med användarens bekräftade e-postadress**, och adressen går inte att byta i kassan. Portalen visar allt som hör till en kund. Kunde man skriva någon annans adress skulle man få se dennes köp.
- **Grundarpriset avgörs av servern.** Det ges till och med datumet i `PADDLE_FOUNDER_UNTIL`, och därefter till den vars abonnemang med grundarpris tog slut för mindre än tre månader sedan.

### Sanningen om abonnemanget

- **En händelse från Paddle är en signal, inte ett facit.** Händelser kan komma i fel ordning och flera gånger. Mimers hämtar därför abonnemanget från Paddle och skriver det svaret. Samma kod kör en avstämning varje natt.
- **Statusen översätts på ett ställe.**

| Hos Paddle | I `subscription.status` | Följd |
|---|---|---|
| `active`, `trialing` | `active` | Planen gäller perioden ut |
| `past_due` | `past_due` | Planen gäller medan Paddle försöker igen, i 30 dagar |
| `canceled`, `paused` | `cancelled` | Kontot går till Free |

- **En förnyelse får dröja.** Ett betalt abonnemang som inte är uppsagt bär sin plan i tre dagar efter periodens slut. Utan det skulle varje sen händelse göra containrar vilande och avsluta familjer.
- **Skrivskyddet kommer bara när utrymmet inte räcker.** Ett konto som går till Free och ryms där förblir öppet. Ligger det över startar nedgraderingen med `over_quota`, som villkoren säger. Det gäller också när en period från en kod eller ett ägarbyte tar slut.

### Byten och avslut

- **Pro till Pro+ går direkt.** Kunden ser beloppet först, betalar mellanskillnaden och behåller sitt slags pris. Går betalningen inte igenom ändras inget.
- **Pro+ till Pro byggs inte nu.** Kunden säger upp i portalen och köper Pro när perioden är slut. Grundarpriset finns kvar i tre månader.
- **Uppsägningar som Mimers gör går genom en kö i databasen**, `paddle_cancellation`. Raderas kontot, bekräftas ett dödsfall eller betalas pengarna tillbaka ska dragningarna upphöra även om Paddle är nere just då.
- **En full återbetalning eller en bestridd betalning av den pågående perioden avslutar abonnemanget direkt.** En delvis återbetalning ändrar inget.

### Uppgifterna

- **Mimers sparar id:n, status och datum.** Inga kort, adresser eller kvitton, och aldrig innehållet i en händelse.
- **Paddle får e-postadressen och kontots ulid**, och först när användaren klickar på köp.

## Konsekvenser

- Villkorens löfte om ett mejl före förnyelsen byggs.
- `?plan=` på länkarna till registreringen tas bort. Den har aldrig betytt något, och köpet sker inifrån.
- Innan produktionen slås på behövs: avtalet, domängranskningen, produkter och priser i det riktiga Paddle-kontot, nycklarna på servern och en genomgång av köpet på staging.

## Alternativ

**Laravel Cashier för Paddle.** Valdes bort: paketet har egna tabeller och ett eget abonnemangsbegrepp bredvid `subscription`, som redan bär koder, bonusar och interna planer. Mimers behöver ett tiotal anrop.

**Lita på innehållet i händelserna.** Valdes bort: ordningen är inte garanterad, och en gammal händelse hade kunnat skriva över en ny.

**Öppna kassan direkt med ett pris-id i webbläsaren.** Valdes bort: priset och kontot går då att ändra av den som köper.
