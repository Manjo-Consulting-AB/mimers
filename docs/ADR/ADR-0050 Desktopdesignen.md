# ADR-0050 Desktopdesignen

**Status:** Antagen 2026-09-30 · § 1, 2 och 4 justerade 2026-10-17 · § 4 ersatt av [[ADR-0075 Tasks som listans namn]] · § 16 ersatt i frågan om GTD-listorna av [[ADR-0052 Uppgifternas listor och uppgifter utan datum]] · Bygger vidare på [[ADR-0042 Designsystemet]], [[ADR-0038 Gränsen för Pro i kostnaderna]] och [[ADR-0041 Itemets vy]] · Uppföljning 2026-12-09: containerns meny i hjälten · Ändrad på enskilda punkter av [[ADR-0131 Finances en valuta och en period]] · [[ADR-index]]

Tonys beslut 2026-09-29 och 30, vid gapanalysen efter [[M23 Mobilen och kartan]] och genomgången av designerns fyra nya bilder: `kostnader.png`, `dokument.png`, `uppgifter_1.png` och `Historik.png` i `docs/Design/`.

## Kontext

M17 byggde tokens, kärnkomponenter, flikrader och trepanelslayouten, och M23 byggde mobilskalet. Desktop fick aldrig sitt skal. `AppLayout` är en vit topprad och en innehållsyta på `max-w-3xl`, medan varje desktopbild ritar en mörk sidopanel och en yta på över 1 200 px. [[ADR-0042 Designsystemet]], [[ADR-0048 Mobilen och plusknappen]] och M17 § 106 skriver om *desktopskalets sidopanel* som om den fanns. Trepanelen för itemet delar 768 px på fyra kolumner.

Gapanalysen gjordes ur koden, inte i webbläsaren. Den hittade också en funktionslucka som inte är en designfråga: kostnadsraderna från M8 går bara att nå genom `/api`. Ingen webbsida skriver en kostnadsrad, trots att dashboardens donut ritar dem.

De fyra nya bilderna ritar containerns flikar *Dokument*, *Uppgifter*, *Kostnader* och *Historik*. Flera av dem förutsätter fält eller begrepp som inte finns.

## Beslut

### Skalet

**1. Desktop får en mörk sidopanel.** Raderna är exakt de som `ShellSections` har i dag: Översikt, Uppgifter, Containers, Överlåtelser, Sök och Inställningar. Under dem står containerlistan grupperad per art enligt [[ADR-0036 Containerns art]], och sist *Nyligen besökta* och *Favoriter*. Bildernas globala rader för *Kalender*, *Kostnader* och *Dokument* tas inte in. Det finns inga sådana globala sidor, och [[ADR-0041 Itemets vy]] har redan avvisat globala rader för struktur och karta. Toppraden bär plusknappen, sökfältet, klockan och avataren. Innehållsytan blir bred.

**2. Containerns hjälte står på alla containersidor.** På översikten är den stor, med talen ovanpå bilden. På de andra flikarna är den lägre. Hjälten visar containerns bild ([[ADR-0047 Containerns bild]]), art, namn och **hela `description` som undertitel**. Beskrivningen delas inte upp (issue 88), och den kortas inte heller. Blir den för lång är det en senare fråga.

**3. *Redigera container* i hjälten leder till inställningssidan.** *Inställningar* lämnar därmed flikraden. Sidan och dess sju sektioner finns kvar oförändrade ([[ADR-0042 Designsystemet]] § Konsekvenser).

**4. Containerns flikar är Översikt, Items, Dokument, Uppgifter, Kostnader och Historik.** Bildernas flik *Underhåll* tas inte in. Uppgifter och underhåll är **en** flik, och skillnaden är ett filter på `recurrence_type`, precis som [[ADR-0042 Designsystemet]] § Bildernas avvikelser säger.

**5. Raden *"Lägg till i denna container"* stryks.** Plusknappen ur [[ADR-0048 Mobilen och plusknappen]] § 2 gör redan samma sak på samma sida. Frågan om ordet *anteckning* i raden försvinner med den.

### Översikterna

**6. Dashboarden får bildens rutnät**: två kolumner och en högerspalt med uppgifterna och händelserna. Panelerna är de M19 byggde. Ingenting nytt räknas.

