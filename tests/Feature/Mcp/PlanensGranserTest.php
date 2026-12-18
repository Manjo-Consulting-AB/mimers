<?php

use App\Actions\Notification\CreatesAgentDeletionNotifications;
use App\Actions\Notification\MarkInAppNotificationsRead;
use App\Models\Item;
use App\Models\Notification;
use App\Models\Plan;
use App\Support\Mcp\McpRateLimiter;
use App\Support\Mcp\ToolKind;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Laravel\travel;

/*
 * Issue 778 · Pro+ får dubbla gränser, se [[ADR-0087 MCP-server för agenter]]
 * Tillägg 2026-12-17 (2). Faktorn står i `limits.mcp_rate_factor` på
 * agentens kontos plan och gäller läsning, skapa och ändra samt uppladdning
 * per agent — aldrig raderingstaket och aldrig sekunderna.
 */

beforeEach(function (): void {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();
});

function planensGranserInitialize(string $token): string
{
    return mcpAnropa($token, 'initialize', [
        'protocolVersion' => '2025-06-18',
        'capabilities' => (object) [],
        'clientInfo' => ['name' => 'prov', 'version' => '1'],
    ])->assertOk()->json('result.instructions');
}

it('tillåter Pro 120 och Pro+ 240 läsningar per minut', function () {
    foreach (['pro' => 120, 'pro_plus' => 240] as $plan => $max) {
        [$agent] = mcpAgentMedToken($plan);
        $gransare = app(McpRateLimiter::class);

        for ($i = 0; $i < $max; $i++) {
            expect($gransare->attempt($agent, ToolKind::Read))->toBeNull();
        }

        expect($gransare->attempt($agent, ToolKind::Read))->toBeInt();
    }
});

it('tillåter Pro 30 och Pro+ 60 skrivningar per minut och 500 respektive 1000 per timme', function () {
    foreach (['pro' => [30, 500], 'pro_plus' => [60, 1000]] as $plan => [$perMinute, $perHour]) {
        [$agent] = mcpAgentMedToken($plan);
        $gransare = app(McpRateLimiter::class);

        for ($i = 0; $i < $perMinute; $i++) {
            expect($gransare->attempt($agent, ToolKind::Write))->toBeNull();
        }
        expect($gransare->attempt($agent, ToolKind::Write))->toBeInt();

        // Timmertaket prövas för sig: minutbucketen rensas mellan varven så
        // att bara timmen räknas.
        [$timAgent] = mcpAgentMedToken($plan);
        $minutNyckel = 'mcp:agent:'.$timAgent->id.':write:60';
        $kontoMinutNyckel = 'mcp:account:'.$timAgent->account_id.':write:60';

        for ($i = 0; $i < $perHour; $i++) {
            RateLimiter::clear($minutNyckel);
            RateLimiter::clear($kontoMinutNyckel);
            expect($gransare->attempt($timAgent, ToolKind::Write))->toBeNull();
        }
        RateLimiter::clear($minutNyckel);
        RateLimiter::clear($kontoMinutNyckel);
        expect($gransare->attempt($timAgent, ToolKind::Write))->toBeInt();
    }
});

it('tillåter Pro 300 och Pro+ 600 läsningar per konto och minut', function () {
    foreach (['pro' => 300, 'pro_plus' => 600] as $plan => $max) {
        [$agent] = mcpAgentMedToken($plan);
        $gransare = app(McpRateLimiter::class);
        $agentNyckel = 'mcp:agent:'.$agent->id.':read:60';

        for ($i = 0; $i < $max; $i++) {
            RateLimiter::clear($agentNyckel);
            expect($gransare->attempt($agent, ToolKind::Read))->toBeNull();
        }
        RateLimiter::clear($agentNyckel);
        expect($gransare->attempt($agent, ToolKind::Read))->toBeInt();
    }
});

it('tillåter Pro 60 och Pro+ 120 skrivningar per konto och minut', function () {
    foreach (['pro' => 60, 'pro_plus' => 120] as $plan => $max) {
        [$agent] = mcpAgentMedToken($plan);
        $gransare = app(McpRateLimiter::class);
        $minutNyckel = 'mcp:agent:'.$agent->id.':write:60';
        $timNyckel = 'mcp:agent:'.$agent->id.':write:3600';

        for ($i = 0; $i < $max; $i++) {
            RateLimiter::clear($minutNyckel);
            RateLimiter::clear($timNyckel);
            expect($gransare->attempt($agent, ToolKind::Write))->toBeNull();
        }
        RateLimiter::clear($minutNyckel);
        RateLimiter::clear($timNyckel);
        expect($gransare->attempt($agent, ToolKind::Write))->toBeInt();
    }
});

it('tillåter Pro 10 och Pro+ 20 uppladdningar per agent och minut', function () {
    foreach (['pro' => 10, 'pro_plus' => 20] as $plan => $max) {
        [$agent] = mcpAgentMedToken($plan);
        $gransare = app(McpRateLimiter::class);

        for ($i = 0; $i < $max; $i++) {
            expect($gransare->attempt($agent, ToolKind::Upload))->toBeNull();
        }

        expect($gransare->attempt($agent, ToolKind::Upload))->toBeInt();
    }
});

