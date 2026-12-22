<?php

namespace App\Actions\Family;

use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\FamilyInvitation;
use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\FamilyInvitationNotification;
use App\Support\Notification\LocaleResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Bjuder in en person till betalarens familj — se [[ADR-0128 Pro+ Familj]]
 * § Utformat av Claude och [[Planer och kvoter]] § family_invitation
 * (issue 794).
 *
 * **Tre kontroller, i den här ordningen:** kontot är inte självt medlem och
 * dess EGNA plan har `family_members` över 0 (`family.not_payer`), antalet
 * medlemmar plus obesvarade, icke utgångna inbjudningar räknas mot samma
 * gräns (`family.limit_reached`), och taket får inte överstiga planens
 * `storage_bytes` (`family.cap_exceeded`).
 *
 * **Kontoraden låses först.** Två samtidiga inbjudningar ska inte båda se en
 * ledig plats, samma mönster som AddTrustedContact.
 *
 * **Mejlet skickas efter transaktionen.** En rad som rullats tillbaka får
 * aldrig ha hunnit mejlas. Klartexttokenet lever bara i den här metoden och i
 * länken; databasen har SHA-256 av det.
 *
 * **Ingen säkerhetslogg.** Inbjudan i sig är ingen av de två
 * familjehändelserna — de är `family.member_joined` och `family.member_left`
 * — och adressen sparas bara i `family_invitation.email`.
 */
class InviteFamilyMember
{
    /** Inbjudan gäller i 14 dagar. */
    private const TTL_DAYS = 14;

    public function __construct(
        private readonly LocaleResolver $locales,
    ) {}

    /**
     * @throws ApiException 403 `family.not_payer`, 422 `family.limit_reached`
     *                      eller `family.cap_exceeded`
     */
    public function handle(
        Account $payer,
        User $invitedBy,
        string $email,
        ?int $storageCapBytes = null,
    ): FamilyInvitation {
        $rawToken = Str::random(64);
        $normalizedEmail = mb_strtolower(trim($email));

        $invitation = DB::transaction(function () use ($payer, $invitedBy, $normalizedEmail, $storageCapBytes, $rawToken): FamilyInvitation {
            // Läs betalarens rad under låset så att taket och planen inte
            // hinner ändras mellan kontroll och skrivning.
            $locked = Account::query()
                ->whereKey($payer->getKey())
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof Account) {
                throw ApiException::make('family.not_payer', [], 403);
            }

            if (FamilyMember::query()->where('account_id', $locked->getKey())->exists()) {
                throw ApiException::make('family.not_payer', [], 403);
            }

            $plan = $locked->ownPlan();
            $limit = $plan->planLimit('family_members');

            if (! is_int($limit) || $limit <= 0) {
                throw ApiException::make('family.not_payer', [], 403);
            }

            $used = FamilyMember::query()->where('payer_account_id', $locked->getKey())->count()
                + FamilyInvitation::query()->where('payer_account_id', $locked->getKey())->outstanding()->count();

            if ($used >= $limit) {
                throw ApiException::make('family.limit_reached', ['limit' => $limit, 'used' => $used], 422);
            }

            $storageLimit = $plan->planLimit('storage_bytes');

            if ($storageCapBytes !== null && is_int($storageLimit) && $storageCapBytes > $storageLimit) {
                throw ApiException::make('family.cap_exceeded', ['limit_bytes' => $storageLimit], 422);
            }

            $invitation = new FamilyInvitation([
                'payer_account_id' => $locked->getKey(),
                'invited_by_user_id' => $invitedBy->getKey(),
                'email' => $normalizedEmail,
                'token_hash' => hash('sha256', $rawToken),
                'storage_cap_bytes' => $storageCapBytes,
                'expires_at' => now()->addDays(self::TTL_DAYS),
            ]);
            $invitation->save();

            return $invitation;
        });

        $url = rtrim((string) config('app.url'), '/').'/family/invitations/'.$rawToken;

        Notification::route('mail', $normalizedEmail)
            ->notify((new FamilyInvitationNotification(
                $url,
                $invitedBy->name,
                $payer->name,
                $invitedBy,
            ))->locale($this->locales->forAddress($normalizedEmail)));

        return $invitation;
    }
}
