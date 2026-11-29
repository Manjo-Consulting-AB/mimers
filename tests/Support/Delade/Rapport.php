<?php

// rott-pa-basen: flyttade hjälpare utan testfall (issue 1880), inget att pröva mot basen.

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;

/*
 * Hjälpare som flera testfiler delar, utbrutna ur tests/Feature/Kostnad/RapportTest.php (issue 1880).
 * Under `artisan test --parallel` laddar varje process bara sina egna
 * testfiler, så en hjälpare som anropas från en annan fil måste bo här.
 * Laddas av tests/Pest.php, som läser in hela tests/Support/Delade.
 */

/**
 * Ett pro-konto med en medlem och en container — rapporten kräver Pro, så
 * varje grupperings- och filtertest startar här.
 *
 * @return array{0: Account, 1: User, 2: array<string, string>, 3: Container}
 */
function rapportProKontext(): array
{
    $pro = Plan::where('code', 'pro')->firstOrFail();
    [$account, $user, $headers] = kontoMedMedlem();
    Subscription::factory()->for($account)->for($pro)->create();
    $container = Container::factory()->for($account, 'account')->create();

    return [$account, $user, $headers, $container];
}

/**
 * Ett item direkt i containern, med $user/$account som skapare.
 */
function rapportItem(Container $container, Account $account, User $user, array $attribut = []): Item
{
    return Item::factory()->for($container, 'container')->create(array_merge([
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ], $attribut));
}

/**
 * En kostnadsrad direkt på itemet, med samma skapare som itemet.
 */
function rapportKostnad(Item $item, array $attribut = []): ItemTransaction
{
    return ItemTransaction::factory()->for($item, 'item')->create(array_merge([
        'created_by_user_id' => $item->created_by_user_id,
        'created_by_account_id' => $item->created_by_account_id,
    ], $attribut));
}
