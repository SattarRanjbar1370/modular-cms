<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Updater\Maintenance\MaintenanceCoordinator;
use Updater\Maintenance\MaintenanceException;

final class BlockWritesDuringMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array(strtoupper($request->method()), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        try {
            $lease = app(MaintenanceCoordinator::class)->beginWrite();
        } catch (MaintenanceException) {
            return response()->json(['message' => 'The CMS is temporarily unavailable for maintenance.'], 503, ['Retry-After' => '30']);
        }
        try {
            return $next($request);
        } finally {
            $lease->release();
        }
    }
}
