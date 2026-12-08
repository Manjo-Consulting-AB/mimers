# M134 · Länkar i fler fält

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-08 ur feedback från användare. Efter milstolpen kan användaren skriva `[[` och länka till ett annat item i egna textfält, i itemets beskrivning, i uppgifternas anteckning och kommentar, i transaktionens beskrivning och i lånets anteckning, precis som i anteckningen.

**Ordningen:** en Docs-issue (646) och fem implementationsissues. 647 väntar på 646, och 648–651 väntar på 647, som bygger det de fyra delar. 648–651 ändrar olika fält och kan byggas i vilken ordning som helst. Docs-issuen är #2187. Issuerna är skapade i GitHub (#2188, #2189, #2190, #2191, #2192) och sammanfattade här. GitHub-issuerna är bindande.

## Beslut

[[ADR-0120 Länkar mellan items i fler fält]], antagen 2026-12-08. § 1, § 2, § 3 och § 5 är Tonys, och resten är utformat av Claude.

---

### 646. Beslutet i valvet

GitHub #2187. Docs-issue. ADR-0120, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0117 Länkar mellan items i anteckningen]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 647. Grunden för länkar i fält

GitHub #2188. `ResolveItemLinks` bryts ut ur `RenderItemNotes` och ger kartan `item_links`. Segmenteringen och komponenten `LinkedText.vue` ritar ett fält utan `v-html`. `[[`-logiken bryts ut ur `ItemNotes.vue`. Hjälparna för bara länktexten finns i PHP och i JS. Ingen synlig ändring.

**Läs:** [[ADR-0120 Länkar mellan items i fler fält]] § 2–5, [[ADR-0117 Länkar mellan items i anteckningen]] § 2–3 och § 7

**Axlar:** `ambiguity` medium · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 646

### 648. Länkar i egna textfält

GitHub #2189. `[[` i textfältets inmatning. Itemets vy och förhandsvisningen ritar länkar till items, och pärmen visar bara länktexten.

**Läs:** [[ADR-0120 Länkar mellan items i fler fält]] § 1–6, [[ADR-0089 Egna fält på items]] § Tillägg 2026-11-26

**Axlar:** `ambiguity` medium · `blast_radius` contained · `risk_class` elevated

**Användartext:** `improved` Type [[ in a text field to link to another item, just like in notes.

**Beror på:** 647

### 649. Länkar i itemets beskrivning

GitHub #2190. `[[` i beskrivningen. Itemets sida ritar länkar, och itemlistan, sökträffarna och pärmen visar bara länktexten.

**Läs:** [[ADR-0120 Länkar mellan items i fler fält]] § 1–6

**Axlar:** `ambiguity` medium · `blast_radius` contained · `risk_class` elevated

**Användartext:** `improved` Type [[ in an item's description to link to another item.

**Beror på:** 647

### 650. Länkar i uppgifterna

GitHub #2191. `[[` i schemats anteckning och i kommentaren när en uppgift markeras klar. Schemats sida ritar länkarna, och pärmen visar bara länktexten.

**Läs:** [[ADR-0120 Länkar mellan items i fler fält]] § 1–6

**Axlar:** `ambiguity` medium · `blast_radius` contained · `risk_class` elevated

**Användartext:** `improved` Link to other items with [[ in a task's notes and in the note you add when you complete it.

**Beror på:** 647

### 651. Länkar i transaktioner och lån

GitHub #2192. `[[` i transaktionens beskrivning och i lånets anteckning. Itemets kostnader, containerns transaktioner, dokumentvyn och lånet ritar länkarna, och pärmen visar bara länktexten.

**Läs:** [[ADR-0120 Länkar mellan items i fler fält]] § 1–6

**Axlar:** `ambiguity` medium · `blast_radius` contained · `risk_class` elevated

**Användartext:** `improved` Link to other items with [[ in a transaction's description and in a loan's note.

**Beror på:** 647
