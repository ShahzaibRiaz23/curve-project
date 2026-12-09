<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\GhlSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class GhlWebhookController extends Controller
{
    public function handle(Request $request, GhlSyncService $ghlSyncService): JsonResponse
    {
        $payload = $request->all();

        Log::info('Incoming GHL webhook', [
            'keys' => array_keys($payload),
        ]);

        try {
            $result = $ghlSyncService->handleWebhookPayload($payload);

            return response()->json([
                'ok'     => true,
                'result' => $result,
            ], 200);
        } catch (Throwable $e) {
            Log::error('GHL webhook handling failed.', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'event_type' => $payload['type'] ?? $payload['event'] ?? null,
            ]);

            return response()->json([
                'ok'      => false,
                'message' => 'Webhook processing failed',
            ], 500);
        }
    }
}
