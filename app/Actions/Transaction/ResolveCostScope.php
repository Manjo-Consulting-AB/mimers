<?php

namespace App\Actions\Transaction;

use App\Actions\Access\ResolveItemScope;
use App\Models\Container;
use App\Models\User;
use App\Support\Access\ItemScope;
use App\Support\Plan\DormantContainers;

/**
 * Omfånget som containerns egna ekonomisammanställningar läser: fliken
 * *Finances*, summorna på översikten och API:ets rapport och summering.
 *
 * I en vilande container är det tomt — inga rader och inga summor
 * ([[ADR-0138 Vilande containrar]] § 5). En tom lista är "når ingenting",
 * aldrig "når allt" (ItemScope). Containern går fortfarande att öppna: det är
 * bara sammanställningen som är tom, och åtkomsten avgörs av `view`.
 */
final class ResolveCostScope
{
    public function handle(User $user, Container $container): ItemScope
    {
        if (app(DormantContainers::class)->isDormant($container)) {
            return ItemScope::restricted([]);
        }

        return app()->build(ResolveItemScope::class)->handle($user, $container);
    }
}
