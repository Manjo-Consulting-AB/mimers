<?php

namespace App\Http\Requests\Settings;

use App\Models\Account;
use App\Models\Container;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * POST /settings/plan/active-container — välj aktiv container, se
 * [[ADR-0138 Vilande containrar]] § 2. Kroppen bär kontots och containerns
 * ULID. Bara `owner` och `admin` i kontot får välja; en utomstående eller en
 * vanlig medlem får 403.
 */
class ChooseActiveContainerRequest extends FormRequest
{
    private ?Account $resolvedAccount = null;

    public function authorize(): bool
    {
        $account = $this->targetAccount();

        return $account !== null && Gate::forUser($this->user())->allows('chooseActiveContainer', $account);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'account' => ['required', 'string'],
            'container' => ['required', 'string'],
        ];
    }

    public function targetAccount(): ?Account
    {
        return $this->resolvedAccount ??= Account::query()
            ->where('ulid', (string) $this->input('account'))
            ->first();
    }

    /**
     * Containern som ska vara aktiv: kontots egen, levande och ingen inbox.
     */
    public function targetContainer(): ?Container
    {
        $account = $this->targetAccount();

        if ($account === null) {
            return null;
        }

        return Container::query()
            ->where('ulid', (string) $this->input('container'))
            ->where('account_id', $account->id)
            ->whereNull('inbox_user_id')
            ->first();
    }
}
