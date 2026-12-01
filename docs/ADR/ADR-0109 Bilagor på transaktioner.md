# ADR-0109 Bilagor på transaktioner

**Status:** Antagen 2026-11-30 · Ersätter beslutet *Inga kvitton på kostnadsraden* i [[ADR-0016 Kostnadsregistrering]]; övriga beslut i ADR-0016 och [[ADR-0102 Transaktioner på items]] gäller · [[ADR-index]]

Tonys beslut 2026-11-30, på ett förslag från designern som arkitekten granskade. Kodarbetet ligger i [[M114 Bilagor på transaktioner]].

## Kontext

- En transaktion och en bilaga kan båda höra till ett item, men de vet ingenting om varandra. [[ADR-0016 Kostnadsregistrering]] valde det med flit: *"Ett kvitto är en attachment på itemet, som alla andra filer."*
- Exempel: itemet *Marinor* har en kostnad för vinterplatsen i december och en i januari, och båda kvittona ligger bland itemets bilagor. Med två lika rader och två lika filer går det inte att se vilket kvitto som hör till vilken kostnad.
- ADR-0016 ville skydda två saker: att kvittot är en vanlig bilaga, och att `attachment` inte ändras. Den här ADR:en håller fast vid båda. Det enda nya är en koppling mellan raderna.

## Beslut

### Riktning 1, en egen kopplingstabell, många-till-många

Den nya tabellen heter `item_transaction_attachment` och har kolumnerna `id`, `item_transaction_id` (FK, `ON DELETE CASCADE`), `attachment_id` (FK, `ON DELETE CASCADE`) och `created_at`. Den har `UNIQUE (item_transaction_id, attachment_id)` och ett index på `attachment_id`. Den har varken `ulid` eller `deleted_at`: kopplingen adresseras alltid genom sina två ändar.

En transaktion kan ha flera bilagor och en bilaga flera transaktioner, till exempel en samlingsfaktura. Ingen av dem behöver ha någon koppling alls. `attachment` och `item_transaction` får inga nya kolumner.

### Riktning 2, samma item

En transaktion kan bara kopplas till en **levande** bilaga på **samma item**. Det prövas på servern vid varje skrivning, inte bara i väljaren. En container- eller personbilaga har `item_id = NULL` och kan därför aldrig kopplas.

Regeln gör att den som ser transaktionen alltid också får se bilagan, med åtkomst på itemnivå ([[ADR-0028 Åtkomst på itemnivå]]) och i *Finances* över hela kontot ([[ADR-0103 Finances över hela kontot]]). Ingen visad länk behöver prövas mot behörigheten för sig.

### Riktning 3, alla slag av bilagor

`kind` begränsar ingenting: `image`, `document` och `other` kan alla kopplas. Ett kvitto är ofta ett foto.

### Riktning 4, ingen ny lagring och två skilda operationer

Ingen särskild dokumenttyp för kvitton och ingen egen lagring. En fil som laddas upp från transaktionsformuläret går genom vanliga `StoreAttachment`, med samma kvot, dedup och virusskanning, och blir en vanlig bilaga på itemet. **Uppladdningen och sparandet av transaktionen är två skilda operationer.** Först laddas filen upp, och sedan sparas transaktionen med bilagornas id. Kan transaktionen inte sparas finns bilagan kvar på itemet.

### Riktning 5, synligheten följer ändarna

En koppling syns bara när båda ändarna lever. Ligger bilagan eller transaktionen i papperskorgen finns kopplingen kvar men syns inte, och den syns igen när raden återställs. Samma princip som [[ADR-0097 Borttagna relationer i papperskorgen]] § 6.

Ändras en transaktions bilagor rörs bara kopplingarna till levande bilagor. En koppling till en bilaga i papperskorgen står kvar.

### Riktning 6, en borttagen koppling raderas hårt

Tar användaren bort en koppling raderas raden permanent. Varken bilagan eller transaktionen påverkas. Kopplingen hamnar inte i papperskorgen och ingår inte i agentens batchåterställning ([[ADR-0087 MCP-server för agenter]]), eftersom den är enkel att göra om och inte är någon egen informationsresurs.

### Riktning 7, flytt, kopia och gallring

| Händelse | Kopplingen |
|---|---|
| Bilagan flyttas till ett annat item eller till inboxen (`MoveAttachment`, [[ADR-0053 Flytt och kopiering]]) | Raderas hårt i samma databastransaktion som flytten. Flyttas bilagan tillbaka görs kopplingen om. |
| Bilagan kopieras (`CopyAttachment`) | Kopian får inga kopplingar, och originalets står kvar. |
| Bilagan eller transaktionen gallras | Raderas av `ON DELETE CASCADE`. Det gäller också gallring vid nedgradering och när ett item gallras. |
| Transaktionen ändras på andra fält | Står kvar. |

Mimers kopierar inte items ([[ADR-0053 Flytt och kopiering]] § 1). Byggs det någon gång följer kopplingarna med de bilagor och transaktioner som kopieras.

### Riktning 8, behörigheten

