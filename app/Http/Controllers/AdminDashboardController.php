<?php

namespace App\Http\Controllers;

use App\Contracts\Core\HealthStatus;
use App\Models\Comment;
use App\Models\Message;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use App\Services\AuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDashboardController extends Controller
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly HealthStatus $health,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User, 401);

        $can = fn (string $permission): bool => $this->authorization->allows($actor, $permission);

        return response()->json([
            'posts' => $can('posts.view') ? Post::query()->count() + Page::query()->count() : null,
            'active_users' => $can('users.view') ? User::query()->where('status', 'active')->count() : null,
            'pending_comments' => $can('comments.view') ? Comment::query()->where('status', 'pending')->count() : null,
            'unread_messages' => $can('messages.view') ? Message::query()->where('status', 'unread')->count() : null,
            'health' => $this->health->check(),
        ]);
    }
}
