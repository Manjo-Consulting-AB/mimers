# ADR-0127 Anteckningens verktyg

**Status:** Antagen 2026-12-17 · Bygger på [[ADR-0066 Itemets anteckning]] och [[ADR-0117 Länkar mellan items i anteckningen]] · Ändrar ADR-0066 § 1 (kryssrutorna går att bocka av) och ADR-0117 § 4 (länkarna visas på målet) · [[ADR-index]]

Tonys beslut 2026-12-17, efter frågan om vad anteckningen kan som användaren inte får se.

## Kontext

Anteckningen ([[ADR-0066 Itemets anteckning]]) är Markdown i ett vanligt textfält. Servern ritar den till HTML, och den sparas av sig själv. Fyra saker fungerar sämre än de borde:

- **Fältet växer utan gräns.** `fit()` i `ItemNotes.vue` sätter höjden till `scrollHeight`, så en lång anteckning trycker ned *Recent activity* långt under skärmen.
- **Den som inte kan Markdown ser inte vad som går att göra.** Under fältet står bara *Markdown supported*. Rubriker, listor, checklistor och `[[` syns inte förrän man redan vet att de finns.
- **Det systemet redan vet visas inte.** Kryssrutor ritas men går inte att klicka (`league/commonmark` ritar dem `disabled`). Länkar till items sparas som `item:<ULID>`, men målet vet inte vilka som länkar hit. Sökningen går över anteckningen, men träffen säger inte var den träffade. Versionshistoriken markerar att anteckningen har ändrats, men visar hela den gamla texten.
- **Det finns ingen plats att skriva långt.** Anteckningen är ett kort bland flera på itemets sida.

Som jämförelse är anteckningen i Evernote hela dokumentet: editorn fyller panelen, det är panelen som scrollar och inte en ruta inuti den, och det finns ett helskärmsläge för långa texter.

## Beslut

### 1. Redigeringsfältet slutar växa vid 50 rader (Tony 2026-12-17)

Fältet växer med texten som förut, men slutar vid 50 rader. Därefter scrollar texten inuti fältet. Taket gäller bara redigeringsfältet. *Utformat av Claude:* läsläget visar hela anteckningen, eftersom en scrollruta inuti en sida som själv scrollar är svår att använda, särskilt på mobilen. I helskärm (§ 3) gäller inte taket, för där fyller fältet ytan.

### 2. En kort verktygsrad skriver Markdown åt användaren (Tony 2026-12-17)

Ovanför fältet, och bara i redigeringsläget, står en verktygsrad. Varje knapp skriver Markdown i fältet. Det som lagras är fortfarande Markdown, så ritningen, sökningen, länkarna och historiken ändras inte. ADR-0066:s val att avstå från en WYSIWYG-editor står kvar.

**Byggd i Vue, utan nytt paket (Tony 2026-12-17).** `@github/markdown-toolbar-element` övervägdes. Paketet hade gett GitHubs lösningar på kantfallen, men en verktygsrad som bara lägger in tecken i ett textfält är inget säkerhetsansvar: det som kräver underhåll är ritningen, och den sker på servern i `league/commonmark` oavsett val. Kantfallen skrivs i stället in som krav.

*Utformat av Claude,* innehållet i den här ordningen:

| Knapp | Skriver | Kortkommando |
|---|---|---|
| Fetstil | `**markering**` | Ctrl/Cmd+B |
| Kursiv | `_markering_` | Ctrl/Cmd+I |
| Genomstruken | `~~markering~~` | — |
| Rubrik | `## ` först på raden | — |
| Punktlista | `- ` först på varje markerad rad | — |
| Numrerad lista | `1. `, `2. ` … först på varje markerad rad | — |
| Checklista | `- [ ] ` först på varje markerad rad | — |
| Länk | `[markering](url)` med `url` markerad | Ctrl/Cmd+K |
| Länk till item | `[[` vid markören, och listan ur ADR-0117 § 7 öppnas | — |

**Kraven som ett färdigt paket hade löst åt oss:**

