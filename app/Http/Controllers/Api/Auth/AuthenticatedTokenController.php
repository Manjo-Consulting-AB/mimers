<?php

namespace App\Http\Controllers\Api\Auth;

use App\Actions\Security\NotifyNewSignIn;
use App\Actions\Security\RecordSecurityEvent;
use App\Exceptions\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Account;
use App\Models\SecurityLog;
use App\Support\Auth\LoginRateLimiter;
use App\Support\Auth\TotpInvalidException;
use App\Support\Auth\TotpRequiredException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * API:ets inloggning/utloggning — personal access tokens via Sanctum, se
 * issue 4 och [[ADR-0011 Autentisering]]. Delar LoginRequest med webbens
 * sessionsinloggning, se App\Http\Controllers\Auth\AuthenticatedSessionController
 * — samma ogiltiga indata avvisas likadant på båda ytorna, se
 * tests/Feature/Auth/DeladValideringTest.php.
 *
 * Issue 6b · TOTP vid inloggning, § Beslut som redan är fattade punkt 5:
 * `auth.totp_required` (kod saknas) och `auth.totp_invalid` (fel kod
 * eller en redan förbrukad tidslucka) är egna, toppnivåkodade
 * felkategorier — precis som `auth.invalid_credentials` nedan, och av
 * samma skäl: LoginRequest::authenticate() kastar egna undantag
 * (App\Support\Auth\TotpRequiredException, TotpInvalidException) i
 * stället för ValidationException just för att de INTE ska falla igenom
 * till bootstrap/app.php:s generella `validation.failed`-mappning.
 */
class AuthenticatedTokenController extends Controller
{
    public function store(LoginRequest $request, RecordSecurityEvent $recordSecurityEvent, NotifyNewSignIn $notifyNewSignIn): JsonResponse
    {
        // LoginRequest::authenticate() kastar ValidationException::withMessages(['email' => ...])
        // — Laravels egen konvention för ett fält-knutet formulärfel, som
        // webbens kontroller (App\Http\Controllers\Auth\AuthenticatedSessionController)
        // låter bubbla upp oförändrad. På /api är fel inloggningsuppgifter
        // inte ett fältvalideringsfel utan en egen, toppnivåkodad
        // felkategori — se issue 7 § Beslut som redan är fattade punkt 2:
        // `{ "error": { "code": "auth.invalid_credentials", "data": {} } }`.
        // Fångas bara här, runt just det här anropet — LoginRequests egen
        // fältvalidering (saknad e-post, ogiltigt format) har redan körts
        // och godkänts innan kontrollermetoden ens nås, och ger fortsatt
        // `validation.failed` via den generella mappningen i bootstrap/app.php.
        try {
            $user = $request->authenticate();
        } catch (ValidationException) {
            throw ApiException::make('auth.invalid_credentials');
        } catch (TotpRequiredException) {
            throw ApiException::make('auth.totp_required');
        } catch (TotpInvalidException) {
            throw ApiException::make('auth.totp_invalid');
        }

        // Issue 586 · [[ADR-0112 Konto efter dödsfall]] § 9: ett bekräftat
        // dödsfall låser kontot. Koden är egen — uppgifterna kan vara
        // riktiga — och skiljer sig från `auth.invalid_credentials`.
        if (Account::hasConfirmedDeceased($user)) {
            throw ApiException::make('auth.account_closed', [], 403);
        }

        // Uppföljning till issue 7: en lyckad inloggning rensar
        // begränsaren (e-post och IP), annars äter användarens egna
        // lyckade inloggningar av samma budget som ska stoppa
        // gissningsförsök — se App\Support\Auth\LoginRateLimiter.
        LoginRateLimiter::clear($request, $request->string('email')->toString());

        $token = $user->createToken('api')->plainTextToken;

        // Issue 113: samma rad som webbens inloggning — samma handling, samma
        // namn. Tokenet självt finns inte i raden, bara användaren och
        // pseudonymen för IP-adressen.
        $signIn = $recordSecurityEvent->handle(
            action: SecurityLog::ACTION_LOGIN,
            user: $user,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        $notifyNewSignIn->handle($user, $signIn, NotifyNewSignIn::METHOD_API_TOKEN);

        return response()->json(['token' => $token]);
    }

    public function destroy(Request $request): Response
    {
        // Rutten kräver auth:sanctum (routes/api.php), så $request->user()
        // är alltid autentiserad och currentAccessToken() alltid den
        // token som användes för det här anropet — ingen annan.
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }
}
