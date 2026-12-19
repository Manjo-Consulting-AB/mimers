<?php

namespace App\Http\Requests\Settings;

use App\Models\Account;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /settings/family/invitations — bjud in en familjemedlem, se
 * [[ADR-0128 Pro+ Familj]] § Utformat av Claude och [[Planer och kvoter]]
 * § family_invitation (issue 794).
 *
 * **Kroppen bär adressen och ett frivilligt tak.** Taket är `null` (bara
 * potten gäller) eller antal byte, högst betalarens plans `storage_bytes`.
 * Formens regler står här; medlemsantalet, betalarprövningen och låsningen
 * bor i App\Actions\Family\InviteFamilyMember.
 *
 * Adressen normaliseras till gemener när den sparas, som i
 * StoreTrustedContactRequest.
 */
class InviteFamilyMemberRequest extends FormRequest
{
    /**
     * En medlem som försöker bjuda in får 403 innan kroppen prövas — bara
     * betalaren hanterar familjen. Pro och Free passerar hit och nekas i
     * actionen med `family.not_payer`, så svaret blir ett formulärfel.
     */
    public function authorize(): bool
    {
        $account = $this->actingAccount();

        return $account === null || ! $account->familyMembership()->exists();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $max = $this->maxCapBytes();

        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'storage_cap_bytes' => array_filter([
                'nullable',
                'integer',
                'min:0',
                $max === null ? null : 'max:'.$max,
            ]),
        ];
    }

    /**
     * @return array{email: string, storage_cap_bytes: int|null}
     */
    public function invitationData(): array
    {
        $cap = $this->input('storage_cap_bytes');

        return [
            'email' => mb_strtolower(trim($this->string('email')->toString())),
            'storage_cap_bytes' => $cap === null || $cap === '' ? null : $this->integer('storage_cap_bytes'),
        ];
    }

    /**
     * Betalarens plan `storage_bytes`, eller null när planen är obegränsad.
     */
    private function maxCapBytes(): ?int
    {
        $account = $this->actingAccount();

        if ($account === null) {
            return null;
        }

        $limit = $account->ownPlan()->planLimit('storage_bytes');

        return is_int($limit) ? $limit : null;
    }

    /**
     * Personens konto, samma val som App\Actions\Family\ResolveFamilyAccount.
     */
    private function actingAccount(): ?Account
    {
        $user = $this->user();

        if ($user === null) {
            return null;
        }

        return $user->accounts()
            ->where('account.type', 'personal')
            ->wherePivot('role', 'owner')
            ->orderBy('account.id')
            ->first()
            ?? $user->accounts()
                ->where('account.type', 'personal')
                ->orderBy('account.id')
                ->first()
            ?? $user->accounts()->orderBy('account.id')->first();
    }
}
