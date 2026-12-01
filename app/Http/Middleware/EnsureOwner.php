<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\OwnershipService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureOwner
{
    public function __construct(private readonly OwnershipService $ownership) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();
        if (! $user instanceof User || ! $this->ownership->isOwner($user)) {
            abort(403, 'Only the current system owner may perform this operation.');
        }

        return $next($request);
    }
}
