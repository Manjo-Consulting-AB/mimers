<?php

// rott-pa-basen: flyttade hjälpare utan testfall (issue 1880), inget att pröva mot basen.

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;

/*
 * Hjälpare som flera testfiler delar, utbrutna ur tests/Feature/Frontend/PlusknappTest.php (issue 1880).
 * Under `artisan test --parallel` laddar varje process bara sina egna
 * testfiler, så en hjälpare som anropas från en annan fil måste bo här.
 * Laddas av tests/Pest.php, som läser in hela tests/Support/Delade.
 */

/**
 * Ett konto med en ägare, och en container ägd av kontot.
 *
 * @return array{0: Account, 1: User, 2: Container}
 */
function plusknappKontext(): array
{
    $konto = Account::factory()->create();
    $anvandare = User::factory()->create();
    $konto->users()->attach($anvandare, ['role' => 'owner']);
    $container = Container::factory()->for($konto, 'account')->create();

    return [$konto, $anvandare, $container];
}

/**
 * Ett item i containern, med sammanhängande `created_by_*`.
 */
function plusknappItem(Container $container): Item
{
    return Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
    ]);
}
