<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { formatDate } from '../components/accessPresentation.js';
import UiButton from '../components/UiButton.vue';
import EmptyMap from '../components/landing/EmptyMap.vue';
import AppLayout from '../layouts/AppLayout.vue';
import PublicLayout from '../layouts/PublicLayout.vue';
import { useFormat } from '../composables/useFormat.js';
import { useTranslations } from '../composables/useTranslations.js';

defineOptions({ layout: (props) => (props.status === 404 && !props.auth?.user ? PublicLayout : AppLayout) });

/*
 * Felsidan, se issue 51 § Beslut 6. Den renderas ur bootstrap/app.php:s
 * respond() — aldrig ur en controller — och får statuskoden som enda egen prop.
 * Texten kommer ur `error` i lang/{locale}/ui.php sedan issue 52, med
 * statuskoden som nyckel (`error.403`) och `:status` i rubriken.
 *
 * Statuskoden visas också, i klartext, så en användare som rapporterar
 * problemet kan säga vilken den var.
 *
 * 404 har egna texter under `error.not_found` (issue 2884 ·
 * [[ADR-0136 De öppna sidornas uttryck]] § Tillägg 2026-12-27): en gäst får en
 * säljande sida i startsidans skal, en inloggad en kort sida i appens. Texten
 * är densamma vad som än saknas.
 *
 * Objektets sida har en egen 404 (issue 2887): `missingItem` är satt för en
 * inloggad på `containers.items.show`, och är det enda serverns svar säger om
 * objektet. Ligger det i papperskorgen och får användaren återställa det, går
 * det att göra här — `back()` i svaret leder till objektets sida.
 *
 * Containerns sida har en egen 404 (issue 2889): `missingContainer` är satt
 * för en inloggad på `containers.show` och `containers.items.show`. Ligger
 * containern i papperskorgen och får användaren återställa den, går den före
 * objektets sida. Med `open` leder svaret till containerns sida.
 *
 * Ingen reservmening: `respond()` renderar bara 403, 404, 429 och 500. Skulle
 * en annan status nå hit ändå visar t() den råa nyckeln, vilket är precis vad
 * som ska hända med en saknad översättning.
 */
const props = defineProps({
    status: { type: Number, required: true },
    missingItem: { type: Object, default: null },
    missingContainer: { type: Object, default: null },
});

const { t } = useTranslations();
const { formatLocale } = useFormat();
const page = usePage();

const notFound = computed(() => props.status === 404);
const guest = computed(() => !page.props.auth?.user);
const landingEnabled = computed(() => Boolean(page.props.landingEnabled));
const home = computed(() => page.props.publicPaths?.home ?? '/');
const pricing = computed(() => page.props.publicPaths?.pricing ?? '/pricing');

const trashed = computed(() => props.missingItem?.trashed ?? null);
const itemContainer = computed(() => props.missingItem?.container ?? null);

const itemHeading = computed(() => (trashed.value
    ? t('error.missing_item.trashed_heading', { name: trashed.value.name })
    : t('error.missing_item.heading')));

const trashedContainer = computed(() => props.missingContainer?.trashed ?? null);

const title = computed(() => {
    if (trashedContainer.value) {
        return t('error.missing_container.trashed_heading', { name: trashedContainer.value.name });
    }

    if (props.missingItem) {
        return itemHeading.value;
    }

    if (props.missingContainer) {
        return t('error.missing_container.heading');
    }

    return notFound.value ? t('error.not_found.heading') : t('error.title', { status: props.status });
});
const text = computed(() => t(`error.${props.status}`));

const linkClass = 'inline-flex min-h-11 items-center text-ink underline';
const appLinkClass = 'inline-flex min-h-11 items-center text-blue-700 hover:underline';

const restoring = ref(false);

function restore() {
    // Containerns ULID ur adressen, `/containers/{container}/items/{item}`:
    // `container` i proppen kan vara null.
    router.post(
        `/containers/${page.url.split('/')[2]}/trash/restore`,
        { type: 'item', ulid: trashed.value.ulid },
        {
            onStart: () => { restoring.value = true; },
            onFinish: () => { restoring.value = false; },
        },
    );
}
function restoreContainer() {
    router.post(
        '/trash/restore',
        { type: 'container', ulid: trashedContainer.value.ulid, open: true },
        {
            onStart: () => { restoring.value = true; },
            onFinish: () => { restoring.value = false; },
        },
    );
}
</script>

