<?php

namespace App\Actions\Trash;

use App\Models\Container;
use App\Models\EstateCase;
use App\Models\LegalHold;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tömmer papperskorgen överallt där användaren får tömma den — de levande
 * containrarna töms med EmptyTrash och de mjukraderade containrarna gallras
 * med PurgeContainer. Se [[ADR-0065 Den samlade papperskorgen]]
 * § Tillägg 2026-12-18.
 *
 * **Urvalet är frågor, inte Gate per container**, men villkoren är exakt
 * desamma som grindens och listningens:
 *
 * - Levande containrar: App\Policies\ContainerPolicy::emptyTrash() släpper
 *   igenom användaren för sin egen inbox (`container.inbox_user_id` är
 *   användarens id) och för varje annan container vars ägarkonto användaren
 *   är medlem i. En inbox som tillhör någon annan släpps aldrig igenom,
 *   även om användaren är medlem i kontot.
 * - Mjukraderade containrar: samma villkor som
 *   App\Actions\Trash\ListTrashedContainers — ägarkontots medlemmar och
 *   `deleted_at` inom retentionen, samma gräns som ListTrash drar.
 *
 * **Spärrarna gäller per konto.** Är kontot täckt av LegalHold::covers() eller
 * EstateCase::pauses() hoppas alla dess containrar över, levande som
 * raderade, och resten töms. Spärren prövas innan containern rörs — vi
 * fångar alltså inte ApiException från EmptyTrash för att uppnå det.
 *
 * **En transaktion per container.** EmptyTrash och PurgeContainer har var sin
 * transaktion, och ingen yttre transaktion läggs runt allt: faller en
 * container avbryts tömningen och felet går upp till kontrollern.
 */
class EmptyAllTrash
{
    public function __construct(
        private readonly EmptyTrash $emptyTrash,
        private readonly PurgeContainer $purgeContainer,
    ) {}

    /**
     * @return array{emptied: int, purged: int, skipped: bool}
     */
    public function handle(User $user): array
    {
        $retentionDays = (int) config('files.trash_retention_days');
        $cutoff = now()->subDays($retentionDays);

        $live = Container::query()
            ->with('account')
            ->where(function (Builder $query) use ($user): void {
                $query->where('inbox_user_id', $user->id)
                    ->orWhere(function (Builder $query) use ($user): void {
                        $query->whereNull('inbox_user_id')
                            ->whereHas('account.users', fn (Builder $query) => $query->whereKey($user->id));
                    });
            })
            ->get();

        $trashed = Container::onlyTrashed()
            ->with('account')
            ->where('deleted_at', '>=', $cutoff)
            ->whereHas('account.users', fn (Builder $query) => $query->whereKey($user->id))
            ->get();

        $blocked = [];
        $skipped = false;
        $emptied = 0;
        $purged = 0;

        $isBlocked = function (Container $container) use (&$blocked): bool {
            $accountId = (int) $container->account_id;

            if (! array_key_exists($accountId, $blocked)) {
                $blocked[$accountId] = LegalHold::covers($container->account)
                    || EstateCase::pauses($container->account);
            }

            return $blocked[$accountId];
        };

        foreach ($live as $container) {
            if ($isBlocked($container)) {
                $skipped = true;

                continue;
            }

            $this->emptyTrash->handle($container);
            $emptied++;
        }

        foreach ($trashed as $container) {
            if ($isBlocked($container)) {
                $skipped = true;

                continue;
            }

            $this->purgeContainer->handle($container);
            $purged++;
        }

        return [
            'emptied' => $emptied,
            'purged' => $purged,
            'skipped' => $skipped,
        ];
    }
}
