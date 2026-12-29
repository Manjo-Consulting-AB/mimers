<?php

namespace App\Notifications;

use App\Support\Notification\BilingualMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mejlet med länken till kontoexporten när den är byggd — `estate:export`,
 * se issue 587 · [[ADR-0112 Konto efter dödsfall]] § 8 och [[ADR-0098
 * Kontoexporten]] § 8.
 *
 * **Mottagaren är dödsboets adress i ärendet**, aldrig kontots adress.
 * Notifikationen skickas on-demand (`Notification::route('mail', ...)`) av
 * App\Actions\Estate\RequestEstateExport, så `$notifiable` är en
 * `AnonymousNotifiable`. Anroparen sätter språket med
 * LocaleResolver::forAddress() (issue #2680), och mejlet bär båda språken
 * (BilingualMail); texten ligger i `notiser.php` under `lang/`.
 *
 * **Ett transaktionellt mejl och ingen rad i `notification`.** Det svarar
 * på en begäran från dödsboet, inte på något personen gjorde i appen.
 * Filen gallras 24 timmar efter att den blev klar (ADR-0098 § 9), och
 * texten säger det.
 *
 * **Mejlet köas**, som DeceasedConfirmedNotification: exporten är redan
 * byggd när det skickas, och ett SMTP-fel får inte lämna beställningen utan
 * länk.
 */
class EstateExportReadyNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $url  Absolut länk till `GET /exports/{export}/download`.
     */
    public function __construct(
        public readonly string $url,
    ) {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return app(BilingualMail::class)->compose($notifiable, null, fn (): MailMessage => (new MailMessage)
            ->subject(trans('notiser.estate_export_ready.subject'))
            ->line(trans('notiser.estate_export_ready.line'))
            ->action(trans('notiser.estate_export_ready.action'), $this->url)
            ->line(trans('notiser.estate_export_ready.expires')));
    }
}
