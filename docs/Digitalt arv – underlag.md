# Digitalt arv – underlag

Underlaget till [[ADR-0112 Konto efter dödsfall]]: hur andra tjänster gör, vad svensk rätt säger, och vad det betyder för Mimers. Sammanställt 2026-12-02.

**Källornas status.** Tjänsternas beskrivningar kommer från deras egna hjälpsidor. RUFADAA, den franska artikel 85 och det europeiska arvsintyget bygger på sammanfattningar och har inte lästs i lagtext. Ärvdabalken är kontrollerad mot Skatteverkets vägledning, inte mot SFS. Den tyska domen bygger på referat och har inte lästs i original. Det som ska stå i villkoren behöver juridisk granskning innan något byggs, se § 5.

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

## 3. Utanför Sverige

De flesta kunder kommer inte att vara svenska, och Skatteverkets handlingar finns bara för den som var folkbokförd i Sverige. Avsnittet beskriver vad som gäller på de marknader som är troligast och vad som är gemensamt för dem.

### Vilket lands lag som gäller

Arvet följer **den avlidnes** lag, inte Mimers och inte villkorens. Inom EU (utom Danmark och Irland) är huvudregeln lagen i det land där den avlidne hade sin hemvist (förordning (EU) nr 650/2012). Villkoren kan bestämma vad avtalet med Mimers säger, men inte vem som ärver. **Mimers kan alltså inte bestämma vem som företräder ett dödsbo, bara vilka handlingar Mimers godtar som bevis på det.**

### Två länder har redan reglerat det digitala arvet, och båda ger det egna valet i tjänsten företräde

- **USA.** *Revised Uniform Fiduciary Access to Digital Assets Act* (RUFADAA) är antagen i de allra flesta delstaterna. Den bestämmer en rangordning: ett **verktyg i tjänsten** där användaren själv angett vem som får åtkomst går först, före testamente och fullmakt, och tjänstens villkor kommer sist. Det gäller så länge användaren kan ändra eller ta bort valet. Utan ett sådant val får en exekutor i regel bara en katalog över innehållet, inte innehållet självt, om testamentet inte uttryckligen säger något annat.
- **Frankrike.** Artikel 85 i *Loi Informatique et Libertés*, införd 2016 genom *Loi pour une République numérique*, låter en person ge **direktiv** om sina uppgifter efter döden. Särskilda direktiv registreras hos den personuppgiftsansvarige själv, och de binder arvingarna. Utan direktiv får arvingarna det som behövs för att avveckla boet.

Det betyder att den betrodda kontakten **inte bara är en bekvämlighet**. I USA och Frankrike är den sannolikt det rättsligt starkaste underlaget som finns, och den löser stora delar av konflikten i § 5.1 på just de marknaderna. Hur Mimers val ska utformas för att räknas som ett sådant verktyg och ett sådant direktiv är en fråga för granskningen.

### Handlingar som visar vem som företräder boet

Varje rättsordning har en handling för detta, men ingen av dem ser ut som en annan:

| Land eller område | Handling som visar behörigheten |
|---|---|
| Sverige | Bouppteckning och fullmakt från samtliga delägare, eller förordnande som boutredningsman eller testamentsexekutor (§ 2) |
| EU (utom Danmark och Irland) | **Europeiskt arvsintyg** (förordning 650/2012 art. 62–73). Det är gjort just för att visa ställning som arvinge, testamentsexekutor eller förvaltare i ett annat land, och har ett standardformulär som ser likadant ut i alla medlemsstater. Nationella handlingar finns vid sidan av, till exempel tyska *Erbschein* och franska *acte de notoriété*. |
| Storbritannien | *Grant of Probate* eller *Letters of Administration* (England och Wales), *Confirmation* (Skottland) |
| USA | *Letters Testamentary* eller *Letters of Administration* från en domstol. För små dödsbon ofta en *small estate affidavit*. |
| Övriga | Ett domstolsbeslut riktat till Mimers, i Apples form: det namnger den avlidne och kontot, den som ska få åtkomst och vad Mimers ska göra |

Gemensamt för dem: **de är utfärdade eller bestyrkta av en domstol, en notarie eller en myndighet.** Det är det kriterium som går att tillämpa överallt, utan att personalen behöver kunna varje lands arvsrätt.

### Hur de stora tjänsterna gör globalt

- **Apple** godtar dödsfallsintyg när det finns en Legacy Contact. Utan en sådan kräver Apple i USA och flera andra länder ett **domstolsbeslut** som namnger den som ska få åtkomst, och anger att kraven varierar per land. Utan domstolsbeslut går det bara att begära att kontot raderas.
- **Google** gör en prövning från fall till fall och lovar inget innehåll.

Ingen av dem försöker tolka varje lands arvsrätt. **De flyttar bevisbördan till en handling från en myndighet eller en domstol, och har en enklare väg för att stänga ett konto än för att få ut innehållet.**

