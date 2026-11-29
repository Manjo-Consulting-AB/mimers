<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Meddelandet från `owners:notify` till en kontoägare (issue 546 ·
 * [[ADR-0104 Säkerhetslöften]] § 6). Samma form som
 * App\Notifications\PasswordChangedNotification: texten ligger i
 * `lang/en/ui.php`, klassen väljer nycklar.
 *
 * **Köas, en per mottagare**, så att Mailguns takt och kön styr flödet.
 * **Ingen rad i `notification`** och ingen avregistreringslänk: meddelandet
 * är rättsligt och går inte att välja bort.
 *
 * **Ämnet kommer ur `kind`, kroppen ur filen.** Markdownen renderas med
 * `html_input => strip` och läggs som färdig HTML i mejlets vanliga layout.
 */
class OwnersNoticeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const KIND_SUBPROCESSOR = 'subprocessor';

    public const KIND_INCIDENT = 'incident';

    public const KIND_SERVICE = 'service';

    public const ALLOWED = [self::KIND_SUBPROCESSOR, self::KIND_INCIDENT, self::KIND_SERVICE];

    public function __construct(
        public readonly string $kind,
        public readonly string $markdown,
        public readonly ?string $effective = null,
    ) {}

    public static function subjectFor(string $kind): string
    {
        return trans("ui.owners_notice.subject.{$kind}");
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(self::subjectFor($this->kind))
            ->line(new HtmlString(Str::markdown($this->markdown, [
                'html_input' => 'strip',
                'allow_unsafe_links' => false,
            ])));

        if ($this->kind === self::KIND_SUBPROCESSOR) {
            if ($this->effective !== null) {
                $mail->line(trans('ui.owners_notice.effective', ['date' => $this->effective]));
            }

            $mail->action(trans('ui.owners_notice.subprocessors_link'), url('/subprocessors'))
                ->line(new HtmlString('<a href="'.e(url('/dpa')).'">'.e(trans('ui.owners_notice.dpa_link')).'</a>'));
        }

        return $mail->line(trans('ui.owners_notice.footer'));
    }
}
