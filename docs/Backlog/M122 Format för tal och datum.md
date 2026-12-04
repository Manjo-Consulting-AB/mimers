# M122 · Format för tal och datum

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-02. Belopp visas i dag som `SEK 33,100.00` och datum som `12/2/2026` för alla, eftersom talens form följer det enda språket, engelska. Milstolpen ger varje användare ett format för tal och datum, med webbläsaren som förval och ett val i profilen. Beloppsfältet läser formatet. Datum och beskrivning blir frivilliga när en transaktion registreras.

**Ordningen:** en Docs-issue (600) och sju implementationsissues. 601 och 605 väntar på 600. 602 och 607 väntar på 601. 603 och 604 väntar på 602. 606 väntar på 605. Docs-issuen är #2032. Issuerna är skapade i GitHub (#2033–#2039) utan Build och sammanfattade här. GitHub-issuerna är bindande. Issue 615 (#2069) lades till 2026-12-04 och väntar på 604.

## Beslut

[[ADR-0114 Format för tal och datum]], antagen 2026-12-02 med Tonys svar på de fyra öppna frågorna (§ Beslut 2026-12-02). Datamodellen skrivs i [[Konton och åtkomst]] § user och [[Items och organisation]] § cost_entry av issue 600.

---

### 600. Beslutet i valvet

GitHub #2032. Docs-issue. `user.format_locale` skrivs in i [[Konton och åtkomst]] § user, och `description` blir `NULL` i [[Items och organisation]] § cost_entry. [[ADR-0034 Engelska vid lansering]], [[ADR-0016 Kostnadsregistrering]] och [[ADR-0085 Profilen bär personkontot]] får varsitt tillägg.

**Läs:** [[ADR-0114 Format för tal och datum]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 601. Formatet i servern

GitHub #2033. Kolumnen `user.format_locale`, `config('formats.locales')`, valideringen i profilen, den delade proppen `formatLocale` och fältet i `AuthUserResource`.

**Läs:** [[ADR-0114 Format för tal och datum]] § 1 till § 3, [[Konton och åtkomst]] § user

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** —

**Beror på:** 600

### 602. Siffror och datum i användarens format

GitHub #2034. Modulen `useFormat.js` äger formatet och webbläsarens förval. Belopp, antal, tal i egna fält och numeriska datum formateras med den, och konstanten `LOCALE = 'en'` försvinner. Ord, som diagrammets månadsetikett, följer fortfarande språket.

**Läs:** [[ADR-0114 Format för tal och datum]] § 2, § 4 och § 5

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` Amounts and dates now follow your browser's format, for example 33 100,00 kr and 2026-12-02 in Sweden.

**Beror på:** 601

### 603. Formatet i profilen

GitHub #2035. Profilen får *Number and date format* efter *Unit system*, med *Same as browser* först och ett exempel per format.

**Läs:** [[ADR-0114 Format för tal och datum]] § 3

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` You can choose how numbers and dates are written under Profile, if you want something other than your browser's format.

**Beror på:** 602

### 604. Beloppsfältet läser formatet

GitHub #2036. Webben tolkar beloppet efter formatet innan det skickas, så att `33 100,00` och `33,100.00` fungerar. Förifyllningen vid redigering står i samma format. REST och MCP ändras inte.

Rättad 2026-12-04 efter granskningen på PR #2067: `MinorUnits` godtar komma som decimaltecken, så servern avvisar inte en text med felplacerad tusentalsavgränsare. Webben avvisar då beloppet själv och visar `cost.amount_invalid` utan att skicka formuläret. Antalet förifylls i användarens format, som beloppet. GitHub-issuen är rättad.

**Läs:** [[ADR-0114 Format för tal och datum]] § 6

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** `improved` You can type amounts the way you write them, with spaces or thousands separators.

**Beror på:** 602

### 605. Datum och beskrivning frivilliga i servern

GitHub #2037. `description` blir `NULL`-bar, `incurred_on` blir dagens datum i användarens tidszon när det utelämnas, i REST och i MCP. Exporten och pärmen tål en rad utan beskrivning.

**Läs:** [[ADR-0114 Format för tal och datum]] § 8, [[Items och organisation]] § cost_entry

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** —

**Beror på:** 600

### 606. Datum och beskrivning frivilliga i webben

GitHub #2038. Skapaformuläret visar *Today if left empty*. Saknas beskrivningen visas ingenting i dess ställe.

**Läs:** [[ADR-0114 Format för tal och datum]] § 7 och § 8

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` Date and description are optional when you add a cost or an income. Leave the date empty and it becomes today.

**Beror på:** 605

### 607. PDF-pärmen i användarens format

GitHub #2039. Pärmen formaterar belopp och datum med `NumberFormatter` och `IntlDateFormatter` när användaren har valt ett format, och står kvar på dagens former annars.

**Läs:** [[ADR-0114 Format för tal och datum]] § 9, [[ADR-0091 PDF-pärmen]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 601

### 615. Felet i beloppsfältet följer formatet

GitHub #2069. Tillagd 2026-12-04 efter granskningen på PR #2067. När webben avvisar ett belopp i användarens format visar den en ny text, *"The amount doesn't match your number format. Write it as :example."*, där exemplet står i användarens format. `cost.amount_invalid` står kvar för servern, REST och MCP, som godtar både punkt och komma.

**Läs:** [[ADR-0114 Format för tal och datum]] § 6

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 604
