<?php

use Illuminate\Support\Facades\File;

it('länkar versionen i sidfoten till posten på /changelog', function () {
    $sidfot = File::get(resource_path('js/layouts/AppLayout.vue'));

    expect($sidfot)->toContain('`/changelog#${version}`')
        ->and($sidfot)->toContain("startsWith('v')")
        ->and($sidfot)->toContain(": '/changelog'")
        ->and($sidfot)->toContain(':href="versionHref"')
        ->and(substr_count($sidfot, 'page.props.app.version'))->toBeGreaterThanOrEqual(1);
});

it('har What\'s new i båda länkraderna och läser samma nyckel', function () {
    foreach (['layouts/AppLayout.vue', 'components/AuthSplitLayout.vue'] as $fil) {
        $kod = File::get(resource_path("js/{$fil}"));

        expect($kod)->toContain('<Link href="/changelog"')
            ->and($kod)->toContain('auth.landing.links.changelog');
    }

    expect(trans('ui.auth.landing.links.changelog', [], 'en'))->toBe("What's new");
});
