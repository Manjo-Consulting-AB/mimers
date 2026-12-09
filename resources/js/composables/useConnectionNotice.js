import { ref } from 'vue';

/*
 * Raden som säger att anslutningen föll — se issue 2232 och
 * [[ADR-0079 Övervakning]] § Tillägg 2026-12-09.
 *
 * Tillståndet är delat och ligger på modulnivå: `app.js` visar raden ur
 * lyssnaren på `inertia:networkError`, och ConnectionNotice.vue ritar den.
 * Båda läser samma `ref`, så en enda rad kan visas oavsett var i trädet
 * komponenten sitter — även bredvid App, på en sida utan AppLayout.
 */
const visible = ref(false);

export function useConnectionNotice() {
    return {
        visible,

        show: () => {
            visible.value = true;
        },

        hide: () => {
            visible.value = false;
        },
    };
}
