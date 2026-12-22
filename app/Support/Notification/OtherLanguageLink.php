<?php

namespace App\Support\Notification;

use Illuminate\Support\Facades\URL;

/**
 * Länken till samma mejl på det andra språket, se [[ADR-0133 Svenska som
 * andra språk]] § 7 och App\Http\Controllers\MailLanguageController.
 *
 * **Inga personuppgifter.** Sökvägen bär en notis ULID. Frågesträngen bär
 * språket, utgångstiden, signaturen och ett fingeravtryck av det mejlet
 * byggdes av.
 *
 * **Fingeravtrycket** är en HMAC med appens nyckel och går inte att läsa
 * baklänges. Sidan bygger mejlet på nytt ur databasen och visar det bara när
 * fingeravtrycket stämmer: har underlaget ändrats, rader försvunnit eller
 * taket för sammanfattningen flyttats visas ingenting. För en
 * sammanfattning är ULID:n den första notisens, och fingeravtrycket täcker
 * hela mängden.
 */
final class OtherLanguageLink
{
    private const TTL_DAYS = 30;

    /**
     * @param  list<array{type: string, payload: array<string, mixed>}>  $items
     */
    public function for(string $notificationUlid, string $locale, array $items, int $more = 0, int $total = 1): string
    {
        return URL::temporarySignedRoute(
            'mail.other-language',
            now()->addDays(self::TTL_DAYS),
            [
                'notification' => $notificationUlid,
                'lang' => $locale,
                'v' => $this->fingerprint($items, $more, $total),
            ],
        );
    }

    /**
     * @param  list<array{type: string, payload: array<string, mixed>}>  $items
     */
    public function fingerprint(array $items, int $more = 0, int $total = 1): string
    {
        // Nyckelordningen i en JSON-kolumn är databasens, inte avsändarens.
        $data = $this->sorted(['items' => $items, 'more' => $more, 'total' => $total]);

        return substr(hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), (string) config('app.key')), 0, 32);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function sorted(array $data): array
    {
        ksort($data);

        return array_map(fn (mixed $value): mixed => is_array($value) ? $this->sorted($value) : $value, $data);
    }
}
