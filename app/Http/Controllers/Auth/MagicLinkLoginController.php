<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Security\NotifyNewSignIn;
use App\Actions\Security\RecordSecurityEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ConsumeMagicLinkRequest;
use App\Models\Account;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Auth\ConsumeMagicLinkCodeRequest;
use App\Support\Auth\LoginRateLimiter;
use App\Support\Auth\MagicLinkExpiredException;
use App\Support\Auth\MagicLinkInvalidException;
use App\Support\Auth\PendingMagicLinkLogin;
use App\Support\Auth\TotpInvalidException;
use App\Support\Auth\TotpRequiredException;
use App\Support\Auth\TwoFactorChallenge;
use App\Support\Security\DeviceCookie;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Webbens "lös in en magic link" — länken i mejlet pekar hit
 * (App\Support\Auth\MagicLinkBroker::url()), se issue #18 § Att se upp med.
 *
 * Ett ogiltigt eller utgånget token ger 403, ingen krasch — samma
 * mönster som App\Http\Controllers\Auth\VerifyEmailController vid en
 * manipulerad signerad länk (se tests/Feature/Auth/EpostverifieringTest.php).
 * Webben skiljer inte på ogiltigt/utgånget i svaret — den distinktionen
 * (`auth.magic_link_invalid` / `auth.magic_link_expired`) hör till
 * API-höljet, se AGENTS.md § Felformat i API:et och den API-motsvarande
 * kontrollern.
 *
 * **Issue 80 · "En magic link går förbi bekräftad tvåfaktor": två steg.**
 * Har kontot en bekräftad tvåfaktor (App\Support\Auth\TwoFactorChallenge)
 * loggar knapptryckningen INTE in någon. `consume()` körs som förut — token
 * är förbrukad efter tryckningen — men i stället för `Auth::login()` läggs ett
 * väntetillstånd i sessionen (App\Support\Auth\PendingMagicLinkLogin) och
 * Auth/MagicLinkCode renderas, som frågar efter koden. Först `store()` nedan
 * loggar in, och först där regenereras sessionen.
 *
 * Varför två requester och inte en: en webbläsare kan inte skicka koden i
 * samma request som klicket. Varför länken förbrukas redan i steg ett, och
 * inte sparas till steg två är klart: en länk som överlever ett halvfärdigt
 * försök är en länk som ligger kvar och är giltig (issue 80 § Beslut 2).
 * Avbryter användaren får hon be om en ny.
 *
 * Kontot UTAN bekräftad tvåfaktor loggar in i exakt samma antal steg som
 * förut — ett — se `confirm()` nedan.
 *
 * **Issue 1054 · GET förbrukar inte.** Mejlsystem som förhandsgranskar länkar
 * (Outlook Safe Links, spamfilter) öppnar länken före användaren; förbrukade
 * GET tokenet fick hon 403 när hon själv klickade. Länken visar därför en
 * sida med en knapp (`show()`), och tokenet förbrukas först av POST
 * (`confirm()`). `throttle:login` sitter på `confirm`, eftersom det är den
 * som kan gissas mot.
 */
class MagicLinkLoginController extends Controller
{
    /**
     * GET /login/magic-link/consume — mejllänken. Visar bara en sida med en
     * knapp. Den läser inte databasen och skriver ingenting: varken
     * MagicLinkBroker::resolve() eller consume() anropas, så ett svar på
     * en giltig länk skiljer sig inte från ett svar på en påhittad.
     */
    public function show(ConsumeMagicLinkRequest $request): Response
    {
        return Inertia::render('Auth/MagicLinkConfirm', [
            'email' => $request->email(),
            'token' => $request->token(),
        ]);
    }

    /**
     * POST /login/magic-link/confirm — knapptryckningen. Förbrukar länken och
     * loggar in direkt när kontot inte har någon bekräftad tvåfaktor; annars
     * läggs väntetillståndet och användaren omdirigeras till kodsidan.
     */
    public function confirm(ConsumeMagicLinkRequest $request, RecordSecurityEvent $recordSecurityEvent, NotifyNewSignIn $notifyNewSignIn, DeviceCookie $deviceCookie): RedirectResponse
    {
        try {
            $user = $request->consume();
        } catch (MagicLinkInvalidException|MagicLinkExpiredException) {
            abort(403);
        }

        // Issue 586 · [[ADR-0112 Konto efter dödsfall]] § 9: spärren måste slå
        // till FÖRE tvåfaktorsteget. Låg den bara i completeLogin() hade en
        // användare med bekräftad tvåfaktor fått kodsidan, och där syns bara
        // `code`-fel — `auth.account_closed` hade tystnat på vägen. Länken är
        // redan förbrukad här, den får inte ligga kvar och gälla.
        if (Account::hasConfirmedDeceased($user)) {
            throw ValidationException::withMessages([
                'email' => __('auth.account_closed'),
            ]);
        }

        if (! TwoFactorChallenge::isRequired($user)) {
            return $this->completeLogin($request, $user, $recordSecurityEvent, $notifyNewSignIn, $deviceCookie);
        }

        // Ett giltigt token är ett lyckat steg ett: begränsaren töms som vid ett
        // lyckat lösenord, så att bekräftelsen inte äter av de fem kodförsöken.
        // Misslyckade confirm-försök (ogiltigt token) räknas kvar.
        LoginRateLimiter::clear($request, $user->email);

        PendingMagicLinkLogin::start($request, $user);

        // Ett POST-svar är en omdirigering, aldrig en renderad sida.
        return redirect()->route('magic-link.code');
    }

