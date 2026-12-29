# ADR-0133 Svenska som andra språk

**Status:** Antagen 2026-12-22 · Lägger till ett språk enligt [[ADR-0034 Engelska vid lansering]], kompletterar [[ADR-0032 Produktens ord]] och [[ADR-0035 Relationen mellan objekt]] med svenska ord · Tillägg 2026-12-26: startsidan och prissidan på svenska · Tillägg 2026-12-29: svenskan är släppt till alla · [[ADR-index]]

## Kontext

[[ADR-0034 Engelska vid lansering]] sa att ett andra språk är en egen milstolpe efter lansering. Tony vill nu ha svenska, också som ett prov på att maskineriet håller.

Tre saker i koden gör att det inte räcker att lägga till en katalog:

- Nya konton skapas med `sv_SE`. Den dag `lang/sv/` finns byter nästan alla språk, utan att ha valt det.
- `translate()` i webbläsaren visar nyckeln när en text saknas. En halvfärdig översättning skulle synas som `item.show.title`.
- Mejl till en adress utan konto skrivs på det språk som gäller i anropet, alltså avsändarens.

## Beslut

Orden, spärren och ordningen är Tonys beslut 2026-12-22. Tekniken är utformad av Claude.

### 1. Omfånget

Svenskan gäller appen, mejlen, exporten, mallarna och hjälpen. **Startsidan och prissidan översätts inte** förrän startsidan är helt klar och testad. *Ändrat 2026-12-26, se § Tillägg 2026-12-26.* Informationssidorna under `lang/en/pages/` är också kvar på engelska. Flera av dem är juridiska texter, och en översättning av dem är ett eget beslut.

### 2. Orden

| Engelska | Svenska |
|---|---|
| container | container, containern, containrar, containrarna |
| item | objekt, objektet, objekt, objekten |
| child, child items | under: *Under*, *Ligger under Volvo V60*, *objekten under* |
| parent, parent items | över: *Över*, *Volvo V60 ligger över* |
| related items | relaterat: *Relaterade objekt* |
| relation | relation |
| task | uppgift |
| occurrence | tillfälle |
| overdue | försenad |
| check off, complete | bocka av |
| dashboard | Start |
| overview | översikt |
| inbox | inkorg |
| trash | papperskorg |
| document, attachment, file | dokument, bilaga, fil |
| note | anteckning |
| tag, category, field, template | tagg, kategori, fält, mall |
| cost, income, transaction | kostnad, intäkt, transaktion |
| finances | ekonomi |
| loan, lent, borrower | utlåning, utlånad, låntagare |
| history, version | historik, version |
| favourites | favoriter |
| share, access | dela, åtkomst |
| owner, member, guest | ägare, medlem, gäst |
| ownership transfer | ägarbyte |
| trusted contact | betrodd kontakt |
| estate | dödsbo |
| plan, subscription | plan, abonnemang |
| storage | lagring, utrymme |
| invite code | inbjudningskod |
| sign-in link | inloggningslänk |
| two-factor authentication | tvåfaktorsautentisering |
| recovery codes | återställningskoder |
| AI agent | AI-agent, därefter agent |
| PDF binder | PDF-pärm |

*Passkey*, *webhook*, *Free*, *Pro* och *Pro+* översätts inte. *Över* och *under* säger bara var ett objekt ligger. De passar därför lika bra för en bil som för en person, en kund eller ett recept. *Förälder*, *barn*, *överordnad*, *underordnad* och *syskon* används inte. *Pärm* används bara i *PDF-pärm*.

### 3. Tonen

- Tilltalet är *du*, med litet d. Använd *hen* eller skriv om när kön är okänt.
- Skriv naturlig svenska och inte ord för ord. Meningen ska säga samma sak som den engelska, inget mer och inget mindre.
- Använd objektets namn hellre än ordet *objekt* när texten har namnet.
- Bara första ordet i en rubrik eller på en knapp har versal.
- Knappar är verb i imperativ: *Spara*, *Ta bort*, *Lägg till*.
- Citattecken är ”…”. Inga tankstreck där den engelska texten inte har dem.
- Sätt aldrig ändelse på en platshållare: *:name* kan sluta på vad som helst. Skriv *containern :name*, inte *:names container*.

### 4. Filerna

`lang/sv/ui.php` samlar `lang/sv/ui/*.php`, där varje fil heter som sin förstanivånyckel i `lang/en/ui.php` och returnerar den nyckelns innehåll. Då kan flera översättningar byggas samtidigt utan att krocka. Övriga filer heter som på engelska. En del är helt översatt eller inte alls. Ett prov fäller en nyckel som saknas på något av språken, en platshållare som skiljer sig och ett tomt värde.

### 5. Spärren

*Gällde till 2026-12-29, se § Tillägg 2026-12-29.*

