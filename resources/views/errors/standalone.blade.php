{{--
    Issue 2892 · Felsidan när Error inte går att rita, se respond() i
    bootstrap/app.php. Fristående med flit: ingen Inertia, inget bygge, ingen
    session, ingen användare och ingen databasfråga. Den heter inte
    `errors/500` eller `errors/404`, för de namnen tar Laravel själv.
--}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('ui.error.title', ['status' => $status]) }}</title>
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
        <p>{{ $status }}</p>
        @if ($status === 404)
            <h1>{{ __('ui.error.not_found.heading') }}</h1>
            <p>{{ __('ui.error.not_found.body') }}</p>
        @else
            <h1>{{ __('ui.error.'.$status) }}</h1>
        @endif
        @if ($homeUrl !== null)
            <p><a href="{{ $homeUrl }}">{{ __('ui.common.home') }}</a></p>
        @endif
    </main>
</body>
</html>
