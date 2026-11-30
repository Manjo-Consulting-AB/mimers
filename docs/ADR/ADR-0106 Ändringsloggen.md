# ADR-0106 Ändringsloggen

**Status:** Antagen 2026-11-29 · Kompletterad 2026-11-30 (notis i klockan) · Bygger på [[ADR-0018 Utvecklingsprocess och deploy]] § Befordranstakt och [[ADR-0034 Engelska vid lansering]], som båda gäller oförändrat · [[ADR-index]]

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
