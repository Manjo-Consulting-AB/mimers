---
description: Utvärdera en stängd milstolpe och föreslå ändringar i arbetsreglerna
---

Kör retro för milstolpen: **$ARGUMENTS** (t.ex. `M1`). Saknas argument, fråga vilken.

Följ [retro-prompten i ai-standards](https://github.com/Manjo-Consulting-AB/ai-standards/blob/main/agents/retro.md). Sammanfattningen nedan är repospecifik.

## Du har inte tillgång till tidigare sessioner

Deras kontext och resonemang finns inte kvar och går inte att rekonstruera. Skriv aldrig en observation du inte har belägg för i listan nedan — en påhittad observation som blir en regel är det dyraste den här loopen kan göra. Saknas en uppgift: skriv att den saknas, uppskatta den inte.

## Bevismängden

Kostnad per issue ingår inte. Den går inte att beräkna i det här repot, och punkten om kostnad i ai-standards-prompten hoppas över.


1. **Processnoteringarna** i milstolpens mergeade PR:er. Använd GitHub-verktygen; sök PR:er mot `main` vars gren heter `feature/issue-NN*` för milstolpens issuenummer enligt [Backlog](docs/Backlog.md).
2. **`docs/Process/Lärdomar.md` § Observerat** — det som redan väntar på en andra träff.
3. **Grenar per issue** — hur många separata grenar issuen behövde innan den var färdig. Räkna `feature/issue-NN*` i `git log origin/main --merges`. Detta är metriken med bevisad signal; se `docs/Process/Lärdomar.md`.
4. **Per PR:** antal commits och tid från öppnad till merge.
5. **Ändrade filer mot issuens `In scope`-globbar.** Hämta rutan ur GitHub-issuen, jämför med PR:ens filer. Drift ut ur rutan är den enda helt automatiska mätningen av om issue-skrivandet håller.
6. **PR:er där `Frågor och antaganden` inte var "Inga."**
7. **Granskningsspåren på PR:erna.** Varje granskning och eskalering lämnar en kommentar vars första rad är `<!-- mimers-pipeline: granskning utfall=<godkänd|omtag|eskalerad> sha=<…> granskare=<…> -->` (se `.github/scripts/granskningsspar.py`). Eskaleringsfrekvens per axelprofil läses ur markörernas `utfall=`, inte ur prosa. En implementations-PR utan markör räknas som **ospårad**, aldrig som godkänd — saknas spåret vet retron inte vad som hände.

## Läs aldrig tempot ensamt

| Temposignal | Motsignal |
|---|---|
| tid till merge | **grenar per issue** och antal ändrade filer utanför omfångsrutan |
| antal commits | antal ställda frågor och deklarerade antaganden |

En issue som gick snabbt men behövde tre grenar och rörde filer utanför rutan gick inte bra.

**Röda CI-varv är inte en motmetrik här.** Grinden ligger före pushen, inte i CI.

Mäts bara tempo kommer arbetet att optimeras mot att se snabbt ut — mindre läsning, färre frågor, fler gissningar. Det är precis det failure mode reglerna finns till för att förhindra.

## Utdata

1. **Nya punkter i `docs/Process/Lärdomar.md` § Observerat**, var och en med issuenummer och datum.
2. **Andra träffen på samma sak blir ett förslag.** En PR mot `AGENTS.md` — eller mot `agents/agent-core.md` i ai-standards om regeln gäller alla repon, inte bara det här. Varje förslag åtföljs av vad det ersätter och vilka två observationer som bär det.
3. **Är det ett skript snarare än en regel** — kan svaret uttryckas som ett villkor — hör det hemma i `.github/workflows/ci.yml`, inte i en text någon ska minnas.
4. **En kort sammanfattning:** vad gick bra, vad kostade mer än det borde, vad du inte kunde mäta.
5. **Releasen.** Milstolpen är befordringsenheten: är den stängd ska den ut i produktion i samma svep som retron. Kontrollera om produktionen redan står på milstolpens kod — `gh release list -L 1` mot `git rev-parse origin/main` — och föreslå annars nästa version med utkast till release notes grupperade per milstolpe. Föreslå samtidigt ändringsloggens post `resources/changelog/{version}.md` ur issuernas `**Användartext:**`-rader, enligt [ADR-0106](../../docs/ADR/ADR-0106%20%C3%84ndringsloggen.md) § Tillägg 2026-12-26, hur en post skrivs — läs tillägget först, det säger också vilken modell som får skriva. Posten mergas före taggen, annars fäller staging bygget. Gå igenom [Pipeline](../../docs/Deploy/Pipeline.md) § Releaseritualen punkt för punkt; publicera inte utan Tonys uttryckliga ja, eftersom `release: published` rullar ut direkt utan godkännandesteg.

Committa aldrig regeländringar direkt. Tony mergar, som allt annat. Det gäller inte releasen — den publiceras av Tony, eller av dig på hans uttryckliga ja.
