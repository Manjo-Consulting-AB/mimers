<script setup>
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Påminnelserna som ett år, se [[ADR-0132 Startsidans nya uttryck]] § 4 och
 * förlagan `docs/Design/startsida-skiss.html`.
 *
 * **Varje uppgift bär bilden av sin sak** och säger vilken saken är. Inget
 * årtal skrivs ut, så att avsnittet inte blir gammalt.
 *
 * **Över `lg:` är året tolv kolumner.** En lodrät linje går från månaden ner
 * till uppgiften och slutar där: listpostens vänsterkant är linjen, och posten
 * är precis så hög som uppgiften. `level` säger hur långt ner den står, 1
 * närmast månadsraden, i steg om 104 px. En uppgift breder sig över två
 * kolumner på nivå 1 och tre under den, och uppgifterna är valda så att ingen
 * linje till höger når genom en text. Flyttas en uppgift måste det prövas på
 * nytt.
 *
 * Mellan `lg:` och `xl:` är bilden mindre, så att texten når fram till nästa
 * linje med luft kvar.
 *
 * **Under `lg:` är det en vanlig lista** utan månadsrad och utan linjer.
 *
 * **Listan står i datumordning** i dokumentet, så en skärmläsare läser året
 * som det går. Månadsraden är dold för den, eftersom varje rad bär sitt datum.
 * Bilderna är dekorativa, eftersom saken står i text.
 */
const { t } = useTranslations();

const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

const TASKS = [
    { key: 'smoke_alarms', month: 1, level: 3, image: 'use-home-thumb' },
    { key: 'car_insurance', month: 2, level: 2, image: 'use-vehicles-thumb' },
    { key: 'vaccination', month: 3, level: 1, image: 'moon-thumb' },
    { key: 'launch', month: 5, level: 3, image: 'use-boat-thumb' },
    { key: 'spare_pumps', month: 6, level: 2, image: 'use-business-thumb' },
    { key: 'inspection', month: 7, level: 1, image: 'use-vehicles-thumb' },
    { key: 'chimney', month: 9, level: 3, image: 'use-home-thumb' },
    { key: 'haul_out', month: 10, level: 2, image: 'use-boat-thumb' },
    { key: 'heat_pump', month: 11, level: 1, image: 'use-home-thumb' },
];
</script>

<template>
    <div>
        <div aria-hidden="true" class="hidden grid-cols-12 lg:grid">
            <span v-for="month in MONTHS" :key="month" class="border-b-2 border-landing-pine pb-2.5 text-sm text-ink-muted">
                {{ t(`landing.reminders.year.months.${month}`) }}
            </span>
        </div>

        <ol class="lg:grid lg:grid-cols-12 lg:items-start">
            <li
                v-for="task in TASKS"
                :key="task.key"
                class="min-w-0 pb-[18px] last:pb-0 lg:row-start-1 lg:border-l-2 lg:border-landing-pine lg:pt-[calc(var(--depth)*104px+26px)] lg:pb-0"
                :style="{ gridColumn: `${task.month} / span ${Math.min(task.level + 1, 3)}`, '--depth': task.level - 1 }"
            >
                <div class="flex items-center gap-[11px] bg-surface-muted lg:-ml-0.5 lg:border-l-2 lg:border-landing-pine lg:pr-2 lg:pl-3">
                    <img
                        :src="`/images/landing/${task.image}.webp`"
                        alt=""
                        width="50"
                        height="50"
                        loading="lazy"
                        decoding="async"
                        class="size-[50px] shrink-0 rounded-full object-cover lg:max-xl:size-10"
                    />
                    <p class="min-w-0 text-base">
                        <strong class="block font-semibold leading-tight">{{ t(`landing.reminders.year.tasks.${task.key}.title`) }}</strong>
                        <small class="block text-sm text-ink-muted">{{ t(`landing.reminders.year.tasks.${task.key}.detail`) }}</small>
                    </p>
                </div>
            </li>
        </ol>
    </div>
</template>
