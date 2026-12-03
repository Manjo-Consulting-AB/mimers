<?php

namespace App\Notifications;

use App\Models\TrustedContact;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mejlet till kontakten när användaren svarat på begäran, se [[ADR-0112
 * Konto efter dödsfall]] § 3 och § 5 (issue 589).
 *
 * **Två svar, ett mejl.** `declined` säger att begäran nekades och att
 * kontakten får begära igen efter 30 dagar. `executed` säger att den
 * verkställdes — läsrätten eller ägarbytet — så kontakten vet att den inte
 * längre behöver vänta. Beslutet skrivs också i säkerhetsloggen hos ägaren;
 * det här är beskedet som går till personen.
 *
 * **Verkställandet säger inte varför.** Det kan komma av att väntetiden löpt
 * ut, av ett uttryckligt godkännande eller av ett nytt försök sedan kvoten
 * strypt begäran. Meningen är neutral, för alla tre är sanna påståenden om
 * olika fall. En `read` får dessutom veta att rätten bara lever så länge
 * kontot gör det — [[ADR-0112 Konto efter dödsfall]] § 5.
 *
 * **Ett transaktionellt mejl och ingen notisrad.** Det svarar på en begäran
 * kontakten själv just gjorde, och det finns ingen klocksrad att lägga den i
 * hos henne — samma avvägning som App\Notifications\
 * TrustedContactChangedNotification.
 */
class TrustedContactRequestDecidedNotification extends Notification
{
    use Queueable;

    /** Användaren nekade begäran. */
    public const DECLINED = 'declined';

    /** Begäran verkställdes. */
    public const EXECUTED = 'executed';

    /**
     * @param  string  $decision  DECLINED eller EXECUTED.
     * @param  string  $account  Kontots namn.
     * @param  string|null  $permission  Kontaktens behörighet, så en `read`
     *                                   kan säga att rätten lever med kontot.
     */
    public function __construct(
        public readonly string $decision,
        public readonly string $account,
        public readonly ?string $permission = null,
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
        $prefix = $this->decision === self::EXECUTED
            ? 'notiser.trusted_contact_request_executed'
            : 'notiser.trusted_contact_request_declined';

        $message = (new MailMessage)
            ->subject(trans($prefix.'.subject', ['account' => $this->account]))
            ->line(trans($prefix.'.line', ['account' => $this->account]));

        if ($this->decision === self::EXECUTED && $this->permission === TrustedContact::PERMISSION_READ) {
            $message->line(trans($prefix.'.line_read'));
        }

        return $message;
    }
}
