<?php

namespace App\Actions\Security;

use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Loggar ut en av användarens andra webbsessioner, se [[ADR-0104 Säkerhetslöften]]
 * § 2. Aktiva sessioner.
 *
 * **Raden hittas genom sin hash.** Ett sessions-id är en inloggning, så det
 * lämnar aldrig servern; vyn får `hash('sha256', $id)` och raderingen hashar
 * kandidaterna bland användarens EGNA, ej utgångna rader tills en matchar.
 * Urvalet är `user_id` först — en främmande rad finns därför aldrig bland
 * kandidaterna, och en okänd hash ger samma svar som en främmande rad.
 *
 * **Den aktuella sessionen går inte att radera här.** Den skulle logga ut
 * den som klickar; det är `POST /logout`s sak. Den ger samma 404 som en
 * okänd hash, så svaret avslöjar ingenting om vilken rad som är vilken.
 *
 * **En borttagen rad är en utloggad session**: nästa begäran med den kakan
 * möter en tom session. Ingen tvåfaktorkod krävs, eftersom raderingen gör
 * kontot säkrare och inte mindre säkert.
 *
 * **Raden i säkerhetsloggen bär bara det raden visade** — enhetsnamn och
 * IP-grupp, härledda av RecordSecurityEvent ur den raderade radens
 * `user_agent` och `ip_address` — och aldrig sessions-id eller hash.
 * Raderingen och loggraden ligger i samma transaktion.
 */
class RevokeSession
{
    public function __construct(
        private readonly RecordSecurityEvent $recordSecurityEvent,
    ) {}

    /**
     * Användarens egna, ej utgångna sessionsrader — samma urval som vyn visar.
     *
     * @return list<object{id: string, ip_address: ?string, user_agent: ?string, last_activity: int}>
     */
    public static function sessionsOf(User $user): array
    {
        /** @var list<object{id: string, ip_address: ?string, user_agent: ?string, last_activity: int}> $rows */
        $rows = DB::table(config('session.table'))
            ->where('user_id', $user->id)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->all();

        return $rows;
    }

    /**
     * @throws ModelNotFoundException Hashen är okänd, främmande eller den
     *                                aktuella sessionens. Blir `404`.
     */
    public function handle(User $user, string $currentSessionId, string $hash): void
    {
        $target = null;

        foreach (self::sessionsOf($user) as $row) {
            if (hash_equals(hash('sha256', $row->id), $hash)) {
                $target = $row;

                break;
            }
        }

        if ($target === null || $target->id === $currentSessionId) {
            throw (new ModelNotFoundException)->setModel(User::class);
        }

        DB::transaction(function () use ($user, $target): void {
            $deleted = DB::table(config('session.table'))
                ->where('id', $target->id)
                ->where('user_id', $user->id)
                ->delete();

            // Noll träffar: raden försvann mellan läsningen och raderingen,
            // och då finns inget att logga.
            if ($deleted === 0) {
                return;
            }

            // M126 · 623 · [[ADR-0116 Känd webbläsare och Kom ihåg mig]] § 7:
            // Laravel har EN remember-token per användare. Utan ett byte hade
            // webbläsaren kommit tillbaka med nästa begäran, ur en
            // remember-kaka vars session just raderats. Bytet ligger i samma
            // transaktion som raderingen: antingen är båda ogiltiga eller
            // ingen av dem.
            $user->setRememberToken(Str::random(60));
            $user->save();

            $this->recordSecurityEvent->handle(
                action: SecurityLog::ACTION_SESSION_REVOKED,
                user: $user,
                ip: $target->ip_address,
                userAgent: $target->user_agent,
            );
        });
    }
}
