<?php

namespace App\Http\Controllers\Api;

use App\Actions\Billing\ProcessPaddleEvent;
use App\Exceptions\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Models\PaddleEvent;
use App\Support\Paddle\PaddleConfig;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Paddles webhook — [[ADR-0139 Betalningen genom Paddle]] § Sanningen om
 * abonnemanget. Utan inloggning, som Mailguns: signaturen är
 * autentiseringen. `Paddle-Signature` bär `ts=…;h1=…`, och `h1` är
 * HMAC-SHA256 över `ts`, ett kolon och den RÅA kroppen, med
 * `PADDLE_WEBHOOK_SECRET` som nyckel. Flera `h1` kan förekomma (nyckelbyte),
 * en träff räcker. Tidsstämpeln får skilja högst 60 sekunder.
 *
 * Raden sparas utan innehåll — bara händelsens id, typ och de id:n den
 * gäller. Sedan behandlas den direkt; misslyckas det svarar rutten ändå 200,
 * eftersom Paddle inte ska skicka om en händelse vi redan har, och minutjobbet
 * (App\Console\ProcessesPaddleEvents) slutför den.
 */
class PaddleWebhookController extends Controller
{
    private const TOLERANCE_SECONDS = 60;

    public function __invoke(Request $request, ProcessPaddleEvent $process): Response
    {
        if (! PaddleConfig::enabled()) {
            abort(404);
        }

        $body = $request->getContent();

        if (! $this->authenticated((string) $request->header('Paddle-Signature'), $body)) {
            throw ApiException::make('auth.unauthenticated', [], 401);
        }

        $payload = json_decode($body, true);

        if (! is_array($payload)
            || ! is_string($payload['event_id'] ?? null) || $payload['event_id'] === ''
            || ! is_string($payload['event_type'] ?? null) || $payload['event_type'] === '') {
            throw ApiException::make('validation.invalid', [], 422);
        }

        $event = $this->store($payload);

        if ($event->processed_at === null) {
            try {
                $process->handle($event);
            } catch (Throwable) {
                // Raden ligger kvar obehandlad; jobbet tar den.
            }
        }

        return response('', 200);
    }

    private function authenticated(string $header, string $body): bool
    {
        $secret = PaddleConfig::webhookSecret();

        if ($secret === '' || $header === '') {
            return false;
        }

        $timestamp = null;
        $hashes = [];

        foreach (explode(';', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 'ts') {
                $timestamp = $value;
            } elseif ($key === 'h1' && $value !== '') {
                $hashes[] = $value;
            }
        }

        if ($timestamp === null || ! ctype_digit($timestamp) || $hashes === []) {
            return false;
        }

        if (abs(now()->getTimestamp() - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.':'.$body, $secret);

        $matched = false;

        foreach ($hashes as $given) {
            if (hash_equals($expected, $given)) {
                $matched = true;
            }
        }

        return $matched;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function store(array $payload): PaddleEvent
    {
        $existing = PaddleEvent::query()->where('event_id', $payload['event_id'])->first();

        if ($existing !== null) {
            return $existing;
        }

        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $type = (string) $payload['event_type'];
        $id = $this->id($data['id'] ?? null);

        $subscriptionId = null;
        $transactionId = null;
        $adjustmentId = null;

        if (str_starts_with($type, 'subscription.')) {
            $subscriptionId = $id;
            $transactionId = $this->id($data['transaction_id'] ?? null);
        } elseif (str_starts_with($type, 'transaction.')) {
            $transactionId = $id;
            $subscriptionId = $this->id($data['subscription_id'] ?? null);
        } elseif (str_starts_with($type, 'adjustment.')) {
            $adjustmentId = $id;
            $transactionId = $this->id($data['transaction_id'] ?? null);
            $subscriptionId = $this->id($data['subscription_id'] ?? null);
        }

        try {
            $occurredAt = isset($payload['occurred_at']) && is_string($payload['occurred_at'])
                ? Carbon::parse($payload['occurred_at'])
                : now();
        } catch (Throwable) {
            $occurredAt = now();
        }

        try {
            return PaddleEvent::query()->create([
                'event_id' => mb_substr((string) $payload['event_id'], 0, 40),
                'event_type' => mb_substr($type, 0, 60),
                'subscription_id' => $subscriptionId,
                'transaction_id' => $transactionId,
                'adjustment_id' => $adjustmentId,
                'occurred_at' => $occurredAt,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Två leveranser av samma händelse samtidigt.
            return PaddleEvent::query()->where('event_id', $payload['event_id'])->firstOrFail();
        }
    }

    /** Paddles id:n är `prefix_` och tecken; allt annat sparas inte. */
    private function id(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[a-z]{3,4}_[0-9A-Za-z]{1,35}$/', $value) === 1 ? $value : null;
    }
}
