<?php

namespace App\Support\Notification;

use App\Models\User;
use Closure;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Traits\Localizable;

/**
 * Båda språken i samma mejl — för mejl med en engångslänk och mejl till en
 * adress utan konto, se [[ADR-0133 Svenska som andra språk]] § 7.
 *
 * **Länken skapas en gång.** `$build` anropas en gång per språk, men adressen
 * kommer in i notisen utifrån, och båda delarna får den första delens
 * `actionUrl`. Det finns ingen webbsida för de här mejlen.
 *
 * **Språket som gäller vid anropet står först.** Det är mottagarens för en
 * användare och `en` för en adress utan konto (LocaleResolver::forAddress()),
 * så ordningen behöver ingen egen regel.
 *
 * **Spärren** (§ 5) gäller tills svenskan släpps: en mottagare med konto
 * prövas själv, en adress utan konto prövas på avsändaren. Faller spärren
 * returneras `$build()` orörd — mejlet är då exakt som förut.
 */
final class BilingualMail
{
    use Localizable;

    public function __construct(
        private readonly LocaleResolver $locales,
    ) {}

    /**
     * @param  object  $notifiable  en `User` eller en `AnonymousNotifiable`
     * @param  User|null  $sender  den som skickar, för en adress utan konto
     * @param  Closure(): MailMessage  $build  mejlet på det språk som gäller
     */
    public function compose(object $notifiable, ?User $sender, Closure $build): MailMessage
    {
        if (! $this->applies($notifiable, $sender)) {
            return $build();
        }

        $first = App::getLocale();
        $second = $this->locales->other($first);

        $mail = $build();
        $translated = $this->withLocale($second, $build);

        return $mail->markdown('mail.bilingual', [
            'parts' => [
                $this->part($mail, $first),
                $this->part($translated, $second),
            ],
        ]);
    }

    private function applies(object $notifiable, ?User $sender): bool
    {
        if ($notifiable instanceof User) {
            return $this->locales->allowsSwedish($notifiable);
        }

        $address = method_exists($notifiable, 'routeNotificationFor')
            ? $notifiable->routeNotificationFor('mail')
            : null;

        $recipient = is_string($address) ? $this->locales->userForAddress($address) : null;

        return $this->locales->allowsSwedish($recipient ?? $sender);
    }

    /**
     * En språkdel: meddelandets egna rader och ramverkets fasta ord, som inte
     * har någon svensk översättning.
     *
     * @return array<string, mixed>
     */
    private function part(MailMessage $mail, string $locale): array
    {
        return [
            'greeting' => trans('notiser.mail.greeting', [], $locale),
            'introLines' => $mail->introLines,
            'actionText' => $mail->actionText,
            'outroLines' => $mail->outroLines,
            'salutation' => trans('notiser.mail.salutation', [], $locale),
            'subcopy' => $mail->actionText === null
                ? null
                : trans('notiser.mail.subcopy', ['actionText' => $mail->actionText], $locale),
        ];
    }
}
