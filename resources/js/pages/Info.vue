<script setup>
import { Head } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import PublicPage from '../components/PublicPage.vue';
import { publicPageLayout } from '../layouts/publicLayout.js';
import { useTranslations } from '../composables/useTranslations.js';

defineOptions({ layout: publicPageLayout });

/*
 * Informationssidorna — /about, /privacy, /terms och /subprocessors, se issue
 * 202 och M86 · issue 480. /help har sedan M78 · issue 458 en egen sida,
 * Help.vue.
 *
 * EN sida för fyra adresser: rutten skickar vilken sida det är i `page`-
 * proppen, och rubriken slås upp ur `info.<sida>.title` i
 * lang/{locale}/ui.php. Ingen sträng bor här — samma regel som resten av
 * webben ([[ADR-0021 Frontendteknik]] § Beslut: webbens text formuleras på
 * servern ur lang/).
 *
 * **`body` är sidans text på markdown** (M85 · issue 478). Servern läser
 * `lang/{locale}/pages/{sida}.md` och ritar den med `HelpMarkdown`, så det som
 * kommer hit är redan HTML — [[ADR-0094 Hjälpcentret]] § 4. Saknas filen är
 * `body` tom, och då ritas platshållaren ur `info.placeholder` som förut. Det
 * är läget för /terms tills dess text skrivs.
 *
 * **`<meta name="description">` kommer ur `info.<sida>.description`**
 * (M86 · issue 480). `head-key` gör att Inertia byter ut taggen när man går
 * mellan sidorna i stället för att lägga en andra bredvid.
 *
 * **`v-html` är samma undantag som i Help.vue, Category.vue och ItemNotes.vue**
 * ([[ADR-0066 Itemets anteckning]] § 3). Förbudet i [[ADR-0057 Ikoner och
 * typsnitt]] § 2 gäller ikonernas SVG och står kvar; här ritas bara HTML som
 * servern har ritat enligt § 4, aldrig något användaren skickat, och klienten
 * ritar aldrig markdown själv. Klassen `help-content` ger typografin ur
 * resources/css/app.css.
 *
 * **`help-content--wide` är sidans egen modifierare** (M86 · GitHub #1645): den
 * lyfter brödtexten ett steg i typskalan och låter tabellerna bryta rader i
 * stället för att skrolla i sidled på skrivbordsbredd. Den sätts bara här —
 * hjälpartiklarna delar `help-content` och behåller sitt mått.
 * `max-w-prose` (65 tecken) räckte till löptext men inte till
 * underbiträdestabellens fyra kolumner, därför `max-w-5xl`.
 *
 * **Sidhuvud, spalt och förteckning** (M189 · issue #2771,
 * [[ADR-0136 De öppna sidornas uttryck]] § 2 och 3): rubriken ritas av
 * PublicPage — band för en gäst, som förut för en inloggad. Textspalten är
 * högst 68 tecken (i app.css, så att en tabell får gå bredare). Med minst åtta
 * rubriker på nivå 2 följer en innehållsförteckning: en egen sticky kolumn från
 * `lg:`, annars en stängd <details> ovanför texten.
 *
 * **Tabeller på smal skärm.** CSS gör varje rad till ett kort; `display: block`
 * tar bort tabellen för en skärmläsare, så rollerna sätts här och varje cell
 * får `data-label` ur sin kolumnrubrik när texten har ritats.
 *
 * **Texten finns bara på engelska** (M193 · issue #2869): när sidan visas på
 * ett annat språk säger en rad det, och texten och förteckningen märks
 * `lang="en"`.
 *
 * Sidan är publik — både en gäst och en inloggad når den.
 */
const props = defineProps({
    page: { type: String, required: true },
    body: { type: String, default: null },
    headings: { type: Array, default: () => [] },
    // Sidan är inte engelsk men texten är det.
    english_only: { type: Boolean, default: false },
});

const { t } = useTranslations();

const MIN_HEADINGS = 8;

const content = ref(null);

function prepareTables() {
    const root = content.value;

    if (!root) {
        return;
    }

    root.querySelectorAll('table').forEach((table) => {
        table.setAttribute('role', 'table');

        const labels = [...table.querySelectorAll('th')].map((th) => th.textContent.trim());

        table.querySelectorAll('thead, tbody, tfoot').forEach((group) => group.setAttribute('role', 'rowgroup'));

        table.querySelectorAll('tr').forEach((row) => {
            row.setAttribute('role', 'row');

            [...row.children].forEach((cell, index) => {
                if (cell.tagName === 'TH') {
                    cell.setAttribute('role', 'columnheader');
                } else {
                    cell.setAttribute('role', 'cell');
                    cell.setAttribute('data-label', labels[index] ?? '');
                }
            });
        });
    });
}

onMounted(prepareTables);
watch(() => props.body, () => nextTick(prepareTables));

const hasContents = computed(() => props.headings.length >= MIN_HEADINGS);
</script>

<template>
    <Head :title="t(`info.${page}.title`)">
        <meta
            name="description"
            :content="t(`info.${page}.description`)"
            head-key="description"
        >
    </Head>

    <PublicPage :title="t(`info.${page}.title`)" :has-contents="hasContents">
        <p v-if="english_only" class="mb-6 text-ink-muted">{{ t('info.english_only') }}</p>

        <!--
            Kolumnen (15rem) och mellanrummet (gap-12, 3rem) är tillsammans
            lg:pl-[18rem] i PublicPage.vue. Ändras det ena måste det andra följa med.
        -->
        <div :class="hasContents ? 'lg:grid lg:grid-cols-[15rem_minmax(0,1fr)] lg:items-start lg:gap-12' : ''">
            <template v-if="hasContents">
                <details class="mb-8 rounded-card border border-border bg-surface lg:hidden" :lang="english_only ? 'en' : undefined">
                    <summary class="flex min-h-11 cursor-pointer items-center px-4 font-semibold">
                        {{ t('help.contents') }}
                    </summary>
                    <nav :aria-label="t('help.contents')" class="pb-2">
                        <ul>
                            <li v-for="heading in headings" :key="heading.id">
                                <a
                                    :href="`#${heading.id}`"
                                    class="flex min-h-11 items-center px-4 text-accent hover:underline"
                                >{{ heading.title }}</a>
                            </li>
                        </ul>
                    </nav>
                </details>

                <nav
                    :aria-label="t('help.contents')"
                    :lang="english_only ? 'en' : undefined"
                    class="hidden lg:sticky lg:top-6 lg:block lg:max-h-[calc(100vh-3rem)] lg:overflow-y-auto"
                >
                    <p class="mb-2 font-semibold">{{ t('help.contents') }}</p>
                    <ul>
                        <li v-for="heading in headings" :key="heading.id">
                            <a
                                :href="`#${heading.id}`"
                                class="block py-1 text-sm text-accent hover:underline"
                            >{{ heading.title }}</a>
                        </li>
                    </ul>
                </nav>
            </template>

            <div
                v-if="body"
                ref="content"
                :lang="english_only ? 'en' : undefined"
                class="help-content help-content--wide min-w-0 text-left"
                v-html="body"
            />

            <p v-else class="text-ink-muted">{{ t('info.placeholder') }}</p>
        </div>
    </PublicPage>
</template>
