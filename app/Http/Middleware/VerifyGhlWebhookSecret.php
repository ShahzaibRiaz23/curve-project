<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyGhlWebhookSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $expectedSecret = (string) config('services.ghl.webhook_secret', '');
        $providedSecret = (string) $request->header('X-GHL-Webhook-Secret', '');

        if ($expectedSecret === '' || ! hash_equals($expectedSecret, $providedSecret)) {
            abort(403, 'Forbidden');
        }

        return $next($request);
    }
}
