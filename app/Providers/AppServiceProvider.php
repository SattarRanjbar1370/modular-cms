<?php

namespace App\Providers;

use App\Contracts\Core\AuditLogger;
use App\Contracts\Core\EventDispatcher;
use App\Contracts\Core\HealthStatus;
use App\Contracts\Core\ModuleRegistry;
use App\Contracts\Core\SiteConfiguration;
use App\Contracts\Core\VersionInfo;
use App\Contracts\Modules\CommentManager;
use App\Contracts\Modules\MediaManager;
use App\Contracts\Modules\MessageManager;
use App\Models\Agent;
use App\Models\User;
use App\Services\ApiTokenAuthenticator;
use App\Services\AuditLogService;
use App\Services\AuthorizationService;
use App\Services\CmsVersionService;
use App\Services\CommentManagerService;
use App\Services\HealthStatusService;
use App\Services\LaravelEventDispatcher;
use App\Services\MediaManagerService;
use App\Services\MessageManagerService;
use App\Services\ModuleRegistryService;
use App\Services\SettingsService;
use App\Services\SiteConfigurationService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Updater\Maintenance\MaintenanceCoordinator;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsService::class);
        $this->app->singleton(SiteConfiguration::class, SiteConfigurationService::class);
        $this->app->singleton(ModuleRegistry::class, ModuleRegistryService::class);
        $this->app->singleton(EventDispatcher::class, LaravelEventDispatcher::class);
        $this->app->singleton(AuditLogger::class, AuditLogService::class);
        $this->app->singleton(VersionInfo::class, CmsVersionService::class);
        $this->app->singleton(HealthStatus::class, HealthStatusService::class);
        $this->app->singleton(MediaManager::class, MediaManagerService::class);
        $this->app->singleton(CommentManager::class, CommentManagerService::class);
        $this->app->singleton(MessageManager::class, MessageManagerService::class);
        $this->app->singleton(MaintenanceCoordinator::class, fn (): MaintenanceCoordinator => new MaintenanceCoordinator((string) config('updater.maintenance_path', storage_path('updater/maintenance.lock'))));
    }

    public function boot(): void
    {
        Auth::viaRequest('api', fn (Request $request) => app(ApiTokenAuthenticator::class)->authenticate($request));

        Gate::before(function (User|Agent|null $actor, string $ability): ?bool {
            return $actor instanceof User || $actor instanceof Agent
                ? app(AuthorizationService::class)->allows($actor, $ability)
                : null;
        });

        RateLimiter::for('login', function (Request $request): Limit {
            return Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip());
        });

        RateLimiter::for('api', function (Request $request): Limit {
            $actor = $request->user('api');
            $token = $request->attributes->get('api_token');
            $limit = $token?->rate_limit_per_minute ?? $actor?->rate_limit_per_minute ?? 120;
            $key = $token?->getKey() ? 'token:'.$token->getKey() : 'actor:'.($actor?->getAuthIdentifier() ?? $request->ip());

            return Limit::perMinute(max(1, (int) $limit))->by($key);
        });
    }
}
