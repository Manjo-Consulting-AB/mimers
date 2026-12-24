<?php

namespace App\Support\Paddle;

use Illuminate\Support\Facades\Log;
use Sentry\Severity;
use Sentry\State\Scope;

use function Sentry\captureMessage;
use function Sentry\withScope;

/**
 * Larmar genom Sentry när något i betalflödet kräver en människa. Meddelandet
 * bär en orsak och Paddles id:n (`sub_…`, `evt_…`) — aldrig en
 * e-postadress, ett belopp eller innehållet i en händelse. Fingeravtrycket
 * är orsaken, så att Sentry samlar alla larm av samma slag i ett ärende.
 * Utan DSN är anropet verkningslöst.
 */
final class PaddleAlarm
{
    /**
     * @param  array<string, string|int|null>  $ids
     */
    public static function report(string $reason, array $ids = []): void
    {
        Log::warning('paddle.alarm', ['reason' => $reason] + $ids);

        withScope(function (Scope $scope) use ($reason, $ids): void {
            $scope->setFingerprint(['paddle', $reason]);

            captureMessage(
                'Paddle: '.$reason.($ids === [] ? '' : ' '.json_encode($ids)),
                Severity::warning(),
            );
        });
    }
}
