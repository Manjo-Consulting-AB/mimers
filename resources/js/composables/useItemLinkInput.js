import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';

/*
 * `[[`-listan i ett textfält — M127 · issue 627, utbruten i M134 · issue 2188
 * för att fälten ska dela den, [[ADR-0117 Länkar mellan items i
 * anteckningen]] § 7 och [[ADR-0120 Länkar mellan items i fler fält]] § 3.
 *
 * Listan fungerar mot både `<input>` och `<textarea>`: allt som behövs är
 * elementets `value`, `selectionStart` och `setSelectionRange`. Anroparen
 * äger fältet och texten — composablen äger sökordet, frågan till
 * `GET /items/lookup`, markeringen, tangentbordet och infogningen.
 *
 * **Sökordet** är texten efter `[[` fram till markören. `]]` stänger listan —
 * det är så användaren avslutar ett ord som inte ska bli en länk — och
 * markören inne i eller före `[[` gör detsamma, eftersom `lastIndexOf` då
 * inte hittar paret. Ett radbrott stänger också: sökordet är en rad.
 *
 * **Frågan** går 200 ms efter senaste tangenttryckningen, och ett oförändrat
 * sökord frågar inte om — en markörflytt inom samma ord ska inte kosta en ny
 * förfrågan. Ett svar som hör till ett äldre sökord skrivs aldrig över det
 * nyare: `linkRequest` räknar varje förfrågan, och både sökordet och numret
 * måste stämma när svaret kommer.
 *
 * **Ett val** ersätter `[[` och sökordet med `[namn](item:<ULID>)` och lägger
 * markören efter länken. Infogningen räknas som en vanlig ändring hos
 * anroparen: `onInsert(next)` får den nya texten efter att fältet satts, så
 * att anteckningen sparar den och formuläret uppdaterar sitt `v-model`.
 *
 * En `enabled()`-grind låter anroparen stänga listan när fältet inte
 * redigeras. `dispose()` rensar timern vid unmount.
 *
 * @param {{
 *   field: import('vue').Ref<HTMLInputElement|HTMLTextAreaElement|null>,
 *   enabled?: () => boolean,
 *   onInsert?: (text: string) => void,
 * }} options
 */