`SWEDISH_TESTERS` i `.env` är en kommaseparerad lista med e-postadresser. Bara de användarna kan få svenska, i webben, mejlen och exporten. Är listan tom får ingen det. Adresserna står bara på servern, aldrig i repot. Regeln bor i `LocaleResolver`, som redan äger valet av katalog.

### 6. Reserven

Saknas en svensk text visas den engelska. Servern lägger svenskan ovanpå engelskan innan texterna skickas till webbläsaren. `translate()` ändras inte.

### 7. Mejlen

Ett mejl skrivs på mottagarens språk, aldrig på avsändarens. En adress utan konto får engelska.

När svenskan är översatt kan mottagaren läsa mejlet på det andra språket:

- **Vanliga notiser** får en länk längst ner till samma mejl på det andra språket.
- **Mejl med en engångslänk** och mejl till en adress utan konto har i stället båda språken i samma mejl. En engångslänk ska inte få en kopia på en webbsida.

Under testperioden gällde det bara mottagare på listan i § 5. Sedan 2026-12-29 gäller det alla mottagare.

### 8. Släppet

Tony testar först, sedan testarna stegvis genom listan. När Tony säger till tas spärren bort ur koden. De som har `sv_SE` utan att ha valt det flyttas då till `en_GB`, så att ingen byter språk utan att ha bett om det. Då är alla delar översatta, och § 4 kräver en svensk rad för varje ny text.

## Konsekvenser

- En ny engelsk text i en del som är översatt behöver en svensk rad i samma PR. Det gäller från att delen är översatt, inte först vid släppet.

## Alternativ

**En kolumn på användaren i stället för en lista.** Kräver en migrering och en yta för att ändra den, för något som ska bort efter några veckor.

**Vänta med reserven och översätta allt på en gång.** Ger en enda PR med 20 000 ord som ingen kan granska.

***Sak* för item.** Fungerar för en bil men inte för en person eller en kund. [[ADR-0032 Produktens ord]] valde redan *objekt*.

## Tillägg 2026-12-26: startsidan och prissidan på svenska

Startsidan är klar och ligger i produktionen. Tony bad 2026-12-26 om svenska texter på startsidan och prissidan. Tekniken är utformad av Claude.

1. **Egna adresser.** Startsidan finns på `/sv` och prissidan på `/sv/pricing`. Då kan de delas, länkas och hittas i en sökmotor. `/` och `/pricing` förblir engelska för en gäst.
2. **Besökaren väljer själv.** De fyra sidorna har en länk till samma sida på det andra språket. Ingen skickas vidare utifrån webbläsarens språk eller sin plats.
3. **Valet följer med.** Den som har varit på en svensk sida får svenska också på inloggningen, registreringen, hjälpen och de andra öppna sidorna, tills hen öppnar en av de engelska. Det sparas i sessionen, inte i en egen kaka.
4. **Ett konto som skapas på svenska får svenska.** Språket följer med till `user.locale`, och mejlet som bekräftar adressen skrivs på svenska. Mottagaren är den som fyllde i formuläret, så § 7 gäller fortfarande.
5. **Informationssidornas texter förblir på engelska**, också de juridiska. En svensk läsare ser en rad som säger det. Ändringsloggen är också på engelska.
6. **Allt ligger bakom `LANDING_SWEDISH`**, som är av från början. Den slås på i produktionen först när Paddle har granskat domänen, så att sidan inte ändras under granskningen, och samtidigt som svenskan släpps till alla (§ 8). Annars hade den som registrerar sig på svenska mött en engelsk app.
7. **En inloggad har redan ett språk.** `/sv` leder till dashboarden och `/sv/pricing` till `/pricing`, som följer profilen.
8. **Priserna är i euro på båda språken.** Exemplen på startsidan är samma exempel som på engelska. *Ändrat 2026-12-29: priserna visas i kronor, dollar eller euro efter besökarens land, se [[ADR-0141 Priser i kronor och dollar]].*

**Valdes bort:** att byta språk på samma adress efter webbläsaren. Då kan ingen dela en svensk länk, och en sökmotor ser bara engelskan.

## Tillägg 2026-12-29: svenskan är släppt till alla

Tony sa till 2026-12-29, och svenskan släpptes till alla i v0.78.0.

1. **Spärren i § 5 finns inte längre.** `SWEDISH_TESTERS` och kontrollen i `LocaleResolver` är borttagna. Alla väljer språk i sin profil. Namnet står kvar i släppets migrering, som läste listan en sista gång.
2. **§ 7 gäller alla mottagare.**
3. **Nya konton får engelska** när inget språk är valt. Den som registrerar sig från `/sv` får svenska.
4. **`LANDING_SWEDISH` är på** på staging och i produktionen. Förvalet i koden är fortfarande av.
