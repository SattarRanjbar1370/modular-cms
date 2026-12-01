<?php

namespace App\Providers;

use App\Models\Agent;
use App\Models\User;
use App\Services\ApiTokenAuthenticator;
use App\Services\AuthorizationService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Auth::viaRequest('api', fn (Request $request) => app(ApiTokenAuthenticator::class)->authenticate($request));

        Gate::before(function (User|Agent|null $actor, string $ability): ?bool {
            return $actor instanceof User || $actor instanceof Agent
                ? app(AuthorizationService::class)->allows($actor, $ability)
                : null;
        });

        RateLimiter::for('login', function (Request $request): Limit {
            return Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip());
        });

        RateLimiter::for('api', function (Request $request): Limit {
            $actor = $request->user('api');
            $token = $request->attributes->get('api_token');
            $limit = $token?->rate_limit_per_minute ?? $actor?->rate_limit_per_minute ?? 120;
            $key = $token?->getKey() ? 'token:'.$token->getKey() : 'actor:'.($actor?->getAuthIdentifier() ?? $request->ip());

            return Limit::perMinute(max(1, (int) $limit))->by($key);
        });
    }
}
