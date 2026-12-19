/*
 * Inställningarnas sektioner, se issue 53b § Beslut 2.
 *
 * Listan är det enda som växer: SettingsLayout renderar den med `v-for`, så
 * en ny sida är en ny rad här och ingen ändring i layouten. 53b lade
 * Säkerhet; issue 53c lade till Profil och Konton, och issue 65a Notiser.
 * Issue 66 Plan lägger sin rad här den också.
 *
 * `plan` kom med issue 66a och ligger efter `accounts`: båda handlar om
 * KONTOT — vad det heter och vad det får — och planen är svaret på den andra
 * frågan. Notiserna och webhookarna under den handlar om vad som lämnar
 * systemet.
 *
 * `family` kom med M177 · issue 796 · [[ADR-0128 Pro+ Familj]] och ligger
 * direkt efter `plan`: familjen är det Pro+ ger utöver planen, och sidan
 * hör därför till planens rad.
 *
 * `storage` kom med issue 66b och ligger direkt efter `plan`: den är
 * nedgraderingens steg 2 och svaret på planens egen uppmaning — plansidan
 * länkar hit, och en sida som hör ihop med raden ovanför står under den.
 *
 * Profil ligger först: `/settings` omdirigerar dit (routes/web.php), så den
 * posten är inställningarnas förstasida och ska stå överst i listan.
 *
 * `webhooks` kom med issue 65b § Beslut 1 och ligger efter `notifications`:
 * båda handlar om vad som lämnar systemet, men webhookarna hör till KONTOT
 * och inte till personen — de är kontots utgång till egna system, och den
 * som förvaltar dem måste vara `owner` eller `admin`
 * (App\Policies\AccountPolicy::manageWebhooks()).
 *
 * `agents` kom med issue 407 och ligger efter `webhooks`: båda är kontots
 * utgångar till andra system. Raden bär `requires` — namnet på en delad prop
 * som måste vara sann, `mcpAvailable` (Pro eller Pro+ och `mcp.enabled`).
 * SettingsLayout döljer raden annars; sidan svarar 404 av samma skäl.
 *
 * `templates` kom med issue 422 · [[ADR-0089 Egna fält på items]]
 * § Riktning 6 och ligger efter `agents`, före `security`: mallarna är
 * kontots egen återanvändbara struktur — en containers kategorier och fält
 * sparade för nästa — och hör till kontot, inte till personen. De är ingen
 * utgång ur produkten som webhookarna och agenterna, men de står bredvid dem
 * därför att de, som de, förvaltas för hela kontot.
 *
 * `transfers` kom med M28 · issue 248 och ligger sist: ägarbytena flyttade hit
 * från skalets sidopanel — menyn användaren når via avataren — och rutten
 * `/transfers` är oförändrad. Raden bär `label` med skalets gamla nyckel
 * `nav.transfers`, för ordet är redan formulerat där och en andra nyckel hade
 * varit samma mening på två ställen ([[ADR-0013 Språk och i18n]]).
 *
 * `key` är både React-nyckeln och sista ledet i översättningsnyckeln
 * (`settings.nav.<key>` i lang/{locale}/ui.php). Ingen färdig mening här:
 * texten formuleras på servern och slås bara upp på klienten, se
 * [[ADR-0021 Frontendteknik]] och resources/js/composables/useTranslations.js.
 * `label` är undantaget: den bär en hel nyckel för de rader vars ord bor
 * någon annanstans än under `settings.nav.*`.
 */
export const settingsSections = [
    { key: 'profile', href: '/settings/profile' },
    { key: 'plan', href: '/settings/plan' },
    { key: 'family', href: '/settings/family' },
    { key: 'storage', href: '/settings/storage' },
    { key: 'notifications', href: '/settings/notifications' },
    { key: 'webhooks', href: '/settings/webhooks' },
    { key: 'agents', href: '/settings/agents', requires: 'mcpAvailable' },
    { key: 'templates', href: '/settings/templates' },
    { key: 'security', href: '/settings/security' },
    { key: 'transfers', href: '/transfers', label: 'nav.transfers' },
];
