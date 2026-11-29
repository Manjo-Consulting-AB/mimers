<?php

// rott-pa-basen: flyttade hjälpare utan testfall (issue 1880), inget att pröva mot basen.

use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * Hjälpare som flera testfiler delar, utbrutna ur tests/Feature/Kostnad/FastSummeringTest.php (issue 1880).
 * Under `artisan test --parallel` laddar varje process bara sina egna
 * testfiler, så en hjälpare som anropas från en annan fil måste bo här.
 * Laddas av tests/Pest.php, som läser in hela tests/Support/Delade.
 */

/**
 * Ett item i containern, med $user/$account som skapare.
 */
function summaItem(Container $container, Account $account, User $user, string $namn): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);
}

/**
 * En kostnadsrad direkt på itemet, med samma skapare som itemet.
 */
function summaKostnad(Item $item, array $attribut = []): ItemTransaction
{
    return ItemTransaction::factory()->for($item, 'item')->create(array_merge([
        'created_by_user_id' => $item->created_by_user_id,
        'created_by_account_id' => $item->created_by_account_id,
    ], $attribut));
}

/**
 * En item-bred grant utanför ägarkontot — mottagaren når itemet och dess
 * ättlingar, ingenting annat.
 */
function summaGrant(Container $container, User $user, Item $item): ContainerAccess
{
    return ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $item->id,
        'grantee_type' => 'user',
        'grantee_id' => $user->id,
        'level' => 'read',
        'kind' => 'guest',
        'granted_by_user_id' => User::factory()->create()->id,
    ]);
}

/**
 * Antalet frågor anropet ställer, efter en identisk värmande omgång —
 * Sanctum-guarden och den första kontouppslagningen ska inte räknas in.
 */
function summaFrågor(Closure $anrop): int
{
    // Frågeräkningen kräver fryst klocka (FragerakningTest). Anroparna
    // fryser redan; det här skyddar en ny anropare som glömmer det.
    if (! Carbon::hasTestNow()) {
        Carbon::setTestNow(Carbon::now());
    }

    app()->forgetScopedInstances();

    $anrop();

    $frågor = 0;
    DB::listen(function () use (&$frågor): void {
        $frågor++;
    });

    $anrop();

    return $frågor;
}
