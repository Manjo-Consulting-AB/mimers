/*
 * Inställningarnas sektioner, se issue 53b § Beslut 2 och
 * [[ADR-0135 Inställningarnas indelning]] § 1.
 *
 * Listan är platt och står i menyns ordning. Varje rad bär `group`, och
 * SettingsLayout bygger grupperna ur listan: en ny sida är en ny rad här och
 * ingen ändring i layouten. Grupperna, i den ordning menyn ritar dem:
 *
 * - `you`: det som gäller personen — `profile`, `security`, `notifications`.
 * - `account`: det som gäller kontot — `plan`, `family`, `storage`,
 *   `templates`, `transfers`.
 * - `connections`: kontots utgångar till andra system — `agents`, `webhooks`.
 *
 * Rubrikernas ord ligger under `settings.nav_groups.<group>` i
 * lang/{locale}/ui.php. En grupp utan synliga rader ritas inte.
 *
 * `profile` är första raden: `/settings` omdirigerar dit (routes/web.php).
 *
 * `agents` bär `requires` — namnet på en delad prop som måste vara sann,
 * `mcpAvailable` (Pro eller Pro+ och `mcp.enabled`). SettingsLayout döljer
 * raden annars; sidan svarar 404 av samma skäl. `webhooks` förvaltas av
 * `owner` eller `admin` (App\Policies\AccountPolicy::manageWebhooks()).
 *
 * `transfers` bär `label` med skalets nyckel `nav.transfers`: ordet är redan
 * formulerat där och en andra nyckel hade varit samma mening på två ställen
 * ([[ADR-0013 Språk och i18n]]).
 *
 * `key` är både listnyckeln och sista ledet i översättningsnyckeln
 * (`settings.nav.<key>` i lang/{locale}/ui.php). Ingen färdig mening här:
 * texten formuleras på servern och slås bara upp på klienten, se
 * [[ADR-0021 Frontendteknik]] och resources/js/composables/useTranslations.js.
 * `label` är undantaget: den bär en hel nyckel för de rader vars ord bor
 * någon annanstans än under `settings.nav.*`.
 */
export const settingsSections = [
    { key: 'profile', href: '/settings/profile', group: 'you' },
    { key: 'security', href: '/settings/security', group: 'you' },
    { key: 'notifications', href: '/settings/notifications', group: 'you' },
    { key: 'plan', href: '/settings/plan', group: 'account' },
    { key: 'family', href: '/settings/family', group: 'account' },
    { key: 'storage', href: '/settings/storage', group: 'account' },
    { key: 'templates', href: '/settings/templates', group: 'account' },
    { key: 'transfers', href: '/transfers', group: 'account', label: 'nav.transfers' },
    { key: 'agents', href: '/settings/agents', group: 'connections', requires: 'mcpAvailable' },
    { key: 'webhooks', href: '/settings/webhooks', group: 'connections' },
];
