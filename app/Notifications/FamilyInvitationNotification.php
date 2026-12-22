<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Notification\BilingualMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mejlet med inbjudningslänken till en familj i Pro+ — se [[ADR-0128 Pro+
 * Familj]] § Utformat av Claude (issue 794).
 *
 * Skickas on-demand (`Notification::route('mail', ...)`) av
 * App\Actions\Family\InviteFamilyMember: inbjudan går till en adress, och
 * mottagaren har ännu inget konto kopplat till länken. `$url` är den enda
 * bäraren av klartexttokenet, som i
 * App\Notifications\TrustedContactInvitationNotification.
 *
 * **Ett transaktionellt mejl och ingen rad i `notification`.** Det svarar på
 * en handling betalaren just gjort, och det finns ingen notistyp att lägga i
 * klockan. Textnycklarna ligger i `lang/en/notiser.php`
 * ([[ADR-0034 Engelska vid lansering]]).
 *
 * Mejlet säger det som ADR-0128 lovar: vem som bjuder in, att mottagaren
 * behåller sitt eget konto, att ingenting delas, att betalaren ser hur mycket
 * utrymme mottagaren använder, och att en egen prenumeration fortsätter löpa.
 */
class FamilyInvitationNotification extends Notification
{
    use Queueable;

    /**
     * @param  string  $url  Absolut länk till sidan som visar inbjudan,
     *                       `/family/invitations/{token}`.
     * @param  string  $inviter  Personens namn — den som bjöd in.
     * @param  string  $account  Betalarkontots namn.
     */
    public function __construct(
        public readonly string $url,
        public readonly string $inviter,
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
            ->subject(trans('notiser.family_invitation.subject', ['inviter' => $this->inviter]))
            ->line(trans('notiser.family_invitation.line', [
                'inviter' => $this->inviter,
                'account' => $this->account,
            ]))
            ->line(trans('notiser.family_invitation.line_own_account'))
            ->line(trans('notiser.family_invitation.line_shared'))
            ->line(trans('notiser.family_invitation.line_storage'))
            ->line(trans('notiser.family_invitation.line_subscription'))
            ->line(trans('notiser.family_invitation.line_verify'))
            ->action(trans('notiser.family_invitation.action'), $this->url)
            ->line(trans('notiser.family_invitation.not_you')));
    }
}
