<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\OwnershipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OwnershipController extends Controller
{
    public function __construct(private readonly OwnershipService $ownership) {}

    public function transfer(Request $request): JsonResponse
    {
        $currentOwner = $request->user('web');
        abort_unless($currentOwner instanceof User, 401);
        $data = $request->validate(['new_owner_id' => ['required', 'integer', 'exists:users,id']]);
        $newOwner = User::query()->findOrFail($data['new_owner_id']);
        $this->ownership->transfer($currentOwner, $newOwner);

        return response()->json(['transferred' => true]);
    }
}
