<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\AuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TokenController extends Controller
{
    public function __construct(
        private readonly ApiTokenService $tokens,
        private readonly AuthorizationService $authorization,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['string', 'max:100'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'resource_scopes' => ['nullable', 'array'],
        ]);
        $target = $actor;
        if ($request->filled('agent_id')) {
            $target = Agent::query()->findOrFail($request->integer('agent_id'));
            if (! $this->authorization->allows($actor, 'agents.view')) {
                abort(403);
            }
        }
        try {
            $result = $this->tokens->issue($target, $data['name'], $data['abilities'], $data['expires_at'] ?? null, $data['resource_scopes'] ?? null, $actor instanceof User ? $actor : null);
        } catch (\Throwable $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'token' => $result['plain_text_token'],
            'token_id' => $result['model']->getKey(),
            'name' => $result['model']->name,
            'expires_at' => $result['model']->expires_at,
        ], 201);
    }

    public function revoke(Request $request, ApiToken $token): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        if (! $this->authorization->allows($actor, 'tokens.revoke')) {
            abort(403);
        }
        $this->tokens->revoke($token, $actor);

        return response()->json(['revoked' => true]);
    }

    public function rotate(Request $request, ApiToken $token): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        if (! $this->authorization->allows($actor, 'tokens.rotate')) {
            abort(403);
        }
        $target = $token->tokenable;
        abort_unless($target instanceof User || $target instanceof Agent, 404);
        $result = $this->tokens->rotate($token, $target, $actor instanceof User ? $actor : null);

        return response()->json(['token' => $result['plain_text_token'], 'token_id' => $result['model']->getKey()], 201);
    }
}
