<script setup>
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Ägarbytet som en obruten historia, se [[ADR-0132 Startsidans nya uttryck]]
 * § 6 och förlagan `docs/Design/startsida-skiss.html`.
 *
 * **Båtens linje fortsätter hos den nya ägaren.** Det som hänt har fyllda
 * prickar, ägarbytet en större gul prick med grön ring och rubrik i serif, och
 * det som väntar hos köparen har ihåliga prickar.
 *
 * **Versionshistorik och agentregler nämns inte.** De följer inte med vid ett
 * ägarbyte, och inget på sidan får antyda att de gör det
 * (docs/Design/Landningssida.md § 06).
 *
 * **Listan står i tidsordning** i dokumentet, så en skärmläsare läser
 * historien som den går. Linjen och prickarna är dekorativa och dolda för den.
 * Linjen ligger i mellanrummet mellan datum och text, och sista posten har
 * ingen, så den slutar vid sista pricken.
 */
const { t } = useTranslations();

const ENTRIES = [
    { key: 'engine', kind: 'past' },
    { key: 'mainsail', kind: 'past' },
    { key: 'transfer', kind: 'transfer' },
    { key: 'antifouling', kind: 'next' },
    { key: 'launch', kind: 'next' },
];

/* Prickens mitt ligger på linjens, 114 px från vänsterkanten. */
const DOTS = {
    past: 'left-[107px] top-1.5 size-3.5 bg-landing-pine',
    transfer: 'left-[101px] top-3 size-[26px] border-[5px] border-landing-pine bg-landing-sun',
    next: 'left-[107px] top-1.5 size-3.5 border-[2.5px] border-landing-pine bg-surface',
};
</script>

<template>
    <ol>
        <li
            v-for="(entry, index) in ENTRIES"
            :key="entry.key"
            class="relative grid grid-cols-[92px_minmax(0,1fr)] gap-x-11"
            :class="entry.kind === 'transfer' ? 'pt-1 pb-6' : 'pb-5'"
        >
            <span
                v-if="index < ENTRIES.length - 1"
                aria-hidden="true"
                class="absolute top-3 -bottom-3 left-[113px] w-0.5 bg-landing-pine"
            ></span>
            <span aria-hidden="true" class="absolute rounded-full" :class="DOTS[entry.kind]"></span>

            <p class="text-right text-[15px] text-ink-muted" :class="entry.kind === 'transfer' ? 'pt-2' : ''">
                {{ t(`landing.ownership.log.${entry.key}.when`) }}
            </p>
            <div class="min-w-0">
                <p
                    :class="
                        entry.kind === 'transfer'
                            ? 'font-serif text-[27px] font-medium leading-tight tracking-tight text-ink'
                            : 'font-semibold leading-snug text-ink'
                    "
                >
                    {{ t(`landing.ownership.log.${entry.key}.title`) }}
                </p>
                <p class="text-[15px] text-ink-muted">{{ t(`landing.ownership.log.${entry.key}.detail`) }}</p>
            </div>
        </li>
    </ol>
</template>
