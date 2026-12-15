<?php

namespace App\Http\Controllers;

use App\Actions\User\SaveOverviewLayout;
use App\Http\Requests\UpdateOverviewLayoutRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Personens layout för översiktens fria rutnät, se
 * [[ADR-0126 Översiktens fria rutnät]] § 11 och 14. Två rutter bakom `auth`,
 * utan person-id och utan modellbindning: raden är alltid den inloggades.
 */
class OverviewLayoutController extends Controller
{
    public function update(UpdateOverviewLayoutRequest $request, SaveOverviewLayout $save): RedirectResponse
    {
        /** @var list<array<string, mixed>> $tiles */
        $tiles = $request->validated('tiles');

        $save->handle($request->user(), array_map(
            fn (array $tile): array => [
                'key' => (string) $tile['key'],
                'x' => (int) $tile['x'],
                'y' => (int) $tile['y'],
                'w' => (int) $tile['w'],
                'h' => (int) $tile['h'],
                'hidden' => (bool) ($tile['hidden'] ?? false),
            ],
            $tiles,
        ));

        return back();
    }

    public function destroy(Request $request, SaveOverviewLayout $save): RedirectResponse
    {
        $save->reset($request->user());

        return back();
    }
}
