# ADR-0108 Agentkön som tillståndsmaskin
**Status:** Antagen 2026-11-30 · Ersätter kömekaniken i [[ADR-0026 Implementering och granskning efter riskaxlar]] och dess uppföljningar 2026-09-02 – 2026-11-29 · Rollerna i ADR-0026 står kvar · [[ADR-index]]

Tonys beslut 2026-11-29: kön har vuxit sig för komplex och ska tillbaka till ett rent flöde med färre fel och färre falsklarm. `process_next_issue.py` (4 062 rader) ersätts av paketet `.github/scripts/ko/`, som startas med `kon.py`.

## Kontext

- Skriptet var byggt som en anropsstack: `granska_och_merga → atgarda_rott_ci → arkitektsvar_pa_oppen_fraga → run_findings_fix_loop → run_review → eskalera(sys.exit)`. Vad kön gjorde berodde på var i stacken den råkade vara, och varje lapp för en incident lades där incidenten syntes.
- Lapparna började krocka. Exempel vid genomgången 2026-11-29: en röd main upptäckt efter att PR:en öppnats lämnade PR:en öppen utan `in-progress`, och kön väntade på den i all evighet. En krasch efter att PR:en skapats satte `needs-human` på en PR som gick att återuppta. En eskalering inifrån åtgärdsbanan avslutade hela körningen.
- Agenterna körde med `bypassPermissions` och kunde committa, pusha, öppna PR:er och skriva om PR-kroppen. Ungefär 400 rader fanns bara för att upptäcka och backa sådant.
- Granskare och arkitekt svarade genom att sätta etiketter med `gh`, och kön avgjorde om ett utlåtande "tappats" på textens längd. Det var en egen källa till falsklarm.
- Budgeten var per loop, inte per issue. I värsta fall blev det runt 25 agentanrop för en issue, mot ADR-0026:s "två DeepSeek-varv, ett Sonnet-varv".
- ADR-0026 bestämde att granskaren ska avge ett strukturerat utfall så att routningen blir ett skript. Det byggdes aldrig.

## Beslut

### Riktning 1, beslut som ren funktion

Hela köns beslutslogik är `steg.nasta_steg(fakta)`: fakta om PR:en (finns den, CI-läget på head, granskningsutfallet för just den commiten, väntande fynd, budget) in, nästa steg ut. Stegen är `bygg`, `atgarda`, `ci_till_fynd`, `kor_om_ci`, `arkitekt_omfang`, `granska`, `arkitekt`, `merga` och `tony`. Funktionen prövas som en tabell i `test_ko.py`. Inget steg anropar ett annat och inget steg avslutar processen.

### Riktning 2, tillståndet på PR:en

Det kön behöver minnas står i en enda kommentar på PR:en som skrivs om på plats ("Köns tillstånd"): granskad commit och utfall, väntande fynd, förbrukade och tillåtna åtgärdsvarv, om arkitekten frågats. En krasch kostar därför bara det pågående steget, och nästa körning fortsätter. En krasch blir `needs-human` först efter två i rad för samma issue. Startlägena `--resume-pr`, `--granska`, `--resume-question` och `--atgarda-arkitektsvar` behövs inte längre; kvar är `--issue N`, `--pr N` och `--arkitekt N`.

### Riktning 3, agenterna ändrar bara filer

Git och `gh` är spärrade för varje agent med `--disallowedTools`. Spärren gäller även i `bypassPermissions` (provat 2026-11-29). Kön committar, pushar, öppnar PR:en och skriver PR-kroppen. Agenten lämnar sin kroppstext i `.pr-kropp.md`. Committar en agent ändå backas HEAD mjukt och ändringarna behandlas som ocommittade.

### Riktning 4, strukturerade svar

Granskaren svarar med `--json-schema`: `utfall` (`godkänd`, `omtag`, `eskalera`, `issue-fel`), utlåtande, fynd och ett svar per punkt under `## Frågor och antaganden`, med `kraver_arkitekt` satt för det som kräver ett beslut (alltid för en begäran om undantag från omfångsrutan). Arkitekten svarar med `svar`, `kraver_kodandring` och `undantag`. Kön skriver själv arkitektkommentaren i den form `omfangsruta.py` läser. Etiketterna `fraga:besvarad`, `svar:kodandring-kravs` och `atgarda:pagar` och längdtrösklarna för utlåtanden är borttagna. `review:approved` sätts av kön som synligt märke, inte av modellen.

### Riktning 5, en budget per issue och hela kedjan

