<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        {{-- Servern skriver sidhuvudet när sidan skickar `meta` som vydata —
             titel, beskrivning och kanonisk adress (ADR-0094 § 10). Utan dem
             ser huvudet ut som förut, så en sida utan `meta` får ingen
             beskrivning och ingen kanonisk adress. --}}
        @php
            $meta = $meta ?? [];
            $title = isset($meta['title']) && $meta['title'] !== ''
                ? $meta['title'].' · '.config('app.name')
                : config('app.name');
        @endphp
        <title inertia>{{ $title }}</title>
        @if (! empty($meta['description']))
            <meta name="description" content="{{ $meta['description'] }}">
        @endif
        @if (! empty($meta['canonical']))
            <link rel="canonical" href="{{ $meta['canonical'] }}">
        @endif
        {{-- En sida som inte ska indexeras — hjälpens träfflista, `/help?q=…`
             (issue 467, ADR-0094 § 10). Utan `robots` skrivs raden inte. --}}
        @if (! empty($meta['robots']))
            <meta name="robots" content="{{ $meta['robots'] }}">
        @endif

        <link rel="icon" href="/favicon.ico" sizes="32x32">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="theme-color" content="#0b1f35">
        <meta name="apple-mobile-web-app-title" content="Mimers">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @inertiaHead
    </head>
    <body class="h-full font-sans antialiased">
        @inertia
    </body>
</html>
