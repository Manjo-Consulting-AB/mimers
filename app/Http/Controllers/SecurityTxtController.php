<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * security.txt enligt RFC 9116 — M103 · [[ADR-0104 Säkerhetslöften]] § 1.
 *
 * Serveras av en rutt och inte som statisk fil: `Expires` är obligatoriskt och
 * räknas från nu, så filen går aldrig ut i tysthet.
 */
class SecurityTxtController extends Controller
{
    public function __invoke(): Response
    {
        $base = rtrim((string) config('app.url'), '/');
        $expires = now()->utc()->addMonthsNoOverflow(6)->format('Y-m-d\TH:i:s\Z');

        $body = "Contact: {$base}/contact?category=security\n"
            ."Policy: {$base}/security\n"
            ."Expires: {$expires}\n"
            ."Preferred-Languages: en, sv\n"
            ."Canonical: {$base}/.well-known/security.txt\n";

        return response($body, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
