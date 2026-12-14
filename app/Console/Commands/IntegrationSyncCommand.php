<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\GhlLocation;
use App\Services\CurveSyncService;
use App\Services\GhlSyncService;
use Illuminate\Console\Command;

class IntegrationSyncCommand extends Command
{
    protected $signature = 'integrations:sync {--only= : Run only one section (patients, appointments, ghl_appointments)} {--limit= : Limit number of items if supported}';

    protected $description = 'Synchronize Curve Dental and GoHighLevel appointments and patients';

    public function handle(CurveSyncService $curveSyncService, GhlSyncService $ghlSyncService): int
    {
        $only = strtolower(trim((string) $this->option('only')));
        $limitOption = $this->option('limit');
        $limit = ($limitOption !== null && $limitOption !== '' && is_numeric($limitOption))
            ? max(1, (int) $limitOption)
            : null;

        $validOnly = ['', 'patients', 'appointments', 'ghl_appointments'];
        if (!in_array($only, $validOnly, true)) {
            $this->error("Invalid --only value [{$only}]. Allowed: patients, appointments, ghl_appointments.");

            return self::FAILURE;
        }

        $summaries = [];

        if ($only === '' || $only === 'patients') {
            $summaries[] = $this->runSyncMethod($curveSyncService, 'syncPatients', $limit);
        }

        if ($only === '' || $only === 'appointments') {
            $summaries[] = $this->runSyncMethod($curveSyncService, 'syncAppointments', $limit);
        }

        if ($only === '' || $only === 'ghl_appointments') {
            $locations = GhlLocation::where('is_active', true)->orderBy('id')->get();

            if ($locations->isNotEmpty()) {
                foreach ($locations as $location) {
                    $scopedService = $ghlSyncService->forLocation($location);
                    $locationSummary = $this->runSyncMethod($scopedService, 'syncAppointmentsFromGhl', $limit);
                    $baseEntity = (string) ($locationSummary['entity'] ?? 'ghl_appointments');
                    $locationSummary['entity'] = "{$baseEntity} [{$location->name}]";
                    $summaries[] = $locationSummary;
                }
            } else {
                $summaries[] = $this->runSyncMethod($ghlSyncService, 'syncAppointmentsFromGhl', $limit);
            }
        }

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
                $id = is_array($error) && !empty($error['id']) ? "[ID: {$error['id']}] " : '';
                $this->error("  - {$id}{$message}");
            }
        }

        return $hasErrors ? self::FAILURE : self::SUCCESS;
    }

    protected function runSyncMethod(object $service, string $method, ?int $limit): array
    {
        if ($limit !== null && method_exists($service, $method)) {
            $reflection = new \ReflectionMethod($service, $method);
            if ($reflection->getNumberOfParameters() >= 1) {
                return (array) $service->{$method}($limit);
            }
        }

        return (array) $service->{$method}();
    }
}