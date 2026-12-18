import { nextTick, onBeforeUnmount } from 'vue';
import { router } from '@inertiajs/vue3';

/*
 * Flikradens ankare, se [[M174 Flikraden på itemets sida]] och
 * [[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-18.
 *
 * **Ankaret är en nolla hög och står direkt före den fastnande raden.** En
 * sticky rads egen `getBoundingClientRect()` visar den fastnade platsen, inte
 * var raden hör hemma i sidan. Ankaret rullar med innehållet och säger var
 * raden står: är dess topp negativ har raden fastnat ovanför fönstret.
 *
 * **Bara ett flikbyte flyttar sidan.** Ett besök är ett flikbyte när sökvägen
 * och `?path=` är desamma och `tab` har ett annat värde (saknad `tab` är
 * översikten). Stod raden på sin plats rör vi ingenting — `preserve-scroll`
 * håller sidan stilla. Hade den fastnat scrollar vi, när den nya fliken ritats
 * i `nextTick`, till `window.scrollY + ankarets top`: raden hamnar överst med
 * den nya flikens början direkt under.
 *
 * **Inertias händelser i stället för anroparens `onBefore`/`onSuccess`.**
 * Länkarna bor i `UiTabs` och på två ställen i översikten; att skicka
 * återkallelser genom flikraden och varje `<Link>` hade krävt nya proppar och
 * mer kod. Två globala lyssnare täcker alla länkarna, och `router.on` lämnar
 * tillbaka en funktion som tar bort dem vid avmonteringen.
 *
 * **`before` fångar toppen, `success` scrollar.** En förhämtning vid hovring
 * utlöser också `before`, men bär `visit.prefetch` och räknas därför inte som
 * ett besök. Värdet bor på modulnivå eftersom ett flikbyte är ett nytt besök
 * som monterar om sidan: den gamla instansen mäter toppen, den nya scrollar.
 * Ett annat besök nollställer värdet, så ett avbrutet byte inte smittar nästa.
 */

/* Saknad `tab` är översikten — samma regel som vyn och `activeTab.js`. */
const tabOf = (url) => url.searchParams.get('tab') ?? 'overview';

/*
 * Är övergången ett flikbyte på samma sida? Sökvägen och `?path=` måste vara
 * identiska; ett byte av item eller förekomst är en ny sida och följer inte
 * flikregeln.
 */
function isTabSwitch(from, to) {
    return from.pathname === to.pathname
        && (from.searchParams.get('path') ?? null) === (to.searchParams.get('path') ?? null)
        && tabOf(from) !== tabOf(to);
}

/* Ankarets topp under ett pågående flikbyte, eller `null`. */
let pendingTop = null;

export function useTabAnchor(anchor) {
    const removeBefore = router.on('before', (event) => {
        const visit = event.detail.visit;

        if (visit.prefetch) {
            return;
        }

        pendingTop = null;

        if (! isTabSwitch(new URL(window.location.href), visit.url)) {
            return;
        }

        const top = anchor.value?.getBoundingClientRect().top ?? 0;

        if (top < 0) {
            pendingTop = top;
        }
    });

    const removeSuccess = router.on('success', () => {
        if (pendingTop === null) {
            return;
        }

        const top = pendingTop;
        pendingTop = null;

        nextTick(() => {
            window.scrollTo({ top: window.scrollY + top, behavior: 'instant' });
        });
    });

    onBeforeUnmount(() => {
        removeBefore();
        removeSuccess();
    });
}
