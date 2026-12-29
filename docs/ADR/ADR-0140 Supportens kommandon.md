# ADR-0140 Supportens kommandon

**Status:** Antagen 2026-12-29 · Bygger på [[ADR-0043 Tre loggar]], [[ADR-0092 Tvåfaktor som krav för delade containrar]], [[ADR-0105 Passkeys]] och [[ADR-0113 Supportens läsåtkomst]] · [[ADR-index]]

## Kontext

Registreringen öppnades 2026-12-29. Kommandona i terminalen täcker dödsbon, integritetsbegäranden och inbjudningskoder, men inte de vanliga frågorna: varför någon inte kommer in, inte får mejl eller har fel plan. Svaren har krävt frågor för hand mot databasen i produktionen.

## Beslut

Tony beslutade 2026-12-29 att tre kommandon byggs. Utformningen är Claudes.

1. **`support:show {email}` läser och ändrar inget.** Det visar kontots läge: adressen, inloggningen, planen, utrymmet och om adressen är spärrad för mejl. Det visar aldrig innehåll: inga namn på containrar, objekt, filer eller andra personer, bara antal.
2. **`support:release-email {email}` släpper en spärrad adress** hos Mimers. Mailguns egen spärrlista rensas för hand, eftersom appens nyckel hos Mailgun bara får skicka mejl. Kommandot säger det varje gång.
3. **`support:reset-two-factor {email}` stänger av tvåfaktorn** för den som tappat både appen och återställningskoderna. Alla inloggningar i webben avslutas, personen får ett mejl och säkerhetsloggen får en rad med handläggarens namn. Passkeys tas bara bort när det begärs.
4. **Identiteten styrks för hand innan `support:reset-two-factor` körs.** Kommandot kan inte pröva den, och dess varning säger det. Alla fyra stegen krävs:
   1. *Brevlådan.* Supporten skickar en engångskod till kontots adress, och personen svarar med den. Avsändaradressen räcker inte, eftersom den går att förfalska.
   2. *Kunskapen.* Personen svarar på något bara ägaren bör veta, till exempel ungefär när kontot skapades eller datum och belopp för den senaste betalningen. Supporten säger aldrig vilket svar som var fel.
   3. *Väntan.* Kontots adress får ett mejl om begäran, och supporten väntar 72 timmar. En invändning stoppar ärendet.
   4. *Nej.* Supporten säger nej om adressen eller lösenordet bytts de senaste 30 dagarna, eller om någon invänt.

   Legitimation begärs inte: Mimers har inget verifierat namn att jämföra den med. Den som också tappat sin brevlåda får nej.

## Konsekvenser

- Den som kan köra kommandon på servern kan ta bort någons tvåfaktor. Det kunde den redan genom databasen, men nu lämnar det ett spår och ett mejl.
- Den som tagit över någons brevlåda klarar steg 1 och kan dölja mejlet i steg 3. Då skyddar bara frågorna i steg 2 och spärren i steg 4.
- Personen behöver fortfarande sitt lösenord eller sin brevlåda för att logga in.
- Den som har tillgång till en container som kräver tvåfaktor når den inte förrän tvåfaktorn är på igen ([[ADR-0092 Tvåfaktor som krav för delade containrar]]).

## Alternativ

**En adminsida.** Valdes bort: den är en ny väg in att skydda, och ärendena är för få.

**Att logga in som kunden.** Valdes bort i [[ADR-0113 Supportens läsåtkomst]].

**En ny nyckel till Mailgun** som får ändra spärrlistan. Valdes bort: den hade gett appen rätt att ändra mer hos Mailgun än den behöver, för något som händer sällan.
