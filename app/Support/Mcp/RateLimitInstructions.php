<?php

namespace App\Support\Mcp;

use App\Models\Agent;

/**
 * Gränsstycket i `instructions`, se [[ADR-0087 MCP-server för agenter]]
 * Tillägg 2026-12-01 och issue 578. Det byggs ur `McpRateLimiter::limitsFor()`
 * vid varje anslutning, så att agenten ser samma siffror som McpRateLimiter
 * prövar — aldrig som fast text. Utan agent gäller Pros tal.
 *
 * **Felen ligger kvar.** Stycket säger hur agenten ska bete sig när den når
 * taket; det ersätter inte `agent.rate_limited` eller `agent.delete_limit`.
 */
final class RateLimitInstructions
{
    /**
     * Slagen i den ordning texten nämner dem, med orden den använder.
     */
    private const KIND_WORDS = [
        'read' => 'reads',
        'write' => 'creates and updates',
        'delete' => 'deletions',
        'upload' => 'uploads',
    ];

    public function text(?Agent $agent = null): string
    {
        $limits = McpRateLimiter::limitsFor($agent);

        $sentences = [];

        $agent = $this->phrases($limits, 'agent');
        if ($agent !== []) {
            $sentences[] = 'Limits for this agent: '.implode('; ', $agent).'.';
        }

        $account = $this->phrases($limits, 'account');
        if ($account !== []) {
            $sentences[] = "All of the user's agents together share ".$this->enumerate($account).'.';
        }

        $seriesLimit = (int) config('fields.max_points_per_series', 0);
        if ($seriesLimit > 0) {
            $sentences[] = 'A series holds at most '.$seriesLimit.' values per item and field.';
        }

        $sentences[] = 'Pace yourself and split large jobs into smaller batches.';
        $sentences[] = 'If you get agent.rate_limited, wait retry_after_seconds and continue.';
        $sentences[] = 'If you get agent.delete_limit, stop deleting and tell the user: it lifts only when they have read the deletion notice in Mimers, not after a set time.';

        return implode(' ', $sentences);
    }

    /**
     * En fras per slag som har poster för `$scope`. Första posten bär
     * slagets ord; senare poster i samma slag utelämnar det (*30 creates and
     * updates per minute and 500 per hour*).
     *
     * @param  array<string, mixed>  $limits
     * @return list<string>
     */
    private function phrases(array $limits, string $scope): array
    {
        $phrases = [];

        foreach (self::KIND_WORDS as $kind => $word) {
            $kindPhrases = [];

            foreach ((array) (($limits[$kind] ?? [])[$scope] ?? []) as $entry) {
                if (! is_array($entry) || count($entry) < 2) {
                    continue;
                }

                [$max, $seconds] = array_values($entry);
                $noun = $kindPhrases === [] ? $word.' ' : '';

                $kindPhrases[] = (int) $max.' '.$noun.'per '.$this->window((int) $seconds);
            }

            if ($kindPhrases !== []) {
                $phrases[] = $this->enumerate($kindPhrases);
            }
        }

        return $phrases;
    }

    /**
     * *A*, *A and B*, *A, B and C*.
     *
     * @param  list<string>  $items
     */
    private function enumerate(array $items): string
    {
        if (count($items) === 1) {
            return $items[0];
        }

        $last = array_pop($items);

        return implode(', ', $items).' and '.$last;
    }

    /**
     * 60 sekunder skrivs *per minute* och 3600 *per hour*; andra värden
     * skrivs *per N seconds*.
     */
    private function window(int $seconds): string
    {
        return match ($seconds) {
            60 => 'minute',
            3600 => 'hour',
            default => $seconds.' seconds',
        };
    }
}
