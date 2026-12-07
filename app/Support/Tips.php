<?php

namespace App\Support;

use App\Models\DismissedTip;
use App\Models\User;

/**
 * Nyckeln i `dismissed_tip` — och den enda listan över vilka nycklar som får
 * skrivas, se [[ADR-0118 Kom igång-centret]] § 9.
 *
 * **Ett tips blev ett kort.** Fram till M130 var listan informationsytans
 * tips; sedan § 9 försvann ytan och `getting_started` är den enda nyckeln
 * kvar. Raden skriver dashboardens kort när det kryssas bort, och tas bort
 * när personen visar kortet igen. Klassen behåller formen från issue 128 —
 * en ordnad lista i koden, ingen tabell, och en grind (`knows()`) framför
 * varje skrivning.
 *
 * **Listan är klassens data och därför en konstruktorparameter.** Standard är
 * `KEYS`, och parametern finns för att provet ska kunna ställa frågan *vad
 * händer med en ny nyckel?* — samma skarv som förut.
 *
 * **Frågekostnaden är EN fråga per anrop.** Alla användarens dolda nycklar
 * hämtas i ett svep och jämförs i PHP.
 */
final class Tips
{
    /**
     * Nycklarna som får skrivas i `dismissed_tip`, i visningsordning.
     *
     * @var list<string>
     */
    public const KEYS = ['getting_started'];

    /**
     * @param  list<string>  $keys  Nycklarna i visningsordning.
     */
    public function __construct(private readonly array $keys = self::KEYS) {}

    /**
     * Hela listan, oavsett vad användaren dolt.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return $this->keys;
    }

    /**
     * Finns nyckeln bland de kända? Grinden för `POST` och `DELETE
     * /tips/{key}/dismiss` — en okänd nyckel är en 404 och ingen rad i
     * `dismissed_tip`.
     */
    public function knows(string $key): bool
    {
        return in_array($key, $this->keys, true);
    }

    /**
     * Nycklarna användaren inte dolt, i listans ordning.
     *
     * `array_diff` bevarar ordningen i `$this->keys`, så en ny, odold nyckel
     * hamnar på sin plats i listan och inte i slutet.
     *
     * @return list<string>
     */
    public function visibleFor(User $user): array
    {
        $dismissed = DismissedTip::query()
            ->where('user_id', $user->id)
            ->pluck('tip_key')
            ->all();

        return array_values(array_diff($this->keys, $dismissed));
    }
}