**7. Containerns översikt får bildens paneler**: kommande uppgifter, kostnadernas fasta summering, items, senaste aktiviteter, containerdetaljer, informationsytan och *Senaste bilder*. *Senaste bilder* är de senaste bilagorna med `kind = image` i containern, genom `ResolveItemScope`. Det kräver ingen ny kolumn.

### Kostnaderna

**8. Kostnadsraderna får ett webbgränssnitt, på itemet.** Itemet får en kostnadsflik där raderna listas, läggs till, ändras och tas bort, med samma regler som `CostEntryController`. *Kostnad* i plusknappens meny och i snabbåtkomsten leder dit. Det här är en funktionslucka och byggs först.

**9. Containerns kostnadsflik följer [[ADR-0038 Gränsen för Pro i kostnaderna]].** Fritt: raderna i en tabell, totalen, *i år* och donuten per item. Pro: periodväljaren, filtren, grafen över tid, nedbrytningen per kategori och jämförelsen mot en annan period (*+12 %*). En gratisanvändare ser en uppgraderingsyta där Pro-delen står. Den gränsen ritas och prövas på servern.

**10. *Kostnader per kategori* grupperar på itemets kategori.** Ingen kategorikolumn på `cost_entry`, precis som [[ADR-0040 Underträdets summor]] säger.

**11. Betalningsmetoden stryks.** Fältet finns inte. Skulle det behövas är det ett beslut, inte en kolumn i förbifarten, samma resonemang som artikelnumret i [[ADR-0042 Designsystemet]].

### Dokumenten

**12. Dokumentfliken filtrerar på `attachment.kind`**: bild, dokument och övrigt. Bildens typer *Manual*, *Kvitto*, *Service* och *Försäkring* finns inte, och riktiga dokumenttyper är ett senare beslut. Övriga filter är item, uppladdare och datum.

**13. *Lägg till dokument* laddar upp till ett item.** En bilaga i containern tillhör alltid ett item, utom containerns egen bild ([[ADR-0047 Containerns bild]]). Knappen låter användaren välja itemet först.

**14. *Senast öppnade* visar användarens egna öppningar**, ur tabellen i [[ADR-0051 Senast öppnade filer]].

**15. Lagringsstapeln visar det konto en uppladdning i containern debiteras.** Kvoter räknas på uppladdande konto. För ägarkontots medlem är det ägarkontot, och för en gäst är det gästens eget. Ingen ser någon annans förbrukning.

### Uppgifterna

**16. Containerns uppgiftsflik är en tavla med de grupper som redan finns**: *Försenade*, *Idag*, *Kommande* och *Klart*, med underhållet som filter. Bildens GTD-listor (Inbox, Next, Waiting, Calendar, Someday) förutsätter status, prioritet, kontext och tilldelning som `schedule_occurrence` inte har. Det är en annan uppgiftsmodell och står i [[Efter MVP]]. *Snabblänkarna* till kalenderflödet och exporten tas in.

### Historiken

**17. Historikfliken grupperas per dag och filtreras på typ, användare, item och datum**, ur händelseloggen i [[ADR-0043 Tre loggar]] och med dess läsregel. Diagrammen *Aktiviteter över tid*, *Aktivitetstyper* och *Senaste aktiva items* är nya aggregat under samma läsregel, så en gäst räknar bara det hen får se. De byggs efter listan. *Exportera historik* tas inte in, eftersom containerexporten redan finns under inställningarna.

## Motivering

**Skalet först, för bredden styr allt annat.** Varje panel i bilderna förutsätter en yta på över 1 200 px. En översikt byggd i 768 px måste göras om när skalet kommer.

**Bilderna är nyare än besluten men inte mer genomtänkta**, samma läsning som i [[ADR-0042 Designsystemet]]. Underhållsfliken, GTD-listorna, dokumenttyperna, betalningsmetoden och kategorikolumnen är alla fält eller begrepp som bilden ritar och datamodellen saknar. Att rita dem vore att lova dem.

**Kostnadsraderna går före designen**, eftersom en webbanvändare i dag kan se kostnader men inte registrera dem. Det är en lucka i det som redan är byggt, inte en ny yta.

