# ADR-0106 Ändringsloggen

**Status:** Antagen 2026-11-29 · Kompletterad 2026-11-30 (notis i klockan) · Kompletterad 2026-12-26 (hur en post skrivs) · Kompletterad 2026-12-27 (tysta versioner syns som en rad) · Bygger på [[ADR-0018 Utvecklingsprocess och deploy]] § Befordranstakt och [[ADR-0034 Engelska vid lansering]], som båda gäller oförändrat · [[ADR-index]]

Tonys beslut 2026-11-29: sidan är publik, bara på engelska, och texten skrivs i issuen.

## Kontext

- Vi skeppar ofta. Det gäller produkten, processen och sådant vi rättar åt betatestarna. Utifrån syns bara versionsnumret i sidfoten (`common.footer` i `AppLayout.vue`, ur `config('app.version')`). Det tickar upp utan att säga vad som ändrats.
- En betatestare som rapporterat ett fel får inget svar på om rapporten ledde någonstans, utom att någon säger det personligen.
- Release notes finns redan, men de är interna. Releaseritualen ([[Pipeline]] § Releaseritualen, steg 5) skriver dem på svenska, grupperade per milstolpe. De handlar lika mycket om omfångslinten och MariaDB-sviten som om sådant en användare märker.
- [[ADR-0087 MCP-server för agenter]] Riktning 15 utlovar *"en öppen ändringslogg för MCP-verktygen, där varje avveckling står med datum"*. Den finns inte. Avvecklingen av `costs_*` i issue 528 ([[ADR-0102 Transaktioner på items]]) står bara i verktygsbeskrivningen.
- [[ADR-0018 Utvecklingsprocess och deploy]] § Befordranstakt har redan konstaterat att release notes som skrivs efteråt, som en sammanfattning, inte är en text någon granskar.

## Beslut

### Riktning 1, en publik sida

`GET /changelog`, med ruttnamnet `info.changelog`, är en sida som når både gäster och inloggade, på samma sätt som `/help` och `/contact`. Sidan heter *What's new*. Den visar en post per release, nyast först. Varje post har ett ankare med versionen (`/changelog#v0.14.0`).

Versionsnumret i sidfoten blir en länk till postens ankare. Sidfoten på de publika sidorna länkar också till sidan.

### Riktning 2, bara engelska, och texten översätts aldrig

Sidan är på engelska ([[ADR-0034 Engelska vid lansering]]). Till skillnad från hjälpen ([[ADR-0094 Hjälpcentret]] § 2) ligger innehållet inte under `lang/{locale}/`. Det ska inte översättas, inte heller den dag ett andra språk kommer. En ändringslogg är historik. Att översätta poster om releaser som redan är ute är arbete som ingen läsare får något ut av. Gränssnittets egna strängar runt posterna, som rubriken och etiketterna, går genom `lang/` som vanligt.

Undantaget från AGENTS.md § Språk i koden är snävt: användartexten i valvet (Riktning 4) är engelsk, eftersom den visas för användaren som den är skriven. Allt annat i valvet är svenska som förut.

### Riktning 3, en post per release

Sidan följer releaserna, inte commitarna och inte milstolparna. Milstolpen är befordringsenheten ([[ADR-0018 Utvecklingsprocess och deploy]] § Befordranstakt), men en användare vet inte vad en milstolpe är, och en release kan bära flera. Inom en post grupperas raderna efter slag:

| Slag | Rubrik på sidan | När |
|---|---|---|
| `new` | *New* | något användaren inte kunde göra förut |
| `improved` | *Improved* | något som fanns och blivit bättre |
| `fixed` | *Fixed* | ett fel som är rättat |
| `mcp` | *For AI agents* | ändringar i MCP-verktygen, varje avveckling med datum när verktyget tas bort |

Raden *For AI agents* uppfyller ADR-0087:s utlovade ändringslogg. Ingen egen sida behövs för den.

En release där inget har en användartext får ändå en post med en enda fast rad, *Maintenance and behind-the-scenes improvements.* Annars hade versionen i sidfoten länkat till ett ankare som inte finns.

### Riktning 4, användartexten skrivs när issuen skrivs

