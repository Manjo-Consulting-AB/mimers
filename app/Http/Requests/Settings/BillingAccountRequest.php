<?php

namespace App\Http\Requests\Settings;

use App\Models\Account;
use App\Support\Paddle\PaddleConfig;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * POST /settings/plan/portal, /change/preview och /change — betalningens
 * handlingar för ett konto ([[ADR-0139 Betalningen genom Paddle]] § Byten och
 * avslut). Kroppen bär bara kontots ULID; allt annat avgörs av servern.
 */
class BillingAccountRequest extends FormRequest
{
    private ?Account $resolvedAccount = null;

    public function authorize(): bool
    {
        abort_unless(PaddleConfig::enabled(), 404);

        $account = $this->targetAccount();

        return $account !== null && Gate::forUser($this->user())->allows('manageBilling', $account);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['account' => ['required', 'string']];
    }

    public function targetAccount(): ?Account
    {
        return $this->resolvedAccount ??= Account::query()
            ->where('ulid', (string) $this->input('account'))
            ->first();
    }
}
