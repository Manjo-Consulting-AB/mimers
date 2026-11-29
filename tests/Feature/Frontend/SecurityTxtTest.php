<?php

use Illuminate\Support\Carbon;

use function Pest\Laravel\get;

afterEach(fn () => Carbon::setTestNow());

it('serverar security.txt med de fem fälten och Expires sex månader fram i UTC', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-29 12:34:56', 'Europe/Stockholm'));
    config(['app.url' => 'https://mimers.app']);

    $svar = get('/.well-known/security.txt')->assertOk();

    expect($svar->headers->get('Content-Type'))->toBe('text/plain; charset=utf-8');
    expect($svar->getContent())->toBe(
        "Contact: https://mimers.app/contact?category=security\n"
        ."Policy: https://mimers.app/security\n"
        ."Expires: 2027-05-29T11:34:56Z\n"
        ."Preferred-Languages: en, sv\n"
        ."Canonical: https://mimers.app/.well-known/security.txt\n"
    );
});

it('bygger Contact och Canonical på app.url', function () {
    config(['app.url' => 'https://staging.example.test']);

    get('/.well-known/security.txt')
        ->assertOk()
        ->assertSee('Contact: https://staging.example.test/contact?category=security', false)
        ->assertSee('Policy: https://staging.example.test/security', false)
        ->assertSee('Canonical: https://staging.example.test/.well-known/security.txt', false);
});
