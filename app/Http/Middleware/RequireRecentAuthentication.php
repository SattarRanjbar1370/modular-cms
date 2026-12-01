<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RequireRecentAuthentication
{
    public function handle(Request $request, Closure $next): Response
    {
        $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);
        if (! Auth::guard('web')->check() || $confirmedAt < now()->subMinutes(15)->timestamp) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Recent password confirmation is required.'], 423);
            }

            abort(423, 'Recent password confirmation is required.');
        }

        return $next($request);
    }
}
