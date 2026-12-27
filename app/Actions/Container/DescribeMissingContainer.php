<?php

namespace App\Actions\Container;

use App\Models\Container;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Vad 404-sidan för en container får berätta (issue 2889 ·
 * [[ADR-0136 De öppna sidornas uttryck]] § Tillägg 2026-12-27).
 *
 * Containern nämns bara när den ligger i papperskorgen, tiden där inte har
 * gått ut och användaren får återställa den (`ContainerPolicy::delete`). I
 * alla andra fall är fältet `null`, så att en levande, en raderad och en aldrig
 * skapad container ger samma svar.
 *
 * Värdet ur adressen är en ULID-sträng när routbindningen har misslyckats och
 * en modell när kontrollern har nekat.
 */
class DescribeMissingContainer
{
    /**
     * @return array{trashed: array{ulid: string, name: string, deleted_at: string}|null}
     */
    public function handle(User $user, Container|string $container): array
    {
        if (is_string($container)) {
            $container = Container::query()->withTrashed()->where('ulid', $container)->first();
        }

        $cutoff = now()->subDays((int) config('files.trash_retention_days'));

        if ($container === null
            || ! $container->trashed()
            || $container->deleted_at->lt($cutoff)
            || ! Gate::forUser($user)->allows('delete', $container)) {
            return ['trashed' => null];
        }

        return ['trashed' => [
            'ulid' => $container->ulid,
            'name' => $container->name,
            'deleted_at' => $container->deleted_at->toIso8601String(),
        ]];
    }
}
