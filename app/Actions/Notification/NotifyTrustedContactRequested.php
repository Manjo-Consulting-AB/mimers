<?php

namespace App\Actions\Notification;

use App\Models\Account;
use App\Models\Notification;
use App\Models\TrustedContactRequest;
use App\Models\User;

/**
 * Beskedet och påminnelserna till användaren när en betrodd kontakt begär
 * åtkomst — `trusted_contact.requested`, se [[ADR-0112 Konto efter dödsfall]]
 * § 3 och issue 589.
 *
 * **En typ, tre tillfällen.** `stage` i payloaden är `requested` när begäran
 * görs, `reminder` var sjunde dag och `final` ett dygn före `due_at`. Typen
 * är densamma: användaren ska känna igen raden, och preferenserna ska bara
 * behöva sättas en gång. Mejlmallen väljer mening ur `stage`, och
 * notislistan skriver samma mening för alla tre.
 *
 * **Mottagaren är kontots ägare.** Den som utsedde kontakten är den som kan
 * svara, och kontot har en ägare ([[Konton och åtkomst]] § account_user).
 * Notiser till ett konto med bekräftat dödsfall tystas av
 * App\Actions\Notification\CreateNotification — raden skrivs ändå som
 * händelselogg, men ingen leveransrad skapas.
 *
 * **Dedupe-nyckeln gör omkörningar ofarliga.** Den dagliga körningen frågar
 * samma sak sextio gånger i timmen; en påminnelse per dag och begäran är
 * nog. `final` har en egen nyckel så den inte kan sammanfalla med en
 * veckopåminnelse.
 */
final class NotifyTrustedContactRequested
{
    /** Begäran gjordes nyss. */
    public const STAGE_REQUESTED = 'requested';

    /** Påminnelse var sjunde dag. */
    public const STAGE_REMINDER = 'reminder';

    /** Sista påminnelsen ett dygn före `due_at`. */
    public const STAGE_FINAL = 'final';

    public function __construct(
        private readonly CreateNotification $createNotification,
    ) {}

    public function handle(TrustedContactRequest $request, string $stage): void
    {
        $contact = $request->trustedContact;
        $account = Account::query()->find($contact?->account_id);

        if ($contact === null || $account === null) {
            return;
        }

        $owner = $this->ownerOf($account);

        if ($owner === null) {
            return;
        }

        $dedupeKey = implode(':', array_filter([
            Notification::TYPE_TRUSTED_CONTACT_REQUESTED,
            $request->ulid,
            $stage,
            // Varje veckopåminnelse behöver sin egen nyckel; `final` är en
            // engångshändelse och får ingen dag.
            $stage === self::STAGE_REMINDER ? now()->toDateString() : null,
        ]));

        $contactName = $contact->contact_user_id === null
            ? null
            : $contact->contactUser()->value('name');

        $this->createNotification->handle(
            type: Notification::TYPE_TRUSTED_CONTACT_REQUESTED,
            account: $account,
            user: $owner,
            payload: [
                'request' => $request->ulid,
                'contact' => is_string($contactName) && $contactName !== '' ? $contactName : $account->name,
                'account' => $account->name,
                'stage' => $stage,
            ],
            dedupeKey: $dedupeKey,
        );
    }

    /**
     * Kontots ägare — den som kan svara på begäran.
     */
    private function ownerOf(Account $account): ?User
    {
        return $account->users()
            ->wherePivot('role', 'owner')
            ->orderBy('user.id')
            ->first();
    }
}
