<script setup>
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Vem som har åtkomst, se [[ADR-0132 Startsidans nya uttryck]] § 7 och
 * förlagan `docs/Design/startsida-skiss.html`. Assistenten är ännu ett namn i
 * listan, på ljusgul yta.
 *
 * **Roller och nivåer läses ur appens egna nycklar** `sharing.role.*`,
 * `sharing.level.*.label` och `agents.level.*`, aldrig ur egna texter under
 * `landing.*`. Byter appen ett ord byter startsidan det också, så att sidan
 * aldrig säger något annat än appen. Namnen och de extra raderna kommer ur
 * `landing.sharing`.
 *
 * **Listan bär innehåll**, så den är inte dold för skärmläsare: varje rad
 * läses som namn, roll och nivå. `role="list"` står kvar för att Safari annars
 * slutar läsa en lista utan punkter som lista. Under `sm:` flyttas rollen till
 * en egen rad i bilden, men ordningen i dokumentet är densamma.
 */
const { t } = useTranslations();

const ROWS = [
    { key: 'partner', role: 'member', level: 'write', note: null },
    { key: 'service_yard', role: 'managed', level: 'create', note: null },
    { key: 'insurer', role: 'guest', level: 'read', note: 'until' },
    { key: 'claude', role: null, level: 'read', note: 'assistant' },
];

/* Assistentens nivå är agentens, personernas är delningens. */
const level = (row) => (row.key === 'claude' ? t(`agents.level.${row.level}`) : t(`sharing.level.${row.level}.label`));

const detail = (row) =>
    [row.role && t(`sharing.role.${row.role}`), row.note && t(`landing.sharing.${row.note}`)].filter(Boolean).join(' · ');
</script>

<template>
    <ul role="list" class="border-t-2 border-landing-pine">
        <li
            v-for="row in ROWS"
            :key="row.key"
            class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3.5 gap-y-1 py-[15px] sm:grid-cols-[minmax(0,1.1fr)_minmax(0,1.3fr)_auto]"
            :class="row.key === 'claude' ? '-mx-3.5 rounded-xl bg-landing-sun/20 px-3.5' : 'border-b border-border'"
        >
            <span class="font-semibold text-ink">{{ t(`landing.sharing.people.${row.key}`) }}</span>
            <span class="col-span-full row-start-2 text-[15px] text-ink-muted sm:col-span-1 sm:col-start-2 sm:row-start-1">{{ detail(row) }}</span>
            <span class="col-start-2 row-start-1 rounded-pill bg-success-soft px-3.5 py-[5px] text-sm font-semibold text-ink sm:col-start-3">{{ level(row) }}</span>
        </li>
    </ul>
</template>
