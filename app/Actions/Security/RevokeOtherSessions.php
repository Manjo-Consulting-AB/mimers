<?php

namespace App\Actions\Security;

use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Loggar ut alla användarens andra webbsessioner — knappen *Sign out
 * everywhere else* på `/settings/security`, se [[ADR-0116 Känd webbläsare och
 * Kom ihåg mig]] § 7 och [[ADR-0104 Säkerhetslöften]] § 2.
 *
 * **Varför knappen finns även när listan är tom.** En ihågkommen webbläsare
 * vars session gått ut står inte bland `sessions`-raderna, men dess
 * remember-kaka öppnar en ny session vid nästa begäran. Att bara kunna ta bort
 * synliga rader hade lämnat den vägen öppen. Knappen tar därför bort varje
 * rad utom den aktuella OCH byter `user.remember_token`, så att varje
 * ihågkommen webbläsare — den här inräknad — måste logga in igen när dess
 * session går ut.
 *
 * **Den aktuella sessionen rörs inte.** Den som klickar ska inte loggas ut av
 * knappen; det är `POST /logout`s sak. Den behåller sin rad och sitt id.
 *
 * **En rad i säkerhetsloggen**, `auth.session_revoked` med
 * `meta.scope = others`. Raden bär den handlande användaren och requestens
 * enhetsnamn och IP-grupp — aldrig ett sessions-id, en hash eller ett token.
 * Den skrivs även när det inte fanns några andra rader: det som hände då var
 * att remember-kakorna gjordes ogiltiga.
 *
 * Raderingen, tokenbytet och loggraden ligger i samma transaktion.
 */
class RevokeOtherSessions
{
    public function __construct(
        private readonly RecordSecurityEvent $recordSecurityEvent,
    ) {}

    public function handle(
        User $user,
        string $currentSessionId,
        ?string $ip = null,
        ?string $userAgent = null,
    ): void {
        DB::transaction(function () use ($user, $currentSessionId, $ip, $userAgent): void {
            DB::table(config('session.table'))
                ->where('user_id', $user->id)
                ->where('id', '!=', $currentSessionId)
                ->delete();

            // En token per användare: bytet glömmer alla ihågkomna
            // webbläsare på en gång, även de som inte syns i listan.
            $user->setRememberToken(Str::random(60));
            $user->save();

            $this->recordSecurityEvent->handle(
                action: SecurityLog::ACTION_SESSION_REVOKED,
                user: $user,
                ip: $ip,
                userAgent: $userAgent,
                meta: ['scope' => 'others'],
            );
        });
    }
}