Varje issue i valvet får raden `**Användartext:**` direkt under `**Axlar:**`. Raden har ett av slagen ovan och en mening på engelska:

```markdown
**Användartext:** `fixed` Task reminders no longer arrive twice when a schedule is edited.
```

- **Internt arbete** markeras uttryckligen: `**Användartext:** —`. Ett streck betyder att issuen inte syns på sidan. En rad som saknas är ett fel (Riktning 7), inte ett streck, så att en bortglömd text inte kan se ut som ett beslut.
- **Texten är skriven för användaren.** Den säger vad användaren märker, inte vad koden gör. Ingen klass, ingen tabell, inget issuenummer.
- **Betatestarnas fynd** får gärna säga att de kom från en rapport, som *"Reported by a beta tester."* De nämner aldrig vem som rapporterade och beskriver aldrig innehåll ur någons data.
- **Bara det som är släppt.** Texten beskriver vad issuen levererar. Den lovar inget om framtiden.

Texten granskas i docs-PR:en tillsammans med resten av milstolpen. Det är där den blir granskad, och inte i efterhand.

Fältet ligger i valvet, inte i GitHub-mallen `agent_task.yml`. Valvet äger vilket arbete som finns och varför ([[Backlog]], ingressen), och vad användaren får är en del av varför. Mallen synkas dessutom från ai-standards och delas med andra repon.

En issue som byggs som flera delar (`Byggd som:`) har fortfarande en användartext, eftersom den är ett stycke arbete för användaren. En issue som bara finns i GitHub, som en rättelse skriven direkt där, får texten i en kommentar med samma rad. Releaseritualen letar där också.

### Riktning 5, posterna är filer i repot

Varje post är en markdownfil, `resources/changelog/{version}.md`, med front matter som läses med `symfony/yaml` (redan godkänt i [[ADR-0094 Hjälpcentret]] § 1):

```markdown
---
version: v0.14.0
date: 2026-12-03
---

## New
- …

## Fixed
- …
```

- **`date`** är releasedagen och skrivs för hand. Utrullningen saknar `.git` (samma skäl som `updated` i [[ADR-0094 Hjälpcentret]] § 1).
- **Rubrikerna** är de fasta från Riktning 3, i den ordningen. En rubrik utan rader utelämnas.
- **Rendering** sker på servern som i hjälpen ([[ADR-0066 Itemets anteckning]]: `html_input: strip`, `allow_unsafe_links: false`).
- Ingen tabell, ingen adminsida och ingen redigering i appen. En post rättas genom en PR, precis som en hjälpartikel.

### Riktning 6, posten skrivs i releaseritualen, före taggen

Releaseritualen får ett nytt steg mellan steg 1 (milstolpen är stängd) och steg 2 (taggen pushas):

1. Samla användartexterna från varje issue som ingår i releasen, alltså varje milstolpe sedan förra taggen plus GitHub-issuer som bara finns där.
2. Skriv `resources/changelog/{version}.md`, grupperad efter slag. Raderna får jämkas så att de läses som en helhet. De får inte skrivas om till något nytt.
3. Lägg posten i en PR och merga den innan taggen sätts. Taggen ska bära sin egen post, annars visar produktionen en version som sidan inte känner till.

`/retro` punkt 5 föreslår redan nästa version med utkast till release notes. Nu föreslår den också posten. GitHub-releasens interna noter står kvar som de är: på svenska, per milstolpe och för oss.

En patchrelease (`v0.14.1`) får en post på samma sätt.

### Riktning 7, två grindar

- **Ett prov i sviten** läser `docs/Backlog/` som text, som proven under `tests/Feature/Dokumentation/` redan gör. Det kontrollerar att varje issue från och med nummer 552, den första i milstolpen som bygger den här ADR:en, har raden `**Användartext:**`, och att raden antingen är ett streck eller börjar med ett av de fyra slagen följt av en mening. Äldre issues får ingen text i efterhand. Samma prov kontrollerar att varje fil i `resources/changelog/` har giltig front matter, att filnamnet är lika med `version` och att rubrikerna bara är de fyra fasta.
- **Staging vägrar en tagg utan post.** `staging.yml` fäller bygget när taggen `vX.Y.Z` saknar `resources/changelog/vX.Y.Z.md`. Sviten kan inte göra den kontrollen, eftersom versionen i testmiljön alltid är `dev`. Eftersom produktionen bara befordrar en artefakt som staging byggt grönt ([[Pipeline]] § Releaseritualen steg 3) når ingen version produktionen utan sin post. `workflow_dispatch` på en otaggad commit kontrolleras inte.

