<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\User;
use App\Services\AgentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgentController extends Controller
{
    public function __construct(private readonly AgentService $agents) {}

    public function store(Request $request): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        $data = $request->validate([
            'identifier' => ['sometimes', 'string', 'max:100', 'alpha_dash', 'unique:agents,identifier'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'provider' => ['nullable', 'string', 'max:255'],
            'responsible_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'access_expires_at' => ['nullable', 'date'],
            'rate_limit_per_minute' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'operation_limit' => ['nullable', 'integer', 'min:1'],
            'operation_window_seconds' => ['nullable', 'integer', 'min:1'],
            'allowed_ips' => ['nullable', 'array'],
        ]);
        $agent = $this->agents->create($actor, $data);

        return response()->json(['agent' => $agent], 201);
    }

    public function show(Agent $agent): JsonResponse
    {
        return response()->json(['agent' => $agent]);
    }

    public function suspend(Request $request, Agent $agent): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        try {
            $this->agents->suspend($actor, $agent);
        } catch (\RuntimeException) {
            return response()->json(['message' => 'The agent operation is not permitted.'], 403);
        }

        return response()->json(['suspended' => true]);
    }

    public function activate(Request $request, Agent $agent): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        try {
            $this->agents->activate($actor, $agent);
        } catch (\RuntimeException) {
            return response()->json(['message' => 'The agent operation is not permitted.'], 403);
        }

        return response()->json(['active' => true]);
    }
}
