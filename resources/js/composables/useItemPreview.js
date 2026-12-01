import { onBeforeUnmount, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { useTranslations } from './useTranslations.js';

/*
 * Förhandsvisningens hämtning, se issue 576 ·
 * [[ADR-0110 Kartans förhandsvisning]] § 9 och 13.
 *
 * **Kartan får inte kännas trög.** Med mus öppnas varken rutan eller anropet
 * förrän pekaren stått stilla på noden i `HOVER_DELAY` millisekunder.
 * Tangentbordsfokus hämtar direkt: den som tabbar till en nod har redan valt
 * den, och en fördröjning där hade bara känts som en trög meny.
 *
 * **Ett anrop i taget.** Ett nytt anrop avbryter det förra med
 * `AbortController`, och ett svar för en nod som inte längre är aktiv ritas
 * aldrig — kontrollen på `active` sker både när svaret kommer och i
 * `catch`, så ett avbrutet anrop inte heller hinner sätta ett fel.
 *
 * **Cachen lever per sida.** `cache` är modulens och töms på
 * `router.on('navigate')`: en nod man återvänder till under samma besök visas
 * direkt, men en Inertia-navigering till en annan sida lämnar inget kvar.
 *
 * **Stängningen väntar.** Rutan stänger `CLOSE_DELAY` millisekunder efter att
 * pekaren lämnat både noden och rutan, så att pekaren hinner gå in i rutan
 * genom bryggan i `ItemPreview.vue`. En nod som har tangentbordsfokus stänger
 * inte på att pekaren lämnar den: fokus äger rutan.
 *
 * **Skärmläsaren får en mening, inte en tabell.** `announcement` skrivs bara
 * för en nod som fortfarande har fokus, och en nod meddelas högst en gång per
 * fokus (`announcedFor`). *Loading preview…* skrivs först om hämtningen tar
 * mer än en sekund; felet skrivs bara om noden inte redan lämnats.
 *
 * **Escape fångas på fönstret.** Rutan kan vara öppen vid ren mushovring, då
 * ligger fokus utanför kartan och en `@keydown` på kartans rot ser aldrig
 * tangenten. Lyssnaren sitter därför på `window` i fångstfasen — båda kartorna
 * delar den — och är bara registrerad medan `active` är satt. Den stoppar
 * händelsen så att helskärmens lager från 575 inte stängs samtidigt (§ 12),
 * och lämnar en öppen `<dialog>` ifred: dialogen är ett lager över rutan och
 * äger sin egen Escape.
 *
 * **Tre lager, en nod** (issue 577 · [[ADR-0110 Kartans förhandsvisning]]
 * § 10–13). `mode` säger vilket lager som visas för `active`: `hover` (rutan
 * vid hovring och fokus, 576), `sheet` (bottenarket vid ett tryck) eller
 * `interactive` (tangentbordsläget). Escape stänger det översta först —
 * `interactive`, sedan `sheet`, sedan rutan — och `stopPropagation` håller
 * tangenten borta från helskärmen. Fokus går tillbaka till noden varje gång.
 * Live-regionen töms när ett lager öppnas och skrivs inte i medan `sheet` eller
 * `interactive` är öppet; *Preview loaded* är det enda undantaget, en gång, när
 * läget öppnats innan svaret kommit (§ 13).
 */

/** Pekaren ska stå stilla så här länge innan rutan öppnas (ADR-0110 § 9). */
const HOVER_DELAY = 150;

/** Så länge väntar rutan innan den stänger (ADR-0110 § 9). */
const CLOSE_DELAY = 250;

/** *Loading preview…* först efter den här tiden (ADR-0110 § 13). */
const LOADING_ANNOUNCE_DELAY = 1000;

/** Grupperna i `ListTodo`:s ordning, samma ord som uppgiftslistan. */
const SUMMARY_GROUPS = ['overdue', 'today', 'this_week', 'upcoming', 'no_date'];

/* En cache per item-ULID, så länge sidan lever. Töms vid navigering. */
const cache = new Map();
let clearsOnNavigate = false;

function clearCacheOnNavigate() {
    if (clearsOnNavigate) {
        return;
    }

    clearsOnNavigate = true;
    router.on('navigate', () => cache.clear());
}

export function useItemPreview(containerUlid) {
    clearCacheOnNavigate();

    const { t } = useTranslations();

    /* Noden som rutan visar: kartans data plus `anchor`, DOM-elementet. */
    const active = ref(null);
    /* Lagret som visas för `active`: `hover`, `sheet` eller `interactive`. */
    const mode = ref(null);
    /* Svaret från `GET …/items/{item}/preview`, eller null medan det hämtas. */
    const data = ref(null);
    const loading = ref(false);
    const failed = ref(false);
    /* Meningen som live-regionen i kartan läser upp. */
    const announcement = ref('');

    /* Noden som har tangentbordsfokus, och den som redan meddelats. */
    const focusedUlid = ref(null);
    const announcedFor = ref(null);

    let openTimer = null;
    let closeTimer = null;
    let loadingTimer = null;
    let controller = null;
    /* *Preview loaded* läses högst en gång per öppnat interaktivt läge. */
    let loadedAnnounced = false;

    const urlFor = (ulid) => `/containers/${containerUlid}/items/${ulid}/preview`;

    function summary(payload) {
        const counts = payload?.tasks?.counts ?? {};
        const parts = SUMMARY_GROUPS
            .filter((group) => (counts[group] ?? 0) > 0)
            .map((group) => t('item.preview.summary_group', {
                count: counts[group],
                group: t(`todo.group.${group}`),
            }));

        return parts.length === 0
            ? t('item.preview.summary_none')
            : t('item.preview.summary', { counts: parts.join(', ') });
    }

    function maybeAnnounce(ulid, payload) {
        // Ett öppet ark eller tangentbordsläge äger uppläsningen: bara
        // *Preview loaded* får skrivas dit, och bara en gång (§ 13).
        if (mode.value !== 'hover') {
            return;
        }

        // Fokus har lämnat noden, eller noden har redan meddelats i det här
        // fokuset: regionen ska stå still.
        if (focusedUlid.value !== ulid || announcedFor.value === ulid) {
            return;
        }

        announcedFor.value = ulid;
        announcement.value = summary(payload);
    }

    function clearTimers() {
        clearTimeout(openTimer);
        clearTimeout(closeTimer);
        clearTimeout(loadingTimer);
        openTimer = null;
        closeTimer = null;
        loadingTimer = null;
    }

    function fetchPreview(ulid) {
        controller?.abort();
        clearTimeout(loadingTimer);

        const current = new AbortController();
        controller = current;

        loadingTimer = setTimeout(() => {
            // Bara en nod som har fokus meddelar något (§ 13), och bara rutan
            // vid hovring: arket och läget har sin egen uppläsning.
            if (mode.value === 'hover' && focusedUlid.value === ulid && active.value?.ulid === ulid && loading.value) {
                announcement.value = t('item.preview.loading');
            }
        }, LOADING_ANNOUNCE_DELAY);

        fetch(urlFor(ulid), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal: current.signal,
        })
            .then((response) => {
                if (! response.ok) {
                    throw new Error(String(response.status));
                }

                return response.json();
            })
            .then((payload) => {
                // Ett sent svar för en nod man lämnat ritas aldrig.
                if (active.value?.ulid !== ulid) {
                    return;
                }

                cache.set(ulid, payload);
                data.value = payload;
                loading.value = false;
                clearTimeout(loadingTimer);

                // Det interaktiva läget öppnades innan svaret kom: dialogen
                // lämnar `aria-busy`, och regionen säger *Preview loaded* en
                // gång — aldrig sammanfattningen också (§ 13).
                if (mode.value === 'interactive') {
                    if (! loadedAnnounced) {
                        loadedAnnounced = true;
                        announcement.value = t('item.preview.loaded');
                    }

                    return;
                }

                maybeAnnounce(ulid, payload);
            })
            .catch((error) => {
                if (error?.name === 'AbortError' || active.value?.ulid !== ulid) {
                    return;
                }

                failed.value = true;
                loading.value = false;
                clearTimeout(loadingTimer);

                if (mode.value === 'hover' && focusedUlid.value === ulid) {
                    announcement.value = t('item.preview.error');
                }
            });
    }

    function activate(node, anchor, nextMode = 'hover') {
        clearTimeout(openTimer);
        mode.value = nextMode;
        active.value = { ...node, anchor };
        announcement.value = '';
        failed.value = false;

        const cached = cache.get(node.ulid);

        if (cached !== undefined) {
            data.value = cached;
            loading.value = false;
            maybeAnnounce(node.ulid, cached);

            return;
        }

        data.value = null;
        loading.value = true;
        fetchPreview(node.ulid);
    }

    function enter(node, anchor) {
        if (! node?.ulid) {
            return;
        }

        // Arket och tangentbordsläget äger ytan tills de stängs.
        if (mode.value === 'sheet' || mode.value === 'interactive') {
            return;
        }

        clearTimeout(closeTimer);
        closeTimer = null;

        // Redan öppen för den här noden: pekaren har kommit tillbaka.
        if (active.value?.ulid === node.ulid) {
            return;
        }

        clearTimeout(openTimer);
        openTimer = setTimeout(() => activate(node, anchor), HOVER_DELAY);
    }

    function leave() {
        clearTimeout(openTimer);
        openTimer = null;

        // Fokus äger rutan: pekaren som lämnar en fokuserad nod stänger den inte.
        if (mode.value !== 'hover' || active.value === null || focusedUlid.value === active.value.ulid) {
            return;
        }

        scheduleClose();
    }

    function scheduleClose() {
        clearTimeout(closeTimer);
        closeTimer = setTimeout(close, CLOSE_DELAY);
    }

    function focus(node, anchor) {
        if (! node?.ulid) {
            return;
        }

        // Ett öppet ark har ingen nod med fokus; trycket äger det.
        if (mode.value === 'sheet') {
            return;
        }

        clearTimeout(openTimer);
        clearTimeout(closeTimer);
        openTimer = null;
        closeTimer = null;
        focusedUlid.value = node.ulid;

        // Har hovringen redan öppnat rutan behöver fokus inte hämta igen:
        // svaret som är på väg meddelar regionen när det kommer.
        if (active.value?.ulid === node.ulid) {
            if (mode.value === 'hover' && data.value !== null && ! loading.value) {
                maybeAnnounce(node.ulid, data.value);
            }

            return;
        }

        activate(node, anchor);
    }

    /*
     * Ett tryck på en nod eller ett kort (pekskärm, ADR-0110 § 10). Arket
     * hämtar direkt — ett tryck är redan ett val, som tangentbordsfokus — och
     * tar inte fokus. Live-regionen töms och skrivs inte i medan arket är
     * öppet (§ 13).
     */
    function openSheet(node, anchor) {
        if (! node?.ulid) {
            return;
        }

        clearTimers();
        focusedUlid.value = null;
        announcedFor.value = null;
        announcement.value = '';

        if (active.value?.ulid === node.ulid) {
            mode.value = 'sheet';

            return;
        }

        activate(node, anchor, 'sheet');
    }

    /*
     * Tangentbordsläget (ADR-0110 § 11): Shift+F10 eller Menu-tangenten på en
     * nod som redan har fokus. Rutan blir en icke-modal dialog, hämtningen är
     * densamma som för hovringen och `ItemPreview` flyttar in fokus.
     */
    function openInteractive(node, anchor) {
        if (! node?.ulid) {
            return;
        }

        clearTimers();
        loadedAnnounced = false;
        focusedUlid.value = node.ulid;
        announcedFor.value = node.ulid;
        announcement.value = '';

        if (active.value?.ulid === node.ulid) {
            mode.value = 'interactive';

            return;
        }

        activate(node, anchor, 'interactive');
    }

    function blur() {
        if (focusedUlid.value === null) {
            return;
        }

        const left = focusedUlid.value;
        focusedUlid.value = null;
        announcedFor.value = null;

        // Arket stängs av sitt eget tryck, aldrig av att fokus flyttar sig.
        if (mode.value !== 'sheet' && active.value?.ulid === left) {
            close();
        }
    }

    /*
     * Fokus flyttade in i rutan — en muspekare som klickar på en av rutans
     * länkar. Noden har inte längre fokus, men rutan ska stå kvar så att
     * klicket hinner bli en navigering; den stängs när pekaren lämnar den
     * eller med Escape.
     */
    function releaseFocus() {
        focusedUlid.value = null;
        announcedFor.value = null;
    }

    function boxEnter() {
        clearTimeout(closeTimer);
        closeTimer = null;
    }

    function boxLeave() {
        if (mode.value === 'hover' && focusedUlid.value === null) {
            scheduleClose();
        }
    }

    /*
     * Stängningen av arket, från *Close*, ett tryck utanför eller ett drag
     * nedåt. Fokus går tillbaka till noden (§ 12) — men bara när arket
     * faktiskt var det som visades.
     */
    function closeSheet() {
        if (mode.value !== 'sheet') {
            return;
        }

        focusAnchor();
        close();
    }

    function close() {
        clearTimers();
        controller?.abort();
        controller = null;
        active.value = null;
        mode.value = null;
        data.value = null;
        loading.value = false;
        failed.value = false;
        announcement.value = '';
        loadedAnnounced = false;
    }

    /* Fokus tillbaka till noden som ägde lagret (ADR-0110 § 12). */
    function focusAnchor() {
        active.value?.anchor?.focus?.();
    }

    /*
     * Escape stänger det ÖVERSTA lagret och inget mer (ADR-0110 § 12): det
     * interaktiva läget först, sedan bottenarket, sedan rutan vid hovring
     * eller fokus. Varje steg lämnar tillbaka fokus till noden; helskärmen
     * ligger under allt och får tangenten först när inget av de tre är öppet.
     */
    function dismissTopLayer() {
        if (mode.value === 'interactive') {
            mode.value = active.value === null ? null : 'hover';

            // Noden har redan fått sin uppläsning i det här fokuset:
            // sammanfattningen ska inte komma en gång till när fokus går
            // tillbaka (§ 13).
            announcedFor.value = active.value?.ulid ?? null;
            focusAnchor();

            return true;
        }

        if (mode.value === 'sheet') {
            closeSheet();

            return true;
        }

        if (active.value !== null) {
            focusAnchor();
            close();

            return true;
        }

        return false;
    }

    /*
     * Escape stänger rutan när den visas. Fångstfasen gör att händelsen aldrig
     * når helskärmens lager, och `stopPropagation` håller den kvar där. Med en
     * stängd ruta får tangenten gå vidare.
     */
    function onEscape(event) {
        if (event.key !== 'Escape' || active.value === null) {
            return;
        }

        // En öppen `<dialog>` är ett lager över rutan och äger sin egen Escape.
        if (event.target?.closest?.('dialog[open]')) {
            return;
        }

        if (! dismissTopLayer()) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
    }

    // Lyssnaren finns bara medan en ruta är öppen (§ 12): en stängd ruta
    // lämnar Escape till helskärmen och resten av sidan.
    watch(active, (node) => {
        if (typeof window === 'undefined') {
            return;
        }

        if (node !== null) {
            window.addEventListener('keydown', onEscape, true);
        } else {
            window.removeEventListener('keydown', onEscape, true);
        }
    });

    onBeforeUnmount(() => {
        clearTimers();
        controller?.abort();
        controller = null;

        if (typeof window !== 'undefined') {
            window.removeEventListener('keydown', onEscape, true);
        }
    });

    return {
        active,
        mode,
        data,
        loading,
        failed,
        announcement,
        enter,
        leave,
        focus,
        blur,
        releaseFocus,
        openSheet,
        openInteractive,
        closeSheet,
        boxEnter,
        boxLeave,
        close,
    };
}
