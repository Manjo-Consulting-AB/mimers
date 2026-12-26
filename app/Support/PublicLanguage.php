<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

/**
 * Språket på de öppna sidorna för en gäst — M193 · issue #2869,
 * [[ADR-0133 Svenska som andra språk]] § Tillägg 2026-12-26.
 *
 * En inloggad går genom `LocaleResolver` och berörs inte av klassen.
 * `Accept-Language` läses aldrig: besökaren väljer själv, genom att öppna en
 * svensk eller en engelsk adress, och valet ligger i sessionen.
 *
 * Svenskan är på bara när både `pricing.landing_enabled` och
 * `pricing.landing_swedish` är sanna. `SWEDISH_TESTERS` gäller användare och
 * rör inte den här regeln.
 */
final class PublicLanguage
{
    private const SESSION_KEY = 'public_language';

    /** Rutterna med svenska adresser; var och en har en engelsk utan suffixet. */
    private const PAGES = ['welcome', 'pricing'];

    private const SWEDISH_SUFFIX = '.sv';

    /** Sidan bakom knappen i mejlet som bekräftar en registrering. */
    private const CONFIRM_LINK = 'register.confirm.link';

    public function swedishEnabled(): bool
    {
        return config('pricing.landing_enabled') && config('pricing.landing_swedish');
    }

    /**
     * Språket för en gästs anrop. En svensk adress sparar valet, en engelsk
     * glömmer det och övriga sidor följer det sparade. Knappen i
     * bekräftelsemejlet öppnas ofta utan session, så dess sida väljer svenska
     * med `?lang=sv` (issue #2870); andra värden ignoreras.
     */
    public function forGuest(Request $request): string
    {
        if (! $this->swedishEnabled()) {
            return 'en';
        }

        foreach (self::PAGES as $page) {
            if ($request->routeIs($page.self::SWEDISH_SUFFIX)) {
                $request->session()->put(self::SESSION_KEY, 'sv');

                return 'sv';
            }

            if ($request->routeIs($page)) {
                $request->session()->forget(self::SESSION_KEY);

                return 'en';
            }
        }

        if ($request->routeIs(self::CONFIRM_LINK) && $request->query('lang') === 'sv') {
            $request->session()->put(self::SESSION_KEY, 'sv');
        }

        return $request->session()->get(self::SESSION_KEY) === 'sv' ? 'sv' : 'en';
    }

    /**
     * Den delade propen `publicPaths`: start- och prissidans adresser för
     * menyn, sidfoten och inloggningsskalet, och länken till samma sida på det
     * andra språket. `alternate` är `null` utom för en gäst på de fyra sidorna.
     *
     * @return array{home: string, pricing: string, alternate: ?array{url: string, label: string, locale: string}}
     */
    public function paths(Request $request): array
    {
        $guest = $request->user() === null;
        $suffix = $guest && $this->swedishEnabled() && App::getLocale() === 'sv' ? self::SWEDISH_SUFFIX : '';

        return [
            'home' => route('welcome'.$suffix, absolute: false),
            'pricing' => route('pricing'.$suffix, absolute: false),
            'alternate' => $guest ? $this->alternate($request) : null,
        ];
    }

    /**
     * `hreflang`-adresserna för en av de fyra sidorna, tom när svenskan är av.
     * `x-default` är engelskan.
     *
     * @param  'welcome'|'pricing'  $page
     * @return array<string, string>
     */
    public function alternates(string $page): array
    {
        if (! $this->swedishEnabled()) {
            return [];
        }

        return [
            'en' => route($page),
            'sv' => route($page.self::SWEDISH_SUFFIX),
            'x-default' => route($page),
        ];
    }

    /**
     * Etiketten är språkets eget namn, oavsett sidans språk, och bor därför
     * här och inte i `lang/`.
     *
     * @return ?array{url: string, label: string, locale: string}
     */
    private function alternate(Request $request): ?array
    {
        if (! $this->swedishEnabled()) {
            return null;
        }

        foreach (self::PAGES as $page) {
            if ($request->routeIs($page)) {
                return ['url' => route($page.self::SWEDISH_SUFFIX, absolute: false), 'label' => 'Svenska', 'locale' => 'sv'];
            }

            if ($request->routeIs($page.self::SWEDISH_SUFFIX)) {
                return ['url' => route($page, absolute: false), 'label' => 'English', 'locale' => 'en'];
            }
        }

        return null;
    }
}
