<?php

// rott-pa-basen: flyttade hjälpare utan testfall (issue 1880), inget att pröva mot basen.

use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\User;

/*
 * Hjälpare som flera testfiler delar, utbrutna ur tests/Feature/Falt/FaltCrudTest.php (issue 1880).
 * Under `artisan test --parallel` laddar varje process bara sina egna
 * testfiler, så en hjälpare som anropas från en annan fil måste bo här.
 * Laddas av tests/Pest.php, som läser in hela tests/Support/Delade.
 */

/**
 * Ett konto med en ägare (token) och en container.
 *
 * @return array{0: Account, 1: User, 2: array<string, string>, 3: Container}
 */
function faltKontext(): array
{
    [$account, $user, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();

    return [$account, $user, $headers, $container];
}

/**
 * En token för en gäst med den nivån på containern.
 *
 * @return array<string, string>
 */
function faltGastHeaders(Container $container, string $level): array
{
    $gast = User::factory()->create();
    beviljaAccess($container, $gast, $level, 'guest');

    return ['Authorization' => 'Bearer '.$gast->createToken('api')->plainTextToken];
}

/**
 * En token för en mottagare UTANFÖR ägarkontot med den nivån på ETT item —
 * det minsta omfånget som ändå ger `ItemPolicy::update` på itemets egna
 * fält ([[ADR-0028 Åtkomst på itemnivå]]).
 *
 * @return array<string, string>
 */
function faltItemHeaders(Container $container, Item $item, string $level): array
{
    $mottagare = User::factory()->create();

    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $item->id,
        'grantee_type' => 'user',
        'grantee_id' => $mottagare->id,
        'level' => $level,
        'kind' => 'guest',
        'granted_by_user_id' => User::factory()->create()->id,
    ]);

    return ['Authorization' => 'Bearer '.$mottagare->createToken('api')->plainTextToken];
}
