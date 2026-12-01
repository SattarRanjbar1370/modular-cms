<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class TokenController extends Controller
{
    public function __construct(
        private readonly ApiTokenService $tokens,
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
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'agent_id' => ['nullable', 'integer', 'exists:agents,id'],
            'allowed_ips' => ['nullable', 'array', 'max:50'],
            'allowed_ips.*' => ['ip'],
            'rate_limit_per_minute' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'operation_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'operation_window_seconds' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);
        if (isset($data['user_id'], $data['agent_id'])) {
            return response()->json(['message' => 'Choose only one token target.'], 422);
        }
        $target = $actor;
        if (isset($data['user_id'])) {
            $target = User::query()->findOrFail($data['user_id']);
        } elseif (isset($data['agent_id'])) {
            $target = Agent::query()->findOrFail($request->integer('agent_id'));
        }
        try {
            $result = $this->tokens->issue(
                $target,
                $data['name'],
                $data['abilities'],
                $data['expires_at'] ?? null,
                $data['resource_scopes'] ?? null,
                $actor,
                [
                    'allowed_ips' => $data['allowed_ips'] ?? null,
                    'rate_limit_per_minute' => $data['rate_limit_per_minute'] ?? null,
                    'operation_limit' => $data['operation_limit'] ?? null,
                    'operation_window_seconds' => $data['operation_window_seconds'] ?? null,
                ],
            );
        } catch (InvalidArgumentException) {
            return response()->json(['message' => 'The token request is invalid.'], 422);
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
        $this->tokens->revoke($token, $actor);

        return response()->json(['revoked' => true]);
    }

    public function rotate(Request $request, ApiToken $token): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        try {
            $result = $this->tokens->rotate($token, $actor);
        } catch (InvalidArgumentException) {
            return response()->json(['message' => 'The token cannot be rotated.'], 422);
        }

        return response()->json(['token' => $result['plain_text_token'], 'token_id' => $result['model']->getKey()], 201);
    }
}
