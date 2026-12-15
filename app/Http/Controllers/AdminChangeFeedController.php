<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\User;
use App\Services\AdminChangeFeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminChangeFeedController extends Controller
{
    public function __invoke(Request $request, AdminChangeFeedService $feed): JsonResponse
    {
        $actor = $request->user('web') ?? $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        abort_unless($feed->canPoll($actor), 403);

        $rawCursor = $request->query('cursor', '0');
        if (! is_string($rawCursor) || ! ctype_digit($rawCursor)) {
            return response()->json(['message' => 'نشانگر تغییرات نامعتبر است.'], 422);
        }

        return response()->json($feed->poll(
            $actor,
            (int) $rawCursor,
            (int) $request->query('limit', 50),
        ));
    }
}
