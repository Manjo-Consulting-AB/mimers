<?php

namespace App\Actions\Family;

use App\Models\Account;
use App\Models\User;

/**
 * Kontot en familjehandling gäller för en person — se [[ADR-0128 Pro+ Familj]]
 * § Utformat av Claude och [[Planer och kvoter]] § family_member.
 *
 * **Personkontot är personens eget.** Familjen hänger på ett konto, inte på
 * en person, och en person kan vara medlem i flera konton. Samma förval som
 * App\Actions\Agent\ResolveAgentAccount och App\Support\Account\ActingAccount:
 * personkontot med lägst id vinner, deterministiskt.
 *
 * Saknas ett personkonto faller vi tillbaka på personens första konto, av
 * samma skäl som ResolveAgentAccount: handlingen måste ha ett konto. Saknas
 * även det är personen trasig och `firstOrFail()` ger 404 i stället för en
 * påhittad ägare.
 */
final class ResolveFamilyAccount
{
    public function handle(User $user): Account
    {
        $personal = $user->accounts()
            ->where('account.type', 'personal')
            ->wherePivot('role', 'owner')
            ->orderBy('account.id')
            ->first();

        if ($personal !== null) {
            return $personal;
        }

        return $user->accounts()
            ->where('account.type', 'personal')
            ->orderBy('account.id')
            ->first()
            ?? $user->accounts()->orderBy('account.id')->firstOrFail();
    }
}
