<?php

use App\Actions\Agent\SetUserAgentRules;

/*
 * Issue 578 · Agenten får gränserna när den ansluter, se [[ADR-0087
 * MCP-server för agenter]] Tillägg 2026-12-01.
 */

beforeEach(function (): void {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();
});

function gransInitialize(string $token): string
{
    return mcpAnropa($token, 'initialize', [
        'protocolVersion' => '2025-06-18',
        'capabilities' => (object) [],
        'clientInfo' => ['name' => 'prov', 'version' => '1'],
    ])->assertOk()->json('result.instructions');
}

it('ger gränsstycket ordagrant efter den fasta texten', function () {
    [, $token] = mcpAgentMedToken();

    $text = gransInitialize($token);

    $stycke = "Limits for this agent: 120 reads per minute; 30 creates and updates per minute and 500 per hour; 20 deletions per hour; 10 uploads per minute. All of the user's agents together share 300 reads per minute, 60 creates and updates per minute and 40 deletions per hour. A series holds at most 10000 values per item and field. Pace yourself and split large jobs into smaller batches. If you get agent.rate_limited, wait retry_after_seconds and continue. If you get agent.delete_limit, stop deleting and tell the user: it lifts only when they have read the deletion notice in Mimers, not after a set time.";

    expect($text)
        ->toContain("the user has not enabled this agent yet.\n\n".$stycke)
        ->toEndWith($stycke);
});

it('bygger stycket ur config och utelämnar slag utan poster', function () {
    [, $token] = mcpAgentMedToken();

    config([
        'mcp.rate_limits.read.agent' => [[50, 30]],
        'mcp.rate_limits.upload.agent' => [],
    ]);

    $text = gransInitialize($token);

    expect($text)->toContain('50 reads per 30 seconds');
    expect($text)->not->toContain('120 reads');
    expect($text)->not->toContain('uploads');
});

it('nämner taket för en serie ur config/fields.php', function () {
    [, $token] = mcpAgentMedToken();

    config(['fields.max_points_per_series' => 500]);

    expect(gransInitialize($token))->toContain('A series holds at most 500 values per item and field.');
});

it('lägger agentreglerna efter gränsstycket, allra sist', function () {
    [, $token, $anvandare] = mcpAgentMedToken();
    app(SetUserAgentRules::class)->handle($anvandare, 'Svara kort.');

    $text = gransInitialize($token);

    expect($text)
        ->toContain("not after a set time.\n\nAgent rules from the user (revision 1):\nSvara kort.")
        ->toEndWith("Agent rules from the user (revision 1):\nSvara kort.");
});