### Riktning 8, sökmotorer och flöden

Sidan ritas som hjälpen, utan serverrendering. Servern skriver titel, beskrivning och kanonisk adress ([[ADR-0094 Hjälpcentret]] § 10). Ett RSS- eller Atom-flöde ingår inte nu (se Medvetet utanför).

## Tillägg 2026-11-30, notis i klockan

Tonys beslut 2026-11-30: en ny version ska synas i klockan, med en länk till sidan. Bara en notis, inget utskick.

- **Mottagare.** När en version med en post i `resources/changelog/` rullas ut får varje aktiv användare en notis av typen `release.published` i appen, med versionen och en länk till `/changelog#{version}`. *Aktiv* betyder en användare med verifierad e-postadress som är medlem i minst ett konto med status `active`.
- **Kanal och växel.** Bara i appen. Typen har ingen mejlkanal, ingen veckosammanfattning och ingen webhook. Den går att stänga av under `/settings/notifications` och är påslagen som förval.
- **Varje release.** Varje release med en post ger en notis, också en patchrelease.
- **Utlösaren** är ett steg i `deploy/deploy.sh` efter `artisan up`: `php "$APP/current/artisan" changelog:announce || true`. Kommandot gör ingenting när versionen saknar en post. En notis som inte kan skapas får aldrig fälla en utrullning som redan är live. `dedupe_key` `release.published:{version}:{user-ulid}` gör kommandot ofarligt att köra om. Steget körs på staging också, eftersom `deploy.sh` är gemensam ([[Pipeline]] § `deploy/deploy.sh`).
- **Inget tillstånd utöver notisen.** Notisen är inte en markering för *nytt sedan senaste besöket* och inte en dialog. Tillståndet per användare är notisens egen rad och dess `read_at` ([[ADR-0077 Notislistan i appen]]). Därför krävs ingen ny kolumn. Typen beskrivs i [[Notiser]] § notification.

## Tillägg 2026-12-26, hur en post skrivs

Tonys beslut 2026-12-26: loggen säger för mycket och är för torr. Varje användartext blev en egen rad, och v0.75.0 fick 35. Tonen nedan är Tonys beslut samma dag.

Tillägget ersätter Riktning 3:s gruppering efter slag (och dess fasta underhållsrad), Riktning 6 punkt 2 (*får inte skrivas om till något nytt*) och *Varje release* i Tillägg 2026-11-30. Därmed ersätts också rubrikerna i Riktning 5 och 7.

### Reglerna

1. **Välj, räkna inte upp.** Högst fem punkter. Resten utelämnas eller samlas i sista raden *Plus smaller fixes and polish.*
2. **Rubriken** säger vad det största är för läsaren, högst 60 tecken och utan punkt. **Ingressen** är några korta meningar om nyttan, högst 300 tecken.
3. **Tilltala läsaren med *you*.** Säg vad som går att göra nu, inte vad som ändrats på en sida. En punkt är högst 170 tecken och får börja med några ord i fetstil.
4. **Skriv som en person, med en gnutta humor.** Rösten är torr underdrift, lite självironi och vardagsbilder: saker får ha en egen vilja, en bisats får stå inom parentes och läsaren tilltalas som en vän. Ungefär ett leende per post räcker.
   - **Informationen kommer först.** Stryks skämtet ska meningen fortfarande säga vad som är nytt.
   - **Vi skämtar om oss själva och om vardagen**, aldrig om läsaren, om andra företag eller om någons data.
   - **Inga skämt** om dödsfall, radering, säkerhet, integritet, förlorad data eller pengar vi har dragit fel.
   - Inga utropstecken, inga säljord, inga emojier, inget internt språk och inga skämt som bara fungerar på svenska.
