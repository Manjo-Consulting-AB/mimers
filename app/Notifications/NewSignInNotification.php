<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Mejlet om en inloggning från en ny enhet, se [[ADR-0104 Säkerhetslöften]]
 * § 10. Samma form som App\Notifications\PasswordChangedNotification:
 * transaktionellt, `via()` är `['mail']`, ingen rad i `notification`, och det
 * går inte att stänga av — det räknas till *Important account and security
 * notices* i `/privacy` § 8.
 *
 * **Innehållet är det loggen redan har och inget mer:** tidpunkt i UTC,
 * enhetsnamn, IP-grupp (pseudonymen, aldrig adressen) och inloggningssättet.
 * Ingen webbläsarsträng följer med.
 */
class NewSignInNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly \DateTimeInterface $at,
        public readonly ?string $deviceName,
        public readonly ?string $ipGroup,
        public readonly string $method,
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
        $time = Carbon::instance($this->at)->utc()->format('Y-m-d H:i').' UTC';

        return (new MailMessage)
            ->subject(trans('ui.new_sign_in.subject'))
            ->line(trans('ui.new_sign_in.line'))
            ->line(trans('ui.new_sign_in.time', ['time' => $time]))
            ->line(trans('ui.new_sign_in.device', ['device' => $this->deviceName ?? trans('ui.new_sign_in.unknown_device')]))
            ->line(trans('ui.new_sign_in.group', ['group' => $this->ipGroup ?? trans('ui.new_sign_in.unknown_group')]))
            ->line(trans('ui.new_sign_in.method', ['method' => trans('ui.new_sign_in.methods.'.$this->method)]))
            ->line(trans('ui.new_sign_in.not_you'))
            ->action(trans('ui.new_sign_in.action'), url('/settings/security'));
    }
}
