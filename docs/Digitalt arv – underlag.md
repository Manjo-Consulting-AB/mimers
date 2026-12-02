# Digitalt arv – underlag

Underlaget till [[ADR-0112 Konto efter dödsfall]]: hur andra tjänster gör, vad svensk rätt säger, och vad det betyder för Mimers. Sammanställt 2026-12-02.

**Källornas status.** Tjänsternas beskrivningar kommer från deras egna hjälpsidor. Ärvdabalken är kontrollerad mot Skatteverkets vägledning, inte mot SFS. Den tyska domen bygger på referat och har inte lästs i original. Det som ska stå i villkoren behöver juridisk granskning innan något byggs, se § 4.

Tillbaka till [[00 Index]].

## 1. Hur andra tjänster gör

Det finns två mönster. De tjänster som tagit frågan på allvar har båda.

### Förhandsutsedd kontakt

| Tjänst | Vem utser | Vad utlöser | Bevis om dödsfall | Vad kontakten får |
|---|---|---|---|---|
| **Bitwarden** *Emergency Access* | Kontoinnehavaren, och kontakten måste acceptera | Kontakten begär, och en väntetid som innehavaren valt löper. Den är minst ett dygn. Innehavaren kan godkänna eller neka under tiden. | Inget | *View* (läsa valvet, kan återkallas när som helst) eller *Takeover* (sätter nytt huvudlösenord, kan inte ångras utan att rotera lösenordet) |
| **Apple** *Legacy Contact* | Kontoinnehavaren, som ger kontakten en åtkomstnyckel | Kontakten begär med nyckeln | Dödsfallsintyg, granskas av Apple | Tillfällig åtkomst till ett eget legacy-konto med en kopia av datan. Apple kan inte ersätta en förlorad nyckel. |
| **Google** *Inactive Account Manager* | Kontoinnehavaren, högst tio kontakter, med en verifiering per telefonnummer | Inaktivitet under en period som innehavaren valt, 3–18 månader | Inget | Nedladdning av de tjänster innehavaren valt per kontakt. Kontot kan därefter raderas. |
| **Meta** *Legacy Contact* | Kontoinnehavaren | Profilen görs till en minnesprofil efter en anmälan som granskas | Granskning | Kan förvalta minnesprofilen. Kan inte logga in, inte läsa meddelanden och inte skriva i den avlidnes namn. |

### Ärende hos supporten

Google, Apple och Meta har alla ett formulär för anhöriga som inte har utsetts i förväg. Det som begärs är dödsfallsintyg, legitimation och ett underlag som visar att den som skriver har rätt att företräda den avlidne. Utfallet är att kontot stängs eller att innehåll lämnas ut, och det beslutas efter prövning från fall till fall. Google skriver uttryckligen att innehåll bara lämnas ut *in certain circumstances*.

### Det som alla gör lika

1. **Ingen loggar in som den avlidne.** Det som lämnas över är en kopia av datan eller rätten att förvalta, aldrig inloggningen. Bitwardens *Takeover* är undantaget, och det är också den form som inte går att ångra.
2. **En anmälan om dödsfall räcker aldrig ensam.** Antingen finns en väntetid som den levande innehavaren kan avbryta, eller så granskar personal ett underlag.
3. **Det som innehavaren själv bestämt i förväg går före det som anhöriga begär i efterhand.** Ett eget val går att verkställa utan bevis om dödsfallet, men bara efter en väntetid.

## 2. Svensk rätt

### Dödsboet

