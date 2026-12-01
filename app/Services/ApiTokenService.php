<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\ApiToken;
use App\Models\Permission;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ApiTokenService
{
    public function __construct(
        private readonly SecurityEventService $events,
        private readonly AuthorizationService $authorization,
    ) {}

    /** @return array{model: ApiToken, plain_text_token: string} */
    public function issue(User|Agent $tokenable, string $name, array $abilities, ?DateTimeInterface $expiresAt = null, ?array $resourceScopes = null, User|Agent|null $issuedBy = null, ?array $constraints = null): array
    {
        $issuer = $issuedBy ?? $tokenable;
        if (! $this->authorization->canIssueTokenFor($issuer, $tokenable)) {
            $this->events->record('api_token.issue_denied', $issuer, false, ['target_type' => $tokenable->getMorphClass(), 'target_id' => $tokenable->getKey()], $tokenable);
            $this->events->audit('api_token.issue_denied', $issuer, $tokenable, ['target_type' => $tokenable->getMorphClass(), 'target_id' => $tokenable->getKey()]);
            throw new AuthorizationException('The actor cannot issue a token for the selected account.');
        }

        return $this->create($tokenable, $name, $abilities, $expiresAt, $resourceScopes, $issuer, $constraints);
    }

    /** @return array{model: ApiToken, plain_text_token: string} */
    private function create(User|Agent $tokenable, string $name, array $abilities, ?DateTimeInterface $expiresAt, ?array $resourceScopes, User|Agent $issuer, ?array $constraints): array
    {
        $abilities = array_values(array_unique(array_map('strval', $abilities)));
        if ($abilities === []) {
            throw new InvalidArgumentException('At least one token ability is required.');
        }

        $knownPermissions = array_map('strval', Permission::query()->pluck('slug')->all());
        $this->validateAbilities($abilities, $knownPermissions, $tokenable, $issuer);
        $resourceScopes = $this->validateResourceScopes($resourceScopes, $abilities, $knownPermissions);
        $constraints = $this->validateConstraints($constraints);

        if ($expiresAt && Carbon::instance($expiresAt)->isPast()) {
            throw new InvalidArgumentException('A token expiration must be in the future.');
        }

        $plainToken = 'mc_'.Str::lower(bin2hex(random_bytes(32)));
        $model = ApiToken::create([
            'tokenable_type' => $tokenable->getMorphClass(),
            'tokenable_id' => $tokenable->getAuthIdentifier(),
            'name' => $name,
            'token_hash' => hash('sha256', $plainToken),
            'abilities' => $abilities,
            'resource_scopes' => $resourceScopes,
            'rate_limit_per_minute' => $constraints['rate_limit_per_minute'],
            'operation_limit' => $constraints['operation_limit'],
            'operation_window_seconds' => $constraints['operation_window_seconds'],
            'allowed_ips' => $constraints['allowed_ips'],
            'expires_at' => $expiresAt,
            'created_by_user_id' => $issuer instanceof User ? $issuer->getKey() : null,
        ]);
        $this->events->record('api_token.created', $issuer, true, ['token_id' => $model->getKey(), 'tokenable_type' => $model->tokenable_type], $tokenable);
        $this->events->audit('api_token.created', $issuer, $model, ['token_id' => $model->getKey(), 'tokenable_type' => $model->tokenable_type]);

        return ['model' => $model, 'plain_text_token' => $plainToken];
    }

    public function revoke(ApiToken $token, User|Agent $actor): void
    {
        if (! $this->authorization->canManageToken($actor, $token, 'tokens.revoke')) {
            $this->events->record('api_token.revoke_denied', $actor, false, ['token_id' => $token->getKey()], $token->tokenable);
            $this->events->audit('api_token.revoke_denied', $actor, $token, ['token_id' => $token->getKey()]);
            throw new AuthorizationException('The actor cannot revoke this token.');
        }

        DB::transaction(function () use ($token, $actor): void {
            $locked = ApiToken::query()->lockForUpdate()->findOrFail($token->getKey());
            $locked->forceFill(['revoked_at' => $locked->revoked_at ?? now()])->save();
            $locked->loadMissing('tokenable');
            $this->events->record('api_token.revoked', $actor, true, ['token_id' => $locked->getKey()], $locked->tokenable);
            $this->events->audit('api_token.revoked', $actor, $locked, ['token_id' => $locked->getKey()]);
        });
    }

    /** @return array{model: ApiToken, plain_text_token: string} */
    public function rotate(ApiToken $token, User|Agent $actor): array
    {
        $token->loadMissing('tokenable');
        if (! $this->authorization->canManageToken($actor, $token, 'tokens.rotate')) {
            $this->events->record('api_token.rotate_denied', $actor, false, ['token_id' => $token->getKey()], $token->tokenable);
            $this->events->audit('api_token.rotate_denied', $actor, $token, ['token_id' => $token->getKey()]);
            throw new AuthorizationException('The actor cannot rotate this token.');
        }
        if (! $token->isUsable()) {
            throw new InvalidArgumentException('An expired or revoked token cannot be rotated.');
        }

        $new = DB::transaction(function () use ($token, $actor): array {
            $locked = ApiToken::query()->lockForUpdate()->findOrFail($token->getKey());
            $locked->loadMissing('tokenable');
            if (! $locked->isUsable()) {
                throw new InvalidArgumentException('An expired or revoked token cannot be rotated.');
            }
            $target = $locked->tokenable;
            if (! $target instanceof User && ! $target instanceof Agent) {
                throw new InvalidArgumentException('The token owner is invalid.');
            }

            $new = $this->create($target, $locked->name, $locked->abilities ?? [], $locked->expires_at, $locked->resource_scopes, $actor, [
                'allowed_ips' => $locked->allowed_ips,
                'rate_limit_per_minute' => $locked->rate_limit_per_minute,
                'operation_limit' => $locked->operation_limit,
                'operation_window_seconds' => $locked->operation_window_seconds,
            ]);
            $locked->forceFill(['revoked_at' => now()])->save();
            $this->events->record('api_token.rotated', $actor, true, ['old_token_id' => $locked->getKey(), 'new_token_id' => $new['model']->getKey()], $target);
            $this->events->audit('api_token.rotated', $actor, $new['model'], ['old_token_id' => $locked->getKey(), 'new_token_id' => $new['model']->getKey()]);

            return $new;
        });

        return $new;
    }

    /** @param list<string> $abilities */
    private function validateAbilities(array $abilities, array $knownPermissions, User|Agent $tokenable, User|Agent $issuer): void
    {
        foreach ($abilities as $ability) {
            if ($ability !== '*' && ! in_array($ability, $knownPermissions, true) && ! (str_ends_with($ability, '.*') && collect($knownPermissions)->contains(fn (string $slug): bool => str_starts_with($slug, substr($ability, 0, -1))))) {
                throw new InvalidArgumentException('Token ability is not registered.');
            }
            if ($ability === '*' && (! $this->authorization->isOwner($tokenable) || ! $this->authorization->isOwner($issuer))) {
                throw new InvalidArgumentException('A wildcard token requires owner accounts.');
            }
        }

        foreach ($abilities as $ability) {
            $required = $ability === '*'
                ? $knownPermissions
                : (str_ends_with($ability, '.*')
                    ? collect($knownPermissions)->filter(fn (string $slug): bool => str_starts_with($slug, substr($ability, 0, -1)))->all()
                    : [$ability]);
            foreach ($required as $permission) {
                $issuerResourceType = $issuer->is($tokenable) ? null : $this->authorization->resourceType($tokenable);
                $issuerResourceId = $issuer->is($tokenable) ? null : (string) $tokenable->getKey();
                if (! $this->authorization->allowsForAccount($tokenable, $permission)
                    || ! $this->authorization->allows($issuer, $permission, null, $issuerResourceType, $issuerResourceId)) {
                    throw new InvalidArgumentException('Token abilities exceed the permitted account ceiling.');
                }
            }
        }
    }

    /** @param list<string> $abilities */
    private function validateResourceScopes(?array $resourceScopes, array $abilities, array $knownPermissions): ?array
    {
        if ($resourceScopes === null) {
            return null;
        }
        if (count($resourceScopes) > 50) {
            throw new InvalidArgumentException('Too many resource scopes.');
        }

        return array_map(function (mixed $scope) use ($abilities, $knownPermissions): array {
            if (! is_array($scope)) {
                throw new InvalidArgumentException('Each resource scope must be an object.');
            }
            $resourceType = $scope['resource_type'] ?? null;
            $resourceId = $scope['resource_id'] ?? null;
            $permissions = $scope['permissions'] ?? null;
            if (! is_string($resourceType) || $resourceType === '' || strlen($resourceType) > 100
                || ($resourceId !== null && (! is_scalar($resourceId) || strlen((string) $resourceId) > 255))
                || ! is_array($permissions) || $permissions === []) {
                throw new InvalidArgumentException('Each resource scope must contain a valid resource and permissions.');
            }
            $permissions = array_values(array_unique(array_map('strval', $permissions)));
            foreach ($permissions as $permission) {
                if ($permission !== '*' && ! in_array($permission, $knownPermissions, true)) {
                    throw new InvalidArgumentException('Resource scope permission is not registered.');
                }
                if (! $this->abilityCovers($abilities, $permission)) {
                    throw new InvalidArgumentException('Resource scope permission exceeds token abilities.');
                }
            }
            $startsAt = $this->normalizeDate($scope['starts_at'] ?? null);
            $endsAt = $this->normalizeDate($scope['ends_at'] ?? null);
            if ($startsAt && $endsAt && Carbon::parse($endsAt)->isBefore(Carbon::parse($startsAt))) {
                throw new InvalidArgumentException('Resource scope dates are invalid.');
            }

            return ['resource_type' => $resourceType, 'resource_id' => $resourceId === null ? null : (string) $resourceId, 'permissions' => $permissions, 'starts_at' => $startsAt, 'ends_at' => $endsAt];
        }, $resourceScopes);
    }

    /** @return array{allowed_ips: ?array, rate_limit_per_minute: ?int, operation_limit: ?int, operation_window_seconds: ?int} */
    private function validateConstraints(?array $constraints): array
    {
        $constraints ??= [];
        $allowedIps = $constraints['allowed_ips'] ?? null;
        if ($allowedIps !== null) {
            if (! is_array($allowedIps) || count($allowedIps) > 50) {
                throw new InvalidArgumentException('Token IP restrictions are invalid.');
            }
            $allowedIps = array_values(array_unique(array_map('strval', $allowedIps)));
            foreach ($allowedIps as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                    throw new InvalidArgumentException('Token IP restrictions are invalid.');
                }
            }
        }
        foreach (['rate_limit_per_minute', 'operation_limit', 'operation_window_seconds'] as $key) {
            if (($constraints[$key] ?? null) !== null && (! is_int($constraints[$key]) || $constraints[$key] < 1 || $constraints[$key] > 1000000)) {
                throw new InvalidArgumentException('Token operation limits are invalid.');
            }
        }
        if (($constraints['operation_limit'] ?? null) !== null && ($constraints['operation_window_seconds'] ?? null) === null) {
            throw new InvalidArgumentException('An operation window is required with an operation limit.');
        }

        return [
            'allowed_ips' => $allowedIps,
            'rate_limit_per_minute' => $constraints['rate_limit_per_minute'] ?? null,
            'operation_limit' => $constraints['operation_limit'] ?? null,
            'operation_window_seconds' => $constraints['operation_window_seconds'] ?? null,
        ];
    }

    private function abilityCovers(array $abilities, string $permission): bool
    {
        foreach ($abilities as $ability) {
            if ($ability === '*' || $ability === $permission || (str_ends_with($ability, '.*') && str_starts_with($permission, substr($ability, 0, -1)))) {
                return true;
            }
        }

        return false;
    }

    private function normalizeDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value)) {
            throw new InvalidArgumentException('Resource scope dates are invalid.');
        }

        try {
            return Carbon::parse($value)->toISOString();
        } catch (\Throwable) {
            throw new InvalidArgumentException('Resource scope dates are invalid.');
        }
    }
}
