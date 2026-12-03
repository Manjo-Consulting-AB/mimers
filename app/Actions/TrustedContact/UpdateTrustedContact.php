<?php

namespace App\Actions\TrustedContact;

use App\Actions\Security\RecordSecurityEvent;
use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\SecurityLog;
use App\Models\TrustedContact;
use App\Models\User;
use App\Notifications\TrustedContactChangedNotification;
use Illuminate\Support\Facades\DB;

/**
 * Ändrar omfång, behörighet och väntetid för en betrodd kontakt, se
 * [[ADR-0112 Konto efter dödsfall]] § 2 (issue 588).
 *
 * **Adressen ändras inte här.** Kontakten är det som bjudits in; vill ägaren
 * byta adress tar hon bort raden och lägger till en ny, och då gäller hela
 * inbjudningsflödet igen. Det håller `token_hash` och `email` parade med den
 * inbjudan de hör till.
 *
 * **Transferregeln prövas om mot det NYA omfånget**, med kontakten själv
 * undantagen — annars hade en uppdatering som behåller `transfer` krockat med
 * sin egen rad. Ändringen skriver `trusted_contact.added`, samma händelse som
 * när raden skapades: för säkerhetsloggen är det samma fråga ("kontaktens
 * villkor ändrades"), och datamodellen räknar upp just de två namnen.
 */
class UpdateTrustedContact
{
    public function __construct(
        private readonly TrustedContactRules $rules,
        private readonly RecordSecurityEvent $recordSecurityEvent,
    ) {}

    /**
     * @param  array{scope: string, permission: string, wait_days: int, containers: list<string>}  $data
     *
     * @throws ApiException
     */
    public function handle(
        User $owner,
        Account $account,
        TrustedContact $contact,
        array $data,
        ?string $ip = null,
        ?string $userAgent = null,
    ): TrustedContact {
        $contact = DB::transaction(function () use ($owner, $account, $contact, $data, $ip, $userAgent): TrustedContact {
            // Lås kontoraden först, som AddTrustedContact: transferregeln
            // läses under låset. Sedan läses kontakten om under låset — en
            // rad som återkallats mellan kontrollerns uppslag och hit finns
            // inte längre att ändra.
            Account::query()->whereKey($account->getKey())->lockForUpdate()->first();

            $contact = TrustedContact::query()
                ->whereKey($contact->getKey())
                ->lockForUpdate()
                ->first();

            if (! $contact instanceof TrustedContact || $contact->revoked_at !== null) {
                throw ApiException::make('resource.not_found', [], 404);
            }

            $scope = $data['scope'];
            $containers = $this->rules->resolveContainers($account, $scope, $data['containers']);

            $this->rules->assertNoTransferConflict(
                $account,
                $contact,
                $data['permission'],
                $scope,
                $containers,
            );

            $contact->scope = $scope;
            $contact->permission = $data['permission'];
            $contact->wait_days = $data['wait_days'];
            $contact->save();

            if ($scope === TrustedContact::SCOPE_SELECTED) {
                $contact->containers()->sync($containers->pluck('id')->all());
            } else {
                $contact->containers()->detach();
            }

            $this->recordSecurityEvent->handle(
                action: SecurityLog::ACTION_TRUSTED_CONTACT_ADDED,
                account: $account,
                user: $owner,
                ip: $ip,
                userAgent: $userAgent,
                meta: [
                    'trusted_contact' => $contact->ulid,
                    'scope' => $scope,
                    'permission' => $data['permission'],
                    'wait_days' => $data['wait_days'],
                ],
            );

            return $contact;
        });

        $owner->notify(new TrustedContactChangedNotification(
            TrustedContactChangedNotification::CHANGED,
            $contact->email ?? $contact->contactUser?->name,
            $account->name,
        ));

        return $contact->load(['contactUser', 'containers']);
    }
}
