<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OperationRateLimit
{
    public function __construct(private readonly RateLimiter $limiter) {}

    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user('api');
        $token = $request->attributes->get('api_token');
        $limit = $token?->operation_limit ?? $actor?->operation_limit;
        $window = $token?->operation_window_seconds ?? $actor?->operation_window_seconds;
        if ($limit && $window) {
            $key = 'operations:'.($token?->getKey() ?? $actor?->getAuthIdentifier()).':'.$request->path();
            if ($this->limiter->tooManyAttempts($key, $limit)) {
                return response()->json(['message' => 'The operation rate limit has been exceeded.'], 429);
            }
            $this->limiter->hit($key, $window);
        }

        return $next($request);
    }
}
