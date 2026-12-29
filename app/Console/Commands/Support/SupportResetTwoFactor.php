<?php

namespace App\Console\Commands\Support;

use App\Actions\Support\ResetTwoFactor;
use App\Models\Account;
use App\Models\EmailSuppression;
use App\Models\SecurityLog;
use App\Models\User;
use App\Notifications\TwoFactorResetNotification;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Throwable;

/**
 * `support:reset-two-factor` — stäng av tvåfaktorn för den som tappat både
 * appen och återställningskoderna, se [[ADR-0140 Supportens kommandon]] § 3
 * och § 4.
 *
 * Identiteten styrks för hand innan kommandot körs; det kan inte pröva den.
 * Därför finns ingen `--force`: bekräftelsen är att skriva personens hela
 * adress. Skrivningarna bor i App\Actions\Support\ResetTwoFactor.
 */
class SupportResetTwoFactor extends Command
{
    /** Så nytt räknas ett byte av adress eller lösenord ([[ADR-0140]] § 4). */
    private const RECENT_CHANGE_DAYS = 30;

    private const BY_MAX_LENGTH = 60;

    protected $signature = 'support:reset-two-factor
                            {email : Kontots e-postadress}
                            {--by= : Handläggarens namn}
                            {--passkeys : Ta också bort personens passkeys}';

    protected $description = 'Stäng av tvåfaktorn för en person. Identiteten ska vara styrkt före.';

    public function handle(ResetTwoFactor $reset): int
    {
        $by = trim((string) $this->option('by'));

        // Namnet hamnar i säkerhetsloggen, som aldrig får bära en adress.
        if ($by === '' || mb_strlen($by) > self::BY_MAX_LENGTH || str_contains($by, '@')) {
            $this->error('--by måste anges: handläggarens namn, högst '.self::BY_MAX_LENGTH.' tecken och utan @.');

            return self::FAILURE;
        }

        $email = EmailSuppression::normalize((string) $this->argument('email'));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error('Ingen användare med den adressen.');

            return self::FAILURE;
        }

        $withPasskeys = (bool) $this->option('passkeys');
        $passkeys = $user->passkeys()->count();

        if (! $user->hasConfirmedTwoFactor() && ! ($withPasskeys && $passkeys > 0)) {
            $this->error($withPasskeys
                ? 'Personen har varken tvåfaktor eller någon passkey. Inget ändrat.'
                : 'Personen har ingen tvåfaktor på. Inget ändrat.');

            return self::FAILURE;
        }

        if ($this->ownsAccountWithDeathReport($user)) {
            $this->error('Ett dödsfall är anmält på personens konto. Sköt ärendet med estate:*. Inget ändrat.');

            return self::FAILURE;
        }

        $this->showPerson($user, $passkeys);

        $answer = $this->ask('Skriv personens hela e-postadress för att stänga av tvåfaktorn');

        if (EmailSuppression::normalize((string) $answer) !== EmailSuppression::normalize($user->email)) {
            $this->error('Adressen stämmer inte. Inget ändrat.');

            return self::FAILURE;
        }

        $removed = $reset->handle($user, $by, $withPasskeys);

        $this->line('Tvåfaktorn är avstängd och alla webbsessioner är avslutade.');
        $this->line("Raderade passkeys: {$removed}");
        $this->line('En delad container som kräver tvåfaktor når personen inte förrän tvåfaktorn är på igen'
            .($passkeys > $removed ? ', eller vid inloggning med passkey.' : '.'));
        $this->line('API-token och anslutna agenter är inte ändrade.');

        try {
            $user->notify(new TwoFactorResetNotification);
        } catch (Throwable $e) {
            report($e);
            $this->warn('Mejlet gick inte iväg. Ändringen står kvar.');
        }

        return self::SUCCESS;
    }

    private function ownsAccountWithDeathReport(User $user): bool
    {
        return $user->accounts()
            ->wherePivot('role', 'owner')
            ->get()
            ->contains(fn (Account $account): bool => $account->deceased_status !== null);
    }

    private function showPerson(User $user, int $passkeys): void
    {
        $emailChanged = $this->lastEvent($user, SecurityLog::ACTION_EMAIL_CHANGED);
        $passwordChanged = $this->lastEvent($user, SecurityLog::ACTION_PASSWORD_CHANGED);

        $this->line("ulid: {$user->ulid}");
        $this->line('Tvåfaktor: '.($user->totp_confirmed_at === null ? 'av' : 'på sedan '.$this->time($user->totp_confirmed_at)));
        $this->line("Passkeys: {$passkeys}");
        $this->line('Senast aktiv: '.$this->time($user->last_active_at));
        $this->line('Adressen senast bytt: '.$this->time($emailChanged));
        $this->line('Lösenordet senast bytt: '.$this->time($passwordChanged));

        $limit = now()->subDays(self::RECENT_CHANGE_DAYS);

        if ($emailChanged?->greaterThan($limit) || $passwordChanged?->greaterThan($limit)) {
            $this->warn('Varning: adressen eller lösenordet är nyligen bytt. Det kan vara någon annan som skriver.');
        }

        $this->line('Kommandot kan inte kontrollera vem personen är. Fortsätt bara när identiteten är styrkt.');
    }

    private function lastEvent(User $user, string $action): ?CarbonInterface
    {
        return SecurityLog::query()
            ->where('user_id', $user->id)
            ->where('action', $action)
            ->orderByDesc('created_at')
            ->first()
            ?->created_at;
    }

    private function time(?CarbonInterface $time): string
    {
        return $time === null ? '—' : $time->avoidMutation()->utc()->format('Y-m-d H:i').' UTC';
    }
}
