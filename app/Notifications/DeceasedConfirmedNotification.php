<?php

namespace App\Notifications;

use App\Support\Notification\BilingualMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mejlet när ett dödsfall har bekräftats och kontot låsts, se [[ADR-0112
 * Konto efter dödsfall]] § 9 och issue 586.
 *
 * **Mottagaren är kontots egen adress.** Länken är för den som lever: den
 * skriver en `objection`-händelse i dödsboärendet så att personalen ser den,
 * och häver ingenting själv. Mejlet säger att kontot är låst och att
 * ingenting har raderats.
 *
 * **Ett transaktionellt mejl och ingen rad i `notification`.** Det svarar på
 * en händelse om kontot, inte på något användaren just gjorde i appen, och
 * texten ligger i `lang/en/notiser.php` ([[ADR-0034 Engelska vid
 * lansering]]). `via()` är `['mail']`.
 *
 * **Mejlet köas**, som DeceasedReportedNotification: statusen är redan satt
 * när det skickas, och ett SMTP-fel får inte lämna kontot låst utan att
 * användaren någonsin får länken. `afterCommit()` ser till att jobbet inte
 * läggs på kön innan ändringen finns i databasen.
 */
class DeceasedConfirmedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $url  Absolut länk till `GET /estate/{estateCase}/objection`
     *                       — sidan som bekräftar och skriver invändningen.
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
            ->subject(trans('notiser.deceased_confirmed.subject'))
            ->line(trans('notiser.deceased_confirmed.line'))
            ->action(trans('notiser.deceased_confirmed.action'), $this->url)
            ->line(trans('notiser.deceased_confirmed.not_you')));
    }
}
