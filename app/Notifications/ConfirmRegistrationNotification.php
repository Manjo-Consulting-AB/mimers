<?php

namespace App\Notifications;

use App\Support\Notification\BilingualMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * Mejlet som bekräftar en webbregistrering, se [[ADR-0137 Vägen in]] § 2.
 * Knappen är huvudvägen; koden under den är till för den som läser mejlet på
 * en annan enhet. Skickas till en adress som ännu inte har någon användare,
 * alltså via `Notification::route('mail', ...)`. Språket sätts med
 * `->locale(forAddress(...))` och mejlet bär båda språken som alla mejl med en
 * engångslänk till en adress utan konto (BilingualMail, ADR-0133 § 7).
 */
class ConfirmRegistrationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $url,
        public readonly string $code,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return app(BilingualMail::class)->compose($notifiable, null, function (): MailMessage {
            $line = e(trans('notiser.confirm_registration.code', ['code' => '@@CODE@@']));
            $big = '<strong style="font-size:28px;letter-spacing:4px;">'.e($this->code).'</strong>';

            return (new MailMessage)
                ->subject(trans('notiser.confirm_registration.subject'))
                ->line(trans('notiser.confirm_registration.line'))
                ->action(trans('notiser.confirm_registration.action'), $this->url)
                ->line(new HtmlString(str_replace('@@CODE@@', $big, $line)))
                ->line(trans('notiser.confirm_registration.not_you'));
        });
    }
}
