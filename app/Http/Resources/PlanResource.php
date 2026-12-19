<?php

namespace App\Http\Resources;

use App\Models\Account;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Planen som en klient ser den: `code`, `name` och `limits` rakt av, se
 * issue 51 § Beslut 3.
 *
 * Ingen förbrukning räknas här — den ytan är issue 66 och bor där. `limits`
 * är planens JSON oförändrad, så en ny plangräns blir en ny rad i tabellen
 * och aldrig en ny nyckel i den här klassen (issue 25 § Beslut 2).
 *
 * forAccount() är den enda vägen hit från de delade propsen. Den väljer
 * kontots gällande plan ur App\Models\Account::currentPlan() — planen läses
 * aldrig någon annanstans ifrån — så att en medlem i en familj får
 * betalarens plan (ADR-0128 Pro+ Familj). Free-uppslaget delas per request i
 * Account::ownPlan(), så att frågekostnaden inte växer med antalet konton
 * (issue 51 § Beslut 3).
 *
 * @mixin Plan
 */
class PlanResource extends JsonResource
{
    /**
     * Kontots gällande plan, i resursform.
     */
    public static function forAccount(Account $account): self
    {
        return new self(self::planFor($account));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'limits' => $this->limits ?? [],
        ];
    }

    /**
     * Planen läses genom Account::currentPlan() och ingen annan väg — familjens
     * plan och free-uppslaget bor i modellen sedan ADR-0128 Pro+ Familj.
     */
    private static function planFor(Account $account): Plan
    {
        return $account->currentPlan();
    }
}
