<?php

namespace App\Notifications;

use App\Support\Notification\BilingualMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mejlet om att ett dödsfall har anmälts för kontot, se [[ADR-0112 Konto
 * efter dödsfall]] § 9.
 *
 * **Mottagaren är kontots person**, till skillnad från dödsboets adress:
 * mejlet är beviset på att någon som når `user.email` fortfarande lever och
 * kan avbryta anmälan. Skickas av App\Actions\Estate\LinkEstateCaseToAccount
 * med `$url` till länken som avbryter — den enda webbdelen i ärendet.
 *
 * **Kontot fungerar som vanligt.** Texten säger det, och att ingenting har
 * raderats: en levande användare som får mejlet oombett ska förstå att det
 * inte är ett hot om radering, och en död persons anhöriga ska inte tro att
 * kontot redan är stängt.
 *
 * **Ett transaktionellt mejl och ingen rad i `notification`.** Det svarar på
 * en händelse om kontot, inte på något användaren just gjorde i appen, och
 * texten ligger i `lang/en/notiser.php` ([[ADR-0034 Engelska vid
 * lansering]]). `via()` är `['mail']`.
 *
 * **Mejlet köas**, som App\Notifications\OwnersNoticeNotification: statusen
 * är redan satt när det skickas, och ett SMTP-fel får inte lämna kontot
 * `reported` utan att användaren någonsin får länken. Kön gör utskicket
 * återförsökbart, och `afterCommit()` ser till att jobbet inte läggs på kön
 * innan ändringen finns i databasen.
 */
class DeceasedReportedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $url  Absolut länk till
     *                       `GET /estate/{estateCase}/cancel` — sidan som
     *                       bekräftar och avbryter anmälan.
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
            ->subject(trans('notiser.deceased_reported.subject'))
            ->line(trans('notiser.deceased_reported.line'))
            ->action(trans('notiser.deceased_reported.action'), $this->url)
            ->line(trans('notiser.deceased_reported.not_you')));
    }
}