export function useItemLinkInput({ field, enabled = () => true, onInsert = () => {} }) {
    const suggestions = ref([]);
    const suggestionOpen = ref(false);
    const suggestionIndex = ref(0);
    const linkRange = ref(null);

    const page = usePage();

    /*
     * Sökordet som ligger i listan just nu, eller tomt när den är stängd.
     * Klienten behöver det för att rita träffen i fetstil och för att välja
     * uppmaningen när listan är tom ([[ADR-0122 Relevans i sökningen]] § 5).
     */
    const term = computed(() => linkRange.value?.term ?? '');

    let linkTimer = null;
    let linkRequest = 0;

    function linkContext(element) {
        const value = element.value;
        const caret = element.selectionStart ?? value.length;
        const before = value.slice(0, caret);
        const start = before.lastIndexOf('[[');

        if (start === -1) {
            return null;
        }

        const term = before.slice(start + 2);

        if (term.includes(']]') || term.includes('\n')) {
            return null;
        }

        return { start, caret, term };
    }

    /*
     * Läser sökordet ur fältet och frågar rutten 200 ms efter senaste
     * tangenttryckningen. Ett oförändrat sökord frågar inte om — en
     * markörflytt inom samma ord ska inte kosta en ny förfrågan.
     */
    function refreshSuggestions() {
        const element = field.value;

        if (! enabled() || element === null) {
            closeSuggestions();

            return;
        }

        const context = linkContext(element);

        if (context === null) {
            closeSuggestions();

            return;
        }

        const previous = linkRange.value;
        linkRange.value = context;
        suggestionOpen.value = true;

        if (previous !== null && previous.term === context.term) {
            return;
        }

        clearTimeout(linkTimer);
        linkTimer = setTimeout(() => loadSuggestions(context.term), 200);
    }

    /*
     * Ett svar som hör till ett äldre sökord skrivs aldrig över det nyare:
     * `linkRequest` räknar varje förfrågan, och både sökordet och numret måste
     * stämma när svaret kommer.
     */
    async function loadSuggestions(term) {
        const request = ++linkRequest;

        /*
         * Sidans item och container följer med som frivilliga parametrar:
         * itemet man skriver i utesluts ur listan, och items i containern man
         * står i sorteras först inom samma rang (ADR-0122 § 5). Propsen läses
         * när frågan ställs, så en sida som byter item mellan två frågor
         * skickar det nya. Sidor utan dem skickar inget.
         */
        let url = `/items/lookup?q=${encodeURIComponent(term)}`;

        const itemUlid = page.props?.item?.ulid;
        const containerUlid = page.props?.container?.ulid;

        if (itemUlid) {
            url += `&item=${encodeURIComponent(itemUlid)}`;
        }

        if (containerUlid) {
            url += `&container=${encodeURIComponent(containerUlid)}`;
        }

        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
            });

            if (request !== linkRequest || linkRange.value?.term !== term) {
                return;
            }

            if (! response.ok) {
                suggestions.value = [];
                suggestionIndex.value = 0;

                return;
            }

            const data = await response.json();

            if (request !== linkRequest || linkRange.value?.term !== term) {
                return;
            }

            suggestions.value = Array.isArray(data) ? data : [];
            suggestionIndex.value = 0;
        } catch {
            if (request === linkRequest) {
                suggestions.value = [];
                suggestionIndex.value = 0;
            }
        }
    }

    function closeSuggestions() {
        clearTimeout(linkTimer);
        linkTimer = null;
        linkRange.value = null;
        suggestionOpen.value = false;
        suggestions.value = [];
        suggestionIndex.value = 0;
    }

    /*
     * Hakparenteser i namnet skyddas med `\[` och `\]`, så länktexten inte
     * bryter Markdown-länkens egen form (ADR-0117 § 7).
     */
    function escapeLinkText(name) {
        return name.replaceAll('[', '\\[').replaceAll(']', '\\]');
    }

    /*
     * Valet ersätter `[[` och sökordet med `[namn](item:<ULID>)` och lägger
     * markören efter länken. Anroparen får den nya texten via `onInsert`.
     */
    function chooseSuggestion(item) {
        const element = field.value;

        if (item === undefined || element === null || linkRange.value === null) {
            return;
        }

        const context = linkRange.value;
        const value = element.value;
        const link = `[${escapeLinkText(item.name)}](item:${item.ulid})`;
        const next = value.slice(0, context.start) + link + value.slice(context.caret);
        const caret = context.start + link.length;

        element.value = next;

        element.focus();
        element.setSelectionRange(caret, caret);

        closeSuggestions();

        onInsert(next);
    }

    /*
     * Markörflytten. Pilarna i listan hanteras i `onFieldKeydown`; här läses
     * bara det vanliga läget, så listan stängs när markören lämnar sökordet.
     */
    function onFieldKeyup(event) {
        if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) {
            refreshSuggestions();
        }
    }

    function onFieldClick() {
        refreshSuggestions();
    }

    /*
     * Medan listan är öppen gör Enter och Esc inget annat (ADR-0117 § 7):
     * Enter väljer raden och Esc stänger listan. Pilarna flyttar markeringen
     * i listan i stället för markören i texten. `true` betyder att trycket
     * hanterades här, så anroparen inte gör något mer med det — Esc ska
     * till exempel inte lämna redigeringsläget när listan stängde sig.
     *
     * @returns {boolean}
     */
    function onFieldKeydown(event) {
        if (! suggestionOpen.value) {
            return false;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();

            if (suggestions.value.length > 0) {
                suggestionIndex.value = Math.min(suggestions.value.length - 1, suggestionIndex.value + 1);
            }

            return true;
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();

            if (suggestions.value.length > 0) {
                suggestionIndex.value = Math.max(0, suggestionIndex.value - 1);
            }

            return true;
        }

        if (event.key === 'Enter') {
            event.preventDefault();
            chooseSuggestion(suggestions.value[suggestionIndex.value]);

            return true;
        }

        if (event.key === 'Escape') {
            // Ett omslag, som InlineCreate, lyssnar också på Esc. Trycket får
            // inte bubbla dit och stänga formuläret runt listan.
            event.preventDefault();
            event.stopPropagation();
            closeSuggestions();

            return true;
        }

        return false;
    }

    function dispose() {
        clearTimeout(linkTimer);
    }

    return {
        suggestions,
        suggestionOpen,
        suggestionIndex,
        term,
        linkRange,
        linkContext,
        refreshSuggestions,
        closeSuggestions,
        chooseSuggestion,
        onFieldKeyup,
        onFieldClick,
        onFieldKeydown,
        dispose,
    };
}
