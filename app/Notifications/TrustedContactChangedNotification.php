<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mejlet till ägaren när en betrodd kontakt läggs till, ändras eller tas
 * bort, se [[ADR-0112 Konto efter dödsfall]] § 2 (issue 588).
 *
 * **Mejlet är den halva av skyddet som användaren ser.** Den som tagit över
 * en session eller en e-postadress ska inte i tysthet kunna utse sig själv;
 * ändringen kräver en nyligen bekräftad inloggning, skriver en rad i
 * säkerhetsloggen (App\Actions\TrustedContact\*) och skickar det här mejlet.
 * Raden i loggen stannar hos oss, mejlet går till personen.
 *
 * **Ingen notisrad i `notification`.** Det är ett transaktionellt utskick som
 * svarar på något personen just gjorde, inte en händelse i klockan — samma
 * skillnad som App\Notifications\PasswordChangedNotification.
 */
class TrustedContactChangedNotification extends Notification
{
    use Queueable;

    /** Kontakten lades till. */
    public const ADDED = 'added';

    /** Kontaktens omfång, behörighet eller väntetid ändrades. */
    public const CHANGED = 'changed';

    /** Kontakten togs bort, eller avböjde inbjudan. */
    public const REMOVED = 'removed';

    /**
     * @param  string  $change  ADDED, CHANGED eller REMOVED.
     * @param  string|null  $contact  Adressen eller namnet på kontakten, när
     *                                den finns; `null` för en återkallad rad
     *                                som redan nollat sin adress.
     * @param  string  $account  Kontots namn.
     */
    public function __construct(
        public readonly string $change,
        public readonly ?string $contact,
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
        $prefix = match ($this->change) {
            self::ADDED => 'notiser.trusted_contact_added',
            self::CHANGED => 'notiser.trusted_contact_changed',
            default => 'notiser.trusted_contact_removed',
        };

        $message = (new MailMessage)
            ->subject(trans($prefix.'.subject', ['account' => $this->account]));

        $message->line($this->contact === null
            ? trans($prefix.'.line_no_name', ['account' => $this->account])
            : trans($prefix.'.line', ['account' => $this->account, 'contact' => $this->contact]));

        return $message->line(trans($prefix.'.not_you'));
    }
}
