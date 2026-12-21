# ADR-0130 · Sidopanelen fälls ihop

**Status:** Antagen 2026-12-20 · Bygger på [[ADR-0050 Desktopdesignen]] § 1 och [[ADR-0068 Itemets sida och skapandet]] § 2 · [[ADR-index]]

## Kontext

Sidopanelen från [[ADR-0050 Desktopdesignen]] § 1 är 256 px bred (`md:w-64` i `AppLayout.vue`) och står alltid utfälld över `md:`. Det finns inget sätt att ge innehållet den bredden (verifierat 2026-12-20).

Det är på itemets sida bredden tar slut först. Från `lg:` delar sidopanelen skärmen med struktur-, item- och kartpanelen. Kartan, trädet som tabell och rapporterna vill också ha bredd. Appen fäller redan ihop ytor på två ställen. Itemets struktur- och kartpanel fälls ihop till en smal list ([[ADR-0068 Itemets sida och skapandet]] § 2), och containerlistans rubriker fälls ihop ([[ADR-0050 Desktopdesignen]] § Uppföljning 2026-12-08). Båda sparar valet i `localStorage`.

Raderna i panelen har redan en ikon var ([[ADR-0057 Ikoner och typsnitt]] § 1). Containerlistan har namn som bara går att läsa i full bredd, och i panelen ritas varje container utan sin färg (issue 322).

## Beslut

Tonys beslut 2026-12-20:

1. **Sidopanelen kan fällas ihop till en smal rad med ikoner** över `md:`. Under `md:` är skalet oförändrat.
2. **I ihopfällt läge nås containrarna ur en flytande lista** som öppnas från ikonraden. Av tre vägar valdes den här. De andra två var att dölja containerlistan helt och att ge varje container en egen ikon i raden.

## Utformat av Claude

- **Knappen står överst i panelen.** Utfälld står den till höger om märket och bär ikonen `chevron-left`. Ihopfälld ersätter den märket och bär ikonen `chevron-right`. Ingen ny ikon behövs. Knappen har `aria-expanded`, och namnet är *Collapse menu* eller *Expand menu* ur `lang/`.
- **Valet sparas per webbläsare** i `localStorage` under `mimers.shell.panel`, med värdet `collapsed` eller inget, på samma sätt som itemets paneler. Läsning och skrivning ligger i `try`/`catch`, och saknas lagringen är panelen utfälld. Valet läses när layouten skapas, så att panelen inte hinner ritas utfälld och sedan hoppa ihop. **Förvalet är utfällt.** Panelen fälls aldrig ihop automatiskt vid någon bredd, eftersom valet är användarens.
- **Ihopfälld är panelen 64 px** (`md:w-16`). Innehållsytan tar resten, och ingen sida behöver ändras.
- **Varje rad visar bara sin ikon.** Ordet står kvar i DOM:en som `sr-only`, så radens tillgängliga namn är oförändrat, och samma ord står i `title` som tooltip för den som använder mus. Träffytan är fortfarande 44 px (`min-h-11 min-w-11`) med samma fokusring och samma markering för den aktiva raden. Inboxens antal blir en liten bricka i ikonens hörn, med *9+* över nio, som på notisklockan.
- **Containrarna blir en knapp.** I ihopfällt läge ritas varken containerlistan eller raden *Containers*. I stället står en knapp med ikonen `container` på containerlistans plats. Knappen har `aria-expanded` och `aria-controls`, namnet *Containers*, och den aktiva markeringen när sidans väg ligger under `/containers`.
- **Den flytande listan** står direkt till höger om ikonraden och är lika hög som skärmen. Den är 256 px bred och har egen skroll. Ytan är panelens mörka (`shell-tone bg-shell`) med en skugga. Överst står rubriken *Containers*, som är en länk till `/containers`, så att sidan går att nå även när raden är borta. Under rubriken står `ShellContainerList`, samma komponent som i den utfällda panelen, med grupperna, hopfällningen, *Add container* och de delade containrarna. Listan hämtas när den öppnas.
- **Den öppnas och stängs med ett klick, inte när muspekaren passerar.** Att öppna med muspekaren fungerar inte med tangentbord eller pekskärm, och listan öppnas av misstag när pekaren drar förbi. Escape stänger och lämnar fokus på knappen. Ett klick utanför stänger, och en navigering stänger. Knappen och listan följer mönstret för en utfällbar yta (disclosure), inte en meny. Det finns ingen fokusfälla och ingen `role="menu"`. Listan står direkt efter knappen i DOM:en, så att Tab går från knappen in i listan.
- **Favoriterna** får samma form: en knapp med ikonen `favorite` på favoriternas plats, bara när det finns favoriter, och den öppnar samma sorts flytande lista med favoritlistan. Bara en av de två listorna är öppen åt gången.
- **Hjälpen, papperskorgen, inställningarna och utloggningen** visar bara sina ikoner, som de andra raderna.
- **Mobilmenyn ändras inte.** `MobileMenu` ritar samma komponenter som förut, med orden utskrivna.
- **Itemets struktur- och kartpanel påverkas inte.** De fälls ihop var för sig, oberoende av sidopanelen.
- **Inget kortkommando** i den här omgången.

## Konsekvenser

- `ShellSections` får en propp som ritar raderna som bara ikoner, och den används bara av sidopanelen. Mobilmenyn skickar inte proppen.
- Tillståndet ägs av `AppLayout`. Den flytande listan blir en egen komponent, `ShellFlyout.vue`, som både containrarna och favoriterna använder.
- Proven som läser sidopanelens markup måste godta att containerlistan och favoriterna ritas villkorligt.

## Alternativ

**Dölj containerlistan i ihopfällt läge.** Det är enklast, men då ligger varje container två klick bort, via sidan `/containers`. Valdes bort av Tony.

**En ikon per container i raden.** Ikonerna saknar färg i panelen (issue 322), många containrar har samma ikon, och med många containrar blir raden en lång kolumn av ikoner som inte går att skilja åt. Valdes bort av Tony.

**Öppna listan när muspekaren vilar på knappen.** Det fungerar inte med tangentbord eller pekskärm, och listan öppnas av misstag. Valdes bort.

**Fäll ihop automatiskt mellan `lg:` och `xl:`.** Valdes bort, eftersom valet är användarens.

Byggs som issue 805–806 i [[M180 Sidopanelen fälls ihop]].
