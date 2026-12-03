<?php

namespace App\Http\Requests\Settings;

use App\Models\TrustedContact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PATCH /settings/security/trusted-contacts/{ulid} — ändra en betrodd
 * kontakts omfång, behörighet och väntetid, se [[ADR-0112 Konto efter
 * dödsfall]] § 2 (issue 588).
 *
 * **Adressen finns inte i kroppen**, och ändras därför inte här. Vill ägaren
 * byta adress tar hon bort kontakten och lägger till en ny; då gäller hela
 * inbjudningsflödet igen, och `email` och `token_hash` förblir parade med den
 * inbjudan de hör till.
 *
 * Reglerna är annars formens regler; tak, inboxförbud och transferkrock
 * prövas av App\Actions\TrustedContact\* mot databasen.
 */
class UpdateTrustedContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'scope' => ['required', 'string', Rule::in([TrustedContact::SCOPE_ALL, TrustedContact::SCOPE_SELECTED])],
            'permission' => ['required', 'string', Rule::in([TrustedContact::PERMISSION_TRANSFER, TrustedContact::PERMISSION_READ])],
            'wait_days' => ['required', 'integer', Rule::in(TrustedContact::WAIT_DAYS)],
            'containers' => ['required_if:scope,'.TrustedContact::SCOPE_SELECTED, 'array'],
            'containers.*' => ['string', 'max:26'],
        ];
    }

    /**
     * @return array{scope: string, permission: string, wait_days: int, containers: list<string>}
     */
    public function contactData(): array
    {
        $scope = $this->string('scope')->toString();

        /** @var list<string> $containers */
        $containers = $scope === TrustedContact::SCOPE_SELECTED
            ? array_values(array_filter($this->input('containers', []), is_string(...)))
            : [];

        return [
            'scope' => $scope,
            'permission' => $this->string('permission')->toString(),
            'wait_days' => $this->integer('wait_days'),
            'containers' => $containers,
        ];
    }
}