## Konsekvenser

- Byggs som [[M24 Desktopdesignen]], issue 168–182.
- `containerSections.js` får flikarna *Dokument*, *Uppgifter* och *Kostnader*, och *Inställningar* lämnar `TAB_KEYS`.
- Ytor som inte har en datakälla ritas inte: containerns framdriftsstapel, vädret, betalningsmetoden, dokumenttyperna, leverantören och artikelnumret i itemets detaljruta.
- De 82 komponenter som bär råa Tailwind-färger migreras när deras sida byggs om, enligt [[ADR-0042 Designsystemet]] § Konsekvenser. Itemets sektioner har flest och får en egen issue.
- GTD-tavlan står i [[Efter MVP]].
- Gapanalysen gjordes ur koden. Proportioner och luft bedöms mot skärmdumpar när skalet är byggt.

## Alternativ

**Ta in bildernas globala sidopanel med Kalender, Kostnader och Dokument.** Valdes bort. Det finns inga sådana globala sidor, och [[ADR-0041 Itemets vy]] har redan avvisat samma sorts navigering.

**Bygga GTD-tavlan som bilden ritar den.** Valdes bort för MVP. Den kräver en ny uppgiftsmodell, inte en ny vy.

**Rita kostnadsfliken helt fri.** Valdes bort. Allt frågbart är Pro enligt [[ADR-0038 Gränsen för Pro i kostnaderna]], och den gränsen ändras inte av en bild.

## Uppföljning 2026-10-04 — GTD-listorna

§ 16 sköt GTD-listorna till efter MVP. [[ADR-0052 Uppgifternas listor och uppgifter utan datum]] tar in dem före lansering: listan lagras på förekomsten, och Calendar och Done härleds. Tavlan som vy är fortfarande ett senare steg. Containerns flik är en lista sedan issue 225.

## Uppföljning 2026-10-17 — sidopanelens ordning, hjältens tal och *To do*

Tonys beslut 2026-10-17, efter att ha gått igenom staging.

**§ 1: sidopanelens rader och deras ordning.** Raderna har vuxit sedan beslutet och står nu, under *Dashboard*: *Inbox*, *To do*, *Containers*, *Documents*, *History* och *Search*. Inboxen står överst, eftersom det är där det obearbetade landar. *Documents* och *History* står efter *Containers* i stället för mellan inboxen och containrarna. Både `allSections` och `partKeys.rows` i `ShellSections.vue` följer ordningen.

**§ 2: talen står i hjälten på varje flik.** Den lägre hjälten fick först inga tal. Då försvann *Items* och *Tasks due* så fort användaren lämnade översikten, och det var precis de talen hen ville se. Talen ritas nu i båda formerna. Formen styr bara hjältens minsta höjd. Toningen över bilden är samtidigt kortare: den täta delen slutar vid ungefär 30 % av bredden i stället för vid hälften, så att mer av bilden syns.

**§ 3: hjälten bär inga handlingar.** Knappen *Edit container* och menyknappen bredvid den, med *Change cover* som enda rad, är borttagna ur hjälten. Båda ledde till val som redan finns under fliken *Settings*, där också bildbytet står. Mobilens penna i toppraden står kvar. Hjälten visar bilden, namnet, arten, beskrivningen och talen.

**§ 4: fliken *Uppgifter* heter *To do*.** Fliken och dess sidrubrik bär samma ord som huvudmenyns rad, så att samma sorts lista inte har två namn. Flikarna är fortfarande samma, i samma ordning.

*Ersatt 2026-11-14 av ADR-0075: listan heter Tasks.*

## Uppföljning 2026-11-10 — hjälten på itemvyn

Tonys beslut 2026-11-10, issue 1023. **§ 2 gäller också itemvyn.** Den låga hjälten, med talen, står kvar när användaren öppnar ett item. Utan den försvann containerns huvud medan sidopanelen stod kvar, och det var förvirrande. Formulären och schemasidorna under itemet ritar fortfarande ingen hjälte.

## Uppföljning 2026-11-10 — innehållsytan utan tak

