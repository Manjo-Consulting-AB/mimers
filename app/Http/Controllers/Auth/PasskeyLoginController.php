<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\Passkey\BeginPasskeyLogin;
use App\Actions\Auth\Passkey\FinishPasskeyLogin;
use App\Actions\Auth\Passkey\PasskeyLoginFailed;
use App\Actions\Security\NotifyNewSignIn;
use App\Actions\Security\RecordSecurityEvent;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\SecurityLog;
use App\Support\Api\ApiError;
use App\Support\Auth\LoginRateLimiter;
use App\Support\Security\DeviceCookie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Inloggning med passkey (issue 550 · [[ADR-0105 Passkeys]] § 2). Bara webben.
 * Svaren är JSON, för `navigator.credentials` kan inte följa en omdirigering;
 * klienten navigerar själv till `redirect` vid lyckad inloggning.
 *
 * **Ingen TOTP-kod.** Passkeyn är redan två faktorer (innehav och
 * verifiering), så koden som lösenordsvägen kräver hoppas över.
 *
 * **Takgränsen är lösenordsinloggningens IP-budget** — samma nyckel som
 * `throttle:login` räknar mot (App\Support\Auth\LoginRateLimiter), så att en
 * angripare inte får en andra budget genom att byta väg. E-postnyckeln
 * används inte: svaret bär ingen adress, och en tom nyckel hade delat en
 * budget på fem i minuten mellan alla.
 *
 * **Ett enda fel**, `auth.passkey_failed`, oavsett orsak.
 */
class PasskeyLoginController extends Controller
{
    /** Sättet i säkerhetsloggen, sessionsmarkeringen och mejlet. */
    public const METHOD = 'passkey';

    /** Samma tak som IP-gränsen i App\Providers\AppServiceProvider::configureLoginRateLimiting(). */
    private const MAX_ATTEMPTS_PER_MINUTE = 10;

    public function options(Request $request, BeginPasskeyLogin $action): JsonResponse
    {
        return response()->json($action->handle($request->session()));
    }

    public function store(
        Request $request,
        FinishPasskeyLogin $action,
        RecordSecurityEvent $recordSecurityEvent,
        NotifyNewSignIn $notifyNewSignIn,
        DeviceCookie $deviceCookie,
    ): JsonResponse {
        $limiterKey = md5(LoginRateLimiter::NAME.LoginRateLimiter::ipKey($request));

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_ATTEMPTS_PER_MINUTE)) {
            return response()->json(
                ['message' => __('auth.passkey_failed')],
                429,
                ['Retry-After' => RateLimiter::availableIn($limiterKey)],
            );
        }

        RateLimiter::hit($limiterKey, 60);

        try {
            $credential = $request->input('credential');

            if (! is_array($credential)) {
                throw new PasskeyLoginFailed(null);
            }

            $user = $action->handle(
                $request->session(),
                json_encode($credential, JSON_THROW_ON_ERROR),
            );
        } catch (PasskeyLoginFailed $failure) {
            // Användaren när nyckeln var känd, annars ingen — samma regel som
            // vid ett felaktigt lösenord (App\Http\Requests\Auth\LoginRequest).
            $recordSecurityEvent->handle(
                action: SecurityLog::ACTION_LOGIN_FAILED,
                user: $failure->user,
                ip: $request->ip(),
                userAgent: $request->userAgent(),
                meta: ['method' => self::METHOD],
            );

            return response()->json(['message' => __('auth.passkey_failed')], 422);
        }

        // Issue 586 · [[ADR-0112 Konto efter dödsfall]] § 9: en passkey kan
        // vara giltig och kontot ändå låst. Svaret är JSON eftersom
        // `navigator.credentials` inte kan följa en omdirigering, och koden
        // är den egna `auth.account_closed` — inte `auth.passkey_failed`,
        // som hade påstått att nyckeln var fel. `message` läggs ovanpå
        // höljet: usePasskey.js läser bara `data.message`, och annars hade
        // användaren bara sett den allmänna `auth.passkey_failed`.
        if (Account::hasConfirmedDeceased($user)) {
            $svar = ApiError::response('auth.account_closed', [], 403);

            /** @var array<string, mixed> $kropp */
            $kropp = $svar->getData(true);
            $kropp['message'] = __('auth.account_closed');

            return $svar->setData($kropp);
        }

        // Den lyckade inloggningens eget försök ges tillbaka, som i
        // LoginRateLimiter::clear().
        RateLimiter::decrement($limiterKey);

        Auth::guard('web')->login($user, $request->boolean('remember'));

        $deviceValue = $deviceCookie->ensure($request);

        $signIn = $recordSecurityEvent->handle(
            action: SecurityLog::ACTION_LOGIN,
            user: $user,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            meta: ['method' => self::METHOD],
            deviceKey: DeviceCookie::key($deviceValue),
        );

        $notifyNewSignIn->handle($user, $signIn, self::METHOD);

        $request->session()->regenerate();

        // Issue 551 läser markeringen: en passkey-session uppfyller
        // tvåfaktorkravet (ADR-0105 § 3).
        $request->session()->put('auth.method', self::METHOD);

        return response()->json(['redirect' => redirect()->intended(route('dashboard'))->getTargetUrl()]);
    }
}
