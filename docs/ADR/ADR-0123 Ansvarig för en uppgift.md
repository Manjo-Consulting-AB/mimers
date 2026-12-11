# ADR-0123 Ansvarig för en uppgift

**Status:** Antagen 2026-12-11 · Bygger på [[ADR-0028 Åtkomst på itemnivå]] och [[ADR-0052 Uppgifternas listor och uppgifter utan datum]] · Besvarar frågan *Hur ska ansvarig och behörighet fungera när samarbete införs?* i § 14 i `docs/Design/Mimers_Task_Flow_GTD_Design_Decision.md` · Ändrar [[Notiser]] § Vem får en uppgiftsnotis och lägger till typen `task.assigned` · [[ADR-index]]

## Kontext

En uppgift hör till ett item. Alla som når itemet ser uppgiften, och alla som når det på minst `write` kan bocka av den och får påminnelserna ([[Notiser]] § Vem får en uppgiftsnotis). I en container med flera personer på `write` eller högre har alltså alla samma uppgift och får samma påminnelse. Delat ansvar blir lätt inget ansvar: alla ser att oljebytet är försenat, och alla utgår från att någon annan tar det.

ADR-0052 lämnade *ansvarig* utanför (§ Konsekvenser, *Utanför den här ADR:n*), och [[Efter MVP]] har den kvar som en post. Designunderlaget för uppgifterna nämner fältet som valfritt och "relevant vid samarbete", och lämnar frågan om behörigheten öppen. Tony 2026-12-11: en uppgift ska kunna ha en ansvarig person, sättas redan när den skapas och ligga kvar när en återkommande uppgift öppnas igen.

## Beslut

1. **En uppgift kan ha en ansvarig, högst en.** Kolumnen är `schedule.assignee_user_id`, FK → `user`, NULL. `NULL` betyder att uppgiften saknar ansvarig, och det är förvalet. Ansvarig är **valfritt**: en ensam användare ser aldrig fältet som ett krav.

2. **Ansvarig sitter på schemat, inte på förekomsten.** När en återkommande uppgift bockas av och nästa förekomst öppnas ([[Scheman och uppgifter]] § Flödet när en uppgift markeras klar) har den nya förekomsten samma ansvarig utan att någon gör något. Ingen kolumn på `schedule_occurrence`. Att byta ansvarig för en enda omgång ingår inte.

3. **Ansvarig är en person, aldrig ett konto eller en agent.** Kolumnen pekar på `user`. Ett konto har exakt en användare ([[Konton och åtkomst]] § user), så också den som når containern via en `account`-rad i `container_access` kan väljas, som kontots användare. En agent kan *sätta* en ansvarig genom MCP men kan aldrig *vara* ansvarig.

4. **Den som kan bli ansvarig når itemet på minst `write`.** Det är samma grind som för att bocka av uppgiften (`ItemPolicy::update()`), och den prövas med `App\Actions\Access\ResolveItemScope` mot uppgiftens item, ättlingsregeln i ADR-0028 inräknad. De möjliga är ägarkontots användare, användaren bakom varje giltig `container_access`-rad som når itemet på `write` eller `delete`, oavsett om raden är en `user`-rad eller en `account`-rad. Den som bara har `read` eller `create` kan inte väljas, för hon kan inte stänga uppgiften.

5. **Den som får ändra uppgiften får sätta och byta ansvarig.** Grinden är densamma som för resten av schemat: `write` på itemet. Man kan tilldela sig själv eller någon annan av de möjliga, och man kan ta bort ansvarig. Ett värde utanför de möjliga ger 422 med koden `schedule.assignee_not_eligible`.

6. **Ansvarig är ett ansvar, inte ett lås.** Alla som når itemet på `write` kan fortfarande bocka av, hoppa över, flytta och ändra uppgiften. `completed_by_user_id` säger redan vem som faktiskt gjorde den. Utan den regeln hade en uppgift fastnat när den ansvarige är bortrest.

