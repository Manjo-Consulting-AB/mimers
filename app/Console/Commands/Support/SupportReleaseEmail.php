<?php

namespace App\Console\Commands\Support;

use App\Models\EmailSuppression;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * `support:release-email` — släpp en spärrad adress hos Mimers, se
 * [[ADR-0140 Supportens kommandon]] § 2.
 *
 * Kommandot anropar inte Mailgun: appens nyckel får bara skicka mejl. Mailguns
 * egen spärrlista rensas därför för hand, och kommandot säger det varje gång
 * adressen inte (längre) är spärrad här. Mejl som redan stoppats skickas inte
 * om, och loggraden bär aldrig adressen.
 */
class SupportReleaseEmail extends Command
{
    protected $signature = 'support:release-email
                            {email : Den spärrade adressen}
                            {--force : Släpp utan att fråga}';

    protected $description = 'Släpp en adress som spärrats för mejl. Mailguns spärrlista rensas för hand.';

    public function handle(): int
    {
        $email = EmailSuppression::normalize((string) $this->argument('email'));

        if (! str_contains($email, '@')) {
            $this->error('Ange en e-postadress.');

            return self::FAILURE;
        }

        $suppression = EmailSuppression::query()->where('email', $email)->first();

        if ($suppression === null) {
            $this->line('Adressen är inte spärrad hos Mimers.');
            $this->remindAboutMailgun();

            return self::SUCCESS;
        }

        $this->line("Skäl: {$suppression->reason}");
        $this->line('Spärrad: '.($suppression->created_at?->utc()->format('Y-m-d H:i').' UTC'));

        if ($suppression->reason === EmailSuppression::REASON_SPAM_COMPLAINT) {
            $this->warn('Personen har anmält ett mejl som skräppost. Släpp bara adressen om personen själv har bett om det.');
        }

        if (! $this->option('force') && ! $this->confirm('Släppa adressen?', false)) {
            $this->line('Inget ändrat.');

            return self::SUCCESS;
        }

        $suppression->delete();

        Log::info('support.email_released', ['reason' => $suppression->reason]);

        $this->line('Adressen är släppt hos Mimers.');
        $this->remindAboutMailgun();

        return self::SUCCESS;
    }

    private function remindAboutMailgun(): void
    {
        $domain = (string) config('services.mailgun.domain');

        $this->line("Ta också bort adressen hos Mailgun: Sending → Suppressions, domänen {$domain}, listorna Bounces, Complaints och Unsubscribes. Annars stoppar Mailgun mejlen ändå.");
    }
}
