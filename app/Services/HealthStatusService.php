<?php

namespace App\Services;

use App\Contracts\Core\HealthStatus;
use Illuminate\Support\Facades\DB;

class HealthStatusService implements HealthStatus
{
    public function check(): array
    {
        $checks = ['application' => 'ok', 'database' => 'ok'];
        try {
            DB::select('select 1');
        } catch (\Throwable) {
            $checks['database'] = 'unavailable';
        }

        return [
            'status' => in_array('unavailable', $checks, true) ? 'degraded' : 'ok',
            'checks' => $checks,
        ];
    }
}
