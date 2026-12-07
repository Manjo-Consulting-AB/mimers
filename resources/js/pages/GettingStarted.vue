<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../layouts/AppLayout.vue';
import UiButton from '../components/UiButton.vue';
import UiIcon from '../components/UiIcon.vue';
import { useTranslations } from '../composables/useTranslations.js';

defineOptions({ layout: AppLayout });

/*
 * Kom igång-centret, `/getting-started` — M130 · issue #2124,
 * [[ADR-0118 Kom igång-centret]] § 5, § 8 och § 9.
 *
 * **Servern har redan räknat allt.** `progress` bär rekommenderat steg och
 * räknarna ur EvaluateProgress, `steps` bär varje steg med sitt läge och sina
 * artiklar ritade, och `dashboardCard` säger om kortet på dashboarden är
 * dolt. Vyn räknar ingenting: den slår upp rubrik, inledning och knapptext i
 * `lang/en/ui.php` med stegets nyckel och ritar artiklarnas HTML med
 * `v-html` — samma undantag som hjälpsidorna ([[ADR-0021 Frontendteknik]]
 * § Beslut).
 *
 * **Ett avsnitt med ett `incomplete`-steg är öppet, Advanced är stängt.**
 * Avsnittens `open` kommer ur servern och räknas ur lägena; det sparas inte, så
 * nästa besök räknar samma sak igen (§ 8). Modulerna inne i ett avsnitt är
 * stängda från början — varje steg är en egen `<details>` och fälls ut för sig,
 * och flera kan vara öppna samtidigt. Webbläsaren äger läget efteråt.
 *
 * **Ett `not_applicable`-steg är en teaser, inte en dold rad** (§ 5): det
 * visar sin inledning och sina artiklar, raden om att funktionen kräver Pro
 * eller Pro+, och en knapp till `/settings/plan` — utan klart-läge.
 *
 * **Kortets två knappar är samma skrivning som krysset.** *Hide from the
 * dashboard* postar `POST /tips/getting_started/dismiss` och *Show on the
 * dashboard* tar bort raden med `DELETE` samma adress (§ 9). Båda har ett
 * vänteläge medan servern svarar (GenomgangTest), så ett dubbelklick inte blir
 * två anrop.
 */
const props = defineProps({
    /* `{ recommended, completed, total }` ur EvaluateProgress. */
    progress: { type: Object, required: true },
    /*
     * Stegen i visningsordning: `{ key, section, type, state, articles }` där
     * `articles` är `{ id, title, html }`. Modulernas `open` kommer inte härifrån
     * — de är alltid stängda från början.
     */
    steps: { type: Array, required: true },
    /*
     * Avsnitten i visningsordning: `{ key, open }`. `open` är serverns
     * startläge: sant när avsnittet har ett `incomplete`-steg.
     */
    sections: { type: Array, required: true },
    /* `{ hidden }` — är kortet på dashboarden bortkryssat? */
    dashboardCard: { type: Object, required: true },
});

const { t } = useTranslations();

/* Stegen i ett avsnitt — serverns ordning, ingen avskrift. */
function stepsIn(section) {
    return props.steps.filter((step) => step.section === section);
}

function stepTitle(step) {
    return t(`getting_started.steps.${step.key}.title`);
}

function stepIntro(step) {
    return t(`getting_started.steps.${step.key}.intro`);
}

function stepCta(step) {
    return t(`getting_started.steps.${step.key}.cta`);
}

/*
 * Rekommendationen överst. Nyckeln är ett steg som alltid är `do`, så titel,
 * inledning och knapptext finns.
 */
const recommendedTitle = computed(
    () => t(`getting_started.steps.${props.progress.recommended}.title`),
);

const recommendedIntro = computed(
    () => t(`getting_started.steps.${props.progress.recommended}.intro`),
);

const recommendedCta = computed(
    () => t(`getting_started.steps.${props.progress.recommended}.cta`),
);

/*
 * Vänteläget runt kortets två skrivningar. Flaggan stängs i `onFinish` och
 * alltså även när svaret blev ett fel.
 */
const busy = ref(false);

function hideCard() {
    router.post(
        '/tips/getting_started/dismiss',
        {},
        {
            preserveScroll: true,
            onStart: () => {
                busy.value = true;
            },
            onFinish: () => {
                busy.value = false;
            },
        },
    );
}

function showCard() {
    router.delete('/tips/getting_started/dismiss', {
        preserveScroll: true,
        onStart: () => {
            busy.value = true;
        },
        onFinish: () => {
            busy.value = false;
        },
    });
}
</script>

