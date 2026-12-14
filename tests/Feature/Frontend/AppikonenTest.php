<?php

declare(strict_types=1);

// Appikonen när Mimers installeras (issue 732, ADR-0042 § Tillägg 2026-12-14).

it('har ett webbmanifest med rätt fält och ikoner', function () {
    $path = public_path('manifest.webmanifest');
    expect(file_exists($path))->toBeTrue();

    $manifest = json_decode(file_get_contents($path), true);
    expect(json_last_error())->toBe(JSON_ERROR_NONE);
    expect($manifest)->toBeArray()
        ->and($manifest['name'])->toBe('Mimers')
        ->and($manifest['short_name'])->toBe('Mimers')
        ->and($manifest['start_url'])->toBe('/dashboard')
        ->and($manifest['scope'])->toBe('/')
        ->and($manifest['display'])->toBe('standalone')
        ->and($manifest['background_color'])->toBe('#0b1f35')
        ->and($manifest['theme_color'])->toBe('#0b1f35')
        ->and($manifest['icons'])->toHaveCount(3);

    foreach ($manifest['icons'] as $icon) {
        expect($icon['type'])->toBe('image/png')
            ->and(file_exists(public_path(ltrim($icon['src'], '/'))))->toBeTrue();
    }

    expect(collect($manifest['icons'])->pluck('src')->all())->toBe([
        '/icons/icon-192.png',
        '/icons/icon-512.png',
        '/icons/icon-maskable-512.png',
    ]);
    expect(collect($manifest['icons'])->pluck('purpose')->all())->toBe([
        'any',
        'any',
        'maskable',
    ]);
});

it('har PNG-ikoner i rätt mått och utan genomskinliga hörn', function (string $file, int $size) {
    $path = public_path($file);
    expect(file_exists($path))->toBeTrue();

    $info = getimagesize($path);
    expect($info)->not->toBeFalse()
        ->and($info[0])->toBe($size)
        ->and($info[1])->toBe($size)
        ->and($info[2])->toBe(IMAGETYPE_PNG);

    if (function_exists('imagecreatefrompng')) {
        $image = imagecreatefrompng($path);
        expect($image)->not->toBeFalse();
        $corner = imagecolorsforindex($image, imagecolorat($image, 0, 0));
        expect($corner['alpha'])->toBe(0);
        imagedestroy($image);
    }
})->with([
    'icon-192' => ['icons/icon-192.png', 192],
    'icon-512' => ['icons/icon-512.png', 512],
    'maskable-512' => ['icons/icon-maskable-512.png', 512],
    'apple-touch-icon' => ['apple-touch-icon.png', 180],
]);

it('har en favicon.ico som bär tre PNG-bilder', function () {
    $path = public_path('favicon.ico');
    expect(file_exists($path))->toBeTrue();

    $bytes = file_get_contents($path);
    expect(strlen($bytes))->toBeGreaterThan(6);
    expect(bin2hex(substr($bytes, 0, 4)))->toBe('00000100');

    $count = unpack('v', substr($bytes, 4, 2))[1];
    expect($count)->toBe(3);

    $sizes = [];
    $length = strlen($bytes);
    for ($i = 0; $i < $count; $i++) {
        $entry = substr($bytes, 6 + $i * 16, 16);
        $sizes[] = ord($entry[0]);
        $size = unpack('V', substr($entry, 8, 4))[1];
        $offset = unpack('V', substr($entry, 12, 4))[1];
        expect($offset + $size)->toBeLessThanOrEqual($length);
        expect(bin2hex(substr($bytes, $offset, 8)))->toBe('89504e470d0a1a0a');
    }

    expect($sizes)->toBe([16, 32, 48]);
});

it('länkar ikonerna, manifestet och temafärgen i huvudet', function () {
    $blade = file_get_contents(resource_path('views/app.blade.php'));

    expect($blade)
        ->toContain('<link rel="icon" href="/favicon.ico" sizes="32x32">')
        ->toContain('<link rel="icon" href="/favicon.svg" type="image/svg+xml">')
        ->toContain('<link rel="apple-touch-icon" href="/apple-touch-icon.png">')
        ->toContain('<link rel="manifest" href="/manifest.webmanifest">')
        ->toContain('<meta name="theme-color" content="#0b1f35">')
        ->toContain('<meta name="apple-mobile-web-app-title" content="Mimers">');
});
