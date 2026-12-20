<?php

/*
 * Issue 2576 · phpstan ska godta ->not och ->each efter en kedjad
 * Pest-förväntan. Fallen är gröna vid körning även utan stubben (Pest\Expectation::__get
 * fångar anropet) — det är phpstans analys av filen som prövar stubben.
 */

// vakt: phpstan ska godta ->not efter en kedjad förväntan (issue #2576)
it('godtar ->not efter toContain i en kedja', function () {
    expect('abc')->toContain('a')->not->toContain('z');
});

// vakt: phpstan ska godta ->not efter en kedjad förväntan (issue #2576)
it('godtar ->not efter toMatch i en kedja', function () {
    expect('abc')->toMatch('/a/')->not->toMatch('/z/');
});
