<?php

use Illuminate\Support\Facades\File;

it('länkar versionen i sidfoten till posten på /changelog', function () {
    $sidfot = File::get(resource_path('js/layouts/AppLayout.vue'));

    expect($sidfot)->toContain('`/changelog#${version}`')
        ->and($sidfot)->toContain("startsWith('v')")
        ->and($sidfot)->toContain(": '/changelog'")
        ->and($sidfot)->toContain(':href="versionHref"')
        ->and(preg_match_all('/\{\{\s*page\.props\.app\.version\s*\}\}/', $sidfot))->toBe(1)
        ->and($sidfot)->toMatch('/<Link :href="versionHref"[^>]*>\s*\{\{\s*page\.props\.app\.version\s*\}\}\s*<\/Link>/')
        ->and($sidfot)->not->toMatch("/t\\('common\\.footer'[^)]*page\\.props\\.app\\.version/");
});

it('har What\'s new i båda länkraderna och läser samma nyckel', function () {
    foreach (['layouts/AppLayout.vue', 'components/AuthSplitLayout.vue'] as $fil) {
        $kod = File::get(resource_path("js/{$fil}"));

        expect($kod)->toContain('<Link href="/changelog"')
            ->and($kod)->toContain('auth.landing.links.changelog');
    }

    expect(trans('ui.auth.landing.links.changelog', [], 'en'))->toBe("What's new");
});