Både bygget och åtgärdsvarven får tre omgångar med byggaren och sedan en per modell uppåt: DeepSeek ×3, Sonnet, Opus. CI-fel och granskningsfynd delar åtgärdsbudgeten. Arkitekten frågas automatiskt högst en gång per PR (omfångsgrinden en gång per head). `atgarda:arkitektsvar` ger fyra nya varv som också slutar hos Opus. Här ändras ADR-0026:s hårda spärr på två DeepSeek-varv och ett Sonnet-varv.

### Riktning 6, granskaren läser läslistan och PR:en står på egna ben

Granskaren får issuens `### Läs` utskriven och ska öppna varje dokument innan den bedömer, som ADR-0026 kräver. PR-kroppen börjar med `## Uppgiften`, issuens Mål och Klart när kopierade av kön, och bär `## Byggförsök` och `## Åtgärdsvarv` med vad som föll och vilka filer varje varv ändrade.

### Riktning 7, det som står kvar

Hela testsviten körs lokalt före varje push, som förut; CI är inte den enda sanningen. Kön är strikt FIFO på den äldsta öppna issuen med `Build`, och `needs-human` på den stoppar kön. Sonnet granskar varje PR, Opus är arkitekt, och en godkänd PR med grön CI mergas automatiskt bunden till den granskade commiten (`--match-head-commit`), tillfälligt enligt ADR-0026:s uppföljning 2026-09-05. Rött CI blir omtag hos implementeraren, omfångsgrinden går till arkitekten först, och ett ensamt rött teststeg körs om en gång. Kön pausar utan `needs-human` när sviten är röd redan på main.

## Konsekvenser

- Kön är ungefär 1 700 rader inklusive tester, mot 6 200.
- Ett nytt beteende läggs till som en rad i tabellen i `steg.py` och ett fall i `test_ko.py`, inte som en ny gren i ett anropsflöde.
- Ett felaktigt `--disallowedTools`-mönster öppnar git för agenterna igen utan att något syns; `test_ko.py` låser att spärren står sist i kommandot.
- Långa kökörningar startas från cron, aldrig ur en Claude-session: en process som startats ur sessionen dör när sessionen tas ned.

## Uppföljning 2026-12-21 — pågående CI väntas in

Tonys beslut 2026-12-21, efter PR #2604 (issue #2601): en godkänd PR vars CI fortfarande pågår går inte till Tony. Kön pausar och tar upp den igen.

**Fyndet.** PR #2604 var en ren docs-PR och godkändes av granskaren 23:38. `ci.vanta()` väntar i högst `CI_TIMEOUT`, 30 minuter, och kontrollen *Psalm* stod fortfarande som pågående klockan 00:08. Den kontrollen skapas av GitHubs code scanning (`github-advanced-security`) och inte av `ci.yml`. `steg.nasta_steg()` gav då `tony` med skälet *"Godkänd, men CI … blev aldrig grönt (läge: pagar)"*, kön satte `needs-human` och stod still. Psalm blev grön 00:12. På tidigare docs-PR:er tar samma kontroll omkring 15 sekunder. Felet låg hos GitHub, inte i PR:en, och ingenting fanns för Tony att göra.

**Beslutet.**

- **Ett nytt steg, `vanta_ci`.** När granskningen är `godkänd` för head och CI-läget är `pagar` väljer `steg.nasta_steg()` steget `vanta_ci` i stället för `tony`. Kön tar då bort `in-progress`, sparar tillståndet och pausar körningen utan `needs-human` och utan notis. Nästa körning tar upp samma PR, eftersom kön är FIFO.
- **Ett tak på sex timmar per head.** Tillståndet minns vilken head som först sågs med pågående CI och när det var. Har CI på samma head pågått i `CI_PAGAR_TAK`, sex timmar, går PR:en till Tony som förut. Sex timmar är den längsta tid ett jobb i GitHub Actions får köra, så en kontroll som pågår längre än så blir aldrig klar. En ny head börjar om från noll.
- **Ett synligt spår.** Första gången en head väntas in skriver kön en kommentar på PR:en med de kontroller som pågår. Den kommentaren skrivs en gång per head, inte en gång per körning.
- **Resten är oförändrat.** `saknas` och `olasbar` på en godkänd PR går fortfarande till Tony, eftersom de redan har väntats in i `CI_REGISTRERING_TIMEOUT` och inte går över av sig själva. Rött CI, granskningen och arkitekten påverkas inte.

Stegen i Riktning 1 är därmed tio: `vanta_ci` kommer till.
