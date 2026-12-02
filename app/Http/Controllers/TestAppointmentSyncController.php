<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\GhlSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TestAppointmentSyncController extends Controller
{
    public function __construct(
        protected GhlSyncService $ghlSyncService
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return response()->json([
            'ok'      => true,
            'message' => 'Test appointment sync endpoint ready',
        ], 200);
    }

    public function test(Request $request): JsonResponse
    {
        return $this($request);
    }
}