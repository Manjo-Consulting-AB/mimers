<?php

namespace App\Http\Requests\Settings;

use App\Models\Account;
use App\Support\Paddle\PaddleConfig;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * POST /settings/plan/checkout — köp Pro eller Pro+ genom Paddle, se
 * [[ADR-0139 Betalningen genom Paddle]] § Köpet. Kroppen bär kontots ULID,
 * planens kod och en valfri rabattkod. Pris, belopp och kund går aldrig att
 * skicka in: `validated()` släpper bara de tre fälten vidare.
 */
class CreateCheckoutRequest extends FormRequest
{
    private ?Account $resolvedAccount = null;

    public function authorize(): bool
    {
        // Utan påslagen betalning finns rutten inte.
        abort_unless(PaddleConfig::enabled(), 404);

        $account = $this->targetAccount();

        return $account !== null && Gate::forUser($this->user())->allows('manageBilling', $account);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'account' => ['required', 'string'],
            'plan' => ['required', 'string', 'in:pro,pro_plus'],
            'discount' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function targetAccount(): ?Account
    {
        return $this->resolvedAccount ??= Account::query()
            ->where('ulid', (string) $this->input('account'))
            ->first();
    }
}
