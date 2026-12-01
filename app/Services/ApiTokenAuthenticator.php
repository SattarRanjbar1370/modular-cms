<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

class ApiTokenAuthenticator
{
    public function __construct(private readonly SecurityEventService $events) {}

    public function authenticate(Request $request): ?Authenticatable
    {
        $plainToken = $request->bearerToken();
        if (! $plainToken) {
            return null;
        }

        $token = ApiToken::query()->where('token_hash', hash('sha256', $plainToken))->first();
        if (! $token || ! $token->isUsable()) {
            $this->events->record('api_token.authentication_failed', null, false, ['reason' => 'invalid_or_expired_token'], request: $request);

            return null;
        }

        $actor = $token->tokenable;
        if (! $actor || ! method_exists($actor, 'isAccessActive') || ! $actor->isAccessActive()) {
            $this->events->record('api_token.authentication_failed', $actor instanceof Agent || $actor instanceof User ? $actor : null, false, ['reason' => 'inactive_account'], request: $request);

            return null;
        }

        if ($token->allowed_ips && ! in_array($request->ip(), $token->allowed_ips, true)) {
            $this->events->record('api_token.authentication_failed', $actor instanceof Agent || $actor instanceof User ? $actor : null, false, ['reason' => 'ip_not_allowed'], request: $request);

            return null;
        }

        $request->attributes->set('api_token', $token);
        $request->attributes->set('actor', $actor);
        $token->forceFill(['last_used_at' => now(), 'last_used_ip' => $request->ip()])->saveQuietly();
        if ($actor instanceof Agent) {
            $actor->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        $this->events->record('api_token.authenticated', $actor instanceof Agent || $actor instanceof User ? $actor : null, true, ['token_id' => $token->getKey()], request: $request);

        return $actor;
    }
}
