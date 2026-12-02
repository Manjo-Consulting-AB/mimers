<?php

namespace App\Actions\Notification;

use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\EstateCase;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Support\Account\ActingAccount;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Säger till mottagarna att en container inte längre kan ändras — notisen
 * `container.locked`, se issue 586 · [[ADR-0112 Konto efter dödsfall]] § 9.
 *
 * **Texten säger inte varför.** Mottagaren får veta att containern är låst,
 * aldrig att någon har dött. Ett dödsfall är personuppgifter om någon annan,
 * och dödsboärendet ska inte läcka ut genom en notis. Meningen ligger i
 * `lang/en/ui.php` under `notifications.list.type.container.locked` och
 * upprepar ingen orsak.
 *
 * **Bara i appen.** Typen är ingen mejltyp: den har ingen växel på
 * inställningssidan och ingen avregistreringslänk, och kanalvalet skickas
 * därför explicit till App\Actions\Notification\CreateNotification.
 * Konstanten bor här och inte på App\Models\Notification, som ligger utanför
 * issuens omfång — samma avvägning som issue 585 gjorde för sitt
 * säkerhetsloggslag.
 *
 * **Mottagarna är de som har giltig åtkomst till kontots containrar**, samma
 * urval som `container.deleted` använder (App\Actions\Account\DeleteAccount):
 * en utgången eller återkallad åtkomst ger ingen notis, en obesvarad
 * inbjudan räknas inte, och en grant till ett konto ger kontots personer.
 * Kontots egna medlemmar utesluts — det är den avlidne och hens eventuella
 * medlemmar, och notiser till det kontot upphör vid bekräftelsen.
 *
 * En notis per container, person och bekräftelse. `dedupe_key` bär ärendets
 * ULID, så en omkörning av samma bekräftelse blir samma rad — men en hävning
 * följd av en ny, riktig bekräftelse i ett nytt ärende ger en ny notis.
 */
final class NotifyContainerLocked
{
    /**
     * Notistypen. Namnrymden är öppen ([[Notiser]] § notification), men
     * konstanten ser till att generatorn aldrig stavar strängen.
     */
    public const TYPE = 'container.locked';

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
                    // notisrad, och får aldrig blockera bekräftelsen. Samma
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
                    channels: [NotificationDelivery::CHANNEL_IN_APP],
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