it('låter uploads-gränsen på 60 per minut gälla för Pro+ som förut', function () {
    [$agent] = mcpAgentMedToken('pro_plus');
    $gransare = app(McpRateLimiter::class);
    $uploadsNyckel = md5('uploads'.$agent->user_id);

    for ($i = 0; $i < 60; $i++) {
        RateLimiter::hit($uploadsNyckel, 60);
    }

    expect($gransare->attempt($agent, ToolKind::Upload))->toBeInt();
});

it('håller raderingstaket på 40 per konto och timme på båda planerna', function () {
    foreach (['pro', 'pro_plus'] as $plan) {
        [$agent] = mcpAgentMedToken($plan);
        $gransare = app(McpRateLimiter::class);

        for ($i = 0; $i < 40; $i++) {
            expect($gransare->attempt($agent, ToolKind::Delete))->toBeNull();
        }

        expect($gransare->attempt($agent, ToolKind::Delete))->toBeInt();
    }
});

it('håller agentens raderingstak på 20 och släpper det först när notisen lästs på Pro+', function () {
    [$agent, $token, $anvandare] = mcpAgentMedToken('pro_plus');
    $container = mcpEgenContainer($agent);
    $items = [];

    foreach (range(1, 21) as $nummer) {
        $items[] = Item::factory()->create(['container_id' => $container->id]);
    }

    for ($nummer = 0; $nummer < 20; $nummer++) {
        mcpResultat(mcpVerktyg($token, 'items_delete', ['item' => $items[$nummer]->ulid]));
    }

    $fel = mcpFel(mcpVerktyg($token, 'items_delete', ['item' => $items[20]->ulid]));

    expect($fel['code'])->toBe('agent.delete_limit')
        ->and($fel['data']['limit'])->toBe(20);

    travel(16)->minutes();
    app(CreatesAgentDeletionNotifications::class)->handle();

    $notis = Notification::query()
        ->where('type', Notification::TYPE_AGENT_DELETED)
        ->where('user_id', $anvandare->id)
        ->sole();

    expect($notis->payload['total'])->toBe(20);

    travel(45)->minutes();

    expect(mcpFel(mcpVerktyg($token, 'items_delete', ['item' => $items[20]->ulid]))['code'])
        ->toBe('agent.delete_limit');

    app(MarkInAppNotificationsRead::class)->handle($anvandare, null);

    expect(mcpResultat(mcpVerktyg($token, 'items_delete', ['item' => $items[20]->ulid]))['deleted'])->toBeTrue();
});

it('säger Pro+ agentens dubbla tal i gränsstycket', function () {
    [, $token] = mcpAgentMedToken('pro_plus');

    $text = planensGranserInitialize($token);

    $stycke = "Limits for this agent: 240 reads per minute; 60 creates and updates per minute and 1000 per hour; 20 deletions per hour; 20 uploads per minute. All of the user's agents together share 600 reads per minute, 120 creates and updates per minute and 40 deletions per hour. A series holds at most 10000 values per item and field. Pace yourself and split large jobs into smaller batches. If you get agent.rate_limited, wait retry_after_seconds and continue. If you get agent.delete_limit, stop deleting and tell the user: it lifts only when they have read the deletion notice in Mimers, not after a set time.";

    expect($text)
        ->toContain("the user has not enabled this agent yet.\n\n".$stycke)
        ->toEndWith($stycke);
});

it('säger Pros tal ordagrant för en Pro-agent', function () {
    [, $token] = mcpAgentMedToken('pro');

    $text = planensGranserInitialize($token);

    expect($text)
        ->toContain('120 reads per minute; 30 creates and updates per minute and 500 per hour; 20 deletions per hour; 10 uploads per minute.')
        ->toContain("All of the user's agents together share 300 reads per minute, 60 creates and updates per minute and 40 deletions per hour.");
});

it('låter ett planbyte gälla från nästa anrop och nästa gränsstycke', function () {
    config(['mcp.rate_limits.read.agent' => [[2, 60]]]);
    [$agent, $token] = mcpAgentMedToken('pro');

    // Pro: två läsningar går igenom, den tredje nekas.
    mcpVerktyg($token, 'containers_list')->assertOk();
    mcpVerktyg($token, 'containers_list')->assertOk();
    expect(mcpFel(mcpVerktyg($token, 'containers_list'))['code'])->toBe('agent.rate_limited');

    // Kontot byter till Pro+ — räknaren rensas inte, bara taket ändras.
    $prenumeration = $agent->account->subscription;
    $prenumeration->plan_id = Plan::query()->where('code', 'pro_plus')->firstOrFail()->id;
    $prenumeration->save();

    expect(mcpVerktyg($token, 'containers_list')->json('result.isError'))->toBeFalse();
    expect(mcpVerktyg($token, 'containers_list')->json('result.isError'))->toBeFalse();
    expect(mcpFel(mcpVerktyg($token, 'containers_list'))['code'])->toBe('agent.rate_limited');

    config(['mcp.rate_limits.read.agent' => [[120, 60]]]);
    expect(planensGranserInitialize($token))->toContain('240 reads per minute');
});
