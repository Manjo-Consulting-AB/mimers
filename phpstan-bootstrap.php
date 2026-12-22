<?php

use Illuminate\Container\Container;

// Sessionerna är krypterade som förval, så Larastan når krypteraren när
// analysen löser upp `session()`. CI har ingen .env vid det steget; nyckeln
// här är bara till för analysen och skyddar ingenting. En riktig nyckel i
// miljön eller .env vinner. Larastans egen bootstrap har redan startat appen
// när den här filen läses, så nyckeln sätts i konfigurationen.
$app = Container::getInstance();

if ($app->bound('config') && ! $app->make('config')->get('app.key')) {
    $app->make('config')->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
}
