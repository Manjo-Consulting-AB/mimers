{{--
    Issue 2838 · Sidan när databasen saknar lediga anslutningar. Fristående med
    flit: ingen Inertia, inget bygge, ingen session, ingen användare och ingen
    databasfråga, se App\Support\Database\UnavailableResponse.
--}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('ui.error.title', ['status' => 503]) }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; box-sizing: border-box; font-family: system-ui, sans-serif; text-align: center; line-height: 1.5; }
        main { max-width: 28rem; }
        h1 { font-size: 1.25rem; }
        a { display: inline-block; padding: 0.75rem 1.25rem; border: 1px solid; border-radius: 0.5rem; color: inherit; text-decoration: none; }
    </style>
</head>
<body>
    <main>
        <h1>{{ __('ui.error.503') }}</h1>
        <p>{{ __('ui.error.503_saved') }}</p>
        @if ($retryUrl !== null)
            <p><a href="{{ $retryUrl }}">{{ __('ui.error.503_retry') }}</a></p>
        @endif
    </main>
</body>
</html>
