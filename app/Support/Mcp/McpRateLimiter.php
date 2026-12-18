<?php

namespace App\Support\Mcp;

use App\Models\Agent;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Rate limiting per agent och per konto, se [[ADR-0087 MCP-server för
 * agenter]] Riktning 13. Värdena står i `config('mcp.rate_limits')`.
 *
 * **Alla gränser prövas innan någon räknas.** Annars skulle ett anrop som
 * stoppas av kontots gräns ändå ha förbrukat agentens, och en agent kunde
 * tömma sin egen budget på anrop som aldrig kördes.
 *
 * Uppladdning räknas också i den befintliga `uploads`-gränsen (60 per minut
 * och användare, config/files.php), med samma nyckel som
 * ThrottleRequests bygger för den.
 *
 * **Planens faktor** ([[ADR-0087 MCP-server för agenter]] Tillägg
 * 2026-12-17 (2)): `limits.mcp_rate_factor` på agentens konto multiplicerar
 * antalet i varje post för läsning, skapa och ändra samt uppladdning per
 * agent, men aldrig sekunderna och aldrig raderingstaket. `config` bär Pro:s
 * tal; `limitsFor()` är den enda platsen som räknar ut de skalade talen, och
 * både `McpRateLimiter` och `RateLimitInstructions` läser den.
 */
final class McpRateLimiter
{
    /**
     * Slagen och omfången vars antal multipliceras av planens faktor.
     * Radering saknas med flit: taket är en säkerhetsspärr och lika för alla.
     */
    private const SCALED_SCOPES = [
        'read' => ['agent', 'account'],
        'write' => ['agent', 'account'],
        'upload' => ['agent'],
    ];

    /**
     * Gränserna som gäller för agenten, med faktor påslagen. Utan agent
     * (gränsstycket utan anropare) gäller Pros tal. Faktorn läses vid varje
     * anrop, så ett planbyte gäller från nästa anrop; en faktor under 1
     * behandlas som 1 så att ett tak aldrig blir 0.
     *
     * @return array<string, mixed>
     */
    public static function limitsFor(?Agent $agent): array
    {
        $limits = (array) config('mcp.rate_limits', []);

        if ($agent === null) {
            return $limits;
        }

        $factor = (int) $agent->account->planLimit('mcp_rate_factor');
        $factor = max(1, $factor);

        if ($factor === 1) {
            return $limits;
        }

        foreach (self::SCALED_SCOPES as $kind => $scopes) {
            foreach ($scopes as $scope) {
                $entries = (array) ($limits[$kind][$scope] ?? []);

                foreach ($entries as $index => $entry) {
                    if (! is_array($entry) || count($entry) < 2) {
                        continue;
                    }

                    [$max, $seconds] = array_values($entry);

                    $entries[$index] = [(int) $max * $factor, (int) $seconds];
                }

                $limits[$kind][$scope] = $entries;
            }
        }

        return $limits;
    }

    /**
     * Räkna ett anrop. Returnerar sekunderna till nästa tillfälle om någon
     * gräns är nådd, annars `null` — och då är anropet räknat.
     */
    public function attempt(Agent $agent, ToolKind $kind): ?int
    {
        $buckets = $this->buckets($agent, $kind);

        $wait = 0;

        foreach ($buckets as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $wait = max($wait, RateLimiter::availableIn($key));
            }
        }

        if ($wait > 0) {
            return $wait;
        }

        foreach ($buckets as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }

        return null;
    }

    /**
     * @return list<array{0: string, 1: int, 2: int}> nyckel, tak, sekunder
     */
    private function buckets(Agent $agent, ToolKind $kind): array
    {
        $buckets = [];
        $limits = (array) (self::limitsFor($agent)[$kind->value] ?? []);

        // Raderingsgränsen per agent ägs av App\Support\Mcp\AgentDeletionLimit:
        // den räknar LYCKADE raderingar och släpps när användaren läst notisen
        // i appen ([[ADR-0087 MCP-server för agenter]] Riktning 9 och 13). En
        // tidsstyrd hink här hade stängt ute den vägen tillbaka — den 21:a
        // raderingen hade fått `agent.rate_limited` i stället för
        // `agent.delete_limit`, och läst notis hade inte hjälpt.
        if ($kind !== ToolKind::Delete) {
            foreach ((array) ($limits['agent'] ?? []) as [$max, $decay]) {
                $buckets[] = ['mcp:agent:'.$agent->id.':'.$kind->value.':'.$decay, (int) $max, (int) $decay];
            }
        }

        foreach ((array) ($limits['account'] ?? []) as [$max, $decay]) {
            $buckets[] = ['mcp:account:'.$agent->account_id.':'.$kind->value.':'.$decay, (int) $max, (int) $decay];
        }

        if ($kind === ToolKind::Upload) {
            // Nyckeln förutsätter Laravels hashning i ThrottleRequests:
            // md5(limiterName . key) med `uploads` och användarens id som
            // nyckel. Ändras den hashningen delar vi inte längre hink med
            // den befintliga `uploads`-gränsen.
            $buckets[] = [
                md5('uploads'.$agent->user_id),
                (int) config('files.upload_rate_limit_per_minute', 60),
                60,
            ];
        }

        return $buckets;
    }
}
