<?php

namespace App\Http\Controllers;

use App\Support\Plan\PlanSummary;
use App\Support\Plan\PriceCurrency;
use App\Support\PublicLanguage;
use Illuminate\Http\RedirectResponse;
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
 */
class WelcomeController extends Controller
{
    public function __construct(
        private readonly PlanSummary $summary,
        private readonly PublicLanguage $language,
    ) {}

    public function index(): Response|RedirectResponse
    {
        if (auth()->check()) {
            return redirect()->route('dashboard');
        }

        if (! config('pricing.landing_enabled')) {
            return redirect()->route('login');
        }

        return $this->page('welcome');
    }

    public function swedish(): Response|RedirectResponse
    {
        abort_unless($this->language->swedishEnabled(), 404);

        if (auth()->check()) {
            return redirect()->route('dashboard');
        }

        return $this->page('welcome.sv');
    }

    private function page(string $route): Response
    {
        return Inertia::render('Welcome', [
            'plans' => $this->summary->plans(),
            'founder_until' => $this->summary->founderUntil(),
            'currency_zones' => PriceCurrency::zones(),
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
