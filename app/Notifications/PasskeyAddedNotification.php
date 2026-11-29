<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mejlet när en passkey läggs till (issue 549 · [[ADR-0105 Passkeys]] § 4).
 * Samma form som PasswordChangedNotification: transaktionellt, bara mejl,
 * ingen notisrad och ingen preferens — en ny inloggningsväg användaren inte
 * själv lade till är det tydligaste tecknet på ett kapat konto, och mejlet
 * är den enda halva av spåret som når fram till henne.
 *
 * Mejlet bär passkeyns namn och aldrig nyckelmaterialet.
 */
class PasskeyAddedNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly string $passkeyName) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(trans('notiser.passkey_added.subject'))
            ->line(trans('notiser.passkey_added.line', ['name' => $this->passkeyName]))
            ->line(trans('notiser.passkey_added.not_you'));
    }
}