<template>
    <Head :title="title" />

    <div v-if="notFound && guest" class="landing-dark landing-hero text-ink lg:flex lg:min-h-[calc(100vh-10.25rem)] lg:flex-col lg:justify-center">
        <div class="mx-auto w-full max-w-7xl px-4 py-12 md:py-16 lg:grid lg:grid-cols-2 lg:items-center lg:gap-12">
            <div>
                <p class="font-mono text-sm">{{ status }}</p>
                <h1 class="mt-2 font-serif text-4xl md:text-5xl">{{ t('error.not_found.heading') }}</h1>
                <p class="mt-4 max-w-[68ch]">{{ t('error.not_found.guest_body') }}</p>

                <Link
                    href="/register"
                    class="mt-8 inline-flex min-h-11 items-center justify-center whitespace-nowrap rounded-pill bg-landing-sun px-4 font-semibold text-landing-deep focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 focus-visible:ring-offset-landing-deep"
                >
                    {{ t('error.not_found.cta') }}
                </Link>

                <div class="mt-6 flex flex-wrap items-center gap-x-6 gap-y-2">
                    <Link v-if="landingEnabled" :href="home" :class="linkClass">{{ t('error.not_found.home') }}</Link>
                    <Link v-if="landingEnabled" :href="pricing" :class="linkClass">{{ t('error.not_found.pricing') }}</Link>
                    <Link href="/help" :class="linkClass">{{ t('error.not_found.help') }}</Link>
                </div>
            </div>

            <div class="mx-auto mt-10 w-full max-w-[280px] lg:mt-0 lg:max-w-none">
                <EmptyMap />
            </div>
        </div>
    </div>

    <div v-else-if="notFound && trashedContainer" class="py-12 text-center">
        <p class="font-mono text-sm text-slate-600">{{ status }}</p>
        <h1 class="mt-2 text-2xl font-semibold">{{ title }}</h1>
        <p class="mt-2">{{ t('error.missing_container.trashed_body', { date: formatDate(trashedContainer.deleted_at, formatLocale) }) }}</p>

        <p
            v-if="page.props.errors?.trash || page.props.errors?.ulid"
            role="alert"
            class="mt-4 rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900"
        >
            {{ page.props.errors.trash ?? page.props.errors.ulid }}
        </p>

        <UiButton class="mt-6" :pending="restoring" @click="restoreContainer">
            {{ t('error.missing_container.restore') }}
        </UiButton>

        <div class="mt-6">
            <Link href="/dashboard" :class="appLinkClass">{{ t('error.missing_item.to_dashboard') }}</Link>
        </div>
    </div>

    <div v-else-if="notFound && missingItem" class="py-12 text-center">
        <p class="font-mono text-sm text-slate-600">{{ status }}</p>
        <h1 class="mt-2 text-2xl font-semibold">{{ itemHeading }}</h1>

        <template v-if="trashed">
            <p class="mt-2">{{ t('error.missing_item.trashed_body', { date: formatDate(trashed.deleted_at, formatLocale) }) }}</p>

            <p
                v-if="page.props.errors?.trash"
                role="alert"
                class="mt-4 rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900"
            >
                {{ page.props.errors.trash }}
            </p>

            <UiButton class="mt-6" :pending="restoring" @click="restore">
                {{ t('error.missing_item.restore') }}
            </UiButton>
        </template>

        <p v-else class="mt-2">{{ t('error.missing_item.body') }}</p>

        <div class="mt-6">
            <Link v-if="itemContainer" :href="`/containers/${itemContainer.ulid}`" :class="appLinkClass">
                {{ t('error.missing_item.to_container', { name: itemContainer.name }) }}
            </Link>
            <Link v-else href="/dashboard" :class="appLinkClass">{{ t('error.missing_item.to_dashboard') }}</Link>
        </div>
    </div>

    <div v-else-if="notFound && missingContainer" class="py-12 text-center">
        <p class="font-mono text-sm text-slate-600">{{ status }}</p>
        <h1 class="mt-2 text-2xl font-semibold">{{ t('error.missing_container.heading') }}</h1>
        <p class="mt-2">{{ t('error.missing_container.body') }}</p>

        <div class="mt-6">
            <Link href="/dashboard" :class="appLinkClass">{{ t('error.missing_item.to_dashboard') }}</Link>
        </div>
    </div>

    <div v-else-if="notFound" class="py-12 text-center">
        <p class="font-mono text-sm text-slate-600">{{ status }}</p>
        <h1 class="mt-2 text-2xl font-semibold">{{ t('error.not_found.heading') }}</h1>
        <p class="mt-2">{{ t('error.not_found.body') }}</p>

        <div class="mt-6 flex flex-wrap items-center justify-center gap-x-6">
            <Link href="/" :class="appLinkClass">{{ t('common.home') }}</Link>
            <Link href="/help" :class="appLinkClass">{{ t('error.not_found.help') }}</Link>
        </div>
    </div>

    <div v-else class="py-12 text-center">
        <p class="font-mono text-sm text-slate-600">{{ status }}</p>
        <h1 class="mt-2 text-2xl font-semibold">{{ text }}</h1>

        <Link href="/" class="mt-6 inline-flex min-h-11 items-center text-blue-700 hover:underline">{{ t('common.home') }}</Link>
    </div>
</template>
