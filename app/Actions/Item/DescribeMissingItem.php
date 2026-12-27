<?php

namespace App\Actions\Item;

use App\Actions\Trash\FindTrashedInContainer;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Vad 404-sidan för ett objekt får berätta (issue 2887 ·
 * [[ADR-0136 De öppna sidornas uttryck]] § Tillägg 2026-12-27).
 *
 * Svaret får aldrig avslöja mer än användaren redan får se: containern bara
 * för den `ContainerPolicy::view` släpper in, och det raderade objektet bara
 * för den som får återställa det (`ItemPolicy::delete`). I alla andra fall är
 * fältet `null`, så att ett levande, ett raderat och ett aldrig skapat objekt
 * ger samma svar.
 *
 * Värdena ur adressen är ULID-strängar när routbindningen har misslyckats och
 * modeller när kontrollern har nekat.
 */
class DescribeMissingItem
{
    public function __construct(private readonly FindTrashedInContainer $findTrashed) {}

    /**
     * @return array{
     *     container: array{ulid: string, name: string}|null,
     *     trashed: array{ulid: string, name: string, deleted_at: string}|null
     * }
     */
    public function handle(User $user, Container|string $container, Item|string $item): array
    {
        if (is_string($container)) {
            $container = Container::query()->where('ulid', $container)->first();
        }

        // En raderad container finns inte, varken för sig eller för objekten.
        if ($container === null || $container->trashed()) {
            return ['container' => null, 'trashed' => null];
        }

        $gate = Gate::forUser($user);

        $trashed = $this->findTrashed->handle($container, 'item', $item instanceof Item ? $item->ulid : $item);

        if (! $trashed instanceof Item || ! $gate->allows('delete', $trashed)) {
            $trashed = null;
        }

        return [
            'container' => $gate->allows('view', $container)
                ? ['ulid' => $container->ulid, 'name' => $container->name]
                : null,
            'trashed' => $trashed === null ? null : [
                'ulid' => $trashed->ulid,
                'name' => $trashed->name,
                'deleted_at' => $trashed->deleted_at->toIso8601String(),
            ],
        ];
    }
}
