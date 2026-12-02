<?php

namespace App\Actions\Estate;

use App\Models\EstateCase;

/**
 * De kraven som är trappade efter vad dödsboet begär — se [[ADR-0112 Konto
 * efter dödsfall]] § 7 och § 8 och [[Konton och åtkomst]] § estate_case.
 *
 * **Ett ställe för trappan.** `authority_verified_at` krävs för en export
 * och ett ägarbyte, `death_verified_at` för en förtida radering, och en öppen
 * invändning (`objection_at`) stoppar alla tre. Frågorna bor här i stället
 * för att skrivas om i varje action, så att en ny åtgärd inte kan råka pröva
 * en annan trappa än den som står i ADR:en.
 *
 * Metoderna läser bara fält på ärendet. Anroparen äger transaktionen och
 * radlåset, precis som för App\Actions\Estate\RecordEstateCaseEvent.
 */
final class EstateRequirements
{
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
     * Ingen får ha invänt. En invändning stoppar allt som inte redan är
     * verkställt och hävs bara av `estate:lift-objection`.
     *
     * @throws \InvalidArgumentException
     */
    public static function requireNoObjection(EstateCase $case): void
    {
        if ($case->objection_at !== null) {
            throw new \InvalidArgumentException('En invändning är öppen; häv den med estate:lift-objection först.');
        }
    }
}
