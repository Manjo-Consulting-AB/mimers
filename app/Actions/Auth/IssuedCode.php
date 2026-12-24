<?php

namespace App\Actions\Auth;

/**
 * Den sexsiffriga koden i registreringsmejlet, med inledande nollor.
 */
final class IssuedCode
{
    public static function make(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }
}
