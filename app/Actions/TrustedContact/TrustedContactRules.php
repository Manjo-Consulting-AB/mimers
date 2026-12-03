<?php

namespace App\Actions\TrustedContact;

use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\Container;
use App\Models\TrustedContact;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Reglerna för en betrodd kontakt, samlade på ett ställe: taket på fem,
 * omfånget (inboxen aldrig) och transferregeln, se [[ADR-0112 Konto efter
 * dödsfall]] § 2 och [[Konton och åtkomst]] § trusted_contact (issue 588).
 *
 * **Reglerna bor här och inte i kontrollern** därför att både
 * AddTrustedContact och UpdateTrustedContact prövar dem, och en avskrift i
 * den ena hade glidit isär från den andra. Undantagen är
 * App\Exceptions\Api\ApiException med koder som webbens kontroller översätter
 * genom App\Support\Frontend\ApiErrorTranslator — klienten ser en mening, inte
 * en kod (AGENTS.md § Felformat i API:et gäller `/api`).
 *
 * **Inboxen kan aldrig ingå.** När omfånget är `all` filtreras
 * `container.inbox_user_id` bort, och när det är `selected` nekas en vald
 * inbox med `trusted_contact.inbox_not_allowed`. Regeln står i
 * [[ADR-0054 Inboxen]] § 2: inboxen är personens egna halvfärdiga
 * anteckningar och nås bara av henne.
 *
 * **Transferregeln är en fråga om överlapp.** En container kan ha `transfer`
 * till högst en levande kontakt. Två kontakter med `read` får överlappa
 * fritt; det är bara `transfer` som utesluter. En ny kontakt med omfånget
 * `all` krockar därför med varje annan levande transfer-kontakt, och en ny
 * med `selected` krockar med en `all`-kontakt eller med en kontakt som har
 * minst en av samma containrar.
 */
final class TrustedContactRules
{
    /** Högst fem levande kontakter per konto. */
    public const MAX_CONTACTS = 5;

    /**
     * Nekar en sjätte levande kontakt.
     *
     * @throws ApiException 422 `trusted_contact.limit_reached`
     */
    public function assertWithinLimit(Account $account): void
    {
        $count = TrustedContact::query()
            ->where('account_id', $account->getKey())
            ->whereNull('revoked_at')
            ->count();

        if ($count >= self::MAX_CONTACTS) {
            throw ApiException::make('trusted_contact.limit_reached', [], 422);
        }
    }

    /**
     * Containrarna omfånget gäller, utan inboxen.
     *
     * `all` ger kontots containrar direkt; `selected` slår upp ULID:erna och
     * nekar en rad som inte är kontots, eller som är en inbox.
     *
     * @param  list<string>  $ulids  De valda containrarnas ULID:n.
     * @return Collection<int, Container>
     *
     * @throws ApiException 422 `trusted_contact.inbox_not_allowed` eller
     *                      `trusted_contact.invalid_container`
     */
    public function resolveContainers(Account $account, string $scope, array $ulids): Collection
    {
        if ($scope === TrustedContact::SCOPE_ALL) {
            return Container::query()
                ->where('account_id', $account->getKey())
                ->whereNull('inbox_user_id')
                ->get();
        }

        $ulids = array_values(array_unique(array_filter($ulids, is_string(...))));

        if ($ulids === []) {
            throw ApiException::make('trusted_contact.invalid_container', [], 422);
        }

        $containers = Container::query()
            ->where('account_id', $account->getKey())
            ->whereIn('ulid', $ulids)
            ->get();

        if ($containers->contains(fn (Container $container): bool => $container->isInbox())) {
            throw ApiException::make('trusted_contact.inbox_not_allowed', [], 422);
        }

        // En ULID som inte hör till kontot, eller en mjukraderad container,
        // ger ingen rad. Antalet skiljer de två fallen från ett giltigt val.
        if ($containers->count() !== count($ulids)) {
            throw ApiException::make('trusted_contact.invalid_container', [], 422);
        }

        return $containers;
    }

    /**
     * Nekar ett omfång som ger `transfer` till en container som redan har en
     * levande transfer-kontakt.
     *
     * `$ignore` är kontakten som uppdateras: den får inte krocka med sig
     * själv.
     *
     * @param  Collection<int, Container>  $containers  Det nya omfångets containrar.
     *
     * @throws ApiException 422 `trusted_contact.transfer_conflict`
     */
    public function assertNoTransferConflict(
        Account $account,
        ?TrustedContact $ignore,
        string $permission,
        string $scope,
        Collection $containers,
    ): void {
        if ($permission !== TrustedContact::PERMISSION_TRANSFER) {
            return;
        }

        $others = TrustedContact::query()
            ->where('account_id', $account->getKey())
            ->whereNull('revoked_at')
            ->where('permission', TrustedContact::PERMISSION_TRANSFER)
            ->when($ignore !== null, fn ($query) => $query->whereKeyNot($ignore->getKey()))
            ->get();

        if ($others->isEmpty()) {
            return;
        }

        // Ett `all`-omfång överlappar varje annan transfer-kontakt, oavsett
        // hur den andras omfång ser ut.
        if ($scope === TrustedContact::SCOPE_ALL) {
            throw ApiException::make('trusted_contact.transfer_conflict', [], 422);
        }

        $chosenIds = $containers->pluck('id')->all();

        foreach ($others as $other) {
            if ($other->scope === TrustedContact::SCOPE_ALL) {
                throw ApiException::make('trusted_contact.transfer_conflict', [], 422);
            }

            if ($other->containers()->whereIn('container_id', $chosenIds)->exists()) {
                throw ApiException::make('trusted_contact.transfer_conflict', [], 422);
            }
        }
    }

    /**
     * Kontots ägare — mottagaren av mejlet om en ändring.
     *
     * Rollen läses ur `account_user`, som i App\Actions\User\DeleteUser.
     */
    public function ownerOf(Account $account): ?User
    {
        return $account->users()
            ->wherePivot('role', 'owner')
            ->orderBy('user.id')
            ->first();
    }
}
