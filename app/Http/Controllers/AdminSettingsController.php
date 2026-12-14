<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class AdminSettingsController extends Controller
{
    public function __construct(private readonly SettingsService $settings) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);

        return response()->json(['settings' => $this->settings->listForActor($actor, $request->input('namespace'))]);
    }

    public function update(Request $request, string $settingKey): JsonResponse
    {
        $actor = $this->actor($request);
        try {
            $request->validate(['value' => ['present']]);
            $this->settings->update($actor, $settingKey, $request->input('value'));

            return response()->json(['setting' => $this->settings->getForActor($actor, $settingKey)]);
        } catch (AuthorizationException $exception) {
            return response()->json(['message' => 'تغییر این تنظیم مجاز نیست.'], 403);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => 'مقدار تنظیم معتبر نیست.'], 422);
        }
    }

    private function actor(Request $request): User|Agent
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);

        return $actor;
    }
}
