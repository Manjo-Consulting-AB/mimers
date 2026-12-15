import { nextTick, onBeforeUnmount, onUpdated, ref, watch } from 'vue';

/*
 * Visar så många hela rader som får plats i en panel (ADR-0126 § 6).
 *
 * `shown` är `null` när alla rader visas, annars antalet rader. Är `active`
 * falsk — panelerna är staplade under `lg:` — mäts ingenting, och `shown` är
 * `stackLimit` när listan har fler rader än så.
 *
 * Raderna är barn till `boxRef`:s första `ul`. Vid varje ändring visas alla
 * rader, och efter `nextTick` mäts det som fick plats.
 */
export function useFitRows(boxRef, active, stackLimit, reserve = 44) {
    const shown = ref(null);
    let observer = null;
    let lastCount = null;

    const rowCount = () => boxRef.value?.querySelector('ul')?.children.length ?? 0;

    const limit = () => (typeof stackLimit === 'function' ? stackLimit() : stackLimit?.value ?? stackLimit);

    function stacked() {
        const max = limit();

        lastCount = rowCount();
        shown.value = max != null && rowCount() > max ? max : null;
    }

    async function measure() {
        const box = boxRef.value;

        if (!box) {
            return;
        }

        shown.value = null;
        await nextTick();

        const rows = Array.from(box.querySelector('ul')?.children ?? []);
        const height = box.clientHeight;
        const top = box.offsetTop;
        const count = (limit) => {
            let fitting = 0;

            for (const row of rows) {
                if (row.offsetTop - top + row.offsetHeight > limit) {
                    break;
                }

                fitting += 1;
            }

            return fitting;
        };

        lastCount = rows.length;

        // Allt får plats: ingen länk. Annars krymper boxen med länkens höjd.
        shown.value = count(height) < rows.length ? count(height - reserve) : null;
    }

    function stop() {
        observer?.disconnect();
        observer = null;
    }

    function start() {
        stop();

        if (!boxRef.value || typeof ResizeObserver === 'undefined') {
            return;
        }

        observer = new ResizeObserver(() => { measure(); });
        observer.observe(boxRef.value);
    }

    watch(
        [() => active.value, () => boxRef.value],
        () => {
            if (active.value) {
                start();
            } else {
                stop();
                stacked();
            }
        },
        { immediate: true, flush: 'post' },
    );

    // Raderna kan ändras utan att boxen gör det (en uppgift bockas av).
    onUpdated(() => {
        if (rowCount() !== lastCount) {
            if (active.value) {
                measure();
            } else {
                stacked();
            }
        }
    });

    onBeforeUnmount(stop);

    return { shown };
}
