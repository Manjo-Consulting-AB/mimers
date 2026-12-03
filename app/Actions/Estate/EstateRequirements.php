<?php

namespace App\Actions\Estate;

use App\Models\Account;
use App\Models\EstateCase;

/**
 * De kraven som är trappade efter vad dödsboet begär — se [[ADR-0112 Konto
 * efter dödsfall]] § 7 och § 8 och [[Konton och åtkomst]] § estate_case.
 *
 * **Ett ställe för trappan.** `death_verified_at` krävs för en export, ett
 * ägarbyte och en förtida radering; `authority_verified_at` dessutom för en
 * export och ett ägarbyte. En öppen invändning (`objection_at`) stoppar alla
 * tre, och den prövas över ALLA öppna ärenden för kontot — ett syskonärende
 * kan bära invändningen. Ett stängt ärende får ingenting verkställa. Frågorna
 * bor här i stället för att skrivas om i varje action, så att en ny åtgärd
 * inte kan råka pröva en annan trappa än den som står i ADR:en.
 *
 * Metoderna läser bara fält på ärendet (och kontots öppna ärenden). Anroparen
 * äger transaktionen och radlåset, precis som för
 * App\Actions\Estate\RecordEstateCaseEvent.
 */
final class EstateRequirements
{
    /**
     * Ärendet måste vara öppet. Ett stängt ärende har redan verkställts eller
     * avslutats och får varken prövas eller ändras.
     *
     * @throws \InvalidArgumentException när ärendet är stängt.
     */
    public static function requireOpen(EstateCase $case): void
    {
        if ($case->closed_at !== null) {
            throw new \InvalidArgumentException('Ärendet är stängt.');
        }
    }

    /**
     * Ärendet måste vara kopplat till ett konto. Kopplingen sätts av
     * `estate:link`.
     *
     * @throws \InvalidArgumentException när ärendet saknar konto.
     */
    public static function requireAccount(EstateCase $case): void
    {
        if ($case->account_id === null) {
            throw new \InvalidArgumentException('Ärendet är inte kopplat till ett konto.');
        }
    }

    /**
     * Dödsfallet måste vara prövat. Sätts av `estate:confirm-death`.
     *
     * @throws \InvalidArgumentException
     */
    public static function requireDeathVerified(EstateCase $case): void
    {
        if ($case->death_verified_at === null) {
            throw new \InvalidArgumentException('Dödsfallet är inte bekräftat; kör estate:confirm-death först.');
        }
    }

    /**
     * Behörigheten att företräda boet måste vara prövad. Sätts av
     * `estate:verify-authority`.
     *
     * @throws \InvalidArgumentException
     */
    public static function requireAuthorityVerified(EstateCase $case): void
    {
        if ($case->authority_verified_at === null) {
            throw new \InvalidArgumentException('Behörigheten är inte prövad; kör estate:verify-authority först.');
        }
    }

    /**
     * Ingen får ha invänt i det här ärendet. Används när kontot inte är känt
     * (ett ärende som ännu inte kopplats); annars gäller
     * requireNoObjectionForAccount(), som ser alla öppna ärenden.
     *
     * @throws \InvalidArgumentException
     */
    public static function requireNoObjection(EstateCase $case): void
    {
        if ($case->objection_at !== null) {
            throw new \InvalidArgumentException('En invändning är öppen; häv den med estate:lift-objection först.');
        }
    }

    /**
     * Ingen får ha invänt — varken i det här ärendet eller i ett syskonärende
     * som fortfarande är öppet. En invändning stoppar allt som inte redan är
     * verkställt och hävs bara av `estate:lift-objection`.
     *
     * **Över alla öppna ärenden.** Flera ärenden kan vara kopplade till samma
     * konto; en invändning i ett av dem gäller boet, och en prövning som bara
     * ser det ärende kommandot råkade peka på hade verkställt trots den.
     *
     * @throws \InvalidArgumentException
     */
    public static function requireNoObjectionForAccount(Account $account): void
    {
        if (self::hasOpenObjection($account)) {
            throw new \InvalidArgumentException('En invändning är öppen; häv den med estate:lift-objection först.');
        }
    }

    /**
     * Finns en öppen invändning i något av kontots öppna ärenden? Samma fråga
     * som requireNoObjectionForAccount() ställer, för den anropare som vill
     * logga och hoppa över i stället för att kasta — det nattliga jobbet.
     *
     * Raderna låses, så svaret inte kan ändras mellan prövningen och
     * raderingen. Anroparen äger transaktionen.
     */
    public static function hasOpenObjection(Account $account): bool
    {
        return EstateCase::query()
            ->where('account_id', $account->getKey())
            ->whereNull('closed_at')
            ->whereNotNull('objection_at')
            ->lockForUpdate()
            ->first(['id']) !== null;
    }
}