<template>
    <Head :title="t('getting_started.title')" />

    <div class="mx-auto max-w-3xl py-12">
        <h1 class="text-display font-semibold">{{ t('getting_started.title') }}</h1>
        <p class="mt-3 text-ink-muted">{{ t('getting_started.subtitle') }}</p>

        <!-- Rekommendationen överst (§ 8) eller beskedet att allt är klart. -->
        <section class="mt-8">
            <h2 class="text-title font-semibold text-ink">{{ t('getting_started.recommended.heading') }}</h2>

            <div v-if="props.progress.recommended" class="mt-3">
                <h3 class="text-title font-semibold text-ink">{{ recommendedTitle }}</h3>
                <p class="mt-2 text-ink-muted">{{ recommendedIntro }}</p>

                <UiButton class="mt-4" :href="`/getting-started/go/${props.progress.recommended}`">
                    {{ recommendedCta }}
                </UiButton>
            </div>

            <p v-else class="mt-3 text-ink-muted">{{ t('getting_started.all_done') }}</p>
        </section>

        <p class="mt-6 text-ink-muted">
            {{ t('getting_started.progress', { done: props.progress.completed, total: props.progress.total }) }}
        </p>

        <!-- Kortets väg tillbaka, eller bort (§ 9). -->
        <div class="mt-4">
            <UiButton
                v-if="props.dashboardCard.hidden"
                type="button"
                variant="secondary"
                :pending="busy"
                @click="showCard"
            >
                {{ t('getting_started.show_on_dashboard') }}
            </UiButton>

            <UiButton
                v-else
                type="button"
                variant="secondary"
                :pending="busy"
                @click="hideCard"
            >
                {{ t('getting_started.hide') }}
            </UiButton>
        </div>

        <details
            v-for="section in props.sections"
            :key="section.key"
            :open="section.open"
            class="group/section mt-10"
        >
            <summary class="flex min-h-11 cursor-pointer items-center justify-between gap-2">
                <h2 class="text-title font-semibold text-ink">
                    {{ t(`getting_started.sections.${section.key}`) }}
                </h2>

                <!-- Flexraden tar bort webbläsarens triangel; pilen ritas själv. -->
                <UiIcon
                    name="chevron-down"
                    :size="16"
                    class="shrink-0 text-ink-muted transition-transform group-open/section:rotate-180"
                />
            </summary>

            <div class="mt-4 flex flex-col gap-3">
                <details
                    v-for="step in stepsIn(section.key)"
                    :key="step.key"
                    class="group/step rounded-card border border-border bg-surface"
                >
                    <summary
                        class="flex min-h-11 cursor-pointer flex-wrap items-center justify-between gap-2 px-4 text-title text-ink"
                    >
                        <span>{{ stepTitle(step) }}</span>

                        <span class="inline-flex items-center gap-2">
                            <!-- Klart får en bock; `incomplete` och `unverified` bär samma vikt (§ 4). -->
                            <span v-if="step.state === 'complete'" class="inline-flex items-center gap-1 text-ink-muted">
                                <UiIcon name="check" :size="16" />
                                {{ t('getting_started.status.complete') }}
                            </span>
                            <span
                                v-else-if="step.state === 'incomplete' || step.state === 'unverified'"
                                class="text-ink-muted"
                            >
                                {{ t('getting_started.status.incomplete') }}
                            </span>

                            <UiIcon
                                name="chevron-down"
                                :size="16"
                                class="shrink-0 text-ink-muted transition-transform group-open/step:rotate-180"
                            />
                        </span>
                    </summary>

                    <div class="px-4 pb-4">
                        <p class="text-ink-muted">{{ stepIntro(step) }}</p>

                        <div v-for="article in step.articles" :key="article.id" class="mt-4">
                            <h3 class="text-body font-semibold text-ink">{{ article.title }}</h3>
                            <div v-if="article.html" class="help-content mt-2 text-ink" v-html="article.html" />
                        </div>

                        <!-- Teaser för ett plangrindat steg (§ 5): ingen knapp till funktionen. -->
                        <div v-if="step.state === 'not_applicable'" class="mt-4">
                            <p class="text-ink-muted">{{ t('getting_started.requires_pro') }}</p>

                            <UiButton class="mt-3" href="/settings/plan" variant="secondary">
                                {{ t('getting_started.upgrade') }}
                            </UiButton>
                        </div>

                        <!-- Ett `do`-steg har ett mål och därmed en knapp. -->
                        <div v-else-if="step.type === 'do'" class="mt-4">
                            <p v-if="step.state === 'unverified'" class="text-meta text-ink-muted">
                                {{ t('getting_started.unverified') }}
                            </p>

                            <UiButton class="mt-3" :href="`/getting-started/go/${step.key}`">
                                {{ stepCta(step) }}
                            </UiButton>
                        </div>
                    </div>
                </details>
            </div>
        </details>
    </div>
</template>
