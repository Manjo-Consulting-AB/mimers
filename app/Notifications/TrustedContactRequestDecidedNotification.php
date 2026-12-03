<?php

namespace App\Notifications;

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
     */
    public function __construct(
        public readonly string $decision,
        public readonly string $account,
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

        return (new MailMessage)
            ->subject(trans($prefix.'.subject', ['account' => $this->account]))
            ->line(trans($prefix.'.line', ['account' => $this->account]));
    }
}
