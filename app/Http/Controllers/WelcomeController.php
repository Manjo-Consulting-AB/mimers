<?php

namespace App\Http\Controllers;

use App\Actions\Billing\ReadPublicDiscount;
use App\Support\DiscountCode;
use App\Support\Plan\PlanSummary;
use App\Support\Plan\PriceCurrency;
use App\Support\PublicLanguage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Startsidan, `/` och `/sv` — [[ADR-0119 Startsidan och prissidan]] § 2–9 och
 * [[ADR-0133 Svenska som andra språk]] § Tillägg 2026-12-26.
 *
 * **Tunn** ([[ADR-0024 Tunna controllers och actions]]): planöversikten byggs
 * av `PlanSummary`, samma klass som prissidan använder.
 *
 * **Flaggorna prövas här** och inte vid registreringen, så att de följer
 * konfigurationen även när rutterna är cachade. Utan `pricing.landing_enabled`
 * skickas en gäst på `/` till `/login` (302); utan svenskan svarar `/sv` 404.
 *
 * **Rabattkoden** (M197): en gästs `?discount=` sparas av `DiscountCode`; en
 * inloggad med en giltig kod går till plansidan med den.
 */
class WelcomeController extends Controller
{
    public function __construct(
        private readonly PlanSummary $summary,
        private readonly PublicLanguage $language,
        private readonly ReadPublicDiscount $discount,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        if (auth()->check()) {
            return $this->signedIn($request);
        }

        DiscountCode::remember($request);

        if (! config('pricing.landing_enabled')) {
            return redirect()->route('login');
        }

        return $this->page($request, 'welcome');
    }

    public function swedish(Request $request): Response|RedirectResponse
    {
        abort_unless($this->language->swedishEnabled(), 404);

        if (auth()->check()) {
            return $this->signedIn($request);
        }

        DiscountCode::remember($request);

        return $this->page($request, 'welcome.sv');
    }

    private function signedIn(Request $request): RedirectResponse
    {
        $code = DiscountCode::fromQuery($request);

        return $code === null
            ? redirect()->route('dashboard')
            : redirect()->route('settings.plan', ['discount' => $code]);
    }

    private function page(Request $request, string $route): Response
    {
        $code = DiscountCode::forGuest($request);
        $ip = (string) $request->ip();

        return Inertia::render('Welcome', [
            'plans' => $this->summary->plans(),
            'founder_until' => $this->summary->founderUntil(),
            'currency_zones' => PriceCurrency::zones(),
            'discount_saved' => $code !== null,
            // Fördröjd: sidan väntar aldrig på Paddle.
            ...($code === null ? [] : ['discount' => Inertia::defer(fn (): array => $this->discount->handle($code, $ip), rescue: true)]),
        ])->withViewData(['meta' => [
            'title' => (string) __('ui.landing.meta.title'),
            'description' => (string) __('ui.landing.meta.description'),
            'canonical' => route($route),
            'alternates' => $this->language->alternates('welcome'),
            'image' => asset('images/landing/share.png'),
            'image_alt' => (string) __('ui.landing.meta.image_alt'),
        ]]);
    }
}
