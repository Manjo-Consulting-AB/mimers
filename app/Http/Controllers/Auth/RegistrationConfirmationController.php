<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\ConfirmsRegistration;
use App\Actions\Auth\InvalidPendingRegistrationException;
use App\Actions\Auth\IssuedCode;
use App\Actions\Auth\StartsRegistration;
use App\Actions\Security\RecordSecurityEvent;
use App\Http\Controllers\Controller;
use App\Http\Controllers\InvitationResponseController;
use App\Models\PendingRegistration;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\DiscountCode;
use App\Support\Security\DeviceCookie;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Bekräftelsen av en webbregistrering, se [[ADR-0137 Vägen in]] § 2 och 3.
 * Raden ligger i `pending_registration`; sessionen pekar på sin egen rad under
 * `PendingRegistration::SESSION_KEY`. Koden prövar bara sessionens rad, tokenet
 * i mejlets länk fungerar i vilken webbläsare som helst.
 *
 * GET på länken läser inget utom sessionens egen rad och skriver ingenting:
 * mejlfilter öppnar länkar. Bekräftelsen sker först med POST.
 */
class RegistrationConfirmationController extends Controller
{
    public function __construct(
        private readonly ConfirmsRegistration $confirms,
        private readonly StartsRegistration $starts,
    ) {}

    /**
     * GET /register/confirm — sidan som ber om mejlet. Saknas sessionens rad
     * eller har den gått ut skickas besökaren till /register.
     */
    public function show(Request $request): Response|RedirectResponse
    {
        $row = $this->sessionRow($request);

        if ($row === null) {
            return redirect()->route('register.create');
        }

        return Inertia::render('Auth/ConfirmRegistration', [
            'email' => $row->email,
            'resent' => (bool) $request->session()->get('registration_resent', false),
        ]);
    }

    /**
     * POST /register/confirm — koden. Prövar bara sessionens rad.
     */
    public function code(Request $request): RedirectResponse
    {
        $row = $this->sessionRow($request);

        if ($row === null) {
            return redirect()->route('register.create');
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        $code = preg_replace('/\s+/', '', $data['code']) ?? '';

        if ($row->codeIsLocked()) {
            throw ValidationException::withMessages(['code' => __('ui.auth.confirm.code_locked')]);
        }

        // Hash::check körs alltid, så att en rad för en befintlig adress tar
        // lika lång tid som en annan.
        $matches = Hash::check($code, $row->code_hash);
        $accountExists = User::query()->where('email', $row->email)->exists();

        if (! $matches || $accountExists) {
            // Atomärt: två samtidiga felförsök räknas båda.
            PendingRegistration::query()->whereKey($row->id)->increment('attempts');
            $locked = $row->fresh()?->codeIsLocked() ?? true;

            throw ValidationException::withMessages([
                'code' => $locked ? __('ui.auth.confirm.code_locked') : __('ui.auth.confirm.code_wrong'),
            ]);
        }

        try {
            return $this->confirm($request, $row->id);
        } catch (InvalidPendingRegistrationException) {
            return redirect()->route('register.create');
        } catch (ValidationException) {
            // Prövningen i AdmitRegistration nekade vid bekräftelsen.
            throw ValidationException::withMessages(['code' => __('ui.auth.confirm.invalid_heading')]);
        }
    }

    /**
     * GET /register/confirm/{token} — knappens sida. Ingen databasläsning utom
     * sessionens egen rad, ingen skrivning. `sameBrowser` är sann när tokenet
     * hör till sessionens rad; då bekräftar sidan av sig själv. `?lang=sv`
     * väljer svenska, se App\Support\PublicLanguage.
     */
    public function link(Request $request, string $token): SymfonyResponse
    {
        $row = $this->sessionRow($request);
        $sameBrowser = $row !== null && hash_equals($row->token_hash, hash('sha256', $token));

        $response = Inertia::render('Auth/ConfirmRegistrationLink', [
            'token' => $token,
            'sameBrowser' => $sameBrowser,
            'invalid' => false,
        ])->toResponse($request);

        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    /**
     * POST /register/confirm/{token} — bekräftar med tokenet.
     */
    public function confirmLink(Request $request, string $token): SymfonyResponse
    {
        $row = PendingRegistration::query()->where('token_hash', hash('sha256', $token))->first();

        if ($row === null) {
            return $this->invalidPage($request);
        }

        try {
            return $this->confirm($request, $row->id);
        } catch (InvalidPendingRegistrationException) {
            return $this->invalidPage($request);
        } catch (ValidationException) {
            // Prövningen i AdmitRegistration nekade: felet står på länksidan.
            return redirect()->route('register.confirm.link', $token)
                ->withErrors(['token' => __('ui.auth.confirm.invalid_heading')]);
        }
    }

    /**
     * POST /register/confirm/resend — nytt token och ny kod. Svaret är detsamma
     * oavsett om adressen har ett konto.
     */
    public function resend(Request $request): RedirectResponse
    {
        $row = $this->sessionRow($request);

        if ($row === null) {
            return redirect()->route('register.create');
        }

        if ($row->sent_count >= PendingRegistration::MAX_SENT) {
            throw ValidationException::withMessages(['resend' => __('ui.auth.confirm.no_more')]);
        }

        if ($row->last_sent_at->diffInSeconds(now(), true) < PendingRegistration::RESEND_SECONDS) {
            throw ValidationException::withMessages(['resend' => __('ui.auth.confirm.wait')]);
        }

        $token = Str::random(64);
        $code = IssuedCode::make();

        $row->forceFill([
            'token_hash' => hash('sha256', $token),
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'sent_count' => $row->sent_count + 1,
            'last_sent_at' => now(),
        ])->save();

        $this->starts->send($row, $token, $code);

        return redirect()->route('register.confirm')->with('registration_resent', true);
    }

    /**
     * Bekräftar raden, loggar in och väljer vart man kommer.
     *
     * @throws InvalidPendingRegistrationException
     * @throws ValidationException
     */
    private function confirm(Request $request, int $pendingId): RedirectResponse
    {
        $result = $this->confirms->handle($pendingId);
        $user = $result['user'];

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->forget(PendingRegistration::SESSION_KEY);
        DiscountCode::forget($request);

        $deviceValue = app(DeviceCookie::class)->ensure($request);

        app(RecordSecurityEvent::class)->handle(
            action: SecurityLog::ACTION_LOGIN,
            user: $user,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            deviceKey: DeviceCookie::key($deviceValue),
        );

        if ($result['invitation_token'] !== null && $result['invitation_token'] !== '') {
            $request->session()->put(InvitationResponseController::SESSION_KEY, $result['invitation_token']);

            return redirect()->route('invitations.show');
        }

        // En sparad adress går före (ADR-0137 § 4); annars är första containern nästa steg.
        return redirect()->intended(route('start'));
    }

    private function invalidPage(Request $request): SymfonyResponse
    {
        $response = Inertia::render('Auth/ConfirmRegistrationLink', [
            'token' => '',
            'sameBrowser' => false,
            'invalid' => true,
        ])->toResponse($request);

        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    private function sessionRow(Request $request): ?PendingRegistration
    {
        $id = $request->session()->get(PendingRegistration::SESSION_KEY);

        if (! is_int($id)) {
            return null;
        }

        $row = PendingRegistration::query()->find($id);

        return $row === null || $row->isExpired() ? null : $row;
    }
}
