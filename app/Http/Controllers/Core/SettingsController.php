<?php

namespace App\Http\Controllers\Core;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class SettingsController extends Controller
{
    public function __construct(private readonly SettingsService $settings) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        $data = $request->validate(['namespace' => ['sometimes', 'string', 'max:100']]);

        return response()->json(['settings' => $this->settings->listForActor($actor, $data['namespace'] ?? null)]);
    }

    public function show(Request $request, string $settingKey): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);

        try {
            return response()->json(['setting' => $this->settings->getForActor($actor, $settingKey)]);
        } catch (AuthorizationException) {
            return response()->json(['message' => 'The setting is not available.'], 403);
        } catch (InvalidArgumentException) {
            return response()->json(['message' => 'The requested setting does not exist.'], 404);
        }
    }

    public function update(Request $request, string $settingKey): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        $data = $request->validate(['value' => ['present']]);

        try {
            $this->settings->update($actor, $settingKey, $data['value']);
        } catch (AuthorizationException) {
            return response()->json(['message' => 'The setting change is not permitted.'], 403);
        } catch (InvalidArgumentException) {
            return response()->json(['message' => 'The setting value is invalid or protected.'], 422);
        }

        return response()->json(['setting' => $this->settings->getForActor($actor, $settingKey)]);
    }
}
