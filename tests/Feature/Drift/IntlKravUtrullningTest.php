<?php

/*
 * Issue 855 · deploy.sh avbryter innan något ändrats när PHP-tillägget intl
 * saknas (App\Support\Sort\NameOrder använder Collator). Skriptet körs på
 * riktigt i en temporär katalog med en påhittad php först i PATH.
 */

function intlScenarie(bool $harIntl): array
{
    $bas = sys_get_temp_dir().'/mimers-intl-'.bin2hex(random_bytes(6));
    $app = $bas.'/app';
    $stub = $bas.'/stub';
    $bygge = $bas.'/bygge';

    mkdir($app.'/incoming', 0777, true);
    mkdir($app.'/shared/storage', 0777, true);
    mkdir($app.'/releases/gammal', 0777, true);
    symlink($app.'/releases/gammal', $app.'/current');
    mkdir($stub, 0777, true);
    mkdir($bygge.'/deploy', 0777, true);
    mkdir($bygge.'/public', 0777, true);
    mkdir($bygge.'/storage', 0777, true);
    file_put_contents($bygge.'/deploy/protected.htaccess', "Require all denied\n");
    file_put_contents($app.'/shared/.env', "APP_ENV=testing\n");
    exec('tar -czf '.escapeshellarg($app.'/incoming/ny.tar.gz').' -C '.escapeshellarg($bygge).' .');

    file_put_contents($stub.'/php', <<<'SH'
#!/usr/bin/env bash
echo "$*" >> "$MIMERS_TEST_LOG"
if [ "${1:-}" = "-r" ] && [ "${MIMERS_TEST_INTL:-1}" = "0" ]; then
  exit 1
fi
exit 0
SH);
    chmod($stub.'/php', 0755);

    return ['bas' => $bas, 'app' => $app, 'stub' => $stub, 'logg' => $bas.'/php.log', 'stderr' => $bas.'/stderr.txt', 'intl' => $harIntl];
}

function intlKör(array $s): int
{
    $miljö = 'PATH='.escapeshellarg($s['stub'].':'.(getenv('PATH') ?: '/usr/bin:/bin')).' '
        .'MIMERS_TEST_LOG='.escapeshellarg($s['logg']).' '
        .'MIMERS_TEST_INTL='.($s['intl'] ? '1' : '0').' ';

    exec($miljö.'bash '.escapeshellarg(base_path('deploy/deploy.sh')).' '.escapeshellarg($s['app']).' ny 2>'.escapeshellarg($s['stderr']).' >/dev/null', $ut, $kod);

    return $kod;
}

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/mimers-intl-*') ?: [] as $katalog) {
        exec('rm -rf '.escapeshellarg($katalog));
    }
});

it('avbryter utan att röra något när intl saknas', function () {
    $s = intlScenarie(false);

    expect(intlKör($s))->not->toBe(0)
        ->and(file_get_contents($s['stderr']))->toContain('intl')
        ->and(file_get_contents($s['stderr']))->toContain('PHP Selector');

    $logg = file_get_contents($s['logg']);
    expect($logg)->not->toContain('down')
        ->and($logg)->not->toContain('migrate')
        ->and($logg)->not->toContain(' up')
        ->and($logg)->not->toContain('passport:keys')
        ->and(readlink($s['app'].'/current'))->toBe($s['app'].'/releases/gammal');
});

it('rullar ut när intl finns', function () {
    $s = intlScenarie(true);

    expect(intlKör($s))->toBe(0)
        ->and(readlink($s['app'].'/current'))->toBe($s['app'].'/releases/ny');
});
