<?php

namespace App\Actions\Plan;

use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\Container;
use App\Support\Plan\DormantContainers;
use Illuminate\Support\Facades\DB;

/**
 * Ägaren väljer vilken container som är aktiv, se [[ADR-0138 Vilande
 * containrar]] § 2. Valet görs en gång: kontot måste ligga över taket och får
 * inte redan ha ett giltigt val. Behörigheten (`owner` eller `admin`) prövas av
 * anroparen; ett `read_only` konto får välja.
 *
 * Kontots rad läses om under radlåset, så att två samtidiga val inte båda
 * passerar kontrollen. Att containern tillhör kontot, lever och inte är en
 * inbox prövas av ChooseActiveContainerRequest.
 */
class ChooseActiveContainer
{
    /**
     * @throws ApiException 409 `plan.active_container_not_needed` eller
     *                      `plan.active_container_already_chosen`
     */
    public function handle(Account $account, Container $container): void
    {
        DB::transaction(function () use ($account, $container): void {
            $locked = Account::query()
                ->whereKey($account->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $limit = $locked->planLimit('containers');

            $count = Container::query()
                ->where('account_id', $locked->id)
                ->whereNull('inbox_user_id')
                ->count();

            if (! is_int($limit) || $count <= $limit) {
                throw ApiException::make('plan.active_container_not_needed', [], 409);
            }

            if ($this->hasValidChoice($locked)) {
                throw ApiException::make('plan.active_container_already_chosen', [], 409);
            }

            $locked->active_container_id = $container->id;
            $locked->save();
        });

        DormantContainers::flush();
    }

    /**
     * Ett val gäller bara om containern tillhör kontot, lever och inte är en
     * inbox. Soft delete-scopet gör att en container i papperskorgen inte
     * hittas.
     */
    private function hasValidChoice(Account $account): bool
    {
        if ($account->active_container_id === null) {
            return false;
        }

        return Container::query()
            ->whereKey($account->active_container_id)
            ->where('account_id', $account->id)
            ->whereNull('inbox_user_id')
            ->exists();
    }
}