7. **Påminnelserna går till den ansvarige om det finns en, annars som i dag.** Med en ansvarig går `task.due` och `task.overdue` bara till den ansvarige. De andra med `write` får ingen påminnelse om uppgiften, men de ser den i todo-listan som förut. Utan en ansvarig gäller regeln i [[Notiser]] § Vem får en uppgiftsnotis oförändrad: påminnelsen går till alla som kan bocka av uppgiften. Grinden läggs ovanpå nivågrinden i `App\Console\GeneratesTaskNotifications` och ersätter den inte: en ansvarig som inte längre når `write` får ingen påminnelse. ICS-feeden och webhooks ändras inte. De är vyer och integrationer, inte påminnelser till en person.

8. **Ansvarig tas bort när personen inte längre kan stänga uppgiften.** Fältet blir `NULL` och uppgiften saknar ansvarig. Då går påminnelserna till alla igen enligt § 7. Det sker när:
   - personen raderas: `DeleteUser` nollställer `schedule.assignee_user_id` bland författarkolumnerna (steg 1 i [[Konton och åtkomst]] § Personradering),
   - en åtkomst återkallas, sänks under `write`, eller personen lämnar containern,
   - ett konto raderas eller containern byter ägare,
   - itemet flyttas, så att en itemavgränsad åtkomst inte längre når det,
   - uppgiften flyttas till ett annat item som personen inte når på `write`,
   - uppgiften skickas till inboxen (§ 12),
   - en gästrad löper ut.

   Det sköts av en action, `App\Actions\Schedule\ReleaseUnreachableAssignees`, som prövar varje ansvarig i en container mot § 4 och nollställer dem som inte klarar grinden. Den anropas i samma transaktion som de ändringar ovan som går genom en action. Att radera personen och att skicka uppgiften till inboxen nollställer fältet direkt och behöver ingen prövning. Ett schemalagt svep, `App\Console\ReleasesUnreachableAssignees`, kör samma prövning en gång i timmen över alla containrar med en ansvarig. Svepet fångar det ingen action ser, främst en gästrad som löper ut, och det är skyddsnätet om en ny väg till att förlora åtkomst glöms bort. En utgången gäst kan alltså vara ansvarig i högst en timme, och under den tiden får hon ingen påminnelse eftersom nivågrinden i § 7 stoppar henne.

9. **Att ansvarig tas bort syns i historiken men ger ingen notis.** Raden i revisionsloggen visar att fältet ändrades. Ingen får ett meddelande om det. Att *bli* ansvarig ger en notis, § 13.

10. **Synligt för alla som ser uppgiften.** Den ansvariges namn (`user.name`) visas för alla som ser uppgiften, aldrig e-postadressen. Det är samma identitet som deltagarlistan redan visar. API:et svarar med `assignee: {ulid, name}` eller `null` på schemat och på todo-raden.

11. **Todo-listan får ett filter på ansvarig.** Värdena är `me` (uppgifter där jag är ansvarig), `none` (uppgifter utan ansvarig) och inget filter (alla). *Mine* på `/tasks` är `me`. Filtret är ett filter till bredvid container, lista och status ([[ADR-0052 Uppgifternas listor och uppgifter utan datum]]), inte en ny vy.

12. **Inboxen har ingen ansvarig.** En uppgift i inboxen ligger på användarens personliga inbox-item ([[ADR-0054 Inboxen]]), och där finns ingen annan att lämna den till. Fältet visas inte där, och API:et nekar ett värde med `schedule.assignee_not_eligible`. När uppgiften bearbetas ([[ADR-0054 Inboxen]], [[M128 Bearbeta hela uppgiften]]) erbjuds fältet med samma regel som när uppgiften skapas på ett item.

