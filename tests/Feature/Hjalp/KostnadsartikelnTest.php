<?php

/*
 * Issue 536 — hjälpartikeln om kostnader beskriver /finances: sidan, Pro-gränsen
 * för rapporten och regeln för delade containrar. Fraser, inte hela stycket.
 */

it('beskriver /finances, Pro-gränsen och regeln för delade containrar', function () {
    $text = file_get_contents(lang_path('en/help/articles/can-i-record-what-things-cost.md'));

    expect($text)
        ->toContain('id: can-i-record-what-things-cost')
        ->toContain('/finances')
        ->toContain('report across several containers is a Pro feature')
        ->toContain('only when its owner has Pro');
});
