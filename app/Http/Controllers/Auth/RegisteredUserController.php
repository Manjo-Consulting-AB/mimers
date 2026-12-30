<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\StartsRegistration;
use App\Actions\Billing\ReadPublicDiscount;
use App\Http\Controllers\Controller;
use App\Http\Controllers\InvitationResponseController;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\PendingRegistration;
use App\Support\DiscountCode;
use App\Support\Plan\PriceCurrency;
use App\Support\PublicLanguage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Webbens registrering — sessionsguard med CSRF, se issue 4 och
 * [[ADR-0011 Autentisering]]. Delar RegisterRequest och
 * CreatesUserWithPersonalAccount med API:ets motsvarighet, se
 * App\Http\Controllers\Api\Auth\RegisteredUserController.
 *
 * Issue 263 (#789) · den stängda registreringen. Vilka som släpps in
 * avgörs av App\Actions\Auth\AdmitRegistration — samma action som API:et
 * använder (#790) — och koden löses in med App\Actions\Voucher\
 * RedeemVoucher. Se [[ADR-0055 Inbjudningskoder och stängd registrering]]
 * § 2, § 3 och § 8.
 */
class RegisteredUserController extends Controller
{
    public function __construct(
        private readonly StartsRegistration $starts,
        private readonly PublicLanguage $language,
        private readonly ReadPublicDiscount $discount,
    ) {}

    /**
     * GET /register — registreringsformuläret, se issue 53a § Beslut 8.
     *
     * Fälten är `name`, `email`, `voucher_code` och `password`, och inget
     * femte: RegisterRequest har ingen `password_confirmation`. Ett
     * bekräftelsefält i vyn skulle se ut att göra något utan att göra
     * något — vill någon ha ett är det en ändring i den delade
     * FormRequesten, alltså en fråga i PR:en och inte ett beslut i en vy.
     *
     * Lösenordskravet visas som text ur `lang/` och räknas inte ut i
     * JavaScript: `Password::defaults()` kan ändras utan att vyn får veta
     * det, och två formuleringar av samma regel glider isär.
     *
     * `registration` (issue 263 § Beslut 2) bär läget och om sessionen
     * redan har en utestående inbjudan. Vyn formulerar sig olika i de tre
     * fallen — kod krävs, kod frivillig, ingen kod behövs — och får därför
     * veta vilket som gäller i stället för att gissa ur ett tomt fält.
     * Proppen är ett råd till vyn, inte en grind: grinden är
     * AdmitRegistration i store() nedan, som prövar samma sak en gång till.
     */
    public function create(Request $request): Response
    {
        DiscountCode::remember($request);

        $code = DiscountCode::forGuest($request);
        $ip = (string) $request->ip();

        return Inertia::render('Auth/Register', [
            'registration' => [
                'mode' => config('konton.registration'),
                'invitation' => $this->hasPendingInvitation($request),
            ],
            // «Change address» leder hit: namnet och adressen står kvar ur
            // sessionens rad. Lösenordet skrivs om.
            'prefill' => $this->prefill($request),
            'discount_saved' => $code !== null,
            // Fördröjd: sidan väntar aldrig på Paddle. Zonerna behövs bara
            // för att välja valuta på raden.
            ...($code === null ? [] : [
                'currency_zones' => PriceCurrency::zones(),
                'discount' => Inertia::defer(fn (): array => $this->discount->handle($code, $ip), rescue: true),
            ]),
        ]);
    }

    /**
     * Registreringen skapar ingen användare (ADR-0137 § 2): en rad väntar på
     * att adressen bekräftas, och svaret är detsamma för en ny och en redan
     * registrerad adress (§ 3). Flödet står i App\Actions\Auth\StartsRegistration.
     * Inbjudningstokenet läses ur sessionen och lämnas kvar där. Radens id
     * läggs i sessionen; en ny registrering ersätter den gamla raden.
     * Språket tas ur `PublicLanguage`, aldrig ur formuläret.
     */
    public function store(RegisterRequest $request): RedirectResponse
    {
        $voucherCode = $request->input('voucher_code');
        $invitationToken = $request->session()->get(InvitationResponseController::SESSION_KEY);
        $previous = $request->session()->get(PendingRegistration::SESSION_KEY);

        $pending = $this->starts->handle(
            $request->string('name')->toString(),
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            is_string($voucherCode) ? $voucherCode : null,
            is_string($invitationToken) ? $invitationToken : null,
            $request->ip(),
            is_int($previous) ? $previous : null,
            $this->language->forGuest($request) === 'sv' ? 'sv_SE' : null,
            DiscountCode::saved($request),
        );

        $request->session()->put(PendingRegistration::SESSION_KEY, $pending->id);

        return redirect()->route('register.confirm');
    }

    /**
     * @return array{name: string, email: string}|null
     */
    private function prefill(Request $request): ?array
    {
        $id = $request->session()->get(PendingRegistration::SESSION_KEY);
        $row = is_int($id) ? PendingRegistration::query()->find($id) : null;

        if ($row === null || $row->isExpired()) {
            return null;
        }

        return ['name' => $row->name, 'email' => $row->email];
    }

    /**
     * Bär sessionen ett utestående inbjudningstoken? Samma läsning som
     * InvitationResponseController::show() gör — samma nyckel, samma
     * tomma-sträng-kontroll — så sidan och inlämningen aldrig svarar olika
     * på samma session.
     *
     * Här prövas bara att ett token FINNS, inte att inbjudan är giltig:
     * det senare kräver ett uppslag mot databasen och görs i
     * AdmitRegistration. Vyn behöver bara veta om den ska be om en kod.
     */
    private function hasPendingInvitation(Request $request): bool
    {
        $token = $request->session()->get(InvitationResponseController::SESSION_KEY);

        return is_string($token) && $token !== '';
    }
}