1. **Knappen stjäl inte fokus.** Ett klick på en knapp får inte flytta fokus från fältet. Annars lämnar fältet redigeringsläget (ADR-0066 § 5) innan knappen hinner verka.
2. **Ctrl/Cmd+Z ångrar en knapptryckning som ett enda steg.** Texten läggs in på ett sätt som webbläsarens ångra-historik registrerar, inte genom att fältets värde skrivs över.
3. **Markeringen hamnar rätt.** Efter inlindning är samma text markerad som före. Utan markering hamnar markören mellan tecknen, till exempel `**|**`.
4. **Knappen slår av lika väl som på.** Är markeringen redan inlindad, eller börjar alla markerade rader redan med prefixet, tas det bort.
5. **Flera rader.** Ett radprefix läggs på varje rad som markeringen rör.
6. **En knapptryckning är en vanlig ändring.** Den går samma väg som en tangenttryckning: utkastet, höjden och autosparningen.

Raden är en `role="toolbar"` med ett namn. Knapparna har namn och en `title` som visar kortkommandot, och piltangenterna flyttar mellan dem. På mobil scrollar raden i sidled, och knapparna har samma minsta tryckyta som resten av appen.

### 3. Anteckningen kan öppnas i helskärm (Tony 2026-12-17)

En knapp i anteckningens rubrikrad, bredvid statusraden, öppnar anteckningen i hela fönstret, både i läs- och redigeringsläget. Knappen står inte i verktygsraden, eftersom den ska finnas också i läsläget. Inget annat följer med. *Utformat av Claude,* lagret följer [[ADR-0111 Kartan i helskärm]] § 6: det är samma komponent i ett annat läge och ingen dialog. Därför `role="region"` med ett namn, `inert` på resten av appen och ingen scroll i sidan bakom. Till skillnad från kartan finns läget också på mobil, eftersom det är där ytan behövs mest. Texten står i en läsbar spalt, och redigeringsfältet fyller höjden utan tak. Esc stänger först `[[`-listan och därefter helskärmen. Esc lämnar inte redigeringsläget i helskärm. Läget står inte i adressen.

### 4. Kryssrutorna går att bocka av i läsläget (Tony 2026-12-17)

Ändrar ADR-0066 § 1, där kryssrutorna bara gick att läsa. Den som har `update` på itemet kan bocka av en ruta direkt i den ritade anteckningen, utan att öppna fältet. *Utformat av Claude:*

- Servern ritar kryssrutorna som förut, med `disabled`, och ger varje ruta sitt ordningstal i anteckningen (`data-task-index`, från 0). Klienten tar bort `disabled` bara för den som har `update`. HTML:en är densamma för alla läsare, och PDF-pärmen ritar rutorna som förut.
- Ett klick skickar ordningstalet och det nya läget till en egen rutt. Servern tolkar anteckningen med samma inställningar som ritningen, hittar rutan med det ordningstalet och byter `[ ]` mot `[x]` eller tvärtom på just den raden i källtexten. Läget i svaret sätts, det växlas inte, så samma förfrågan två gånger ger samma resultat. En ruta i ett kodblock är ingen ruta, eftersom tolkaren inte ser den som en.
- Ändringen sparas med `UpdateItemNotes`, så att loggen och versionshistoriken grupperar den som annan anteckningsredigering (ADR-0066 § 10). Den som sparar sist vinner, som förut (§ 7).

### 5. Målet visar vilka items som länkar hit (Tony 2026-12-17)

Ändrar ADR-0117 § 4 i en punkt: länken syns nu på målet. Ett item visar *Linked from*, en lista över de items vars anteckning eller beskrivning länkar hit. Länken är fortfarande ingen relation ([[ADR-0035 Relationen mellan objekt]]): den syns inte på kartan, räknas inte och ger ingen åtkomst. *Utformat av Claude:*