Tonys beslut 2026-11-10, issue 1026. **§ Skalet: ytan bredvid sidopanelen har inget tak.** Issue 169 satte den till `max-w-[96rem]` (1 536 px) för att den skulle bli *minst* 1 200 px. På en bred skärm stod då stora tomma ytor på båda sidor om hjälten, flikraden och innehållet. Nu fyller innehållet, toppraden och verifieringsbannern allt bredvid sidopanelen. Sidornas egna bredder, till exempel kartans fyra kort per rad, är oförändrade.

## Uppföljning 2026-12-08 — containerlistans delar och hopfällda rubriker

Tonys beslut 2026-12-08, [[M136 Containerlistans delar i sidomenyn]]. Gäller § Skalet, punkt 1.

**1. Delade containrar får en egen rubrik.** En container användaren når genom en inbjudan, alltså en grant och inte medlemskap i ägarkontot, står inte längre bland hennes egna. Den står under rubriken *Shared with you*, samma ord som `/containers` redan använder. Delen ligger sist i listan, efter raden *Add container*, som hör till de egna. Delen grupperas inte per art: regeln i [[ADR-0036 Containerns art]] gäller bara de egna containrarna, och artens räkning görs bara bland dem. En låst container ([[ADR-0092 Tvåfaktor som krav för delade containrar]]) är alltid en delad container och står i den delen. Saknar användaren delade containrar ritas varken rubriken eller delen.

**2. Rubrikerna i containerlistan fälls ihop.** Varje rubrik i containerlistan, alltså högen (*My containers*), varje art och *Shared with you*, är en knapp. Ett klick döljer containrarna under rubriken, och ett klick till visar dem igen. Valet sparas per enhet i `localStorage`, på samma sätt som strukturpanelens läge på itemvyn, och inte på servern. Det är en vy-inställning och inga data. Allt är utfällt tills användaren fäller ihop något. Raden *Add container* fälls aldrig ihop, och en ensam rubrik över en tom lista är ingen knapp. *Nyligen besökta* och *Favoriter* berörs inte.

## Uppföljning 2026-12-09 — containerns meny i hjälten

Tonys beslut 2026-12-09, [[M142 Containerns meny i hjälten]]. Gäller § 2 och § 4, uppföljningen 2026-11-10 om hjälten på itemvyn, och länken i [[ADR-0121 Sökningens omfång och filter]] § 8.

Användare klickade i containerns flikrad när de menade itemets egen meny. På itemvyn stod två likadana rader direkt efter varandra, och ingenting visade vilken som hörde till containern. I hjälten hör menyn synligt till containern.

1. **Över `md:` står containerns meny i hjälten.** Flikarna är desamma som i dag och i samma ordning, ur `containerTabs`. Varje länk har en ikon över etiketten, och menyn står i hjältens glas efter talen och lagringskortet. Flikraden under hjälten ritas inte över `md:`. Menyn står i båda hjältens former.
2. **Ett förstoringsglas ersätter länken *Search in this container*.** Det står sist i menyn, utan synlig etikett, och leder till samma adress som länken: `/search?container[]=<ULID>`. Länkens text blir ikonens tillgängliga namn och tooltip. Förstoringsglaset är ingen flik och markeras aldrig som aktivt.
3. **Menyn bryts ned under talen när hjälten är smal.** Talen och menyn står i samma rad, och den raden bryts. Får menyn inte plats på en egen rad skrollar den i sidled, som flikraden under `md:`.
4. **Menyn är navigering, inte flikar.** Länkarna står i en `<nav>`, och den aktiva bär `aria-current="page"` i stället för `role="tab"`. En `tablist` får bara innehålla flikar, och förstoringsglaset leder bort från containern. Den aktiva länken läses ur adressen med samma regel som `UiTabs` använder, och regeln finns på ett ställe.
5. **Varje sida i containern har hjälten.** Sidan för nytt schema på ett item får den låga hjälten, som sidan där ett schema ändras redan har. Meningen i uppföljningen 2026-11-10 om att formulären och schemasidorna inte ritar någon hjälte gäller inte längre.
6. **Under `md:` ändras ingenting.** Hjälten ritas inte där, och flikraden och raden till inställningarna står kvar. Mobilen är en senare fråga.
