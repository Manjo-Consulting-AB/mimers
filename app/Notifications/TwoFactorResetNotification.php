<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mejlet om att supporten har stängt av tvåfaktorn, se [[ADR-0140 Supportens
 * kommandon]] § 3. Samma form som
 * App\Notifications\RecoveryCodesRegeneratedNotification: texten ligger i
 * `lang/<språk>/notiser.php`.
 *
 * Mejlet är det som avslöjar en avstängning som personen inte själv bett om.
 *
 * Transaktionellt och inte köat: `via()` är `['mail']` och ingen rad skrivs i
 * `notification`. Ingen locale sätts — Laravel läser mottagarens själv.
 */
class TwoFactorResetNotification extends Notification
{
    use Queueable;

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(trans('notiser.two_factor_reset.subject'))
            ->line(trans('notiser.two_factor_reset.line'))
            ->line(trans('notiser.two_factor_reset.not_you', ['address' => (string) config('support.address')]));
    }
}
