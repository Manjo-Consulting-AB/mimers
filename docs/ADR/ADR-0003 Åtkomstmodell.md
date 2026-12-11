# ADR-0003 Åtkomstmodell

**Status:** Antagen 2026-08-03 · Tillägg 2026-12-11: slutdatum på varje delning · [[ADR-index]]

## Kontext

Fyra sorters relationer till en container förekommer i verkligheten:

- Sambon eller delägaren som ska kunna läsa och skriva permanent.
- **Servicevarvet** som lägger in vad de gjort under vintern, år efter år.
- **Nybyggnadsvarvet och mäklaren** som skapar pärmen och lämnar över den.
- **Charterkunden** som ska komma åt manualerna för sin båt under sin vecka.

Den svåra frågan är vem som äger containern i varvsfallet.

## Beslut

Ägaren är **båtägaren**, aldrig varvet. Varvet får en **delegerad åtkomst**.

Fyra åtkomstformer utöver ägarskap, alla i `container_access`:

| Form | Mottagare | Kännetecken |
|---|---|---|
| `member` | användare | Permanent, R eller RW |
| `managed` | **konto** | Servicerelation. Revokerbar, loggad, poster tillskrivs organisationen |
| `guest` | användare | Tidsbegränsad, självdör via `expires_at` |
| (ägare) | konto | Se [[ADR-0002 Konto äger container]] |

Delning med någon som saknar konto sker via inbjudan som ligger `pending` tills den accepteras, avvisas eller löper ut. Mottagaren måste skapa konto och verifiera sin e-post.

## Motivering

Ägde varvet pärmen vore kundens hela båthistorik gisslan i relationen — byter hon varv förlorar hon sina papper. Det gör konsumentprodukten otrovärdig, och konsumenterna är volymen. Varvet skulle förstås gärna se inlåsningen, men det är inte en produkt som ska säljas.

`managed` skiljer sig från vanlig delning på fyra sätt som alla har praktiska skäl: ägaren ser den listad och kan återkalla med ett klick, den loggas, poster tillskrivs organisationen så att de överlever personalomsättning, och bytena belastar varvets kvot.

Att inbjudna måste ha konto är avsiktligt — alla som läser något i systemet ska vara identifierade.

## Konsekvenser

- Varvet kan **skapa** en container åt en kund utan konto och sedan skjuta över ägandet, med kvarhållen åtkomst. Samma flöde som mäklarens överlämning.
- Uppladdningar räknas mot uppladdande konto, inte ägaren. Annars fyller varvet sin kunds gratiskvot. Se [[Planer och kvoter]]. **Regeln hindrar också ett varv från att driva sin verksamhet på gratiskonton — ändra den inte utan att läsa [[ADR-0017 Missbruksvektorer]].**
- När varvsrelationen upphör erbjuds ägaren att ta över filerna — vilket råkar vara en utmärkt konverteringspunkt.
- Charterbolag behöver åtkomst kopplad till **roller**, inte personer, eftersom besättning roterar konstant. Det ligger utanför MVP men modellen är förberedd.

## Alternativ

**Varvet äger, kunden får åtkomst.** Bättre inlåsning för varvet. Valdes bort av skälen ovan.

**Enbart R/RW utan `managed`.** Enklare. Valdes bort — då går det inte att tillskriva poster en organisation, och kvotmodellen fungerar inte.

## Tillägg 2026-11-22: mottagaren kan lämna

En testare frågade om en inbjuden kan stänga sin åtkomst själv. Tidigare kunde bara ägarkontots medlemmar återkalla en åtkomst. Tony beslutade 2026-11-22 att en mottagare ska kunna **lämna** själv, att ägaren får en notis bara i klockan, och att regel 3 i [[Konton och åtkomst]] § Behörighetsregler ändras så att den tillåter det. Att lämna är att återkalla sina egna rader på containern, både den som gäller hela containern och raderna för enskilda items, oavsett nivå och även när kontot är `read_only`. Det ger ingen rätt att se eller ändra någon annans åtkomst.

- Återkallelsen loggas som `access.revoked` med mottagaren som aktör.
- Ägarkontots ägare får notisen `access.left` i klockan. Inget mejl skickas, och typen har ingen växel. Se [[Notiser]].

## Tillägg 2026-12-11 — ett slutdatum på varje delning

Tonys beslut 2026-12-11, [[M153 Slutdatum på delad åtkomst]]. Det som står som *utformat av Claude* har Tony inte godkänt uttryckligen.

Bara en `guest` kunde ha ett slutdatum, och webben har ingen väg att skapa en gäst. Den som bjöd in en hantverkare, en mäklare eller en revisor gav alltså åtkomst tills vidare, och fick komma ihåg att dra in den själv.

1. **Varje åtkomst kan få ett slutdatum (Tony 2026-12-11).** `container_access.expires_at` får sättas på `member` och `managed` också, inte bara på `guest`. Formen ändras inte: en medlem med slutdatum är fortfarande en medlem. Tabellen ovan läses därför så att `member` är permanent *om inget slutdatum är satt*. Utgången åtkomst nekas som förut i § Behörighetsregler regel 2 i [[Konton och åtkomst]], och den ansvarige för en uppgift släpps av svepet i [[ADR-0123 Ansvarig för en uppgift]] § 8.
2. **Datumet sätts vid inbjudan eller i efterhand (Tony 2026-12-11).** Inbjudan får ett valfritt fält för när åtkomsten ska dras in, `invitation.access_expires_at`. Fältet skiljer sig från `invitation.expires_at`, som är hur länge inbjudan går att svara på. `AcceptInvitation` för över värdet till raden. Har datumet redan passerat när mottagaren svarar nekas inbjudan med `invitation.not_pending`, som en utgången inbjudan. Ägaren kan också sätta, flytta och ta bort datumet på en befintlig åtkomst på delningssidan.
3. **Gästens datum går fortfarande inte att ta bort (utformat av Claude).** En gäst utan utgång motsäger formen, och vägen från gäst till permanent går fortfarande genom att dra in och bjuda in på nytt. En `member` och en `managed` kan däremot få sitt datum borttaget, och blir då tillsvidare igen. Servern nekar `expires_at: null` på en gästrad med valideringsfel på fältet, både på `/api` och på webben.
4. **Ett datum, inte en tidpunkt (utformat av Claude).** Fältet är en datumväljare med morgondagen som tidigaste dag, som gästens fält redan är. Åtkomsten upphör när det valda dygnet börjar, räknat i UTC, och raden säger det: *Access ends on 3 March 2027*.
5. **Ingen notis när åtkomsten löper ut (utformat av Claude).** Varken ägaren eller mottagaren får någon rad när datumet passeras. Ägaren ser datumet på åtkomstens kort på delningssidan. En påminnelse före utgången är en egen fråga och ingår inte här.

Rad: *Byggs som issue 707–709 i [[M153 Slutdatum på delad åtkomst]].*
