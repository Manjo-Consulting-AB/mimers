<script setup>
import { Link } from '@inertiajs/vue3';
import CreateButton from './CreateButton.vue';
import NotificationBell from './NotificationBell.vue';
import UiIcon from './UiIcon.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Flikraden i botten, se [[ADR-0048 Mobilen och plusknappen]] § 1 och
 * [[M23 Mobilen och kartan]] § 151.
 *
 * **Fem platser: Översikt, Sök, plusknappen, Notiser och Meny.** Raden ritas
 * bara under `md:` (`md:hidden`), och skalet över brytpunkten möter exakt den
 * navigering det mötte före genomgången.
 *
 * **Plusknappen står i mitten sedan issue 152** · [[ADR-0048 Mobilen och
 * plusknappen]] § 2. Den är `CreateButton` och får sitt mål som en prop av
 * skalet — samma `create`-propp som sidhuvudets knapp, så de två kan inte göra
 * olika saker. En sida utan mål får ingen knapp, och platsen står kvar tom:
 * de fyra andra flyttar sig inte för att en sida inte får skapa något.
 *
 * **Notiserna är klockan själv** (issue 127), inte en avskrift av den:
 * `NotificationBell` ritas i sin flikform, så siffran och ikonen är desamma
 * här som i sidhuvudet. Sedan M60 · issue 385 är flikformen en LÄNK till
 * `/notifications` i stället för en panel — panelen är för bred för en
 * telefon, och sidan bär historiken ([[ADR-0077 Notislistan i appen]] § 2).
 * Att bygga en andra klocka hade gett två ställen att hålla i takt, och de
 * två hade glidit isär inom samma milstolpe.
 *
 * **Träffytan är `min-h-11`** — 44 px ur issue 68a § Beslut 3. En flik i en
 * rad man träffar med tummen är hela skälet till att raden finns.
 *
 * **Menyn öppnar sidomenyn och ingenting annat.** Knappen äger inget tillstånd
 * — AppLayout håller `menuOpen` och MobileMenu ritar menyn — och den skickar
 * med sig sitt eget element så att fokus kan lämnas tillbaka till *Meny* när
 * menyn stängs (issue 151).
 */
const props = defineProps({
    /* Sant medan sidomenyn är öppen — knappen annonserar sitt läge. */
    menuOpen: { type: Boolean, default: false },
    /* Plusknappens mål, ur App\Support\Frontend\CreateTarget, eller null. */
    create: { type: Object, default: null },
});

const emit = defineEmits(['open-menu', 'open-create']);

const { t } = useTranslations();
</script>

<template>
    <nav
        :aria-label="t('nav.tabbar')"
        class="fixed inset-x-0 bottom-0 z-20 border-t border-border bg-surface print:hidden md:hidden"
    >
        <ul class="mx-auto flex w-full max-w-3xl items-stretch justify-between">
            <li class="flex-1">
                <Link
                    href="/dashboard"
                    prefetch
                    class="flex min-h-11 w-full flex-col items-center justify-center gap-0.5 px-2 py-1 text-meta text-ink-muted"
                >
                    <UiIcon name="dashboard" :size="20" class="h-5 w-5" />

                    {{ t('nav.dashboard') }}
                </Link>
            </li>

            <li class="flex-1">
                <Link
                    href="/search"
                    prefetch
                    class="flex min-h-11 w-full flex-col items-center justify-center gap-0.5 px-2 py-1 text-meta text-ink-muted"
                >
                    <UiIcon name="search" :size="20" class="h-5 w-5" />

                    {{ t('nav.search') }}
                </Link>
            </li>

            <!--
                Plusknappens plats, se issue 152. Tom när sidan inte har ett
                mål: en plats som fylls med en knapp utan mål vore en knapp
                som inte gör något.
            -->
            <li v-if="create" class="flex-1">
                <CreateButton
                    class="w-full"
                    :create="create"
                    @open="emit('open-create', $event)"
                />
            </li>

            <li v-else class="flex-1" aria-hidden="true"></li>

            <li class="flex-1">
                <NotificationBell variant="tab" />
            </li>

            <li class="flex-1">
                <button
                    type="button"
                    class="flex min-h-11 w-full flex-col items-center justify-center gap-0.5 px-2 py-1 text-meta text-ink-muted"
                    aria-controls="sidomenyn"
                    :aria-expanded="props.menuOpen"
                    @click="emit('open-menu', $event.currentTarget)"
                >
                    <UiIcon name="menu" :size="20" class="h-5 w-5" />

                    {{ t('nav.menu') }}
                </button>
            </li>
        </ul>
    </nav>
</template>