### Praktiska frågor

- **Språk.** En handling på ett annat språk än engelska eller svenska behöver en översättning. Om den ska vara auktoriserad avgörs i granskningen.
- **Äkthet.** En utländsk offentlig handling kan bestyrkas med en *apostille* enligt Haagkonventionen 1961, och inom EU behövs det i regel inte (förordning (EU) 2016/1191). Att alltid kräva apostille vore tungt för de efterlevande. Ett rimligare förslag är att kräva den bara när handlingen ger anledning att tvivla.

## 4. Hur det ser ut i Mimers i dag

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

## 5. Det som behöver juridisk granskning

Detta ska granskas av en jurist **innan** villkoren skrivs och koden byggs.

1. **Får Mimers verkställa en betrodd kontakt mot dödsboets vilja?** Valet är inget testamente. Förslaget i ADR:en är att valet är en instruktion inom avtalet, som Mimers följer om ingen invänder, men som pausas om dödsboet invänder innan den är verkställd. Är det hållbart?
2. **Ska Mimers ta emot invändningar från en enskild delägare,** eller bara från boet som helhet? Förslaget är att en enskild delägares invändning räcker för att pausa, men inte för att få något utlämnat.
3. **Vad måste villkoren säga?** Det gäller både den betrodda kontakten och dödsboärendet, och att avtalet upphör vid dödsfallet eller går över till boet.
4. **Gallringsfristen** för dödsboärendet. Det måste vägas mellan behovet av bevis om någon i efterhand ifrågasätter ett utlämnande (den allmänna preskriptionstiden är tio år, preskriptionslagen 2 §) och att släktutredningen innehåller levande personers uppgifter.
5. **Behöver Mimers kontrollera dödsfallet mot folkbokföringen?** SPAR visar om en person avregistrerats på grund av dödsfall, men Mimers lagrar inga personnummer, och ett avtal med SPAR är ett eget åtagande.

6. **Granskningen måste vara internationell.** En svensk jurist kan bedöma villkoren och svensk rätt, men frågan om valet räknas som ett verktyg enligt RUFADAA och som ett direktiv enligt fransk rätt, och vilka handlingar som räcker i USA och Storbritannien, behöver någon med den kompetensen. Granskningen bör åtminstone täcka de marknader där Mimers först får kunder.
7. **Villkorens lagval.** Vilket lands lag avtalet med Mimers följer, och hur det samspelar med att arvet följer den avlidnes lag.

## Källor

- Bitwarden: [About Emergency Access](https://bitwarden.com/help/emergency-access/), [Request & Grant Emergency Access](https://bitwarden.com/help/request-and-grant-emergency-access/)
- Apple: [How to add a Legacy Contact](https://support.apple.com/102631), [Request access as a Legacy Contact](https://support.apple.com/102678)
- Google: [About Inactive Account Manager](https://support.google.com/accounts/answer/3036546)
- Meta: [Memorialization](https://transparency.meta.com/policies/community-standards/memorialization), [Adding a Legacy Contact](https://about.fb.com/news/2015/02/adding-a-legacy-contact/)
- Skatteverket: [Dödsfallsintyg med släktutredning](https://www.skatteverket.se/privat/folkbokforing/narenanhorigdor/dodsfallsintygmedslaktutredning), [När en anhörig dör](https://www.skatteverket.se/privat/folkbokforing/narenanhorigdor)
- Proposition 2025/26:46: [riksdagen.se](https://data.riksdagen.se/dokument/HD0346)
- BGH III ZR 183/17, referat: [Haufe](https://www.haufe.de/recht/familien-erbrecht/erben-duerfen-auf-facebook-konto-von-verstorbenen-zugreifen_220_457696.html), [beck-aktuell](https://www.beck-aktuell.de/daily/meldung/detail/UrteilsanmerkungFDErbR201808)
- RUFADAA: [Nolo](https://www.nolo.com/legal-encyclopedia/ufadaa.html), [FPA Journal](https://www.financialplanningassociation.org/article/journal/APR18-estate-planning-digital-assets-understanding-revised-uniform-fiduciary-access-digital-0)
- Frankrike, artikel 85: [CNIL, Mort numérique](https://www.cnil.fr/fr/mort-numerique-ou-eternite-virtuelle-que-deviennent-vos-donnees-apres-la-mort-0)
- Europeiskt arvsintyg, förordning 650/2012: [EUR-Lex](https://eur-lex.europa.eu/eli/reg/2012/650/2012-07-05), [art. 63](https://www.legislation.gov.uk/eur/2012/650/article/63)
- Apple utan Legacy Contact: [Request access to a deceased family member's Apple Account](https://support.apple.com/102431)
- GDPR skäl 27: [privacy-regulation.eu](https://www.privacy-regulation.eu/sv/r27.htm)