    /**
     * GET /login/magic-link/code — kodsidan. Inga props: kontot försöket
     * gäller bor i väntetillståndet i sessionen, och steg två skickar bara
     * sin kod — `email` sätts på requesten av
     * App\Support\Auth\BindsMagicLinkCodeThrottleToPendingLogin, för
     * takgränsens räkning och inget annat. Saknas väntetillstånd skickas
     * användaren till inloggningen.
     */
    public function code(Request $request): Response|RedirectResponse
    {
        if (! PendingMagicLinkLogin::user($request) instanceof User) {
            return redirect()->route('login.create');
        }

        return Inertia::render('Auth/MagicLinkCode');
    }

    /**
     * POST /login/magic-link/consume — steg två: engångskoden, eller en
     * återställningskod, för det konto som väntar i sessionen.
     *
     * Vilket konto försöket gäller kommer ur App\Support\Auth\PendingMagicLinkLogin,
     * aldrig ur requesten — se den klassens docblock. Saknas ett giltigt
     * väntetillstånd (aldrig startat, eller utgånget) blir svaret 403, samma
     * svar som en manipulerad länk ger i steg ett.
     *
     * TotpRequiredException och TotpInvalidException binds till fältet
     * `code` som vanliga valideringsfel, precis som i
     * App\Http\Controllers\Auth\AuthenticatedSessionController. AGENTS.md
     * § Felformat i API:et gäller `/api`, inte webben, så det maskinläsbara
     * höljet används inte här.
     *
     * Requesten bär bara `code`; vilket konto takgränsen räknar mot sätts på
     * den av App\Support\Auth\BindsMagicLinkCodeThrottleToPendingLogin innan
     * den här metoden körs, se det middlewarets docblock.
     */
    public function store(ConsumeMagicLinkCodeRequest $request, RecordSecurityEvent $recordSecurityEvent, NotifyNewSignIn $notifyNewSignIn, DeviceCookie $deviceCookie): RedirectResponse
    {
        $user = PendingMagicLinkLogin::user($request);

        if (! $user instanceof User) {
            abort(403);
        }

        try {
            TwoFactorChallenge::verify($user, $request->code());
        } catch (TotpRequiredException) {
            throw ValidationException::withMessages([
                'code' => __('auth.totp_required'),
            ]);
        } catch (TotpInvalidException) {
            throw ValidationException::withMessages([
                'code' => __('auth.totp_invalid'),
            ]);
        }

        // Ett använt väntetillstånd får inte gå att spela upp igen, se
        // App\Support\Auth\PendingMagicLinkLogin::clear().
        PendingMagicLinkLogin::clear($request);

        return $this->completeLogin($request, $user, $recordSecurityEvent, $notifyNewSignIn, $deviceCookie);
    }

    /**
     * Den gemensamma avslutningen: sessionen regenereras HÄR och ingen
     * annanstans — aldrig vid klicket, se issue 80 § Beslut 2 och "Klart
     * när". Begränsaren töms som vid en lyckad lösenordsinloggning, se
     * App\Support\Auth\LoginRateLimiter.
     *
     * Sedan issue 113 skrivs `auth.magic_link` här, och därmed EN rad per
     * inlöst länk oavsett om kontot har tvåfaktor: ett konto utan bekräftad
     * tvåfaktor kommer hit i steg ett, ett med i steg två. Raden skrivs när
     * inloggningen fullbordas — en länk som öppnas men aldrig leder in
     * loggar ingenting, och länken är förbrukad ändå (issue 80 § Beslut 2).
     */
    private function completeLogin(
        ConsumeMagicLinkRequest|ConsumeMagicLinkCodeRequest $request,
        User $user,
        RecordSecurityEvent $recordSecurityEvent,
        NotifyNewSignIn $notifyNewSignIn,
        DeviceCookie $deviceCookie,
    ): RedirectResponse {
        // Issue 586 · [[ADR-0112 Konto efter dödsfall]] § 9: ett bekräftat
        // dödsfall nekar inloggning även när länken är riktig. Första spärren
        // står i confirm(), före tvåfaktorsteget; den här tar det fall där ett
        // väntetillstånd redan fanns när kontot låstes. Länken är redan
        // förbrukad — den får inte ligga kvar och gälla.
        if (Account::hasConfirmedDeceased($user)) {
            throw ValidationException::withMessages([
                'email' => __('auth.account_closed'),
            ]);
        }

        LoginRateLimiter::clear($request, $user->email);

        Auth::guard('web')->login($user, $request->boolean('remember'));

        $deviceValue = $deviceCookie->ensure($request);

        $signIn = $recordSecurityEvent->handle(
            action: SecurityLog::ACTION_MAGIC_LINK,
            user: $user,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            deviceKey: DeviceCookie::key($deviceValue),
        );

        $notifyNewSignIn->handle($user, $signIn, NotifyNewSignIn::METHOD_MAGIC_LINK);

        $request->session()->regenerate();

        // Issue 53a § Beslut 2: samma mål som lösenordsinloggningen.
        return redirect()->intended(route('dashboard'));
    }
}
