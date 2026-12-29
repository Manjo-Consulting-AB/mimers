<?php

namespace App\Console\Commands\Support;

use App\Actions\Support\ReadSupportAccount;
use App\Models\EmailSuppression;
use App\Models\SecurityLog;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Number;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * `support:show` — visa ett kontos läge, se [[ADR-0140 Supportens kommandon]]
 * § 1.
 *
 * Kommandot läser och ändrar ingenting. Vad som får visas avgörs i
 * App\Actions\Support\ReadSupportAccount; här formuleras det bara. Alla tider
 * är UTC och märks så.
 */
class SupportShow extends Command
{
    protected $signature = 'support:show
                            {email : Kontots e-postadress}';

    protected $description = 'Visa ett kontos läge. Ändrar ingenting och visar aldrig innehåll.';

    public function handle(ReadSupportAccount $read): int
    {
        $email = (string) $this->argument('email');

        if (! str_contains($email, '@')) {
            $this->error('Ange en e-postadress.');

            return self::FAILURE;
        }

        $result = $read->handle($email);
        $user = $result['user'];

        if ($user === null) {
            $this->line('Ingen användare med den adressen.');

            if ($result['pending'] !== null) {
                $this->line('En registrering väntar på bekräftelse och går ut '.$this->time($result['pending']->expires_at).'.');
            }

            $this->showSuppression($result['suppression']);

            return self::FAILURE;
        }

        $this->line('Personen');
        $this->line("  ulid: {$user['ulid']}");
        $this->line('  Skapad: '.$this->time($user['createdAt']));
        $this->line('  Adressen bekräftad: '.($user['emailVerifiedAt'] === null ? 'nej' : 'ja, '.$this->time($user['emailVerifiedAt'])));
        $this->line('  Senast aktiv: '.$this->time($user['lastActiveAt']));
        $this->line('  Valt språk: '.($user['locale'] ?? '—'));

        $this->line('Inloggningen');
        $this->line('  Tvåfaktor: '.($user['twoFactorSince'] === null ? 'av' : 'på sedan '.$this->time($user['twoFactorSince'])));
        $this->line("  Oanvända återställningskoder: {$user['recoveryCodes']}");
        $this->line("  Passkeys: {$user['passkeys']}");
        $this->line("  Aktiva webbsessioner: {$user['sessions']}");
        $this->line('  Senaste inloggningarna:'.($user['logins']->isEmpty() ? ' inga' : ''));

        foreach ($user['logins'] as $login) {
            $this->line(sprintf(
                '    %s · %s · %s',
                $this->time($login->created_at),
                $this->outcome($login->action),
                OutputFormatter::escape($login->device_name ?? '—'),
            ));
        }

        $this->line('Mejlen');
        $this->showSuppression($result['suppression']);

        foreach ($user['accounts'] as $account) {
            $this->showAccount($account);
        }

        return self::SUCCESS;
    }

    private function showSuppression(?EmailSuppression $suppression): void
    {
        $this->line($suppression === null
            ? '  Spärrad för mejl: nej'
            : "  Spärrad för mejl: ja, {$suppression->reason}, ".$this->time($suppression->created_at));
    }

    /**
     * @param  array<string, mixed>  $account
     */
    private function showAccount(array $account): void
    {
        $this->line("Konto {$account['ulid']}");
        $this->line("  Typ: {$account['type']}");
        $this->line("  Roll: {$account['role']}");
        $this->line("  status: {$account['status']}");
        $this->line('  read_only_reason: '.($account['readOnlyReason'] ?? '—'));
        $this->line('  deceased_status: '.($account['deceasedStatus'] ?? '—'));
        $this->line("  Plan: {$account['planCode']}");

        $subscription = $account['subscription'];

        if ($subscription === null) {
            $this->line('  Abonnemang: inget');
        } else {
            $this->line("  Abonnemangets källa: {$subscription['source']}");
            $this->line("  Abonnemangets status: {$subscription['status']}");
            $this->line('  current_period_end: '.$this->time($subscription['currentPeriodEnd']));
            $this->line('  cancels_at: '.$this->time($subscription['cancelsAt']));
            $this->line('  grace_until: '.$this->time($subscription['graceUntil']));
            $this->line('  external_ref: '.($subscription['paddleReference'] ?? '—'));
        }

        $this->line('  paddle_customer_id: '.($account['paddleCustomerId'] ?? '—'));
        $this->line('  founder_price_until: '.$this->time($account['founderPriceUntil']));

        $storage = $account['storage'];
        $this->line('  Utrymme: '.$storage['usedLabel'].' av '.($storage['limitLabel'] ?? 'obegränsat'));

        // I en familj delas potten; då har medlemmen också ett eget tak.
        if (isset($storage['memberCapBytes'])) {
            $this->line('  Eget utrymme i familjen: '.Number::fileSize($storage['memberUsedBytes']).' av '.Number::fileSize($storage['memberCapBytes']));
        }

        $containers = $account['containers'];
        $this->line("  Containrar: {$containers['used']} av ".($containers['limit'] ?? 'obegränsat'));
    }

    private function outcome(string $action): string
    {
        return match ($action) {
            SecurityLog::ACTION_LOGIN_FAILED => 'misslyckad',
            SecurityLog::ACTION_MAGIC_LINK => 'lyckad (magic link)',
            default => 'lyckad',
        };
    }

    private function time(?CarbonInterface $time): string
    {
        return $time === null ? '—' : $time->avoidMutation()->utc()->format('Y-m-d H:i').' UTC';
    }
}
