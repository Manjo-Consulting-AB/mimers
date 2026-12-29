<?php

namespace App\Support\Notification;

use App\Models\User;

/**
 * Översätter mottagarens locale till en språkkatalog, se issue 32a § Beslut 3,
 * [[ADR-0013 Språk och i18n]] och [[ADR-0034 Engelska vid lansering]].
 * Språkkatalogerna heter `sv` och `en`, inte `sv_SE` och `en_GB`: användarens
 * `locale` är en fullständig locale-sträng (`sv_SE`, `en_GB`), men
 * `config('app.fallback_locale')` är `en` — namnger man katalogerna med den
 * fullständiga strängen pekar reservspråket på en katalog som inte finns, och
 * en saknad nyckel renderas som `notiser.task_due.subject` i ett riktigt mejl.
 *
 * **Bara levererade kataloger väljs.** En locale utan katalog under `lang/` ger
 * `en` — samma svar som en användare utan locale.
 *
 * Klassen äger BARA översättningen till en katalog. Ordningen mellan användare
 * och konto ägs av `User::chosenLocale()` (issue 3) — den här klassen
 * normaliserar bara resultatet. Klassen är en injicerbar stödklass, samma form
 * som App\Support\Notification\NotificationPreferences.
 */
final class LocaleResolver
{
    /** Katalogen en användare utan levererad locale möts av. */
    private const STANDARD = 'en';

    /** Det andra språket, se other(). */
    private const SWEDISH = 'sv';

    /**
     * Katalognamnet för en användare. `chosenLocale()` först, sedan de två
     * första tecknen i gemener — och resultatet måste ha en katalog under
     * `lang/`, annars blir det `en`. `null` (användare utan locale och utan
     * entydigt konto) ger `en`. Se [[ADR-0034 Engelska vid lansering]].
     */
    public function forUser(?User $user): string
    {
        $locale = $user?->chosenLocale();

        if ($locale === null) {
            return self::STANDARD;
        }

        $katalog = strtolower(substr($locale, 0, 2));

        return is_dir(lang_path($katalog)) ? $katalog : self::STANDARD;
    }

    /**
     * Språket för ett mejl till en adress: det för den användare som har den,
     * annars `en` ([[ADR-0133 Svenska som andra språk]] § 7). Adressen jämförs
     * i gemener. Svaret går bara in i mejlet, aldrig tillbaka till avsändaren,
     * som därför inte får veta om adressen har ett konto.
     */
    public function forAddress(string $email): string
    {
        return $this->forUser($this->userForAddress($email));
    }

    /** Användaren som har adressen, jämförd i gemener, eller `null`. */
    public function userForAddress(string $email): ?User
    {
        return User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
    }

    /** Det andra språket: det mejlet inte redan är skrivet på. */
    public function other(string $locale): string
    {
        return $locale === self::SWEDISH ? self::STANDARD : self::SWEDISH;
    }
}
