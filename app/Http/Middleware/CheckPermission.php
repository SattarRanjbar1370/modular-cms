<?php

namespace App\Http\Middleware;

use App\Models\Agent;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\AuthorizationService;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    public function __construct(private readonly AuthorizationService $authorization) {}

    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $actor = $request->user('api') ?? $request->user();
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        [$resourceType, $resourceId] = $this->routeResource($request);
        $token = $request->attributes->get('api_token');
        foreach ($permissions as $permission) {
            if (! $this->authorization->allows($actor, $permission, $token instanceof ApiToken ? $token : null, $resourceType, $resourceId)) {
                abort(403, 'The authenticated actor lacks the required permission.');
            }
        }

        return $next($request);
    }

    /** @return array{0: ?string, 1: ?string} */
    private function routeResource(Request $request): array
    {
        foreach ($request->route()?->parameters() ?? [] as $name => $parameter) {
            if ($name === 'media' && is_string($parameter) && preg_match('/\A[0-9a-f-]{36}\z/i', $parameter) === 1) {
                return ['media_asset', $parameter];
            }
            if ($name === 'gallery' && is_string($parameter) && preg_match('/\A[0-9a-f-]{36}\z/i', $parameter) === 1) {
                return ['gallery', $parameter];
            }
            $resource = $parameter instanceof ApiToken ? $parameter->tokenable : $parameter;
            if ($resource instanceof User || $resource instanceof Agent) {
                return [$this->authorization->resourceType($resource), (string) $resource->getKey()];
            }
            if ($resource instanceof Model) {
                return [strtolower(class_basename($resource)), (string) $resource->getKey()];
            }
        }

        return [null, null];
    }
}