13. **Den som blir ansvarig får en notis, `task.assigned`.** Tony 2026-12-11. Notisen skapas när `assignee_user_id` sätts till en person, alltså när en uppgift skapas med en ansvarig, när ansvarig byts och när en uppgift bearbetas ur inboxen med en ansvarig.
    - **Ingen notis när man tilldelar sig själv.** Är den som gör ändringen samma person som den nya ansvarige skapas ingen rad. En agent räknas som sin användare: en agent som tilldelar sin egen användare ger ingen notis, men en agent som tilldelar någon annan ger en.
    - **Ingen notis när ansvaret tas bort,** varken av en person eller av nollställningen i § 8. Den som förlorar ansvaret får ingen rad, och ingen annan heller.
    - **Kanalerna:** i appen, påslagen som förval, och e-post, påslagen och direkt, inte i veckosammanfattningen. Båda går att stänga av under notisinställningarna. Ingen webhook och ingen ICS.
    - **Innehållet:** `payload` bär uppgiftens titel, itemets och containerns namn och namnet på den som tilldelade (`user.name`, för en agent dess användares namn), aldrig en e-postadress. `subject` är schemat, och länken går till itemets sida.
    - **Dedupe:** `dedupe_key` bär schemats och den ansvariges ULID och tidpunkten för ändringen till sekunden. Att ändra fram och tillbaka ger alltså en notis per tilldelning, men en dubbelpostning ger en rad.
    - **Mottagaren prövas när notisen skapas,** inte vid leveransen. Den som tilldelas har klarat § 4 i samma anrop.

## Motivering

Ett namn på uppgiften gör ansvaret synligt utan att ta ifrån någon möjligheten att hjälpa till. Att påminnelserna går till en person är det som gör skillnad i praktiken: när påminnelsen går till alla tar ingen den, och när den går till en person tar hon den eller lämnar över. Notisen vid tilldelning gör att hon vet om ansvaret från början och inte först när uppgiften förfaller, och e-posten går direkt eftersom ett ansvar man inte vet om inte är ett ansvar.

Schemat och inte förekomsten bär fältet, eftersom ansvaret för ett återkommande jobb är en överenskommelse om jobbet och inte om en omgång.

Kravet på `write` följer av att ansvaret ska gå att utföra. En ansvarig som inte kan bocka av uppgiften vore en påminnelse om något hon inte får göra, och det är samma skäl som redan styr vem som får uppgiftsnotiser.

Att nollställa i stället för att lämna en ogiltig ansvarig står kvar gör att reserven i § 7 alltid gäller: en uppgift utan en giltig ansvarig påminner alla som kan stänga den. Det är bättre att påminnelsen går till för många än att den inte går till någon.

## Konsekvenser

- En migration lägger till `schedule.assignee_user_id`, FK → `user`, NULL, med index `(assignee_user_id)`. Ingen backfill; alla befintliga uppgifter saknar ansvarig och beter sig som i dag.
- `DeleteUser` får en kolumn till i steg 1.
- Varje action som kan ta bort någons `write` på ett item anropar `ReleaseUnreachableAssignees` för den berörda containern. En ny sådan väg som glömmer det fångas av timsvepet.
- [[Notiser]] § Vem får en uppgiftsnotis får ett stycke om ansvarig.
- REST-API:et och MCP får fältet `assignee` på schemat och todo-raden, `assignee` (användarens ULID eller `null`) i skapa och ändra, filtret `assignee` på todo-listan och en lista över möjliga ansvariga per item. Fältet är ett tillägg och bryter inget befintligt anrop.
- Formuläret för uppgiften får fältet *Assigned to*, todo-raden visar namnet, och `/tasks` får filtret *Mine*.
- Notistypen `task.assigned` tillkommer, med en växel under notisinställningarna ([[Notiser]] § notification).

## Utanför

- **En notis till den som förlorar ansvaret**, eller till den tidigare ansvarige när någon annan tar över.
- **Flera ansvariga** eller en grupp som ansvarig.
- **Ansvarig per förekomst**, att byta person för en enda omgång.
- **Att bara den ansvarige får stänga.** Se § 6.

## Alternativ

- **Ansvarig på förekomsten.** Avvisat: varje ny omgång hade behövt kopiera fältet, och en ändring hade bara gällt den öppna omgången. Det är tvärtemot det Tony bad om.
- **Ansvarig låser uppgiften till personen.** Avvisat, § 6.
- **Påminnelser till både den ansvarige och de andra.** Avvisat: då ändrar fältet ingenting i det som gör ansvaret otydligt.
- **Lämna en ansvarig som tappat åtkomst och räkna henne som ogiltig när påminnelsen skapas.** Avvisat: notisjobbet går per mottagare och skulle behöva lösa den ansvariges omfång för varje annan mottagares förekomster. Dessutom hade API:et och listan visat ett namn som inte gäller.
