# ADR-0128 Pro+ Familj

**Status:** Antagen 2026-12-19 · Bygger på [[ADR-0086 Pro, Pro+ och grundarpris]] och [[ADR-0009 Kvoter och livscykel]] · Ändrar inte regeln om en användare per konto i [[Konton och åtkomst]] § account · § 9 avgjord 2026-12-23 · Platsen i inställningarna ändrad av [[ADR-0135 Inställningarnas indelning]] · [[ADR-index]]

Tonys beslut 2026-12-19. Det som står som *utformat av Claude* har Tony inte godkänt punkt för punkt.

## Kontext

Pro och Pro+ skiljer sig i utrymme, versionstak, agentgränser och support ([[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-17). Det är en liten skillnad mot ett pris som är 30 € högre per år, se [[Tankar]] § Vad får någon att köpa Pro+?.

Tony vill ge Pro+ något som märks: att den som betalar kan låta familjen använda abonnemanget, som i 1Password Family. Ett gemensamt konto där allt delas prövades och valdes bort, se § Alternativ.

## Beslut

**1. Familjen delar abonnemang, inte konto.** Den som betalar för Pro+ kan bjuda in upp till fyra personer, och abonnemanget räcker då till fem. Varje person har sitt eget konto, och regeln om en användare per konto gäller oförändrad. Medlemskapet delar ingenting: inga containrar, inga items och ingen inbox. Den som vill dela en container gör det som vanligt, med en `container_access`.

**2. Familjen delar på de 50 GB.** Utrymmet är en gemensam pott för betalaren och medlemmarna, inte 50 GB per person. Allt annat i Pro+ gäller varje medlem som om hen betalade själv: versionstaket, agentgränserna, funktionerna och supporten.

**3. Betalaren kan sätta ett tak per medlem.** Taket begränsar hur mycket av potten medlemmen får använda. Utan tak gäller bara potten.

**4. Den som lämnar går till Free, enligt de regler som redan gäller.** Det gäller både den som lämnar själv och den som tas bort av betalaren. Ligger medlemmen över Free:s gränser följer nedgraderingen i [[Planer och kvoter]] § Nedgradering.

**5. Säger betalaren upp går hela familjen till Free.** Samma regler som i § 4, för varje medlem.

**6. En medlem med egen Pro eller Pro+ kan gå med direkt.** Den egna prenumerationen löper tills den går ut eller tills medlemmen säger upp den på vanligt sätt. Vi återbetalar inget och räknar inte om något. Under tiden gäller familjens plan, och medlemmens förbrukning räknas in i potten.

**7. Att betala för två abonnemang är användarens sak.** Produkten varnar inte för det och fångar det inte. En fråga i hjälpen förklarar hur det fungerar.

**8. Går potten eller medlemmens tak över gränsen när någon går med gäller den vanliga kvotregeln.** Ingenting raderas, men uppladdningar och skrivningar som växer nekas med `quota.storage_exceeded`.

**9. Pro+ och Familj är samma plan** (Tony 2026-12-23). Det finns inget eget familjepris. Den som har Pro+ kan bjuda in upp till fyra personer som delar på kvoten, och priset är detsamma med och utan familj, också grundarpriset ([[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-23).

## Utformat av Claude

**Datamodellen.** En familj är betalarens konto och de rader i `family_member` som pekar på det. Inbjudningarna står i `family_invitation`. Båda beskrivs i [[Planer och kvoter]] § family_member. Familjen hänger på betalarens **konto**, inte på `subscription`-raden, så att ett planbyte eller en förnyelse inte bryter den.

**Antalet är en plangräns.** `limits.family_members` är antalet personer som får bjudas in utöver betalaren: 4 för `pro_plus` och `pro_plus_founder`, 0 för alla andra planer. Medlemmar och obesvarade inbjudningar räknas tillsammans mot taket.

**Planen följer familjen.** `Account::currentPlan()` svarar med betalarens plan för en medlem, så länge betalarens egen plan har `family_members` över 0. Annars svarar den med medlemmens egen plan, som förut. Betalarens plan läses utan familjeregeln, så frågan kan inte gå i ring. Allt som redan läser `currentPlan()` följer därmed med: funktionerna, versionstaket och agentgränserna.

**Potten prövas mot summan.** Kvotprövningen för ett konto i en familj jämför summan av hela familjens `usage_counter` med planens `storage_bytes`. Den låser betalarens räknarrad först, så att samtidiga skrivningar i samma familj går i tur och ordning. Därefter prövas medlemmens eget tak mot medlemmens egen förbrukning. Ett överskridet tak nekas med `quota.family_cap_exceeded`, med taket och förbrukningen i `data`. Bytena belastar fortfarande det konto som skapade dem, via `billed_account_id`, så ingenting flyttas när någon går med eller lämnar.

**Ett konto är med i högst en familj.** Den som har egna medlemmar kan inte gå med i en annan familj, och en medlem kan inte bjuda in. Betalaren är ingen rad i `family_member`.

**Inbjudan går per mejl, som för betrodda kontakter.** Mottagaren loggar in eller registrerar sig och accepterar. Hen behöver en bekräftad e-postadress. En inbjudan gäller i 14 dagar.

**Betalaren ser förbrukningen, inte innehållet.** Betalaren ser varje medlems namn, e-postadress och använda byte, eftersom det behövs för att sätta ett tak. Inbjudan säger det. Ingenting annat i medlemmens konto syns för betalaren.

**Utträdet är en action.** Samma action används när en medlem lämnar, när betalaren tar bort någon, när familjen upphör och när ett konto raderas. Den tar bort raden, skriver `family.member_left` i säkerhetsloggen och skickar notisen `family.membership_ended` till medlemmen. Ligger medlemmen därefter över sin egen plans `storage_bytes` anropas `StartDowngrade` med `over_quota`.

**Familjen upphör med betalarens plan.** Ett nattligt jobb letar efter familjer vars betalare inte längre har `family_members` över 0, till exempel efter en uppsägning eller ett byte till Pro, och kör utträdet för varje medlem. Under betalarens frist med `past_due` bär prenumerationen sin plan, och familjen består.

**Livscykeln.** En medlem i en familj vars betalare har en aktiv prenumeration räknas som ett konto med aktiv prenumeration i [[Planer och kvoter]] § Kontolivscykel.

## Konsekvenser

- Pro+ får ett funktionsskäl utöver utrymmet.
- `plan.limits` får nyckeln `family_members`, och två nya tabeller tillkommer.
- Kvotprövningen blir en fråga om familjen, inte bara om kontot. Det gäller `Entitlements::assertStorageWithinLimit()` och `assertMetadataWithinLimit()`, kvotvarningarna och lagringsvyn.
- Prissidan och hjälpen beskriver familjen. Priset är Pro+-priset, se § 9.
- Betalflödet finns inte än. "Säger upp" betyder i dag att prenumerationen slutar bära sin plan, se [[Planer och kvoter]] § subscription.

## Alternativ

**Ett gemensamt konto där allt delas.** Tonys första tanke. Valdes bort: det bryter regeln om en användare per konto, och radering, dödsfall ([[ADR-0112 Konto efter dödsfall]]), ägarbyte och export bygger på den. Ett uppbrott, som en skilsmässa eller en tonåring som flyttar hemifrån, blir dessutom svårt att reda ut när allt ligger i ett konto. Med egna konton tar var och en med sig sitt.

**50 GB per person.** Valdes bort av Tony: potten ska delas.

**Återbetala eller räkna om en medlems egen prenumeration.** Valdes bort: det kräver logik mot Paddle som inte finns, och det enklaste är att låta den löpa ut.

Se [[M177 Pro+ Familj]].
