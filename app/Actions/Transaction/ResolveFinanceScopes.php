<?php

namespace App\Actions\Transaction;

use App\Actions\Access\ResolveItemScope;
use App\Models\Container;
use App\Models\User;
use App\Support\Access\ItemScope;
use App\Support\Plan\DormantContainers;

/**
 * Vilka containrar `/finances` räknar över, och vilka av dem rapporten får
 * räkna i — issue 1805 · [[ADR-0103 Finances över hela kontot]] Riktning 2
 * och 5.
 *
 * **Urvalet** är hjältens: `accessibleBy()->listable()`, inboxen ingår inte.
 * Omfången löses upp i ETT anrop på en färsk `ResolveItemScope`, som
 * `HeroFigures` gör.
 *
 * **Rätten till rapporten hör till containern.** `reportable` är de containrar
 * vars EGET konto har `cost_reports` — samma läsning som
 * ContainerCostController. Användarens eget konto avgör aldrig: en gäst med
 * Pro får inte rapporten över en gratisägares data, och en gäst med ett
 * gratiskonto får den över en Pro-ägares.
 *
 * Kontona och deras prenumerationer eager-laddas, och planen läses en gång per
 * konto: frågorna växer med antalet konton, aldrig med antalet containrar.
 */
final class ResolveFinanceScopes
{
    /**
     * @return array{all: array<int, ItemScope>, reportable: array<int, ItemScope>, excluded: int}
     */
    public function handle(User $user): array
    {
        $accountIds = $user->accounts->pluck('id')->all();

        $containers = Container::query()
            ->accessibleBy($user, $accountIds)
            // En vilande container är med i ingen sammanställning
            // ([[ADR-0138 Vilande containrar]] § 5).
            ->whereNotIn('container.id', app(DormantContainers::class)->idsForUser($user))
            ->listable()
            ->with('account.subscription.plan')
            ->get();

        $all = app()->build(ResolveItemScope::class)
            ->forContainers($user, $containers->pluck('id')->all());

        $allowedByAccount = [];
        $reportable = [];

        foreach ($containers as $container) {
            $allowed = $allowedByAccount[$container->account_id]
                ??= $container->account->planLimit('cost_reports') !== false;

            if ($allowed) {
                $reportable[$container->id] = $all[$container->id];
            }
        }

        return [
            'all' => $all,
            'reportable' => $reportable,
            'excluded' => count($all) - count($reportable),
        ];
    }
}
