<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\GhlSyncService;
use App\Services\CurveSyncService;

class IntegrationSyncCommand extends Command
{
    protected $signature = 'integrations:sync';

    protected $description = 'Synchronize Curve Dental and GoHighLevel appointments and patients';

    public function handle(CurveSyncService $curveSyncService, GhlSyncService $ghlSyncService): int
    {
        $summaries = [
            $curveSyncService->syncPatients(),
            $curveSyncService->syncAppointments(),
            $ghlSyncService->syncAppointmentsFromGhl(),
        ];
        $hasErrors = false;

        foreach ($summaries as $summary) {
            $errors = (array) ($summary['errors'] ?? []);
            $ghlErrors = (int) ($summary['ghl_errors'] ?? 0);
            if ($errors !== [] || $ghlErrors > 0) {
                $hasErrors = true;
            }

            $this->line(sprintf(
                '%s: fetched %d, created %d, updated %d, skipped %d, GHL errors %d, errors %d',
                $summary['entity'] ?? 'unknown',
                (int) ($summary['fetched'] ?? 0),
                (int) ($summary['created'] ?? 0),
                (int) ($summary['updated'] ?? 0),
                (int) ($summary['skipped'] ?? 0),
                $ghlErrors,
                count($errors)
            ));

            foreach ($errors as $error) {
                $message = is_array($error) ? (string) ($error['message'] ?? json_encode($error)) : (string) $error;
                $id = is_array($error) && ! empty($error['id']) ? "[ID: {$error['id']}] " : '';
                $this->error("  - {$id}{$message}");
            }
        }

        return $hasErrors ? self::FAILURE : self::SUCCESS;
    }
}
