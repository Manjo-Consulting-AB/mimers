<?php

namespace App\Actions\TrustedContact;

use App\Exceptions\Api\ApiException;
use App\Models\TrustedContactRequest;
use Illuminate\Support\Facades\DB;

/**
 * Användaren godkänner en begäran, se [[ADR-0112 Konto efter dödsfall]] § 3
 * och § 5 (issue 589).
 *
 * **Godkännandet verkställs i samma svep.** Statusen sätts till `approved`
 * och App\Actions\TrustedContact\ExecuteTrustedContactRequest körs med
 * `$explicit = true`: aktivitetsprövningen hoppas över, eftersom svaret är
 * just det prövningen väntade på. Verkställigheten lämnar antingen `executed`
 * eller `blocked_by_quota`; en öppen invändning eller ett hinder i kontaktens
 * konto (ExecuteTrustedContactRequest::OUTCOME_HELD — TOTP saknas, kontot är
 * fryst, rättslig spärr) lämnar raden `approved`, och jobbet prövar den igen
 * varje timme. Utfallet returneras; ett hinder kastas aldrig härifrån.
 *
 * **Bara en öppen begäran kan godkännas.** Är raden redan verkställd, nekad
 * eller avbruten finns ingenting att säga ja till.
 */
class ApproveTrustedContactRequest
{
    public function __construct(
        private readonly ExecuteTrustedContactRequest $execute,
    ) {}

    /**
     * @throws ApiException 422 `trusted_contact.request_not_open`
     */
    public function handle(TrustedContactRequest $request): string
    {
        // Ja:et bokförs först, i sin egen transaktion. Verkställigheten har
        // sedan sin egen, så ett mejl som går ut efter den aldrig kan höra
        // till en rad som rullats tillbaka. Dör processen mellan de två stegen
        // ligger raden kvar som `approved`, och jobbet försöker igen.
        $approved = DB::transaction(function () use ($request): TrustedContactRequest {
            $locked = TrustedContactRequest::query()
                ->whereKey($request->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isOpen()) {
                throw ApiException::make('trusted_contact.request_not_open', [], 422);
            }

            $locked->status = TrustedContactRequest::STATUS_APPROVED;
            $locked->decided_at = now();
            $locked->save();

            return $locked;
        });

        return $this->execute->handle($approved, explicit: true);
    }
}
