<?php

namespace App\Console\Commands;

use App\Actions\Security\RecordSecurityEvent;
use App\Models\SecurityLog;
use App\Models\User;
use App\Notifications\OwnersNoticeNotification;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * `owners:notify` — mejla alla kontoägare, se [[ADR-0104 Säkerhetslöften]]
 * § 6 (underbiträden, 30 dagar i förväg), § 5 (intrång) och § 8–9
 * (nedläggning, försäljning). Issue 546.
 *
 * Mottagare: varje användare med verifierad adress. Användare raderas på
 * riktigt (ingen `deleted_at`), så en raderad användare finns inte i
 * tabellen; en användare med en väntande raderingsbegäran finns kvar och
 * får meddelandet. En användare per konto, så det är kontots ägare.
 *
 * Handgrepp över SSH, schemaläggs aldrig. Raden i säkerhetsloggen bär
 * `kind`, antalet och filens SHA-256 — aldrig innehållet.
 */
class OwnersNotify extends Command
{
    protected $signature = 'owners:notify
                            {kind : subprocessor|incident|service}
                            {file : Sökväg till meddelandet i Markdown}
                            {--effective= : YYYY-MM-DD, krävs för subprocessor}
                            {--dry-run : Skriv antalet mottagare och ämnet, skicka inget}';

    protected $description = 'Skickar ett meddelande till varje aktiv kontoägare';

    public function handle(RecordSecurityEvent $record): int
    {
        $kind = (string) $this->argument('kind');

        if (! in_array($kind, OwnersNoticeNotification::ALLOWED, true)) {
            $this->error('kind must be one of: '.implode(', ', OwnersNoticeNotification::ALLOWED).'.');

            return 1;
        }

        $path = (string) $this->argument('file');
        $markdown = is_file($path) ? file_get_contents($path) : false;

        if ($markdown === false || trim($markdown) === '') {
            $this->error("Filen {$path} saknas eller är tom.");

            return 1;
        }

        $effective = null;

        if ($kind === OwnersNoticeNotification::KIND_SUBPROCESSOR) {
            $option = $this->option('effective');

            if (! is_string($option) || $option === '') {
                $this->error('--effective=YYYY-MM-DD is required for subprocessor.');

                return 1;
            }

            try {
                $date = Carbon::createFromFormat('!Y-m-d', $option);
            } catch (InvalidFormatException) {
                $date = false;
            }

            if (! $date instanceof Carbon || $date->format('Y-m-d') !== $option) {
                $this->error('--effective must be a date in the form YYYY-MM-DD.');

                return 1;
            }

            if ($date->lt(now()->startOfDay()->addDays(30))) {
                $this->error('--effective must be at least 30 days from today.');

                return 1;
            }

            $effective = $option;
        }

        $recipients = User::query()->whereNotNull('email_verified_at');
        $count = (clone $recipients)->count();
        $subject = OwnersNoticeNotification::subjectFor($kind);

        if ($this->option('dry-run')) {
            $this->line("Recipients: {$count}");
            $this->line("Subject: {$subject}");

            return 0;
        }

        $recipients->orderBy('id')->each(function (User $user) use ($kind, $markdown, $effective): void {
            $user->notify(new OwnersNoticeNotification($kind, $markdown, $effective));
        });

        $record->handle(
            action: SecurityLog::ACTION_OWNERS_NOTIFIED,
            meta: ['kind' => $kind, 'recipients' => $count, 'sha256' => hash('sha256', $markdown)],
        );

        $this->info("Queued {$count} messages: {$subject}");

        return 0;
    }
}
