<?php

namespace App\Support\User;

use App\Actions\User\DeleteUser;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Underlaget till sidan `/account-deleted` (issue 2837): vad raderingen tog
 * med sig, som bara ja och nej. Inga namn, antal, adresser eller id:n — det
 * ligger i sessionen och visas för en gäst.
 *
 * Räknas FÖRE raderingen, när raderna finns, och skickas vidare bara när den
 * lyckades. Papperskorgens innehåll räknas med, därför `DB::table` utan
 * soft delete-scope.
 */
class DeletionReceipt
{
    public function __construct(
        private readonly DeleteUser $deleteUser,
    ) {}

    /**
     * @return array{attachments: bool, items: bool, containers: bool, account: bool, subscription: bool, left_accounts: bool}
     */
    public function for(User $user): array
    {
        $accountIds = $this->deleteUser->accountsToDelete($user)->pluck('id');

        // Containrarna som försvinner: de i kontona som raderas, och personens
        // inbox — den raderas även när kontot den ligger i står kvar
        // (ADR-0054 § 9).
        $containers = fn (): Builder => DB::table('container')
            ->where(fn (Builder $query) => $query
                ->whereIn('account_id', $accountIds)
                ->orWhere('inbox_user_id', $user->getKey()));

        $containerIds = $containers()->pluck('id');
        $items = DB::table('item')->whereIn('container_id', $containerIds);

        return [
            'attachments' => DB::table('attachment')
                ->where(fn (Builder $query) => $query
                    ->whereIn('container_id', $containerIds)
                    ->orWhereIn('item_id', (clone $items)->select('id')))
                ->exists(),
            // Inboxens dolda item räknas inte (ADR-0054 § 1): personen har
            // aldrig sett det. Dess bilagor räknas däremot ovan.
            'items' => (clone $items)
                ->whereIn('container_id', $containers()->whereNull('inbox_user_id')->select('id'))
                ->exists(),
            'containers' => $containers()->whereNull('inbox_user_id')->exists(),
            'account' => true,
            'subscription' => $this->hasPaidSubscription($accountIds),
            'left_accounts' => $this->deleteUser->accountsToLeave($user)->isNotEmpty(),
        ];
    }

    /**
     * Har något av kontona som raderas ett betalt abonnemang som inte redan är
     * avslutat? Bekräftelsesidan (issue 2814) och kvittosidan ställer samma
     * fråga, och den står bara här.
     *
     * @param  Collection<int, int>  $accountIds
     */
    public function hasPaidSubscription(Collection $accountIds): bool
    {
        return Subscription::query()
            ->whereIn('account_id', $accountIds)
            ->where('source', 'paid')
            ->where('status', '!=', 'cancelled')
            ->pluck('external_ref')
            ->contains(fn ($ref): bool => str_starts_with((string) $ref, 'sub_'));
    }
}