- **Bara det läsaren får se.** Listan räknas med samma åtkomstvillkor som sökningen (`SearchAccessibleItems`), så ett item läsaren inte når syns inte och räknas inte. Listan avslöjar aldrig att en länk finns från något läsaren saknar åtkomst till.
- **Anteckning och beskrivning.** De två textfälten på itemet. Länkar i schemanas, transaktionernas, lånens och de egna fältens text ([[ADR-0120 Länkar mellan items i fler fält]] § 1) ingår inte nu.
- **En länk känns igen** på `item:<ULID>` eller `/items/<ULID>` i texten, samma två former som ADR-0117 § 1.
- **Frågan ställs när sidan visas.** Ingen ny tabell. Blir frågan för långsam blir en länktabell som underhålls vid sparning nästa steg, men det är ett eget beslut.
- **Högst 20**, sorterade efter namn, med containerns namn när källan ligger i en annan container. Finns fler står det att det finns fler. Kortet visas bara när listan inte är tom.
- **Bara webben.** `/api` och agentverktygen får inte listan nu.

### 6. Versionshistoriken visar vad som ändrats i anteckningen (Tony 2026-12-17)

*Utformat av Claude:* i versionsdialogen ([[ADR-0088 Versionshistorik för items]]) visas en ändrad anteckning som en jämförelse rad för rad mellan versionen och anteckningen i dag. Rader som har tagits bort sedan versionen och rader som har tillkommit markeras med både tecken (`−`, `+`) och färg, så att färgen inte bär betydelsen ensam. Oförändrade rader visas två före och två efter varje ändring, och resten fälls ihop till en rad med antalet. Det går fortfarande att visa versionens hela text. Jämförelsen räknas i klienten, utan nytt paket. Är texterna så långa att jämförelsen blir dyr visas hela texten som förut.

### 7. En sökträff visar var den träffade (Tony 2026-12-17)

*Utformat av Claude:* när inget sökord finns i namnet visar sökträffen på `/search` ett utdrag ur beskrivningen eller anteckningen, i den ordningen, med sökorden markerade. Utdraget tar text före och efter den första träffen och visar en länk till ett item som bara länktexten ([[ADR-0120 Länkar mellan items i fler fält]] § 5). Markdowntecken tas bort. Utdraget ritas i segment och utan `v-html`. Resursen bär redan `description` och `notes`, så servern ändras inte.

### 8. Hjälpen beskriver verktygen (Tony 2026-12-17)

Under fältet står i dag *Markdown supported. Type [[ to link to another item.* När verktygsraden finns säger raden i stället hur man länkar och leder till en hjälpartikel om att formatera anteckningen: verktygsraden och kortkommandona, checklistor som går att bocka av, helskärm och *Linked from*. Artikeln om länkar nämner knappen och *Linked from*.

## Motivering

Allt utom verktygsraden visar sådant systemet redan vet: kryssrutorna finns i texten, länkarna är sparade med ULID, sökningen går över anteckningen och versionerna är sparade. Verktygsraden ändrar inte formatet, bara vägen dit, så det som redan är byggt och granskat runt Markdown fortsätter att gälla.

## Alternativ

- **En WYSIWYG-editor (TipTap, Milkdown).** Valdes bort igen av samma skäl som i ADR-0066, och för att omvandlingen fram och tillbaka mellan editorns modell och Markdown är en egen felkälla.
- **En Markdown-editor byggd på CodeMirror (EasyMDE, Toast UI).** Valdes bort: den byter ut fältet och krockar med `[[`-listan, autosparningen och designsystemet.
- **`@github/markdown-toolbar-element`.** Valdes bort av Tony, se § 2.
- **Tak också i läsläget, med scroll eller *Visa mer*.** Valdes bort, se § 1.
- **En länktabell för *Linked from*.** Skjuts upp, se § 5. Varje väg som skriver anteckningen eller beskrivningen hade behövt underhålla den.
- **Kryssrutorna växlas på klienten och hela texten skickas.** Valdes bort: klienten hade behövt tolka Markdown för att hitta raden, och ADR-0066 § 3 säger att klienten aldrig tolkar Markdown själv.

## Konsekvenser

- [[M167 Anteckningens verktyg]], issue 760–768.
- `ItemNotes.vue` får taket, verktygsraden, helskärmen och kryssrutorna. Verktygsradens logik bor i en egen composable så att den kan återbrukas.
- En ny rutt för kryssrutorna, bakom `update` på itemet.
- En ny Action för *Linked from*, och en ny sidprop på itemets sida.
- En ny hjälpartikel.
