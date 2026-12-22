<?php

/*
 * Svenskan i gränssnittet, se [[ADR-0133 Svenska som andra språk]] § 4.
 *
 * Varje fil i `ui/` heter som sin förstanivånyckel i lang/en/ui.php och
 * returnerar den nyckelns innehåll, så att flera översättningar kan byggas
 * samtidigt. En nyckel som saknas här visas på engelska (§ 6).
 */
$ui = [];

foreach (glob(__DIR__.'/ui/*.php') ?: [] as $file) {
    $ui[basename($file, '.php')] = require $file;
}

return $ui;