- **Dödsbodelägare** är efterlevande make eller sambo, arvingar och universella testamentstagare. De förvaltar boet **gemensamt** (ärvdabalken 18 kap. 1 §). En enskild delägare kan alltså inte ensam ta ut eller ta över något för boets räkning.
- Förvaltningen kan i stället ligga hos en **testamentsexekutor** eller en **boutredningsman** som tingsrätten förordnat (19 kap.). Då är det den personen som företräder boet.
- **Bouppteckningen** förrättas inom tre månader från dödsfallet och lämnas in till Skatteverket inom en månad efter förrättningen (20 kap. 1 och 8 §§). Skatteverket kan ge anstånd. När bouppteckningen är registrerad är den den handling som banker och andra godtar som bevis på vilka delägarna är. Proposition 2025/26:46 föreslår ändringar i 20 kap. Det är inte kontrollerat om den har antagits.
- Är tillgångarna små kan socialnämnden göra en **dödsboanmälan** i stället för en bouppteckning (20 kap. 8 a §).
- **Dödsfallsintyg med släktutredning** beställs hos Skatteverket. Det visar när personen dog och vilka de efterlevande släktingarna är, och det kan fås innan bouppteckningen är klar. Det visar däremot inte vem som får företräda boet om det finns flera delägare.

För Mimers betyder det här:

- **Under de första fyra månaderna** finns det i regel ingen registrerad bouppteckning. Underlaget är då dödsfallsintyget plus en fullmakt från samtliga delägare.
- **Efter bouppteckningen** är den registrerade bouppteckningen tillsammans med en fullmakt det starkaste underlaget. Har arvskiftet gjorts gäller arvskifteshandlingen.

### Testamente

Ett testamente har formkrav: det ska vara skriftligt och bevittnat av två vittnen (ärvdabalken 10 kap. 1 §). **Ett val i Mimers inställningar är därför inget testamente.** Om dödsboet gör anspråk på en container som innehavaren valt att lämna till en betrodd kontakt, är det inte självklart vem som har rätt. Se § 4.

### Digitalt arv

Sverige har ingen lag om digitalt arv, och någon prejudicerande dom är inte känd. Den närmaste jämförelsen är tyska Bundesgerichtshof, III ZR 183/17 (12 juli 2018). Domstolen fann att avtalet om ett användarkonto går över till arvingarna precis som annan egendom, och att varken telesekretessen eller dataskyddsrätten hindrade det. Domen är inte bindande i Sverige men visar riktningen: **innehållet i kontot hör till boet, och det är boet och inte en enskild anhörig som har rätt till det.**

### Dataskydd

- GDPR skyddar levande personer. Uppgifter om avlidna faller utanför förordningen, men medlemsstaterna får lagstifta om dem (skäl 27). Sverige har inte gjort det i dataskyddslagen.
- **Det betyder inte att ett dödsboärende saknar personuppgifter.** Släktutredningen innehåller levande släktingars personnummer, fullmakterna innehåller delägarnas namn och adresser, och containrarna kan innehålla uppgifter om levande personer, till exempel medlemmar och motparter i transaktioner. Ärendet behöver alltså en egen post i [[Registerförteckning]], med en rättslig grund och en gallringsfrist.
- Mimers är biträde för det användaren lagt in ([[Registerförteckning]] § Användarens innehåll). Kontoinnehavaren var den personuppgiftsansvarige. Efter dödsfallet är det dödsboet som för innehavarens talan.

## 3. Hur det ser ut i Mimers i dag

Det finns redan byggstenar som kan användas:

| Byggsten | Vad den kan bära |
|---|---|
| `ownership_transfer` och `AcceptOwnershipTransfer` | Att föra över en container till en efterlevande, med kvotprövning, flytt av förbrukning och en rad i `audit_log` |
| `container_access` med `read` | Läsrätt till en container utan att ägaren byts |
| Kontoexporten ([[ADR-0098 Kontoexporten]]) | En fullständig kopia till dödsboet |
| `DeleteAccount` | Radering när dödsboet begär det |
| `legal_hold` och `LegalHold::covers()` | Mönstret för att pausa hårdradering, som `DeletesDormantAccounts` och `EnforcesDowngrades` redan respekterar |
| `privacy_request` och `privacy:*` ([[ADR-0095 Integritetsbegäranden]]) | Mönstret för ärenden som personalen sköter med kommandon, med en händelselogg och en frist |

