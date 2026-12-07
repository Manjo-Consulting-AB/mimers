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
 * **Knapparna före Paddle** (§ 6): Free går till registreringen, Pro och Pro+
 * till samma registrering med planen som parameter. Kontot startar som Free,
 * och registreringen ignorerar parametern än; Paddle-milstolpen tar vid.
 *
 * **De juridiska länkarna** (§ 7) skickas som relativa adresser ur ruttnamnen,
 * så att vyn inte bär en egen avskrift av dem.
 */
class PricingController extends Controller
{
    public function index(PlanSummary $summary): Response
    {
        $plans = array_map(
            static fn (array $plan): array => [
                ...$plan,
                'register_url' => $plan['code'] === 'free'
                    ? route('register', absolute: false)
                    : route('register', ['plan' => $plan['code']], absolute: false),
            ],
            $summary->plans(),
        );

        return Inertia::render('Pricing', [
            'plans' => $plans,
            'links' => [
                'terms' => route('info.terms', absolute: false),
                'refund' => route('info.refund-policy', absolute: false),
                'privacy' => route('info.privacy', absolute: false),
            ],
        ]);
    }
}
