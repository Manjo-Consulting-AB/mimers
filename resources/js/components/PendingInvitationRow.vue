<script setup>
import { Link } from '@inertiajs/vue3';
import UiIcon from './UiIcon.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * En väntande inbjudan som rad i notislistan, se issue 2105 · issue 131 och
 * [[ADR-0077 Notislistan i appen]] § 2.
 *
 * **Samma anatomi som NotificationRow.vue.** Panelen och sidan ritar samma
 * rad: samma indrag, samma punktkolumn och texten i samma kolumn. Klassen på
 * `<li>`, punkten och `Link` är notisradens, så en inbjudan och en notis står
 * i linje med varandra i stället för att inbjudningen hamnar längre ut till
 * vänster. Ingenting i formen får ändras här utan att NotificationRow ändras
 * på samma sätt.
 *
 * **Punkten är alltid accentfärgad och texten alltid `font-medium`.** En
 * väntande inbjudan räknas som oläst i märket (klockans summa är
 * `notifications.unread + pendingInvitations.length`), så raden bär olästa
 * radens markering hela tiden.
 *
 * **Ingen tid på raden.** Det som betyder något för en inbjudan är att den
 * väntar, inte när den kom. Kolumnen lämnas tom — ingen platshållare.
 *
 * **En inbjudan är ingen notis.** Den skrivs aldrig till `notification`, går
 * aldrig till `POST /notifications/read` och försvinner först när den
 * besvarats eller gått ut. Raden länkar till `invitation.url`, där svaret ges.
 */
defineProps({
    /*
     * En rad ur den delade proppen `pendingInvitations`: `ulid`, `inviter`,
     * `container` och `url`.
     */
    invitation: { type: Object, required: true },
});

const { t } = useTranslations();
</script>

<template>
    <li class="flex items-start gap-3 px-1 py-1 font-medium">
        <span class="mt-3.5 size-2 shrink-0 rounded-pill bg-accent" aria-hidden="true"></span>

        <!--
            Klasserna bär träffytan: hela raden är klickbar, och 44 px är
            måttet ur issue 68a § Beslut 3.
        -->
        <Link
            :href="invitation.url"
            class="flex min-h-11 min-w-0 flex-1 items-center gap-3 text-ink outline-none hover:underline focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
        >
            <UiIcon name="mail" :size="20" class="size-5 shrink-0" />

            <span class="min-w-0 flex-1">
                {{ t('inbox.invitation.received', { inviter: invitation.inviter, container: invitation.container }) }}
            </span>
        </Link>
    </li>
</template>
