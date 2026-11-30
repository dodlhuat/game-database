<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Solange Zahlungen pausiert sind (config app.payments_disabled), lassen sich
 * keine Mitgliedschaften abschließen und keine Tokens kaufen. Webhook und
 * Rückkehrseite bleiben bewusst offen, damit bereits gestartete Zahlungen
 * noch verbucht werden.
 */
class EnsurePaymentsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('app.payments_disabled')) {
            return response()->json([
                'message' => 'Mitgliedschaften und Token-Käufe sind derzeit noch nicht möglich.',
                'reason' => 'payments_disabled',
            ], 503);
        }

        return $next($request);
    }
}
