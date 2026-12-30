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
 * Prissidan, `/pricing` — M131 · issue #2134, [[ADR-0119 Startsidan och
 * prissidan]] § 2–8.
 *
 * **Tunn** ([[ADR-0024 Tunna controllers och actions]]): planinformationen
 * byggs av `App\Support\Plan\PlanSummary` — samma klass som startsidan
 * använder — och controllern lägger bara på knapparnas mål. Ingen siffra och
 * ingen gräns räknas här.
 *
 * **Knapparna före Paddle** (§ 6): Alla tre går till `/register`, utan `?plan=`:
 * kontot startar som Free och köpet sker i Inställningar → Plan
 * ([[ADR-0139 Betalningen genom Paddle]]).
 *
 * **De juridiska länkarna** (§ 7) skickas som relativa adresser ur ruttnamnen,
 * så att vyn inte bär en egen avskrift av dem.
 *
 * **`/sv/pricing`** ([[ADR-0133 Svenska som andra språk]] § Tillägg
 * 2026-12-26) är samma sida med samma propar. En inloggad skickas till
 * `/pricing`, som följer profilens språk.
 *
 * **Flaggan** (§ 11, M132 · issue #2179): utan `pricing.landing_enabled` svarar
 * sidan 404 för gäst och inloggad. Startsidan och prissidan har samma flagga,
 * eftersom den ena länkar till den andra.
 */
class PricingController extends Controller
{
    public function __construct(
        private readonly PlanSummary $summary,
        private readonly PublicLanguage $language,
        private readonly ReadPublicDiscount $discount,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless(config('pricing.landing_enabled'), 404);

        DiscountCode::remember($request);

        return $this->page($request, 'pricing');
    }

    public function swedish(Request $request): Response|RedirectResponse
    {
        abort_unless($this->language->swedishEnabled(), 404);

        if (auth()->check()) {
            return redirect()->route('pricing');
        }

        DiscountCode::remember($request);

        return $this->page($request, 'pricing.sv');
    }

    private function page(Request $request, string $route): Response
    {
        $plans = array_map(
            static fn (array $plan): array => [
                ...$plan,
                'register_url' => route('register', absolute: false),
            ],
            $this->summary->plans(),
        );

        $code = DiscountCode::forGuest($request);
        $ip = (string) $request->ip();

        return Inertia::render('Pricing', [
            'plans' => $plans,
            'founder_until' => $this->summary->founderUntil(),
            'currency_zones' => PriceCurrency::zones(),
            'discount_saved' => $code !== null,
            // Fördröjd: sidan väntar aldrig på Paddle.
            ...($code === null ? [] : ['discount' => Inertia::defer(fn (): array => $this->discount->handle($code, $ip), rescue: true)]),
            'links' => [
                'terms' => route('info.terms', absolute: false),
                'refund' => route('info.refund-policy', absolute: false),
                'privacy' => route('info.privacy', absolute: false),
            ],
        ])->withViewData(['meta' => [
            'title' => (string) __('ui.pricing.title'),
            'description' => (string) __('ui.pricing.intro'),
            'canonical' => route($route),
            'alternates' => $this->language->alternates('pricing'),
        ]]);
    }
}
