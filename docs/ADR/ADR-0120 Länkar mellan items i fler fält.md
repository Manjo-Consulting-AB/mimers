# ADR-0120 Länkar mellan items i fler fält

**Status:** Antagen 2026-12-08 · Bygger på [[ADR-0117 Länkar mellan items i anteckningen]] · Vidgar [[ADR-0089 Egna fält på items]] § Tillägg 2026-11-26 · Tillägg 2026-12-09: containerns beskrivning · [[ADR-index]]

Feedback från användare 2026-12-08, diskuterad med Tony samma dag. Det som står som *utformat av Claude* har Tony ännu inte godkänt uttryckligen.

## Kontext

- Användare vill kunna länka till ett annat item i fler fält än anteckningen, och skriva `[[` som där.
- [[ADR-0117 Länkar mellan items i anteckningen]] gav anteckningen länkformen `[text](item:<ULID>)`, listan som `[[` öppnar och en ritning som prövar läsarens åtkomst. Anteckningen är Markdown som servern ritar.
- De andra textfälten är vanlig text. Egna fält av typen text gör en adress klickbar, men klienten delar värdet i segment och ritar det utan `v-html` ([[ADR-0089 Egna fält på items]] § Tillägg 2026-11-26). Klienten vet inte vilka items läsaren får se, så den kan inte själv avgöra om en länk till ett item ska ritas eller strykas.

## Beslut

### 1. Sex fält får länkar till items (Tony 2026-12-08)

Egna fält av typen text, itemets beskrivning (`item.description`), schemats anteckning (`schedule.notes`), kommentaren när en förekomst markeras klar (`schedule_occurrence.completion_note`), transaktionens beskrivning (`item_transaction.description`) och lånets anteckning (`loan.note`). Namn, containerns beskrivning och andra fält ingår inte.

### 2. Samma form som i anteckningen (Tony 2026-12-08)

En länk till ett item är `[text](item:<ULID>)`, och en adress till ett item i Mimers räknas likadant ([[ADR-0117 Länkar mellan items i anteckningen]] § 1). *Utformat av Claude:* ingen annan Markdown tolkas i fälten, så `**fet**` står kvar som tecken. En adress som börjar med `http://`, `https://` eller `www.` blir en länk i en ny flik i alla sex fälten, med samma regel som för egna textfält ([[ADR-0089 Egna fält på items]] § Tillägg 2026-11-26). Värdet lagras och skickas som text, och ingen kolumn ändras.

### 3. `[[` öppnar samma lista (Tony 2026-12-08)

I de sex fälten öppnar `[[` samma lista som i anteckningen, med samma rutt (`GET /items/lookup`), tangentbord och infogning ([[ADR-0117 Länkar mellan items i anteckningen]] § 7). Det gäller både enradiga och flerradiga fält. *Utformat av Claude:* logiken bryts ut ur `ItemNotes.vue` så att anteckningen och fälten delar den. De små fälten får ingen hjälprad om `[[`, och hjälpartikeln om länkar nämner fälten i stället.

### 4. Servern säger vilka länkar läsaren får öppna (utformat av Claude)

Servern skickar fältets text orörd och, bredvid den, `item_links`: en karta från ULID till adressen för de länkade items där läsaren har `view`. Klienten delar texten i segment och ritar dem utan `v-html`. En länk vars ULID finns i kartan blir en vanlig länk till itemets sida i samma flik. Saknas ULID:n ritas länktexten som struken text, `<del>`, utan länk, precis som i anteckningen ([[ADR-0117 Länkar mellan items i anteckningen]] § 3). Kartan räknas med samma åtkomstprövning som anteckningens ritning, utan någon ny formulering. En sida slår upp alla sina länkar i ett fast antal frågor, inte en per rad.

### 5. Där fältet inte ritas visas bara länktexten (Tony 2026-12-08)

Där fältet visas utan segment blir `[Motorn](item:01J…)` bara `Motorn`, utan länk och utan struken stil. Det gäller till exempel en rad som kortar texten (itemlistan, sökträffar), PDF-pärmen och e-post. *Utformat av Claude:* det kräver ingen uppslagning, och länktexten är det skribenten själv skrev. Pärmens anteckning följer fortfarande [[ADR-0117 Länkar mellan items i anteckningen]] § 5.

### 6. API:et och agenten (utformat av Claude)

`/api` och agentverktygen returnerar och tar emot fälten som rå text, som i dag. Beskrivningen av varje agentverktyg som skriver något av de sex fälten säger att en länk till ett item skrivs `[namn](item:<ULID>)`, med samma mening som `items_notes_update` ([[ADR-0117 Länkar mellan items i anteckningen]] § 6).

### 7. Länken ger ingen åtkomst och är ingen relation

[[ADR-0117 Länkar mellan items i anteckningen]] § 4 gäller oförändrad.

## Motivering

Användaren ska inte behöva veta vilket fält som kan länka och vilket som inte kan. Formen, listan och ritningen per läsare finns redan, och genom att återbruka dem blir det inget nytt att lära sig och ingen ny åtkomstregel att granska. Kartan från servern låter klienten fortsätta rita fälten utan `v-html`.

## Alternativ

- **Rita fälten som Markdown på servern, som anteckningen.** Valdes bort av samma skäl som i [[ADR-0089 Egna fält på items]] § Tillägg 2026-11-26: fälten hade fått hela Markdown och sex nya ställen med `v-html`.
- **Struken text också i listor och exporter.** Valdes bort: varje lista hade behövt kartan och en uppslagning, för en rad som ändå kortas.
- **Bara länkar till items i de nya fälten, inga vanliga adresser.** Valdes bort: egna textfält gör redan adresser klickbara, och fälten hade betett sig olika.

## Konsekvenser

- Uppslagningen av länkade items bryts ut ur `RenderItemNotes` och delas mellan anteckningen och fälten.
- Resurserna för items, scheman, förekomster, transaktioner och lån får `item_links`.
- Listan som `[[` öppnar blir en del som går att återbruka, för både `<input>` och `<textarea>`.
- [[M134 Länkar i fler fält]], issue 646–651.

## Tillägg 2026-12-09 — containerns beskrivning

*Tony 2026-12-09.* Ändrar § 1: containerns beskrivning (`container.description`) blir det sjunde fältet. § 2–7 gäller för den som för de andra sex.

1. **Inmatningen** är beskrivningsfältet när en container skapas och när den redigeras. `[[` öppnar samma lista, som söker i alla items läsaren når och inte bara i containern.
2. **Hjälten och översikten ritar fältet i sin helhet**, med kartan `item_links` från servern och utan `v-html`.
3. **Kartan räknas bara där beskrivningen ritas** (*utformat av Claude*). Containerns resurs följer också med i listor som laddas på varje sida, till exempel skalets containerlista, och där visas ingen beskrivning. En uppslagning per container där vore frågor utan nytta.
4. **PDF-pärmens försättsblad visar bara länktexten**, som § 5.
5. **En länk i en delad containers beskrivning prövas per läsare.** En deltagare som inte når det länkade itemet ser länktexten struken, som § 4. Länken ger ingen åtkomst (§ 7).
