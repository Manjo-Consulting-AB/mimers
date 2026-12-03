<?php

namespace App\Actions\Notification;

use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\EstateCase;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Support\Account\ActingAccount;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Medlemmarna får veta att containern raderas om tre månader — `container.
 * deletion_ahead`, se issue 587 · [[ADR-0112 Konto efter dödsfall]] § 9.
 *
 * **Texten säger inte varför.** Mottagaren får veta att ägaren inte längre
 * kan förvalta kontot och att containern raderas om tre månader, aldrig att
 * någon har dött. Ett dödsfall är personuppgifter om någon annan och ska
 * inte läcka ut genom en notis — samma avvägning som
 * App\Actions\Notification\NotifyContainerLocked gör.
 *
 * **Mottagarna är de som har giltig åtkomst till kontots containrar**, samma
 * urval som `container.deleted` använder (App\Actions\Account\DeleteAccount):
 * en utgången eller återkallad åtkomst ger ingen notis, en obesvarad
 * inbjudan räknas inte, och en grant till ett konto ger kontots personer.
 * Kontots egna medlemmar utesluts — det är den avlidne och hens eventuella
 * medlemmar, och notiser till det kontot upphör vid bekräftelsen.
 *
 * **En gång.** `dedupe_key` bär containerns, mottagarens och ärendets ULID,
 * så den dagliga körningen skapar en rad per container och person hur många
 * gånger den än frågar. En notis går både i appen och som mejl: den ska nå
 * någon som kanske inte loggar in under de tre månaderna.
 */
final class NotifyDeceasedDeletionAhead
{
    /**
     * Notistypen. Namnrymden är öppen ([[Notiser]] § notification), men
     * konstanten ser till att generatorn aldrig stavar strängen. Den bor här
     * och inte på App\Models\Notification, som ligger utanför issuens omfång.
     */
    public const TYPE = 'container.deletion_ahead';

    public function __construct(
        private readonly CreateNotification $createNotification,
        private readonly ActingAccount $actingAccount,
    ) {}

    public function handle(Account $account, EstateCase $case): void
    {
        $accountMemberIds = DB::table('account_user')
            ->where('account_id', $account->getKey())
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $containers = Container::query()
            ->where('account_id', $account->getKey())
            ->get();

        foreach ($containers as $container) {
            foreach ($this->recipientsFor($container, $accountMemberIds) as $recipient) {
                try {
                    $recipientAccount = $this->actingAccount->for($recipient, $container);
                } catch (ModelNotFoundException) {
                    // En person utan något konto alls kan inte bära en
                    // notisrad, och får aldrig blockera jobbet. Samma
                    // avvägning som i DeleteAccount::notifyContainerMembers().
                    continue;
                }

                $this->createNotification->handle(
                    type: self::TYPE,
                    // Mottagarens eget konto, aldrig det låsta kontot — annars
                    // hade CreateNotification tystat leveransen (issue 586).
                    account: $recipientAccount,
                    user: $recipient,
                    container: $container,
                    payload: ['container' => $container->name],
                    dedupeKey: self::TYPE.':'.$container->ulid.':'.$recipient->ulid.':'.$case->ulid,
                    channels: [NotificationDelivery::CHANNEL_EMAIL, NotificationDelivery::CHANNEL_IN_APP],
                );
            }
        }
    }

    /**
     * Personerna som når containern genom en giltig åtkomst, utom kontots
     * egna medlemmar. En person med flera åtkomster i samma container får en
     * rad, inte en per åtkomst.
     *
     * @param  list<int>  $excludedUserIds
     * @return Collection<int, User>
     */
    private function recipientsFor(Container $container, array $excludedUserIds): Collection
    {
        $accesses = ContainerAccess::query()
            ->where('container_id', $container->getKey())
            ->valid()
            ->get(['grantee_type', 'grantee_id']);

        /** @var list<int> $userIds */
        $userIds = [];

        foreach ($accesses as $access) {
            if ($access->grantee_type === 'user') {
                $userIds[] = (int) $access->grantee_id;

                continue;
            }

            // En grant till ett konto gäller kontots personer.
            foreach (DB::table('account_user')->where('account_id', $access->grantee_id)->pluck('user_id') as $id) {
                $userIds[] = (int) $id;
            }
        }

        $userIds = array_values(array_diff(array_unique($userIds), $excludedUserIds));

        return User::query()->whereIn('id', $userIds)->get();
    }
}
