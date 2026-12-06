<?php

namespace App\Console\Commands;

use App\Actions\Security\RecordSecurityEvent;
use App\Models\SecurityLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * `security:revoke-all` — gör varje inloggning ogiltig på en gång, se
 * [[Incidentplan]] steg 2 och [[ADR-0104 Säkerhetslöften]] § 5. Issue 548.
 *
 * Raderar alla rader i `sessions`, alla `personal_access_tokens` (Sanctum) och
 * alla Passports `oauth_access_tokens` och `oauth_refresh_tokens`, och
 * nollställer varje `user.remember_token` (M126 · 623). Raderna i
 * `agent` och deras rättigheter står kvar, som vid lösenordsbytet
 * ([[ADR-0087 MCP-server för agenter]] § Konsekvenser): agenten ansluter igen
 * med ett nytt godkännande.
 *
 * Användarna får inget mejl. Beskedet går med `owners:notify incident`.
 *
 * Handgrepp över SSH, schemaläggs aldrig. Raden i säkerhetsloggen bär bara
 * antalen — inga id:n, inga token.
 */
class SecurityRevokeAll extends Command
{
    protected $signature = 'security:revoke-all
                            {--force : Fråga inte, radera direkt}';

    protected $description = 'Gör varje inloggning ogiltig: sessioner, API-token och OAuth-token';

    public function handle(RecordSecurityEvent $record): int
    {
        $sessions = (string) config('session.table', 'sessions');

        $counts = [
            'sessions' => DB::table($sessions)->count(),
            'personal_access_tokens' => DB::table('personal_access_tokens')->count(),
            'oauth_access_tokens' => DB::table('oauth_access_tokens')->count(),
            'oauth_refresh_tokens' => DB::table('oauth_refresh_tokens')->count(),
            // M126 · 623 · [[ADR-0116 Känd webbläsare och Kom ihåg mig]] § 7:
            // också de ihågkomna webbläsarna. Räknat som antalet användare
            // med en token, inte antalet kakor — Laravel har en per användare.
            'remember_tokens' => DB::table('user')->whereNotNull('remember_token')->count(),
        ];

        if (! $this->option('force')) {
            $this->line('This will delete:');

            foreach ($counts as $table => $count) {
                $this->line("  {$table}: {$count}");
            }

            if (! $this->confirm('Revoke every login?', false)) {
                $this->info('Nothing changed.');

                return 0;
            }
        }

        DB::transaction(function () use ($sessions, $counts, $record): void {
            // Refresh-token först: de pekar på access-token.
            DB::table('oauth_refresh_tokens')->delete();
            DB::table('oauth_access_tokens')->delete();
            DB::table('personal_access_tokens')->delete();
            DB::table($sessions)->delete();

            // M126 · 623. Remember-kakan är en väg in som inte syns i
            // `sessions`: den öppnar en ny session först vid nästa begäran.
            // Nollställningen ligger i samma transaktion som raderingarna.
            DB::table('user')->update(['remember_token' => null]);

            $record->handle(
                action: SecurityLog::ACTION_REVOKE_ALL,
                meta: $counts,
            );
        });

        $this->info('Every login is revoked.');

        foreach ($counts as $table => $count) {
            $this->line("  {$table}: {$count}");
        }

        return 0;
    }
}
