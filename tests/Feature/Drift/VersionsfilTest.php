<?php

/*
 * config/app.php § version läser filen VERSION bara när den finns. Utan
 * filen ska värdet vara `dev` och ingen varning uppstå (Pest räknar ett test
 * med varning som warning, inte passed).
 */

it('ger dev och ingen varning när VERSION saknas', function () {
    expect(is_file(base_path('VERSION')))->toBeFalse();

    $varningar = [];
    set_error_handler(function (int $nr, string $msg) use (&$varningar) {
        $varningar[] = $msg;

        return true;
    });

    try {
        $config = require config_path('app.php');
    } finally {
        restore_error_handler();
    }

    expect($varningar)->toBe([])
        ->and($config['version'])->toBe('dev');
});

it('ger filens innehåll utan blanktecken när VERSION finns', function () {
    $fil = base_path('VERSION');
    file_put_contents($fil, "v1.2.3\n");

    try {
        $config = require config_path('app.php');
    } finally {
        unlink($fil);
    }

    expect($config['version'])->toBe('v1.2.3');
});

it('har ingen @-undertryckning på versionsraden', function () {
    $rader = array_filter(
        explode("\n", file_get_contents(config_path('app.php'))),
        fn (string $rad) => str_contains($rad, 'VERSION') && str_contains($rad, '@file_get_contents'),
    );

    expect($rader)->toBe([]);
});
