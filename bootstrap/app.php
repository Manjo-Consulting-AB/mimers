<?php

use App\Actions\Container\DescribeMissingContainer;
use App\Actions\Item\DescribeMissingItem;
use App\Http\Middleware\CountRouteView;
use App\Http\Middleware\EnsureAccountNotClosed;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogSlowRequests;
use App\Http\Middleware\RestrictFileOriginToDelivery;
use App\Http\Middleware\ScrubSentryEvent;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetSecurityHeaders;
use App\Http\Middleware\ThrottleWrites;
use App\Http\Middleware\UpdateLastActiveAt;
use App\Mcp\Middleware\EnsureMcpEnabled;
use App\Support\Api\ApiError;
use App\Support\Api\ValidationErrorMapper;
use App\Support\Database\AnswerUnavailableMcp;
use App\Support\Database\ConnectionLimit;
use App\Support\Database\UnavailableResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Issue 52: SetLocale ligger FÖRE HandleInertiaRequests — den senares
        // share() läser den locale som redan är satt. Bara i webbgruppen:
        // /api returnerar felkoder, aldrig meningar, och har inget språk att
        // välja (AGENTS.md § Felformat i API:et).
        //
        // Issue 61a: RestrictFileOriginToDelivery sist i båda grupperna.
        // Filoriginets webbrot är samma katalog som appdomänens, så hela
        // appen svarar annars på files.mimers.app. Vakten prövar den
        // MATCHADE rutten och måste därför ligga i en grupp och inte globalt
        // — en global middleware kör före routningen. Den ligger efter
        // HandleInertiaRequests så att en 404 på filoriginet får samma
        // felsida som allt annat, och i api-gruppen för att `/api` är en av
        // ytorna som inte ska finnas där (Beslut 3).
        //
        // Issue 141: UpdateLastActiveAt i webbgruppen, efter sessionen —
        // den läser $request->user(), som först finns när StartSession har
        // kört. Utan den räknades den som bara använde webben som inaktiv
        // sedan kontot skapades, hur ofta hen än loggade in. Se
        // App\Http\Middleware\UpdateLastActiveAt.
        //
        // Issue 390: LogSlowRequests först i båda grupperna, så att tiden
        // omfattar resten av gruppen. Se ADR-0079 § 3.
        $middleware->web(prepend: [LogSlowRequests::class]);
        $middleware->api(prepend: [LogSlowRequests::class]);

        $middleware->web(append: [
            // Issue 586 · [[ADR-0112 Konto efter dödsfall]] § 9: ett
            // bekräftat dödsfall loggar ut webben innan något annat hinner
            // skriva. Se App\Http\Middleware\EnsureAccountNotClosed.
            EnsureAccountNotClosed::class,
            SetLocale::class,
            HandleInertiaRequests::class,
            UpdateLastActiveAt::class,
            RestrictFileOriginToDelivery::class,
            // Issue 391: sidvisningarna räknas i terminate, ADR-0079 § 4.
            CountRouteView::class,
            // Issue 1306: skrivtaket, ADR-0081 beslut 7. Sist i båda grupperna.
            ThrottleWrites::class,
        ]);

        // Issue 3: last_active_at uppdateras av alla autentiserade
        // API-anrop, inte bara inloggning. Se App\Http\Middleware\UpdateLastActiveAt.
        //
        // Issue 586: EnsureAccountNotClosed ligger FÖRE UpdateLastActiveAt —
        // en token som hann skapas innan låsningen ska nekas utan att röra
        // personens aktivitet.
        $middleware->api(append: [
            EnsureAccountNotClosed::class,
            UpdateLastActiveAt::class,
            RestrictFileOriginToDelivery::class,
            ThrottleWrites::class,
        ]);

        // Issue 4: appen körs bakom LiteSpeed hos inleed, se
        // [[ADR-0020 Plattformsidentitet och frontendgräns]] §
        // Konsekvenser. LiteSpeed sitter lokalt på samma maskin som PHP,
        // så en betrodd proxy kommer alltid från loopbacken — REMOTE_ADDR
        // för ett inkommande anrop är annars den riktiga klienten, inte
        // proxyn. Omfånget hålls därför snävt till loopbacken:
        // `at: '*'` skulle låta VILKEN klient som helst sätta
        // X-Forwarded-Host/-Proto och styra vilka absoluta URL:er appen
        // genererar — inklusive signerade länkar (verifiering här,
        // magic link i issue 5) vars token och signatur då pekar mot en
        // domän klienten själv valde. Se tests/Feature/Auth/TrustProxiesTest.php,
        // som bevisar att en obetrodd avsändares X-Forwarded-* ignoreras.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        // Issue 1082: SetSecurityHeaders ligger globalt, inte i web- eller
        // api-gruppen. En gruppmiddleware ser inte ett svar som ett tidigare
        // steg gett själv (avvisning från auth, CSRF eller anropsbegränsning,
        // 404 från routbindningen) och inte heller en /api-adress som ingen
        // rutt matchat — därför lämnade issue 1043:s placering sist i
        // grupperna dem utan huvuden. En global middleware körs runt hela
        // routningen, och Laravel gör om ett kastat undantag till ett svar i
        // det lager där det kastas, så svaret går ut genom den också.
        // append och inte prepend: TrustProxies är global och ska ha kört
        // först, annars ser isSecure() alltid http bakom LiteSpeed och HSTS
        // uteblir. Till skillnad från RestrictFileOriginToDelivery går den
        // här bra globalt: den läser bara svaret och aldrig den matchade
        // rutten.
        $middleware->append(SetSecurityHeaders::class);

        // Issue 400 · MCP-switchen, se App\Mcp\Middleware\EnsureMcpEnabled
        // och [[ADR-0087 MCP-server för agenter]] Riktning 17. Global och inte
        // i web- eller api-gruppen: `.well-known`-rutterna och
        // `oauth/authorize` ägs av paketen, och en grind per rutt hade varit
        // fem ställen att glömma. Den läser bara config och svarar 404.
        $middleware->append(EnsureMcpEnabled::class);

        // Issue 2838: ett MCP-anrop vars databasfel fångats inne i servern
        // svarar ändå 503, se App\Support\Database\AnswerUnavailableMcp.
        // Global av samma skäl som ovan: `/mcp` ligger inte i en grupp.
        $middleware->append(AnswerUnavailableMcp::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Issue 387 · Felrapportering till Sentry, ADR-0079 § 1. Utan DSN gör
        // SDK:n ingenting. Klientfelen (validering, 403, 404, 419, 401 och
        // ApiException under 500) rapporteras aldrig; listan bor på ett
        // ställe, i ScrubSentryEvent, och before_send i config/sentry.php
        // stoppar dem en gång till.
        $exceptions->dontReport(ScrubSentryEvent::CLIENT_ERRORS);
        $exceptions->dontReportWhen(ScrubSentryEvent::isClientError(...));
        Integration::handles($exceptions);
        $exceptions->reportable(fn (Throwable $e) => AnswerUnavailableMcp::remember($e));

        // Issue 2838 · En databas utan lediga anslutningar ger 503, inte 500,
        // på alla ytor. Registrerad FÖRE alla andra render()-closurer, och
        // oberoende av app.debug: svaret är en del av kontraktet.
        $exceptions->render(function (Throwable $e, Request $request) {
            return ConnectionLimit::matches($e) ? UnavailableResponse::for($request) : null;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        /*
         * Issue 7 · Rate limiting och felkodsformat. Höljet
         * `{ "error": { "code", "data" } }` gäller bara `/api`, aldrig
         * webbsidorna — se AGENTS.md § Felformat i API:et och
         * [[ADR-0020 Plattformsidentitet och frontendgräns]] § Konsekvenser:
         * "Felkodsregeln ... gäller därmed /api, inte webbsidorna." Webben
         * kör Inertia och ska behålla Laravels vanliga valideringsfel.
         *
         * Alla closures nedan utom ThrottleRequestsException returnerar null
         * för ett webbanrop, så Laravels vanliga felrendering tar över helt
         * oförändrad — `Handler::renderViaCallbacks()` fortsätter till nästa
         * registrerade closure (och sist till default-rendering) när en
         * closure returnerar null, se
         * vendor/laravel/framework/.../Foundation/Exceptions/Handler.php.
         * Undantaget är takgränsen, som sedan issue 53a § Beslut 6 svarar
         * webben med ett formulärfel i stället för en tom 429-sida.
         * Ordningen nedan spelar roll av samma skäl: mer specifika
         * undantagstyper registreras före den generella
         * Throwable-fångaren sist, som annars skulle vinna över dem.
         *
         * App\Exceptions\Api\ApiException behöver ingen egen closure här —
         * den implementerar Responsable och renderar sig själv innan
         * Laravel ens når fram till renderViaCallbacks(). Den kastas bara
         * från kod som redan vet att den körs på /api, t.ex.
         * App\Http\Controllers\Api\Auth\AuthenticatedTokenController.
         */
        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiError::response('validation.failed', [
                'fields' => ValidationErrorMapper::fields($e),
            ], $e->status);
        });

        // Issue 402 · `/mcp` svarar 401 i stället för att skicka till
        // inloggningen. `WWW-Authenticate` sätts av paketets middleware på
        // rutten och pekar på resursmetadatan.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('mcp')) {
                return null;
            }

            return ApiError::response('auth.unauthenticated', [], 401);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiError::response('auth.unauthenticated', [], 401);
        });

        // En vanlig AuthorizationException utan egen status (t.ex. en nekad
        // policy) mappas av Laravel till AccessDeniedHttpException innan
        // den når hit — se Handler::prepareException().
        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            // En vilande container (ADR-0138 § 3) nekar med ett eget skäl.
            if ($e->getPrevious() instanceof AuthorizationException
                && $e->getPrevious()->getMessage() === 'container.dormant') {
                return ApiError::response('container.dormant', [], 403);
            }

            return ApiError::response('auth.forbidden', [], 403);
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiError::response('resource.not_found', [], 404);
        });

        // Egen kod i stället för att falla igenom till den generella
        // server.error-fångaren nedan — fel HTTP-metod mot en giltig
        // rutt är inte ett oväntat fel, och en klient som får 405 ska
        // inte tro att servern kraschade.
        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiError::response('resource.method_not_allowed', [], 405);
        });

        /*
         * Issue 53a § Beslut 6 · Takgränsen på webben.
         *
         * `throttle:login` kastar ThrottleRequestsException INNAN
         * kontrollern körs, så inget try/catch i en kontroller hjälper — en
         * webbsida skulle annars svara en tom 429-sida utan vare sig
         * förklaring eller väg tillbaka. Webben får i stället samma sak som
         * varje annat serverfel i ett formulär: tillbaka till formuläret
         * med felet på fältet `email`, formulerat med antalet sekunder.
         *
         * Det gäller varje webbrutt som kastar undantaget, inte bara
         * inloggningen — magic link-begäran delar samma begränsare, och det
         * är avsiktligt.
         *
         * Undantagen är inte en detalj: `old()`-värden hamnar i sessionen, och
         * ett lösenord som ligger kvar där tills sessionen töms är en läcka
         * utan nytta. Sedan issue 129 gäller det alla tre fälten i
         * lösenordsbytet — det nya lösenordet, dess bekräftelse och det
         * nuvarande — för formuläret skickar alla tre i samma kropp.
         */
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            // ThrottleRequests-middlewaret (Illuminate\Routing\Middleware\ThrottleRequests)
            // sätter Retry-After i undantagets headers, inte som ett eget
            // konstruktorargument — se issue 7 § Beslut som redan är
            // fattade punkt 5. Retry-After-headern behålls också på /api,
            // utöver retry_after_seconds i kroppen.
            $retryAfterSeconds = (int) ($e->getHeaders()['Retry-After'] ?? 0);

            if (! $request->is('api/*')) {
                return back()
                    ->withInput($request->except(['current_password', 'password', 'password_confirmation']))
                    ->withErrors(['email' => __('auth.throttle', ['seconds' => $retryAfterSeconds])]);
            }

            return ApiError::response('auth.too_many_attempts', [
                'retry_after_seconds' => $retryAfterSeconds,
            ], 429)->withHeaders($e->getHeaders());
        });

        // Sista utväg: ett oväntat fel ska aldrig läcka undantagstext på
        // /api, se issue 7 § Att se upp med. Statuskoden bevaras när
        // undantaget känner till en (t.ex. en HttpException med en ovanlig
        // status) — bara meddelandet byts ut mot en stabil kod.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            // Läcker aldrig i produktion (config('app.debug') är false där),
            // men lokalt och i testsviten (phpunit.xml sätter inget
            // APP_DEBUG, den ärver true från .env) ska Laravels vanliga
            // felsida med stacktrace få rendera — annars felsöks varje
            // framtida API-issue i M1 och framåt mot en ogenomskinlig kod
            // i stället för en riktig stacktrace. De specifika
            // undantagstyperna ovanför den här closuren läcker ingenting
            // och är en del av kontraktet oavsett debug-läge.
            if (config('app.debug')) {
                return null;
            }

            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

            return ApiError::response('server.error', [], $status);
        });

        /*
         * Issue 51 § Beslut 6 · Felsidorna på webben.
         *
         * `respond()` körs EFTER allt ovan — den är sista steget innan
         * svaret lämnar handlern, se
         * Illuminate\Foundation\Exceptions\Handler::finalizeRenderedResponse()
         * — så den kan byta ut ett redan renderat svar utan att en enda av
         * render()-closurerna ovan flyttar sig. `/api`-höljet är alltså
         * orört: ett anrop dit returneras oförändrat, och likaså ett anrop
         * som ber om JSON.
         *
         * Statuskoderna är de fem en besökare kan landa i utan att ha gjort
         * något fel: nekad (403), saknad (404), utgången session (419),
         * för många försök (429) och serverfel (500). Under utveckling
         * (app.debug) behåller Laravel sin egen felsida med stacktrace,
         * precis som AGENTS.md § Felformat i API:et beskriver för
         * `server.error`.
         *
         * 419 är undantaget: användaren har fyllt i ett formulär och ska
         * inte förlora det till en sida som säger "419". Svaret blir
         * i stället en omdirigering tillbaka till formuläret med
         * `flash.status`, samma mekanism som resten av webben använder.
         */
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson() || config('app.debug')) {
                return $response;
            }

            $status = $response->getStatusCode();

            if ($status === 419) {
                return back()->with('status', 'session-expired');
            }

            if (! in_array($status, [403, 404, 429, 500], true)) {
                return $response;
            }

            // Issue 2892: den fristående sidan, när Error inte går att rita.
            // Ingen Inertia, session, användare eller databasfråga. Länken
            // utelämnas för ett Inertia-anrop av samma skäl som i
            // UnavailableResponse::retryUrl().
            $standalone = fn () => response()->view('errors.standalone', [
                'status' => $status,
                'homeUrl' => $request->headers->has('X-Inertia') ? null : url('/'),
            ], $status);

            // Issue 2887: objektets sida får veta om objektet ligger i
            // papperskorgen. Uppslaget görs inuti closuren, så att språk och
            // användare är satta. En gäst har ingen användare och får null.
            $render = function (Request $request) use ($status) {
                $user = $request->user();
                $missingItem = null;
                $missingContainer = null;
                $route = $request->route()?->getName();

                if ($status === 404 && $user !== null && $route === 'containers.items.show') {
                    $missingItem = app(DescribeMissingItem::class)->handle(
                        $user,
                        $request->route('container'),
                        $request->route('item'),
                    );
                }

                // Issue 2889: detsamma för en container, också på adressen
                // till ett objekt i den.
                if ($status === 404 && $user !== null && in_array($route, ['containers.show', 'containers.items.show'], true)) {
                    $missingContainer = app(DescribeMissingContainer::class)->handle(
                        $user,
                        $request->route('container'),
                    );
                }

                return Inertia::render('Error', [
                    'status' => $status,
                    'missingItem' => $missingItem,
                    'missingContainer' => $missingContainer,
                ])
                    ->toResponse($request)
                    ->setStatusCode($status);
            };

            // Issue 2884 och 2892: kastar routbindningen har SetLocale och
            // HandleInertiaRequests aldrig körts, och Error saknar språk,
            // `auth` och `translations`. För 403, 404 och 429 med session
            // körs de här. Ett 500 får den fristående sidan, för ligger
            // databasen nere ska felsidan inte ställa nya frågor, och det får
            // också ett svar utan session (en global middleware eller en rutt
            // utanför web-gruppen), för share() läser den.
            //
            // Issue 2895 · [[ADR-0112 Konto efter dödsfall]] § 9: spärren för
            // ett bekräftat dödsfall har inte heller körts. Den står först,
            // som i webbgruppen, så att en kvarvarande session loggas ut
            // innan sidan ritar `auth` för den.
            if (Inertia::getShared('auth') === null) {
                if ($status === 500 || ! $request->hasSession()) {
                    return $standalone();
                }

                return app(EnsureAccountNotClosed::class)->handle(
                    $request,
                    fn (Request $request) => app(SetLocale::class)->handle(
                        $request,
                        fn (Request $request) => app(HandleInertiaRequests::class)->handle($request, $render),
                    ),
                );
            }

            if ($status !== 500) {
                return $render($request);
            }

            // Kastar en delad propp medan Error ritas skulle respond() kasta
            // samma fel igen, och då fanns ingen felsida alls.
            try {
                return $render($request);
            } catch (Throwable $failure) {
                report($failure);

                return $standalone();
            }
        });
    })->create();
