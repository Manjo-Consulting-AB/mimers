# ADR-0142 Menyn i terminalen

**Status:** Antagen 2026-12-30 · Bygger på [[ADR-0070 Subprocesser hos inleed]], [[ADR-0095 Integritetsbegäranden]], [[ADR-0112 Konto efter dödsfall]] och [[ADR-0140 Supportens kommandon]] · [[ADR-index]]

## Kontext

Personalens verktyg är kommandon som körs över ssh. De är många, och de flesta kräver en referens, en ULID och handläggarens namn, rätt skrivna varje gång. En adminsida har valts bort, eftersom den är en ny väg in att skydda.

## Beslut

Tony beslutade 2026-12-30 att kommandona samlas i en meny i terminalen. Utformningen är Claudes.

1. **`php artisan mimers` öppnar menyn.** Den styrs med tangentbordet och har avdelningarna Kund, Integritet, Dödsbon, Inbjudningskoder och Drift.
2. **Menyn är ett skal.** Den kör de kommandon som finns och skriver aldrig själv i databasen. Regler, spår och bekräftelser bor i kommandona, som går att köra direkt som förut.
3. **Handläggarens namn anges en gång** och skickas som `--by`. Det är en uppgift, inte en inloggning.
4. **Miljön syns** före varje huvudmeny, och produktionen i rött.
5. **Det som når alla användare står utanför:** `security:revoke-all`, `owners:notify` och `changelog:announce`. Det gör också `testkonto:skapa`. De skrivs för hand.
6. **`estate:delete` får en egen bekräftelse:** handläggaren skriver ärendets referens. Den gäller också utanför menyn. `estate:close` kräver samma bekräftelse när stängningen raderar kontot.
7. **Laravel Prompts får använda `proc_open`** för att styra terminalen med `stty`. Det är beslutet som [[ADR-0070 Subprocesser hos inleed]] § 2 kräver, och det gäller bara menyn. De delar av Prompts som läser terminalens färger används inte, eftersom de kräver `shell_exec`.

## Konsekvenser

- Ingen ny väg in: den som når menyn kan redan köra kommandona.
- Stängs `proc_open` hos inleed kan menyn sluta fungera. Kommandona gör det inte.
- Ett nytt kommando för `privacy:*` eller `estate:*` ska också läggas in i menyn. Ett prov faller annars.

## Alternativ

**En adminsida.** Valdes bort i [[ADR-0095 Integritetsbegäranden]] och [[ADR-0140 Supportens kommandon]].

**Ett helskärmsprogram med fönster och paneler.** Valdes bort: det kostar mer att bygga och underhålla utan att göra ärendena enklare.
