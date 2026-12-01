<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\User;
use App\Services\AuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IdentityController extends Controller
{
    public function __construct(private readonly AuthorizationService $authorization) {}

    public function me(Request $request): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);

        return response()->json([
            'type' => $actor instanceof User ? 'human' : 'agent',
            'identity' => $actor->only(['id', 'name', 'status', 'access_expires_at']),
            'permissions' => $this->authorization->effectivePermissions($actor),
            'token_id' => $request->attributes->get('api_token')?->getKey(),
        ]);
    }
}
