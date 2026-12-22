---
id: what-happens-to-an-account-when-its-owner-dies
title: "Vad händer med ett konto när ägaren dör?"
type: guide
category: account-and-security
description: Vad en betrodd kontakt kan göra, hur du anmäler ett dödsfall och vilka handlingar vi godtar från dödsboet.
updated: "2026-12-22"
order: 60
keywords: [död, dödsfall, avliden, avlidit, dött, gått bort, dödsbo, dödsboet, efterlevande, anhörig, anhöriga, arv, arvinge, arvskifte, bouppteckning, dödsfallsintyg]
related: [how-do-i-name-a-trusted-contact]
---
När ägaren till ett Mimers-konto dör låses kontot för dem som finns kvar. Ingen loggar in som den avlidne, och vi lämnar aldrig ut någons inloggningsuppgifter. Det finns två vägar framåt: en **betrodd kontakt** som ägaren har utsett i förväg, eller ett **dödsboärende** som vår personal hanterar tillsammans med dödsboet.

## Den betrodda kontakten

En betrodd kontakt är någon som ägaren utsåg under **Inställningar → Säkerhet** medan hen levde. Kontakten begär åtkomst från sina egna inställningar. Om ägaren inte har använt kontot under väntetiden börjar begäran gälla. Kontakten kan då ta över ägandet av containrarna, eller läsa dem, beroende på vad ägaren har valt.

Läsåtkomst varar bara så länge kontot finns. Ett ägarbyte går inte att ångra. Den betrodda kontakten får aldrig se ägarens lösenord, tvåfaktorskoder eller något annat som skulle göra det möjligt att logga in som ägaren.

Läs [Hur utser jag en betrodd kontakt?](help:how-do-i-name-a-trusted-contact) om hur ägaren ordnar det.

## Att anmäla ett dödsfall

Kontakta oss genom kontaktformuläret och välj kategorin **En kontoinnehavare har avlidit**. Skriv kontots e-postadress och vilken relation du har till den som har dött. Vår personal öppnar ett dödsboärende utifrån det meddelandet.

**Du behöver inga handlingar för att anmäla ett dödsfall.** Anmälan pausar borttagningen av kontot, så att ingenting går förlorat medan ärendet hanteras. Ägaren får veta att ett dödsfall har anmälts och kan avbryta anmälan.

Vi låser kontot först när anmälan är bekräftad: sessioner, API-token, passkeys och kalenderlänkar återkallas, abonnemanget avslutas utan någon ny debitering och notiserna till personen upphör. Medlemmar i delade containrar kan fortfarande läsa det de har åtkomst till, men de kan inte ändra något.

## Vad dödsboet kan begära

Dödsboet väljer ett eller flera av följande, för hela kontot eller för varje container:

1. En export av kontot.
2. Ett ägarbyte för valda containrar till ett namngivet Mimers-konto.
3. Att kontot tas bort.

Om ingenting görs tas det som finns kvar av kontot bort sex månader efter att dödsfallet har bekräftats. Medlemmar i delade containrar får besked tre månader innan. En betrodd kontakts begäran genomförs före det som dödsboet har valt, om inte dödsboet invänder innan begäran har genomförts.

## Handlingar som vi godtar

Vi tolkar inte arvsrätten. Vi bestämmer bara vilka handlingar vi godtar, och kraven är desamma i alla länder. Vad du behöver beror på vad du begär.

| Vad du begär | Vad du skickar |
|---|---|
| Pausa borttagningen (anmäla ett dödsfall) | Ingenting |
| Låsa kontot (bekräfta dödsfallet) | En offentlig handling om dödsfallet och din identitetshandling |
| Ta bort kontot i förtid | En offentlig handling om dödsfallet, och att du är nära anhörig eller företräder dödsboet |
| Export eller ägarbyte | En offentlig handling om dödsfallet **och** en handling som visar att du företräder dödsboet |

### Dödsfallet

En offentlig handling om dödsfallet, utfärdad av en myndighet i det land där dödsfallet registrerades. I Sverige ett dödsfallsintyg från Skatteverket.

### Behörigheten att företräda dödsboet

En handling som är **utfärdad eller bestyrkt av en domstol, en notarius publicus eller en myndighet** och som anger dig, eller den som har gett dig fullmakt, som företrädare för dödsboet eller som arvinge till innehållet i kontot.

Exempel:

- **Sverige:** en bouppteckning med fullmakt från alla dödsbodelägare, eller ett förordnande som boutredningsman eller testamentsexekutor.
- **EU (utom Danmark och Irland):** det **europeiska arvsintyget**. Nationella handlingar, till exempel det tyska *Erbschein* eller den franska *acte de notoriété*, godtas också.
- **Storbritannien:** *Grant of Probate* eller *Letters of Administration* i England och Wales, och *Confirmation* i Skottland.
- **USA:** *Letters Testamentary* eller *Letters of Administration* från en domstol. För små dödsbon räcker ofta ett *small estate affidavit*.

### Domstolsbeslutet – reservvägen i alla länder

Ett domstolsbeslut riktat till Mimers, som anger den avlidne, kontots e-postadress, mottagaren och vad Mimers ska göra. Vi godtar det i alla länder, och det är det vår personal hänvisar till när en handling är svår att bedöma.

### Din identitet

Du styrker din identitet med en giltig identitetshandling. Vi sparar ingen kopia av någon handling. I ärendet noteras bara typen av handling, landet, utfärdaren, datumet och vad handlingen visade.

## Praktiska detaljer

- **Språk.** Handlingar på engelska eller svenska godtas som de är. Andra språk behöver översättas.
- **Apostille.** Krävs bara när en handling ger anledning att tvivla på den, inte som regel.
- **Flera företrädare.** När en handling visar att flera personer förvaltar dödsboet tillsammans måste alla stå bakom begäran. En av dem kan anmäla dödsfallet eller invända mot att något genomförs, men kan inte ensam få något utlämnat eller överfört. Om ni är oense tar vi inte ställning, och ärendet väntar medan kontot är skyddat.
