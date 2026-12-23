<?php

namespace App\Actions\TrustedContact;

use App\Models\Account;
use App\Models\Container;
use App\Models\TrustedContact;
use App\Models\TrustedContactRequest;
use App\Models\User;
use App\Support\Sort\NameOrder;
use Carbon\Carbon;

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
     *     contacts: list<array{ulid: string, email: string|null, name: string|null, scope: string, permission: string, wait_days: int, accepted: bool, containers: list<string>, request: array<string, mixed>|null}>,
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
            // Den öppna begäran följer med: ägaren godkänner eller nekar från
            // säkerhetssidan (issue 589). Bara en kan vara öppen per kontakt.
            ->with([
                'contactUser',
                'containers',
                'requests' => fn ($query) => $query
                    ->whereIn('status', TrustedContactRequest::OPEN_STATUSES)
                    ->orderByDesc('id'),
            ])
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
                'request' => $this->presentRequest($contact->requests->first()),
            ])
            ->values()
            ->all();

        $containers = NameOrder::orderBy(
            Container::query()
                ->where('account_id', $account->getKey())
                ->whereNull('inbox_user_id'),
            $user,
            'name',
        )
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
     * @return list<array{ulid: string, owner: string, account: string, permission: string, wait_days: int, scope: string, containers: list<string>, request: array<string, mixed>|null, can_request: bool, cooldown_until: string|null}>
     */
    public function ofUser(User $user): array
    {
        return TrustedContact::query()
            ->where('contact_user_id', $user->getKey())
            ->whereNull('revoked_at')
            ->with([
                'account',
                'containers',
                'requests' => fn ($query) => $query->orderByDesc('id'),
            ])
            ->orderBy('id')
            ->get()
            ->map(function (TrustedContact $contact): array {
                $open = $contact->requests->first(fn (TrustedContactRequest $request): bool => $request->isOpen());
                $cooldown = $this->cooldownUntil($contact);

                return [
                    'ulid' => $contact->ulid,
                    // Ägarens namn är "vems kontakt" — det är henne raden gäller.
                    'owner' => $this->ownerName($contact->account),
                    'account' => $contact->account->name,
                    'permission' => $contact->permission,
                    'wait_days' => $contact->wait_days,
                    'scope' => $contact->scope,
                    'containers' => $contact->containers->pluck('name')->values()->all(),
                    'request' => $this->presentRequest($open),
                    'can_request' => $open === null && $cooldown === null,
                    // En tidsstämpel, inte ett DATE: vyn skriver den med
                    // `absoluteDateTime()` — en relativ dag ("after In 30
                    // days") är fel i meningen den hamnar i.
                    'cooldown_until' => $cooldown?->toIso8601String(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * När cooldownen efter en nekad begäran löper ut, eller null när den inte
     * gäller. Samma formel som App\Actions\TrustedContact\
     * RequestTrustedContactAccess prövar.
     */
    private function cooldownUntil(TrustedContact $contact): ?Carbon
    {
        $rejected = $contact->requests
            ->first(fn (TrustedContactRequest $request): bool => $request->status === TrustedContactRequest::STATUS_REJECTED
                && $request->decided_at !== null);

        if ($rejected === null) {
            return null;
        }

        $until = $rejected->decided_at->copy()->addDays(TrustedContactRequest::REJECTION_COOLDOWN_DAYS);

        return $until->isFuture() ? $until : null;
    }

    /**
     * Den del av en öppen begäran som vyn behöver. Aldrig något ur
     * kontaktens adress eller ägarens identitet.
     *
     * @return array{ulid: string, status: string, requested_at: string, due_at: string}|null
     */
    private function presentRequest(?TrustedContactRequest $request): ?array
    {
        if ($request === null) {
            return null;
        }

        return [
            'ulid' => $request->ulid,
            'status' => $request->status,
            'requested_at' => $request->requested_at->toIso8601String(),
            'due_at' => $request->due_at->toIso8601String(),
        ];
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
