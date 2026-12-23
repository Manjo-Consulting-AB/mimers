import AppLayout from './AppLayout.vue';
import PublicLayout from './PublicLayout.vue';

/*
 * Valet mellan appens skal och de öppna sidornas — M189 · issue #2770,
 * [[ADR-0136 De öppna sidornas uttryck]] § 1. Inertia anropar funktionerna
 * med sidans propar. En inloggad får AppLayout, en gäst PublicLayout.
 */
export const publicLayout = (props) => (props.auth?.user ? AppLayout : [PublicLayout, { contained: true }]);

/* För sidor som ritar eget sidhuvud. */
export const publicPageLayout = (props) => (props.auth?.user ? AppLayout : PublicLayout);
