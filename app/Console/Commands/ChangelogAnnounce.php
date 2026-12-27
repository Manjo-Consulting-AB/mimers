<?php

namespace App\Console\Commands;

use App\Actions\Notification\CreateNotification;
use App\Models\Account;
use App\Models\Notification;
use App\Models\User;
use App\Support\Changelog\ChangelogLibrary;
use Illuminate\Console\Command;

/**
 * `changelog:announce` — en notis i klockan om den utrullade versionen, se
 * [[ADR-0106 Ändringsloggen]] § Tillägg 2026-11-30. Körs av
 * `deploy/deploy.sh` efter `artisan up`.
 *
 * Saknar `app.version` en post i `resources/changelog/` (`dev`, en otaggad
 * commit, en version utan fil) skapas ingenting och kommandot avslutar med 0.
 * Detsamma gäller en tyst version (`quiet: true`, Tillägg 2026-12-26):
 * ChangelogLibrary lämnar den ifrån sig utan `title` (Tillägg 2026-12-27), och
 * kommandot hoppar över den.
 * Mottagare är användare med verifierad adress som är medlem i minst ett konto
 * med status `active`; notisen hör till det första sådana kontot (lägsta id).
 * `dedupe_key` gör ett omkörningsanrop ofarligt.
 */
class ChangelogAnnounce extends Command
{
    protected $signature = 'changelog:announce';

    protected $description = 'Notify active users in the bell that the deployed version has a changelog entry';

    public function handle(CreateNotification $createNotification, ChangelogLibrary $library): int
    {
        $version = (string) config('app.version');

        $found = false;

        foreach ($library->entries() as $entry) {
            if ($entry->title !== null && ltrim($entry->version, 'v') === ltrim($version, 'v')) {
                $found = true;
                break;
            }
        }

        if (! $found) {
            $this->line("No changelog entry for version {$version}; nothing announced.");

            return self::SUCCESS;
        }

        $created = 0;

        User::query()
            ->whereNotNull('email_verified_at')
            ->whereHas('accounts', fn ($query) => $query->where('account.status', 'active'))
            ->chunkById(200, function ($users) use ($createNotification, $version, &$created): void {
                foreach ($users as $user) {
                    $account = $user->accounts()
                        ->where('account.status', 'active')
                        ->orderBy('account.id')
                        ->first();

                    if (! $account instanceof Account) {
                        continue;
                    }

                    $dedupeKey = Notification::TYPE_RELEASE_PUBLISHED.':'.$version.':'.$user->ulid;

                    if (Notification::query()->where('dedupe_key', $dedupeKey)->exists()) {
                        continue;
                    }

                    $createNotification->handle(
                        type: Notification::TYPE_RELEASE_PUBLISHED,
                        account: $account,
                        user: $user,
                        payload: ['version' => $version],
                        dedupeKey: $dedupeKey,
                    );

                    $created++;
                }
            });

        $this->line("Announced version {$version}: {$created} new notifications.");

        return self::SUCCESS;
    }
}