5. **Inget internt.** Inte startsidan, layoutdetaljer, texter i villkoren eller hur en säkerhetsbrist såg ut.
6. **Bara det som går att använda i produktionen.** Det som är avstängt där, till exempel köp när `PADDLE_ENABLED` är av, nämns först i posten för den release då det slås på.
7. **Varje påstående kommer ur en användartext.** Texterna är råmaterialet. De får skrivas om och slås ihop, men inget får läggas till eller lovas.
8. **En release utan något av värde för läsaren är tyst.** Den har en fil, syns som en rad på sidan (Tillägg 2026-12-27) och ger ingen notis.
9. **AI-agenter** har kvar avsnittet `## For AI agents`, högst tre punkter. Där får det vara tekniskt, och där aviseras ändringar i MCP ([[ADR-0087 MCP-server för agenter]] Riktning 15).
10. **En publicerad post får rättas i efterhand** genom en PR. Version och datum ändras aldrig.
11. **Posten skrivs aldrig av byggkön.** Den skrivs i leveranssessionen av den starkaste tillgängliga modellen (i dag Opus, aldrig Sonnet eller Haiku), och Tony godkänner texten genom att merga. En issue som rör gamla poster bär de färdiga texterna, och den som bygger klistrar in dem ordagrant.

Exempel på rösten:

| Så här inte | Så här |
|---|---|
| *Files can be dragged straight onto an item's Documents tab.* | *Drop it like it's a PDF* |
| *A task can have an assignee: someone with edit access to the item.* | *Somebody should really do that. Now you can say who.* |
| *Fixed an issue where search used an outdated term.* | *Search now searches for what you typed. We agree, it should have done that all along.* |

Issuernas `**Användartext:**` är oförändrad, med samma fyra slag.

### Formatet

Front matter får `title` eller `quiet: true`, aldrig båda:

```markdown
---
version: v0.77.0
date: 2027-01-04
title: "Where did it all go?"
---

See one currency and one period at a time, and how it compares with the one before.

- **Settings, sorted.** The menu is grouped, and your plan and family are on the same page.

Plus smaller fixes and polish.

## For AI agents

- Agents can …
```

- Validatorn prövar reglerna som går att räkna: `title` och dess längd, ingressen först, antalet punkter, punkternas längd, och att `## For AI agents` är enda rubriken.
- En tyst post prövas bara på version och datum. Brödtexten får vara tom eller vad som helst.
- **Övergång:** en fil utan både `title` och `quiet` prövas och visas som före tillägget, så att sidan fungerar tills de gamla posterna är omskrivna. Den issue som skriver om dem tar bort övergången.

### Sidan och notisen

Rubriken är `title`, med version och datum på en mindre rad under. `id` är fortfarande versionen, så att gamla länkar fungerar. En tyst post visas som en rad (Tillägg 2026-12-27). `changelog:announce` skapar ingenting för en tyst version.

## Tillägg 2026-12-27, tysta versioner syns som en rad

Tonys beslut 2026-12-27: versionen i sidfoten ska alltid finnas i ändringsloggen. Sedan tillägget 2026-12-26 länkade sidfoten till ett ankare som saknades när den utrullade versionen var tyst, och sidan öppnades från början med en äldre version överst. Läsaren kunde inte se om loggen var inaktuell.

1. **En tyst version visas som en rad** på sin plats i ordningen: versionen, datumet och *Maintenance and behind-the-scenes improvements.*, i liten stil och utan rubrik. Versionen är `id`, så länken i sidfoten leder rätt.
2. **Texten är sidans egen** och finns på båda språken. Brödtexten i en tyst fil visas aldrig, eftersom den inte är skriven eller prövad som en post.
3. **Notisen är oförändrad.** En tyst version ger ingen notis.
4. **Reglerna för när en release är tyst är oförändrade**, liksom filformatet.

Tillägget ersätter *syns inte på sidan* i regel 8 och *Tysta poster visas inte* i tillägget 2026-12-26.

Alternativet att bara förklara saken överst på sidan när den senaste versionen är tyst valdes bort: äldre länkar till tysta versioner hade fortfarande lett fel.

## Medvetet utanför

