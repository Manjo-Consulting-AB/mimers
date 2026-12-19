<?php

namespace App\Http\Requests\Settings;

use App\Models\Account;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PATCH /settings/family/members/{member} — ändra eller ta bort en medlems
 * tak, se [[ADR-0128 Pro+ Familj]] § Beslut 3 och § Utformat av Claude
 * (issue 794).
 *
 * `storage_cap_bytes` är `null` för att ta bort taket och annars ett antal
 * byte, högst betalarens plans `storage_bytes`. Att taket får ligga under
 * medlemmens nuvarande förbrukning är avsiktligt.
 */
class UpdateFamilyMemberCapRequest extends FormRequest
{
    /**
     * En medlem som försöker ändra ett tak får 403 innan kroppen prövas.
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
            'storage_cap_bytes' => array_filter([
                'nullable',
                'integer',
                'min:0',
                $max === null ? null : 'max:'.$max,
            ]),
        ];
    }

    public function storageCapBytes(): ?int
    {
        $cap = $this->input('storage_cap_bytes');

        return $cap === null || $cap === '' ? null : $this->integer('storage_cap_bytes');
    }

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
