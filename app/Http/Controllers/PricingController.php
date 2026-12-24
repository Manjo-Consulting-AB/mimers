<?php

namespace App\Http\Controllers;

use App\Support\Plan\PlanSummary;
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
 * **Flaggan** (§ 11, M132 · issue #2179): utan `pricing.landing_enabled` svarar
 * sidan 404 för gäst och inloggad. Startsidan och prissidan har samma flagga,
 * eftersom den ena länkar till den andra.
 */
class PricingController extends Controller
{
    public function index(PlanSummary $summary): Response
    {
        abort_unless(config('pricing.landing_enabled'), 404);

        $plans = array_map(
            static fn (array $plan): array => [
                ...$plan,
                'register_url' => route('register', absolute: false),
            ],
            $summary->plans(),
        );

        return Inertia::render('Pricing', [
            'plans' => $plans,
            'founder_until' => $summary->founderUntil(),
            'links' => [
                'terms' => route('info.terms', absolute: false),
                'refund' => route('info.refund-policy', absolute: false),
                'privacy' => route('info.privacy', absolute: false),
            ],
        ]);
    }
}