- **En markering i appen** om att något är nytt sedan senaste besöket, eller en dialog efter inloggning. Det kräver ett tillstånd per användare. Det är en egen fråga och hör hemma i [[Tankar]]. Notisen i klockan vid utrullning beslutades i tillägget 2026-11-30; markeringen och dialogen ligger fortfarande utanför.
- **RSS eller Atom.** Billigt att lägga till när posterna väl är filer, men ingen har bett om det.
- **Mejl om nya releaser.** Det är ett utskick med samtycke och avregistrering ([[Notiser]]), inte en sida.
- **En färdplan.** Sidan visar vad som är släppt, aldrig vad som kommer.
- **Att skriva in historiken.** Sidan börjar vid den första releasen efter att milstolpen byggts. Äldre releaser får ingen post.

## Motivering

**Betatestaren ska se att rapporten ledde någonstans.** Ett *Fixed* med *"Reported by a beta tester"* är det billigaste sättet att få nästa rapport. I dag kräver samma sak att någon skriver personligen.

**Texten skrivs när någon fortfarande vet vad issuen är till för.** Den som skriver issuen vet redan vad användaren ska märka, eftersom det är skälet till att issuen finns. Vid releasen, en eller flera milstolpar senare, måste samma sak rekonstrueras ur commitrubriker som *"Notistypsledet i omfångslinten räknar inte felkoder och ruttnamn"*. ADR-0018 har redan visat att en text som skrivs efteråt inte granskas.

**Ett streck i stället för ett tomt fält.** Hälften av det vi skeppar är internt. Är frånvaron av en text tillåten går det inte att skilja *"det här märks inte"* från *"glömde"*. Grinden i Riktning 7 kan bara fälla det senare om det förra skrivs ut.

**Filer, inte en tabell.** Posterna ändras bara vid en release, av oss, och ska granskas. En PR gör allt det. En tabell hade krävt en adminsida för att göra samma sak sämre. Hjälpen har redan visat att mönstret fungerar ([[ADR-0094 Hjälpcentret]]).

**Per release, inte per milstolpe.** Versionsnumret är det användaren ser. Sidan ska svara på frågan *"vad ändrades i den här versionen"*, och milstolparna är vår planering, inte deras.

## Konsekvenser

- En ny rutt `/changelog` (`info.changelog`), en tunn kontroller ([[ADR-0024 Tunna controllers och actions]]), en action som läser och renderar `resources/changelog/` och en sida `Changelog`.
- Sidfotens version i `AppLayout.vue` blir en länk, och de publika sidornas sidfot får en länk till sidan. Nya nycklar under `info.*` och `common.*` i `lang/en/`.
- [[Pipeline]] § Releaseritualen får steget i Riktning 6, och `.claude/commands/retro.md` punkt 5 får posten.
- [[Backlog]] får en rad i ingressen om `**Användartext:**`, och varje ny issue bär raden från och med milstolpen som bygger den här ADR:en.
- Ett nytt prov under `tests/Feature/Dokumentation/` och ett nytt steg i `staging.yml`, enligt Riktning 7.
- [[ADR-0087 MCP-server för agenter]] Riktning 15: den öppna ändringsloggen är avsnittet *For AI agents*.
- Den första posten skrivs i releasen efter att milstolpen är byggd.
- Inget i datamodellen ändras, och inga nya paket behövs.
- Issue 561.

## Alternativ som valts bort

- **Texten skrivs av den som kör releasen.** Det blir en text skriven i efterhand, som ADR-0018 redan valt bort som granskningsbar. Valdes bort på Tonys beslut 2026-11-29.
- **Texten i GitHub-mallen `agent_task.yml`.** Mallen synkas från ai-standards och gäller fler repon. Dessutom är det valvet som äger varför ett arbete finns.
- **Generera sidan ur commitrubrikerna eller GitHubs automatiska release notes.** Rubrikerna är på svenska, skrivna för oss och lika många för processen som för produkten.
- **Sidan bara för inloggade.** Då når den inte den som funderar på att börja använda Mimers, och en aktiv ändringslogg är ett av de få sätt en liten produkt kan visa att den lever. Valdes bort på Tonys beslut 2026-11-29.
- **Både svenska och engelska.** Strider mot [[ADR-0034 Engelska vid lansering]]. Valdes bort på Tonys beslut 2026-11-29.
- **En tjänst utifrån för ändringsloggar.** Ännu en leverantör i [[Registerförteckning]] för något som är en markdownfil per release.
