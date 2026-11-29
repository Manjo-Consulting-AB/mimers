<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Auth\Passkey\BeginPasskeyRegistration;
use App\Actions\Auth\Passkey\DeletePasskey;
use App\Actions\Auth\Passkey\FinishPasskeyRegistration;
use App\Actions\Auth\Passkey\RenamePasskey;
use App\Http\Controllers\Controller;
use App\Models\Passkey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Passkeys på säkerhetssidan (issue 549 · [[ADR-0105 Passkeys]]). Tunn:
 * ceremonierna bor i App\Actions\Auth\Passkey. Svaren är JSON, för
 * webbläsarens `navigator.credentials` kan inte följa en omdirigering, och
 * ett fel är en maskinläsbar kod som klienten översätter.
 *
 * Ta bort och byta namn slår bara upp personens egna rader; en annans
 * `ulid` ger 404, samma svar som en som inte finns.
 */
class PasskeyController extends Controller
{
    public function options(Request $request, BeginPasskeyRegistration $action): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'nullable', 'string'],
        ]);

        return response()->json($action->handle(
            $request->user(),
            $request->session(),
            $validated['code'] ?? null,
        ));
    }

    public function store(Request $request, FinishPasskeyRegistration $action): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.Passkey::NAME_MAX_LENGTH],
            'credential' => ['required', 'array'],
        ]);

        $passkey = $action->handle(
            $request->user(),
            $request->session(),
            trim($validated['name']),
            json_encode($validated['credential'], JSON_THROW_ON_ERROR),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(['passkey' => $this->present($passkey)], 201);
    }

    public function update(Request $request, string $ulid, RenamePasskey $action): JsonResponse
    {
        $passkey = $this->own($request, $ulid);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.Passkey::NAME_MAX_LENGTH],
        ]);

        return response()->json([
            'passkey' => $this->present($action->handle($passkey, trim($validated['name']))),
        ]);
    }

    public function destroy(Request $request, string $ulid, DeletePasskey $action): Response
    {
        $action->handle($request->user(), $this->own($request, $ulid), $request->ip(), $request->userAgent());

        return response()->noContent();
    }

    private function own(Request $request, string $ulid): Passkey
    {
        return Passkey::query()
            ->where('user_id', $request->user()->id)
            ->where('ulid', $ulid)
            ->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(Passkey $passkey): array
    {
        return [
            'ulid' => $passkey->ulid,
            'name' => $passkey->name,
            'created_at' => $passkey->created_at?->toIso8601String(),
            'last_used_at' => $passkey->last_used_at?->toIso8601String(),
        ];
    }
}
