<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\ApiToken;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ApiTokenService
{
    public function __construct(
        private readonly SecurityEventService $events,
        private readonly AuthorizationService $authorization,
    ) {}

    /** @return array{model: ApiToken, plain_text_token: string} */
    public function issue(User|Agent $tokenable, string $name, array $abilities, ?\DateTimeInterface $expiresAt = null, ?array $resourceScopes = null, ?User $createdBy = null): array
    {
        $abilities = array_values(array_unique(array_map('strval', $abilities)));
        if ($abilities === []) {
            throw new InvalidArgumentException('At least one token ability is required.');
        }

        $knownPermissions = Permission::query()->pluck('slug')->all();
        foreach ($abilities as $ability) {
            if ($ability !== '*' && ! in_array($ability, $knownPermissions, true) && ! (str_ends_with($ability, '.*') && collect($knownPermissions)->contains(fn (string $slug): bool => str_starts_with($slug, substr($ability, 0, -1))))) {
                throw new InvalidArgumentException('Token ability is not registered: '.$ability);
            }
        }

        foreach ($abilities as $ability) {
            if ($ability === '*') {
                if (! $this->authorization->isOwner($tokenable)) {
                    throw new InvalidArgumentException('A non-owner token cannot use the wildcard ability.');
                }

                continue;
            }

            $required = str_ends_with($ability, '.*')
                ? collect($knownPermissions)->filter(fn (string $slug): bool => str_starts_with($slug, substr($ability, 0, -1)))->all()
                : [$ability];
            foreach ($required as $permission) {
                if (! $this->authorization->allows($tokenable, $permission)) {
                    throw new InvalidArgumentException('Token ability exceeds the token owner account permissions.');
                }
            }
        }

        $plainToken = 'mc_'.Str::lower(bin2hex(random_bytes(32)));
        $model = ApiToken::create([
            'tokenable_type' => $tokenable->getMorphClass(),
            'tokenable_id' => $tokenable->getAuthIdentifier(),
            'name' => $name,
            'token_hash' => hash('sha256', $plainToken),
            'abilities' => $abilities,
            'resource_scopes' => $resourceScopes,
            'expires_at' => $expiresAt,
            'created_by_user_id' => $createdBy?->getKey(),
        ]);
        $this->events->record('api_token.created', $createdBy ?? $tokenable, true, ['token_id' => $model->getKey(), 'tokenable_type' => $model->tokenable_type], $tokenable);

        return ['model' => $model, 'plain_text_token' => $plainToken];
    }

    public function revoke(ApiToken $token, User|Agent|null $actor = null): void
    {
        $token->forceFill(['revoked_at' => now()])->save();
        $this->events->record('api_token.revoked', $actor instanceof User || $actor instanceof Agent ? $actor : null, true, ['token_id' => $token->getKey()], $token->tokenable);
    }

    /** @return array{model: ApiToken, plain_text_token: string} */
    public function rotate(ApiToken $token, User|Agent $tokenable, ?User $createdBy = null): array
    {
        $new = $this->issue($tokenable, $token->name, $token->abilities ?? [], $token->expires_at, $token->resource_scopes, $createdBy);
        $this->revoke($token, $createdBy);

        return $new;
    }
}