Att koppla bilagor till en transaktion som skapas kräver `create` på itemet, samma grind som att skapa transaktionen. Att ändra kopplingarna på en befintlig transaktion kräver `update` (nivån `write`), samma grind som att ändra transaktionen. Den som kan läsa itemet (`view`) kan läsa kopplingarna åt båda hållen.

### Riktning 9, kvoten

Kopplingsrader utan text räknas inte mot kvoten ([[ADR-0081 All lagrad data räknas mot kvoten]] § 2), på samma sätt som `item_tag` och `item_link`. Skrivbegränsningen skyddar dem, tillsammans med ett tak på **20 bilagor per transaktion**.

### Riktning 10, API och MCP

Det här läggs bara till. Inget bryter, och ingen avvecklingstid behövs ([[ADR-0087 MCP-server för agenter]] § Riktning 15).

- `POST` och `PATCH …/transactions` och `transactions_create` och `transactions_update` tar emot `attachment_ids`, en lista med bilagornas ULID, högst 20. Skickas listan ersätter den mängden av kopplingar till levande bilagor. Utelämnas den ändras ingenting, och en tom lista tar bort alla.
- Transaktionens svar (`ItemTransactionResource`, `transactions_list`) bär `attachments`, med `ulid`, `filename` och `kind` för de levande bilagorna.
- Bilagans svar (`AttachmentResource`, `attachments_get`) bär `transactions`, med `ulid`, `kind`, `incurred_on`, `amount`, `currency` och `description` för de levande transaktionerna.
- `costs_*` och `/costs` är under avveckling ([[ADR-0102 Transaktioner på items]] § Riktning 7) och får inget av det här.

### Riktning 11, exporten och pärmen

I containerexporten ([[ADR-0098 Kontoexporten]]) bär varje transaktion `attachment_ulids`, med de levande bilagornas ULID. De pekar på bilagorna i samma items `attachments`. Kontoexporten följer med, eftersom den bygger sina containermappar på samma sätt. `format_version` står kvar, eftersom en ny nyckel inte bryter en läsare. Pärmen ([[ADR-0091 PDF-pärmen]]) skriver bilagornas filnamn under transaktionen.

### Riktning 12, ytan

- **Formuläret.** Transaktionsformuläret på itemets flik *Finances* får avsnittet *Documents* med två val, *Upload* och *Select existing*. Väljaren listar itemets levande bilagor med filnamn, slag och uppladdningsdatum, och den har sökning och flerval. De valda bilagorna står som rader i formuläret och kan tas bort ur listan. Formuläret på containerns sida *Finances* får inget avsnitt i den här omgången. Det skickar inte `attachment_ids`, och då står kopplingarna kvar (Riktning 10).
- **Finances.** På itemets flik, på containerns sida och på `/finances` står de kopplade bilagornas filnamn som länkar under transaktionens beskrivning. Ingen ny kolumn läggs till. På itemets flik öppnar länken bilagan i samma visare som bilagefliken. På containerns sida och på `/finances` öppnar den filens vanliga adress i en ny flik.
- **Bilagan.** I bilagefliken, på containerns *Documents* och i visaren syns bilagans transaktioner, med beskrivning, datum och belopp, och varje rad leder till transaktionen på itemets flik *Finances*.

## Medvetet utanför

- Kopplingar mellan items. Behöver någon det kan regeln vidgas, men då måste varje länk prövas mot behörigheten.
- En egen dokumenttyp eller egen lagring för kvitton.
- Automatisk tolkning av kvitton och matchning mot transaktioner.
- En papperskorg för borttagna kopplingar (Riktning 6).
- En egen händelse i händelseloggen när kopplingarna ändras.

## Motivering

Kvittot förblir en vanlig bilaga, och därför behövs inget andra flöde för filer. Det är samma skäl som fick [[ADR-0016 Kostnadsregistrering]] att välja bort kvitton på kostnadsraden, och [[ADR-0102 Transaktioner på items]] att välja bort en egen intäktstabell. Det ADR-0016 inte vägde in är att itemet ofta samlar flera lika transaktioner och flera lika kvitton, och då räcker inte itemet för att para ihop dem.

En kopplingstabell kostar lika lite oavsett hur många kopplingar som tillåts. Därför binder den inte användaren till ett kvitto per kostnad.

## Konsekvenser

- [[Items och organisation]] får avsnittet `item_transaction_attachment`, och stycket om att kvitton saknar koppling till kostnadsraden skrivs om.
- [[Filer och lagring]] § attachment får ett stycke om kopplingen, flytten och kopian.
- Issue 570–573 i [[M114 Bilagor på transaktioner]].

## Alternativ som valts bort

- **En FK på `attachment` mot transaktionen.** Ger högst en transaktion per bilaga och ändrar `attachment`, vilket ADR-0016 ville undvika.
- **En FK på transaktionen mot bilagan.** Ger högst ett kvitto per transaktion.
- **Kopplingar inom hela containern.** Med åtkomst på itemnivå kan transaktionen då peka på en bilaga som läsaren inte når.
- **Filen i samma anrop som transaktionen (multipart).** Binder ihop två operationer så att ett fel i transaktionen också slänger filen.
- **Borttagna kopplingar i papperskorgen.** Tony valde bort det, se Riktning 6.
