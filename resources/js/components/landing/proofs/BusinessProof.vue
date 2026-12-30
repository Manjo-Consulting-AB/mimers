<script setup>
/*
 * Business bevis, se [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (3).
 *
 * **Beviset visar åtkomstlistan för hyllplatsen *Rack B3 · Spare pumps*.** Tre
 * rader svarar på panelens krok: kollegan som redigerar, leverantören som läser
 * och konsulten vars åtkomst tar slut. All text kommer ur `lang/en/ui.php` via
 * `useTranslations`. Hyllplatsen och de tre personerna står som kolumner
 * ([[ADR-0132 Startsidans nya uttryck]] § 3).
 *
 * **Beviset är innehåll och läses upp**: det står öppet på sidan och inte som en
 * bild av gränssnittet ([[ADR-0132 Startsidans nya uttryck]] § 3). Komponenten
 * har inga knappar, länkar eller fält. Ikonerna går genom
 * `UiIcon` med de befintliga rollerna `calendar` och `share`, så ingen `<svg>`
 * ritas för hand (ADR-0119 § Tillägg 2026-12-11 (3) punkt 4).
 */
import UiIcon from '../../UiIcon.vue';
import { useTranslations } from '../../../composables/useTranslations.js';

const { t } = useTranslations();

const PEOPLE = [
    { key: 'colleague' },
    { key: 'supplier' },
    { key: 'consultant', expires: true },
];
</script>

<template>
    <ul class="grid content-start grid-cols-2 gap-x-4.5 gap-y-5 md:gap-x-8 md:gap-y-6.5 md:grid-cols-4">
        <li class="min-w-0 border-t-2 border-success pt-3 break-words">
            <h3 class="text-[17px] font-semibold leading-[1.35] text-ink">{{ t('landing.use_cases.items.business.proof.title') }}</h3>
            <p class="mt-0.5 text-title font-normal text-ink-muted">{{ t('landing.use_cases.items.business.proof.shared') }}</p>
        </li>
        <li v-for="person in PEOPLE" :key="person.key" class="min-w-0 border-t-2 border-success pt-3 break-words">
            <h3 class="text-[17px] font-semibold leading-[1.35] text-ink">{{ t(`landing.use_cases.items.business.proof.people.${person.key}.name`) }}</h3>
            <p class="mt-0.5 text-title font-normal text-ink-muted">{{ t(`landing.use_cases.items.business.proof.people.${person.key}.role`) }}</p>
            <p class="flex items-start gap-2 pt-2 leading-snug text-ink">
                <span class="mt-0.5 shrink-0 text-success"><UiIcon :name="person.expires ? 'calendar' : 'share'" :size="16" /></span>
                <span class="min-w-0 hyphens-auto">{{ t(`landing.use_cases.items.business.proof.people.${person.key}.access`) }}</span>
            </p>
        </li>
    </ul>
</template>
