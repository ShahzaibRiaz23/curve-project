<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\CurveSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class CurveSyncController extends Controller
{
    public function __construct(
        protected CurveSyncService $curveSyncService
    ) {}

    public function all(Request $request): JsonResponse
    {
        return $this->runSyncMethod('all', fn (): array => $this->curveSyncService->syncAll());
    }

    public function clinics(Request $request): JsonResponse
    {
        return $this->runSyncMethod('clinics', fn (): array => $this->curveSyncService->syncClinics());
    }

    public function operatories(Request $request): JsonResponse
    {
        return $this->runSyncMethod('operatories', fn (): array => $this->curveSyncService->syncOperatories());
    }

    public function providers(Request $request): JsonResponse
    {
        return $this->runSyncMethod('providers', fn (): array => $this->curveSyncService->syncProviders());
    }

    public function appointmentTags(Request $request): JsonResponse
    {
        return $this->runSyncMethod('appointmentTags', fn (): array => $this->curveSyncService->syncAppointmentTags());
    }

    protected function runSyncMethod(string $section, callable $sync): JsonResponse
    {
        try {
            return response()->json($sync(), 200);
        } catch (Throwable $e) {
            Log::error("CurveSyncController [{$section}] failed: " . $e->getMessage());

            return response()->json([
                'ok'      => false,
                'section' => $section,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}