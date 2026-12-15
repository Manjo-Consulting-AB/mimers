import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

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
export function useFitRows(boxRef, active, stackLimit) {
    const shown = ref(null);
    let observer = null;

    const rowCount = () => boxRef.value?.querySelector('ul')?.children.length ?? 0;

    const limit = () => (typeof stackLimit === 'function' ? stackLimit() : stackLimit?.value ?? stackLimit);

    function stacked() {
        const max = limit();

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
        let fitting = 0;

        for (const row of rows) {
            const bottom = row.offsetTop - top + row.offsetHeight;

            if (bottom > height) {
                break;
            }

            fitting += 1;
        }

        shown.value = fitting < rows.length ? fitting : null;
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

    onBeforeUnmount(stop);

    return { shown };
}
