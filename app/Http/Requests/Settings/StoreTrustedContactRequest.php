<?php

namespace App\Http\Requests\Settings;

use App\Models\TrustedContact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /settings/security/trusted-contacts — lägg till en betrodd kontakt,
 * se [[ADR-0112 Konto efter dödsfall]] § 2 (issue 588).
 *
 * **Kroppen bär adressen, omfånget, behörigheten och väntetiden.** Inga
 * containrar behövs när omfånget är `all`; är det `selected` krävs minst en.
 * Reglerna här är formens regler, inte domänens: taket, inboxförbudet och
 * transferkrocken prövas i App\Actions\TrustedContact\* mot databasen.
 *
 * **Ingen `authorize()`-logik.** Rutten ligger bakom `auth`, och objektet är
 * personens eget ägarkonto; uppslaget och rollprövningen görs i kontrollern.
 *
 * Adressen normaliseras till gemener när den sparas, som i
 * App\Actions\Invitation\CreateInvitation — jämförelsen vid accept görs ändå
 * skiftlägesokänsligt.
 */
class StoreTrustedContactRequest extends FormRequest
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
            'email' => ['required', 'string', 'email', 'max:255'],
            'scope' => ['required', 'string', Rule::in([TrustedContact::SCOPE_ALL, TrustedContact::SCOPE_SELECTED])],
            'permission' => ['required', 'string', Rule::in([TrustedContact::PERMISSION_TRANSFER, TrustedContact::PERMISSION_READ])],
            'wait_days' => ['required', 'integer', Rule::in(TrustedContact::WAIT_DAYS)],
            'containers' => ['required_if:scope,'.TrustedContact::SCOPE_SELECTED, 'array'],
            'containers.*' => ['string', 'max:26'],
        ];
    }

    /**
     * Kroppen som actionen tar emot. Bara det som får skrivas, och
     * containrarna bara när omfånget är `selected`.
     *
     * @return array{email: string, scope: string, permission: string, wait_days: int, containers: list<string>}
     */
    public function contactData(): array
    {
        $scope = $this->string('scope')->toString();

        /** @var list<string> $containers */
        $containers = $scope === TrustedContact::SCOPE_SELECTED
            ? array_values(array_filter($this->input('containers', []), is_string(...)))
            : [];

        return [
            'email' => mb_strtolower($this->string('email')->toString()),
            'scope' => $scope,
            'permission' => $this->string('permission')->toString(),
            'wait_days' => $this->integer('wait_days'),
            'containers' => $containers,
        ];
    }
}
