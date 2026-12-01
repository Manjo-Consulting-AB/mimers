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
            // Bara en nod som har fokus meddelar något (§ 13).
            if (focusedUlid.value === ulid && active.value?.ulid === ulid && loading.value) {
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
                maybeAnnounce(ulid, payload);
            })
            .catch((error) => {
                if (error?.name === 'AbortError' || active.value?.ulid !== ulid) {
                    return;
                }

                failed.value = true;
                loading.value = false;
                clearTimeout(loadingTimer);

                if (focusedUlid.value === ulid) {
                    announcement.value = t('item.preview.error');
                }
            });
    }

    function activate(node, anchor) {
        clearTimeout(openTimer);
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
        if (active.value === null || focusedUlid.value === active.value.ulid) {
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

        clearTimeout(openTimer);
        clearTimeout(closeTimer);
        openTimer = null;
        closeTimer = null;
        focusedUlid.value = node.ulid;

        // Har hovringen redan öppnat rutan behöver fokus inte hämta igen:
        // svaret som är på väg meddelar regionen när det kommer.
        if (active.value?.ulid === node.ulid) {
            if (data.value !== null && ! loading.value) {
                maybeAnnounce(node.ulid, data.value);
            }

            return;
        }

        activate(node, anchor);
    }

    function blur() {
        if (focusedUlid.value === null) {
            return;
        }

        const left = focusedUlid.value;
        focusedUlid.value = null;
        announcedFor.value = null;

        if (active.value?.ulid === left) {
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
        if (focusedUlid.value === null) {
            scheduleClose();
        }
    }

    function close() {
        clearTimers();
        controller?.abort();
        controller = null;
        active.value = null;
        data.value = null;
        loading.value = false;
        failed.value = false;
        announcement.value = '';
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

        event.preventDefault();
        event.stopPropagation();
        close();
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
        data,
        loading,
        failed,
        announcement,
        enter,
        leave,
        focus,
        blur,
        releaseFocus,
        boxEnter,
        boxLeave,
        close,
    };
}
