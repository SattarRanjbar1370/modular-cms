<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\User;
use App\Services\UserAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function __construct(private readonly UserAccountService $users) {}

    public function store(Request $request): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12'],
            'access_expires_at' => ['nullable', 'date'],
        ]);
        $user = $this->users->create($actor, $data);

        return response()->json(['user' => $user->only(['id', 'name', 'email', 'status', 'access_expires_at'])], 201);
    }

    public function suspend(Request $request, User $user): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        try {
            $this->users->suspend($actor, $user);
        } catch (\RuntimeException) {
            return response()->json(['message' => 'The user operation is not permitted.'], 403);
        }

        return response()->json(['suspended' => true]);
    }

    public function activate(Request $request, User $user): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        try {
            $this->users->activate($actor, $user);
        } catch (\RuntimeException) {
            return response()->json(['message' => 'The user operation is not permitted.'], 403);
        }

        return response()->json(['active' => true]);
    }
}
