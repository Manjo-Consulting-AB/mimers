import { onBeforeUnmount } from 'vue';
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
 * håller sidan stilla. Hade den fastnat scrollar vi till `window.scrollY +
 * ankarets top`: raden hamnar överst med den nya flikens början direkt under.
 *
 * **Sidan scrollas före besöket, i `before`.** Ankaret står på samma plats i
 * sidan före och efter bytet, och ytan under raden är minst en fönsterhöjd
 * (`min-h-dvh`, punkt 4), så raden kan redan stå överst när den nya fliken
 * ritas — inget behöver vänta på att den nya fliken ritas. Att scrolla efter
 * bytet nådde inte fram i webbläsaren (M175): `success` kommer inifrån View
 * Transition, och `preserve-scroll` håller i stället den nya platsen kvar.
 *
 * **Inertias händelser i stället för anroparens `onBefore`/`onSuccess`.**
 * Länkarna bor i `UiTabs` och på två ställen i översikten; att skicka
 * återkallelser genom flikraden och varje `<Link>` hade krävt nya proppar och
 * mer kod. En global lyssnare täcker alla länkarna, och `router.on` lämnar
 * tillbaka en funktion som tar bort den vid avmonteringen.
 *
 * **En förhämtning räknas inte.** En förhämtning vid hovring utlöser också
 * `before`, men bär `visit.prefetch` och scrollar därför aldrig.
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

export function useTabAnchor(anchor) {
    const removeBefore = router.on('before', (event) => {
        const visit = event.detail.visit;

        if (visit.prefetch) {
            return;
        }

        if (! isTabSwitch(new URL(window.location.href), visit.url)) {
            return;
        }

        const top = anchor.value?.getBoundingClientRect().top ?? 0;

        if (top < 0) {
            window.scrollTo({ top: window.scrollY + top, behavior: 'instant' });
        }
    });

    onBeforeUnmount(() => {
        removeBefore();
    });
}