Det som går fel i dag när en användare dör:

1. **Kortet slutar fungera.** Kontot blir `read_only` med orsaken `payment_failed`, och nedgraderingen börjar.
2. **Kontot raderas efter 18 månader utan aktivitet**, med containrarna och utan någon spärr ([[Planer och kvoter]] § Kontolivscykel). Varningarna går till en adress som ingen läser.
3. **Medlemmarna i delade containrar** förlorar åtkomsten och det de själva lagt in när kontot raderas ([[ADR-0045 Radering av konto och person]] § Uppföljning 2026-11-14).
4. **Det finns ingen väg in för anhöriga.** De kan bara skriva till supporten, och supporten har inget verktyg. Nödlösningen är en `legal_hold` som pausar raderingen, men den är avsedd för rättsliga krav.
5. **Agenter och kalenderflöden** fortsätter att använda sina token så länge de inte återkallas.

## 4. Det som behöver juridisk granskning

Detta ska granskas av en jurist **innan** villkoren skrivs och koden byggs.

1. **Får Mimers verkställa en betrodd kontakt mot dödsboets vilja?** Valet är inget testamente. Förslaget i ADR:en är att valet är en instruktion inom avtalet, som Mimers följer om ingen invänder, men som pausas om dödsboet invänder innan den är verkställd. Är det hållbart?
2. **Ska Mimers ta emot invändningar från en enskild delägare,** eller bara från boet som helhet? Förslaget är att en enskild delägares invändning räcker för att pausa, men inte för att få något utlämnat.
3. **Vad måste villkoren säga?** Det gäller både den betrodda kontakten och dödsboärendet, och att avtalet upphör vid dödsfallet eller går över till boet.
4. **Gallringsfristen** för dödsboärendet. Det måste vägas mellan behovet av bevis om någon i efterhand ifrågasätter ett utlämnande (den allmänna preskriptionstiden är tio år, preskriptionslagen 2 §) och att släktutredningen innehåller levande personers uppgifter.
5. **Behöver Mimers kontrollera dödsfallet mot folkbokföringen?** SPAR visar om en person avregistrerats på grund av dödsfall, men Mimers lagrar inga personnummer, och ett avtal med SPAR är ett eget åtagande.

## Källor

- Bitwarden: [About Emergency Access](https://bitwarden.com/help/emergency-access/), [Request & Grant Emergency Access](https://bitwarden.com/help/request-and-grant-emergency-access/)
- Apple: [How to add a Legacy Contact](https://support.apple.com/102631), [Request access as a Legacy Contact](https://support.apple.com/102678)
- Google: [About Inactive Account Manager](https://support.google.com/accounts/answer/3036546)
- Meta: [Memorialization](https://transparency.meta.com/policies/community-standards/memorialization), [Adding a Legacy Contact](https://about.fb.com/news/2015/02/adding-a-legacy-contact/)
- Skatteverket: [Dödsfallsintyg med släktutredning](https://www.skatteverket.se/privat/folkbokforing/narenanhorigdor/dodsfallsintygmedslaktutredning), [När en anhörig dör](https://www.skatteverket.se/privat/folkbokforing/narenanhorigdor)
- Proposition 2025/26:46: [riksdagen.se](https://data.riksdagen.se/dokument/HD0346)
- BGH III ZR 183/17, referat: [Haufe](https://www.haufe.de/recht/familien-erbrecht/erben-duerfen-auf-facebook-konto-von-verstorbenen-zugreifen_220_457696.html), [beck-aktuell](https://www.beck-aktuell.de/daily/meldung/detail/UrteilsanmerkungFDErbR201808)
- GDPR skäl 27: [privacy-regulation.eu](https://www.privacy-regulation.eu/sv/r27.htm)
