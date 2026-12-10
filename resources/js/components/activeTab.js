/*
 * Regeln för den aktiva fliken, se issue 100 · [[ADR-0042 Designsystemet]]
 * § Beslut, och M142 · issue #2243 · [[ADR-0050 Desktopdesignen]]
 * § Uppföljning 2026-12-09.
 *
 * **Regeln bor här och inte i en komponent.** Flikraden (`UiTabs.vue`) och
 * containerns meny i hjälten (`ContainerHeroNav.vue`) markerar samma flik ur
 * samma adress, och två kopior hade glidit isär. Det här är därför ett ställe
 * och ingen andra formulering: `activeTabKey(tabs, url)` tar flikarna och
 * adressen och svarar med den bästa flikens `key`, eller `null`.
 *
 * **Den aktiva fliken står i ADRESSEN, inte i komponentens tillstånd.** Samma
 * skäl som filtret i issue 59a § Beslut 1 och förekomsten i issue 95: en flik
 * man kan länka till är en flik man kan dela, och en som bara bor i minnet
 * försvinner vid en omladdning — eller, värre, står kvar och pekar fel när
 * webbläsaren går bakåt. `url` är därför enda källan; den som ändå lägger ett
 * tillstånd i en komponent får två sanningar så fort användaren klickar i
 * webbläsarens historik.
 *
 * **Träffen är en regel med två villkor, och båda behövs:**
 *
 *   1. **Sökvägen.** Flikens sökväg är lika med adressens, eller ett prefix av
 *      den vid en segmentgräns: `/containers/{ulid}` matchar
 *      `/containers/{ulid}/items/{ulid}`. Översiktens sökväg är ett prefix
 *      till varandra fliks — därav villkor 2.
 *   2. **Flikens EGNA parametrar.** Varje queryparameter som står i flikens
 *      `href` ska ha samma värde i adressen. Parametrar som bara finns i
 *      adressen ignoreras.
 *
 * Itemets sex flikar ligger på samma sökväg och skiljs bara av sin querysträng
 * — samma konstruktion som `?path=` i issue 95 — så en träff på sökvägen hade
 * tänt alla sex. Och en jämförelse av HELA adressen hade släckt fliken man står
 * på så fort en främmande parameter kom in: `?tab=relations&sort=name` är
 * ingen fliks `href`, och `sort` är issue 59a:s filter, inte flikens.
 *
 * Bland de flikar som matchar vinner den med **flest matchade parametrar**,
 * sedan den med **längst sökväg**, sedan den **första i listan**. Ordningen är
 * hela poängen och inte en detalj: det är så `?tab=relations&sort=name` blir
 * entydig, och så översikten slutar lysa på varje undersida.
 *
 * Två följder för anroparen, och de är bindande:
 *
 *   - **Översiktsfliken skrivs utan querysträng.** Den är vilotillståndet, och
 *     det är villkor 2 som gör den entydig.
 *   - **Regeln känner inte till parameterns namn.** Den jämför de parametrar
 *     anroparen råkar skriva i sin `href`; namnet väljs i issue 102 och ska
 *     vara engelskt (AGENTS.md § Språk i koden) — `tab`, inte `flik`.
 */

/*
 * En adress delad i sökväg och parametrar. `URLSearchParams` tolkar
 * procentkodning och `+` åt oss: `?tag=verk%20tyg` och `?tag=verk+tyg` är
 * samma värde, och en jämförelse på råtext hade sagt nej om det ena.
 */
function splitAddress(address) {
    const [path, query = ''] = address.split('?');

    return { path, params: new URLSearchParams(query) };
}

/*
 * Villkor 1 och 2 ovan, i den ordningen: sökvägen först, och sedan varje
 * parameter i flikens egen `href` mot adressen. Loopen går över FLIKENS
 * parametrar och slår upp dem i adressen — aldrig tvärtom, för det är så en
 * främmande parameter förblir ignorerad.
 */
function matches(tab, current) {
    if (current.path !== tab.path && !current.path.startsWith(`${tab.path}/`)) {
        return false;
    }

    for (const [name, value] of tab.params) {
        if (current.params.get(name) !== value) {
            return false;
        }
    }

    return true;
}

/*
 * Den aktiva fliken, läst ur adressen — se docblocken ovan för regeln och
 * rangordningen. `best` är kandidaten som leder; en senare flik tar över bara
 * när den är STRICKT bättre, och därför vinner den första i listan vid lika.
 */
export function activeTabKey(tabs, url) {
    const current = splitAddress(url);

    let best = null;

    for (const tab of tabs) {
        const address = splitAddress(tab.href);

        if (!matches(address, current)) {
            continue;
        }

        const matched = [...address.params].length;
        const better =
            best === null ||
            matched > best.matched ||
            (matched === best.matched && address.path.length > best.path.length);

        if (better) {
            best = { key: tab.key, matched, path: address.path };
        }
    }

    return best?.key ?? null;
}
