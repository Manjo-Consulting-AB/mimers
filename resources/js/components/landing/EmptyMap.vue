<script setup>
/*
 * Den tomma kartan på inloggningen och registreringen — M190 ·
 * [[ADR-0137 Vägen in]] § 5. Droppen i en vit cirkel med startsidans ring i
 * mitten och sex tomma, streckade cirklar runt om, med streckade linjer in
 * till mitten. Ritad med SVG och CSS, utan rörelse och utan text: den är
 * dekoration och göms för skärmläsaren.
 *
 * Slotten `first` ersätter den översta cirkeln. Den fylls när den första
 * containern väljs (issue 875).
 */
const CENTRE = 50;
const RADIUS = 36;

/* Sex cirklar jämnt runt mitten, den första rakt upp. */
const circles = Array.from({ length: 6 }, (_, index) => {
    const angle = (-90 + index * 60) * (Math.PI / 180);

    return {
        x: CENTRE + RADIUS * Math.cos(angle),
        y: CENTRE + RADIUS * Math.sin(angle),
    };
});
</script>

<template>
    <div class="relative mx-auto aspect-square w-full max-w-[460px]" aria-hidden="true">
        <svg viewBox="0 0 100 100" class="absolute inset-0 h-full w-full">
            <line
                v-for="(circle, index) in circles"
                :key="index"
                :x1="CENTRE"
                :y1="CENTRE"
                :x2="circle.x"
                :y2="circle.y"
                stroke="currentColor"
                stroke-width="0.4"
                stroke-dasharray="1.5 1.5"
                class="text-landing-mist/60"
            />
        </svg>

        <span
            v-for="(circle, index) in circles"
            :key="`circle-${index}`"
            class="absolute grid h-[17%] w-[17%] -translate-x-1/2 -translate-y-1/2 place-items-center rounded-full"
            :class="index === 0 && $slots.first ? '' : 'border-2 border-dashed border-landing-mist/60'"
            :style="{ left: `${circle.x}%`, top: `${circle.y}%` }"
        >
            <slot v-if="index === 0" name="first" />
        </span>

        <span class="hero-ring-center absolute left-1/2 top-1/2 grid h-[28%] w-[28%] -translate-x-1/2 -translate-y-1/2 place-items-center rounded-full bg-surface">
            <svg viewBox="50 92 54 76" class="h-[46%]">
                <path d="M77 98C72 108 56 127 56 140 56 153 65 163 77 163S98 153 98 140C98 127 82 108 77 98Z" fill="#368FD8" />
            </svg>
        </span>
    </div>
</template>
