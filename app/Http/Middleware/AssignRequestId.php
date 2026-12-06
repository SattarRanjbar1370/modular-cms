<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AssignRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/*')) {
            $guard = Auth::guard('api');
            if (method_exists($guard, 'forgetUser')) {
                $guard->forgetUser();
            }
        }
        $requestId = (string) Str::uuid();
        $request->attributes->set('request_id', $requestId);
        $response = $next($request);

        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }
}
