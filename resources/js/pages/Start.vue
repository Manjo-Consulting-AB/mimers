<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthSplitLayout from '../components/AuthSplitLayout.vue';
import FormField from '../components/FormField.vue';
import ItemIcon from '../components/ItemIcon.vue';
import RegistrationSteps from '../components/RegistrationSteps.vue';
import { useTranslations } from '../composables/useTranslations.js';
import { useErrorFocus } from './Auth/useErrorFocus.js';

/*
 * M190 · issue 875 · [[ADR-0137 Vägen in]] § 4. Steg tre: välj och namnge den
 * första containern. Formuläret postar till den befintliga `POST /containers`.
 * Valet är en knapp med `aria-pressed`; inget är valt från början. Bilden i
 * kartan är en illustration och sparas inte.
 */
const props = defineProps({
    account: { type: String, default: '' },
    // M197: kontot bär en rabattkod ur en kampanjlänk.
    discount_saved: { type: Boolean, default: false },
});

const { t } = useTranslations();
const { focusFirstError } = useErrorFocus();

const THINGS = [
    { key: 'home', template: 'house', image: 'use-home-thumb.webp' },
    { key: 'car', template: 'car', image: 'use-vehicles-thumb.webp' },
    { key: 'boat', template: 'sailboat', image: 'use-boat-thumb.webp' },
    { key: 'pet', template: null, image: 'moon-thumb.webp' },
    { key: 'project', template: null, image: 'use-projects-thumb.webp' },
    { key: 'other', template: null, image: null },
];

const chosen = ref(null);
const thing = computed(() => THINGS.find((candidate) => candidate.key === chosen.value) ?? null);

const form = useForm({ name: '' });

function choose(key) {
    chosen.value = key;
}

function submit() {
    form
        .transform((data) => {
            const payload = { name: data.name, account: props.account };

            if (thing.value?.template) {
                payload.mimers_template = thing.value.template;
            }

            if (thing.value && thing.value.key !== 'other') {
                payload.kind = t(`start.things.${thing.value.key}`);
            }

            return payload;
        })
        .post('/containers', { onError: focusFirstError });
}
</script>

<template>
    <Head :title="t('start.title')" />

    <AuthSplitLayout
        :heading="t('start.shell_heading')"
        :subheading="t('start.shell_subheading')"
        :show-links="false"
        :show-back="false"
    >
        <template v-if="thing" #first>
            <span class="hero-ring-center relative grid size-full place-items-center rounded-full bg-landing-sun text-landing-deep">
                <img
                    v-if="thing.image"
                    :src="`/images/landing/${thing.image}`"
                    alt=""
                    class="size-full rounded-full object-cover"
                >
                <ItemIcon v-else fallback="container" plain :size="24" />
                <span v-if="form.name" class="absolute left-full ml-3 max-w-[10rem] truncate text-body text-landing-mist">{{ form.name }}</span>
            </span>
        </template>

        <RegistrationSteps current="first" />

        <h1 class="font-serif text-4xl font-medium lg:text-[44px]">{{ t('start.heading') }}</h1>
        <p class="mt-2 text-body text-ink-muted">{{ t('start.body') }}</p>

        <p v-if="discount_saved" class="mt-2 text-body text-ink">
            {{ t('start.discount_saved') }}
            <Link href="/settings/plan" class="inline-flex min-h-11 items-center font-medium text-accent underline">{{ t('start.discount_link') }}</Link>
        </p>

        <p v-if="form.errors.quota" class="mt-4 text-body text-danger" role="alert">{{ form.errors.quota }}</p>

        <form class="mt-6 flex flex-col gap-4" @submit.prevent="submit">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <button
                    v-for="candidate in THINGS"
                    :key="candidate.key"
                    type="button"
                    :aria-pressed="chosen === candidate.key"
                    class="inline-flex min-h-12 items-center justify-center rounded-control border px-3 py-2 font-medium"
                    :class="chosen === candidate.key ? 'border-accent bg-cta text-ink-on-cta' : 'border-border bg-surface text-ink'"
                    @click="choose(candidate.key)"
                >
                    {{ t(`start.things.${candidate.key}`) }}
                </button>
            </div>

            <FormField v-slot="{ describedBy }" :label="t('start.name')" id="name" :error="form.errors.name">
                <input
                    id="name"
                    v-model="form.name"
                    :aria-describedby="describedBy"
                    type="text"
                    name="name"
                    maxlength="255"
                    required
                    class="w-full rounded-control border border-border px-3 py-2"
                >
            </FormField>

            <button
                type="submit"
                :disabled="form.processing"
                class="inline-flex min-h-12 w-full items-center justify-center rounded-full bg-cta px-4 font-medium text-ink-on-cta disabled:opacity-50"
            >
                {{ form.processing ? t('common.pending.default') : t('start.submit') }}
            </button>
        </form>

        <p class="mt-6">
            <Link href="/dashboard" class="inline-flex min-h-11 items-center font-medium text-accent underline">{{ t('start.skip') }}</Link>
        </p>
    </AuthSplitLayout>
</template>
