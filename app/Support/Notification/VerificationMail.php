<?php

namespace App\Support\Notification;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Verifieringsmejlet är ramverkets VerifyEmail. Dess länk är en engångslänk,
 * så mejlet följer samma regel som de egna klasserna: båda språken för den som
 * får svenska ([[ADR-0133 Svenska som andra språk]] § 7).
 *
 * Orden ligger i `notiser.verify_email`, eftersom ramverkets egna strängar
 * saknar svensk översättning. De engelska är ramverkets, ord för ord, så
 * mejlet är oförändrat för alla andra. Länken byggs av ramverket en gång och
 * kommer in som `$url`.
 */
final class VerificationMail
{
    public static function register(): void
    {
        VerifyEmail::toMailUsing(fn (object $notifiable, string $url): MailMessage => app(BilingualMail::class)->compose(
            $notifiable,
            null,
            fn (): MailMessage => (new MailMessage)
                ->subject(trans('notiser.verify_email.subject'))
                ->line(trans('notiser.verify_email.line'))
                ->action(trans('notiser.verify_email.action'), $url)
                ->line(trans('notiser.verify_email.not_you')),
        ));
    }
}
