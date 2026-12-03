<?php

namespace App\Actions\TrustedContact;

use App\Models\Account;
use App\Models\Container;
use App\Models\TrustedContact;
use App\Models\User;

/**
 * Läser underlaget till säkerhetssidans två listor, se [[ADR-0112 Konto efter
 * dödsfall]] § 2 (issue 588).
 *
 * **En källa för båda sidorna.** Ägaren ser sina utsedda kontakter;
 * kontakten ser vems kontakt hon är. Båda listorna byggs här, och
 * App\Http\Controllers\Settings\SecurityController skickar dem som
 * sidprops. Ingen av listorna formulerar en fråga själv.
 *
 * **Kontot är personens ägarkonto.** Bara en ägare får utse en betrodd
 * kontakt — en administratör ska inte kunna nominera sig själv till
 * ägarskapet. `accountFor()` frågar därför efter rollen `owner`, till
 * skillnad från säkerhetssidans `sharing`-prop som också tar `admin`.
 *
 * **Inboxen syns aldrig.** Både kontaktens omfångslista och listan över
 * valbara containrar filtreras på `inbox_user_id`; `all` utesluter den
 * dessutom i TrustedContact::containersInScope().
 */
class ListTrustedContacts
{
    /**
     * Personens ägarkonto, eller null när hon inte äger något konto.
     */
    public function accountFor(User $user): ?Account
    {
        return $user->accounts()
            ->wherePivot('role', 'owner')
            ->orderBy('account.id')
            ->first();
    }

    /**
     * Sidprops för ägarens lista och formulär, eller null utan eget konto.
     *
     * @return array{
     *     max: int,
     *     contacts: list<array{ulid: string, email: string|null, name: string|null, scope: string, permission: string, wait_days: int, accepted: bool, containers: list<string>}>,
     *     containers: list<array{ulid: string, name: string}>
     * }|null
     */
    public function overview(User $user): ?array
    {
        $account = $this->accountFor($user);

        if ($account === null) {
            return null;
        }

        $contacts = TrustedContact::query()
            ->where('account_id', $account->getKey())
            ->whereNull('revoked_at')
            ->with(['contactUser', 'containers'])
            ->orderBy('id')
            ->get()
            ->map(fn (TrustedContact $contact): array => [
                'ulid' => $contact->ulid,
                // Adressen är den inbjudan gick till, eller personens egen
                // när inbjudan accepterats och raden nollats.
                'email' => $contact->contact_user_id === null
                    ? $contact->email
                    : $contact->contactUser->email,
                'name' => $contact->contactUser?->name,
                'scope' => $contact->scope,
                'permission' => $contact->permission,
                'wait_days' => $contact->wait_days,
                'accepted' => $contact->accepted_at !== null,
                'containers' => $contact->containers->pluck('ulid')->values()->all(),
            ])
            ->values()
            ->all();

        $containers = Container::query()
            ->where('account_id', $account->getKey())
            ->whereNull('inbox_user_id')
            ->orderBy('name')
            ->get(['ulid', 'name'])
            ->map(fn (Container $container): array => [
                'ulid' => $container->ulid,
                'name' => $container->name,
            ])
            ->values()
            ->all();

        return [
            'max' => TrustedContactRules::MAX_CONTACTS,
            'contacts' => $contacts,
            'containers' => $containers,
        ];
    }

    /**
     * Kontakterna där personen är den betrodda kontakten, för hennes egen
     * säkerhetssida. Bara levande rader; en återkallad rad ska inte längre
     * synas hos henne.
     *
     * @return list<array{ulid: string, owner: string, account: string, permission: string, wait_days: int, scope: string, containers: list<string>}>
     */
    public function ofUser(User $user): array
    {
        return TrustedContact::query()
            ->where('contact_user_id', $user->getKey())
            ->whereNull('revoked_at')
            ->with(['account', 'containers'])
            ->orderBy('id')
            ->get()
            ->map(fn (TrustedContact $contact): array => [
                'ulid' => $contact->ulid,
                // Ägarens namn är "vems kontakt" — det är henne raden gäller.
                'owner' => $this->ownerName($contact->account),
                'account' => $contact->account->name,
                'permission' => $contact->permission,
                'wait_days' => $contact->wait_days,
                'scope' => $contact->scope,
                'containers' => $contact->containers->pluck('name')->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Ägarens namn till kontaktens lista. Är ägaren borta (kontorad som
     * överlevt en personradering går inte att få, men frågan ska tåla det)
     * faller namnet tillbaka på kontots namn.
     */
    private function ownerName(Account $account): string
    {
        return $account->users()
            ->wherePivot('role', 'owner')
            ->orderBy('user.id')
            ->value('name') ?? $account->name;
    }
}
