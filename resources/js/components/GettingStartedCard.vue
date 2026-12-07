<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import UiButton from './UiButton.vue';
import UiCard from './UiCard.vue';
import UiIcon from './UiIcon.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Kom igång-kortet på dashboarden — M130 · issue #2124,
 * [[ADR-0118 Kom igång-centret]] § 8 och § 9.
 *
 * **Kortet ersätter informationsytan.** Det står där `InfoPanel` stod och bär
 * samma kryss, men det visar nästa rekommenderade steg och hur många steg som
 * är klara i stället för en lista att bläddra i. Kortet ritas aldrig när det
 * är bortkryssat eller när ingen rekommendation finns — `DashboardController`
 * skickar `null` i båda fallen, och sidan frågar med `v-if` (§ 8).
 *
 * **Krysset skriver samma rad som tipsen gjorde.** `POST
 * /tips/getting_started/dismiss` lägger `tip_key = 'getting_started'` i
 * `dismissed_tip`, och raden hör till personen och följer henne mellan
 * webbläsare. Att visa kortet igen är sidans knapp, inte kortets.
 *
 * **Knappen går via `go`.** Rekommendationen är en nyckel, och
 * `/getting-started/go/{nyckel}` slår upp stegets mål i appen — kortet bygger
 * ingen egen adress ur en nyckel det inte känner.
 *
 * Ingen sträng står i filen (issue 52 · [[ADR-0013 Språk och i18n]]): orden
 * kommer ur `getting_started.*` i `lang/en/ui.php` genom `t()`.
 */
const props = defineProps({
    /*
     * `{ recommended, completed, total }` ur serverns EvaluateProgress. Kortet
     * ritas bara när proppen finns.
     */
    gettingStarted: { type: Object, required: true },
});

const { t } = useTranslations();

const recommendedTitle = computed(
    () => t(`getting_started.steps.${props.gettingStarted.recommended}.title`),
);

const recommendedCta = computed(
    () => t(`getting_started.steps.${props.gettingStarted.recommended}.cta`),
);

/*
 * Vänteläget runt skrivningen (GenomgangTest): en kryssknapp som ser likadan
 * ut medan svaret är på väg är en användare som trycker igen. Flaggan stängs i
 * `onFinish` och alltså även när svaret blev ett fel.
 */
const busy = ref(false);

function dismiss() {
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
</script>

<template>
    <UiCard class="mt-8">
        <template #heading>{{ recommendedTitle }}</template>

        <template #action>
            <button
                type="button"
                class="inline-flex min-h-11 min-w-11 items-center justify-center text-ink-muted hover:text-ink disabled:opacity-60"
                :aria-label="t('getting_started.hide')"
                :disabled="busy"
                @click="dismiss"
            >
                <UiIcon name="close" :size="20" class="h-5 w-5" />
            </button>
        </template>

        <p class="text-ink-muted">
            {{ t('getting_started.progress', { done: props.gettingStarted.completed, total: props.gettingStarted.total }) }}
        </p>

        <div class="mt-4 flex flex-wrap items-center gap-4">
            <UiButton :href="`/getting-started/go/${props.gettingStarted.recommended}`">
                {{ recommendedCta }}
            </UiButton>

            <Link
                href="/getting-started"
                class="inline-flex min-h-11 items-center text-accent hover:underline"
            >
                {{ t('getting_started.title') }}
            </Link>
        </div>
    </UiCard>
</template>
