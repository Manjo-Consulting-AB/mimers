<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Notification\BilingualMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mejlet med inbjudningslänken till en betrodd kontakt, se [[ADR-0112 Konto
 * efter dödsfall]] § 2 (issue 588).
 *
 * Skickas on-demand (`Notification::route('mail', ...)`) av
 * App\Actions\TrustedContact\AddTrustedContact: mottagaren har per definition
 * inget konto i det här steget — inbjudan går till en adress, och först när
 * den accepteras blir kontakten ett konto. `$url` är den enda bäraren av
 * klartexttokenet, precis som i App\Notifications\InvitationNotification.
 *
 * **Ett transaktionellt mejl och ingen rad i `notification`.** Det svarar på
 * en handling användaren själv just gjort, och det finns ingen notistyp att
 * lägga i klockan. Textnycklarna ligger i `lang/en/notiser.php`
 * ([[ADR-0034 Engelska vid lansering]]).
 */
class TrustedContactInvitationNotification extends Notification
{
    use Queueable;

    /**
     * @param  string  $url  Absolut länk till sidan som visar vems kontakt
     *                       mottagaren blir, `/trusted-contacts/invitations/{token}`.
     * @param  string  $owner  Personens namn — den som utsett kontakten.
     * @param  string  $account  Kontots namn.
     */
    public function __construct(
        public readonly string $url,
        public readonly string $owner,
        public readonly string $account,
        public readonly ?User $sender = null,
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
        return app(BilingualMail::class)->compose($notifiable, $this->sender, fn (): MailMessage => (new MailMessage)
            ->subject(trans('notiser.trusted_contact_invitation.subject', ['owner' => $this->owner]))
            ->line(trans('notiser.trusted_contact_invitation.line', [
                'owner' => $this->owner,
                'account' => $this->account,
            ]))
            ->line(trans('notiser.trusted_contact_invitation.line_verify'))
            ->action(trans('notiser.trusted_contact_invitation.action'), $this->url)
            ->line(trans('notiser.trusted_contact_invitation.not_you')));
    }
}
