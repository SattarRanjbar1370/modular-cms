<?php

namespace App\Http\Controllers;

use App\Contracts\Core\AuditLogger;
use App\Contracts\Core\HealthStatus;
use App\Contracts\Core\ModuleRegistry;
use App\Contracts\Core\VersionInfo;
use App\Models\Agent;
use App\Models\User;
use App\Services\AuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Throwable;
use Updater\Audit\NullAuditLogger;
use Updater\Cache\FileReleaseCache;
use Updater\Discovery\ReleaseDiscoveryService;
use Updater\Http\HostAllowlist;
use Updater\Http\NativeHttpTransport;
use Updater\Path\DocumentRootResolver;
use Updater\Provider\GitHubReleaseProvider;
use Updater\State\UpdateStateMachine;
use Updater\Version\VersionCatalog;

class SystemController extends Controller
{
    public function __construct(
        private readonly HealthStatus $health,
        private readonly ModuleRegistry $modules,
        private readonly VersionInfo $version,
        private readonly AuthorizationService $authorization,
        private readonly AuditLogger $audit,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        $actor = $this->actor($request);

        return response()->json([
            'version' => $this->version->details(),
            'health' => $this->health->check(),
            'modules' => array_map(fn ($module): array => [
                'slug' => $module->slug,
                'name' => $module->name,
                'version' => $module->version,
                'status' => $module->status,
                'is_core' => $module->is_core,
                'health' => $this->modules->health($module->slug),
            ], $this->modules->all()),
            'updater' => $this->updaterPayload($actor, true),
            'permissions' => [
                'can_manage_modules' => $this->authorization->allows($actor, 'system.manage'),
                'can_execute_updates' => $this->authorization->allows($actor, 'updates.execute'),
            ],
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($this->authorization->allows($actor, 'settings.view'), 403);

        return response()->json([
            'version' => $this->version->details(),
            'health' => $this->health->check(),
            'updater' => $this->updaterPayload($actor, false),
        ]);
    }

    public function updaterStatus(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($this->authorization->allows($actor, 'updates.view'), 403);

        return response()->json([
            'updater' => $this->updaterPayload($actor, true),
            'permissions' => ['can_execute_updates' => $this->authorization->allows($actor, 'updates.execute')],
        ]);
    }

    public function checkUpdater(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($this->authorization->allows($actor, 'updates.view'), 403);

        try {
            $installed = VersionCatalog::fromProjectRoot(base_path());
            $states = new UpdateStateMachine('idle');
            $provider = new GitHubReleaseProvider(
                new NativeHttpTransport(new HostAllowlist),
                (string) config('updater.github_owner'),
                (string) config('updater.github_repository'),
                new HostAllowlist,
                (int) config('updater.timeout_seconds', 10),
            );
            $result = (new ReleaseDiscoveryService(
                $provider,
                $installed,
                new FileReleaseCache((string) config('updater.cache_path')),
                $states,
                new NullAuditLogger,
                PHP_VERSION,
                (string) config('version.schema'),
                (int) config('updater.cache_ttl_seconds', 3600),
            ))->check($request->boolean('include_prerelease'), $request->boolean('force', true));

            return response()->json([
                'updater' => [...$this->updaterPayload($actor, true), 'state' => $states->current(), 'state_history' => $states->history()],
                'discovery' => [
                    'status' => $result->status,
                    'from_cache' => $result->fromCache,
                    'reason' => $result->reason,
                    'release' => $result->candidate === null ? null : [
                        'id' => $result->candidate->id,
                        'tag' => $result->candidate->tag,
                        'version' => $result->candidate->manifest->version()->value,
                        'prerelease' => $result->candidate->prerelease,
                        'published_at' => $result->candidate->publishedAt,
                        'release_date' => $result->candidate->manifest->toArray()['release_date'],
                        'changelog' => $result->candidate->manifest->toArray()['changelog'],
                        'target_schema_version' => $result->candidate->manifest->targetSchemaVersion(),
                        'database_changes' => count($result->candidate->manifest->databaseChanges()),
                    ],
                ],
            ]);
        } catch (Throwable) {
            return response()->json([
                'message' => 'بررسی نسخه جدید در حال حاضر انجام نشد؛ عملکرد اصلی سایت مختل نشده است.',
                'updater' => $this->updaterPayload($actor, true),
                'discovery' => ['status' => 'failed', 'from_cache' => false, 'reason' => 'provider_unavailable', 'release' => null],
            ], 503);
        }
    }

    public function setModule(Request $request, string $slug): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($this->authorization->allows($actor, 'system.manage'), 403);
        try {
            $module = $this->modules->setEnabled($slug, $request->boolean('enabled'));
            $this->audit->record('module.status_changed', $actor, $module, ['enabled' => $request->boolean('enabled')]);

            return response()->json(['module' => ['slug' => $module->slug, 'status' => $module->status]]);
        } catch (InvalidArgumentException) {
            return response()->json(['message' => 'تغییر وضعیت ماژول مجاز نیست.'], 422);
        }
    }

    private function actor(Request $request): User|Agent
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);

        return $actor;
    }

    /** @return array<string, mixed> */
    private function updaterPayload(User|Agent $actor, bool $includeOperations): array
    {
        $backupPath = (string) config('updater.backup_path', storage_path('updater/backups'));

        return [
            'state' => 'idle',
            'state_history' => ['idle'],
            'supported_states' => UpdateStateMachine::STATES,
            'current_version' => $this->version->details(),
            'schema_version' => (string) config('version.schema'),
            'provider' => [
                'type' => 'github',
                'repository' => (string) config('updater.github_owner').'/'.(string) config('updater.github_repository'),
            ],
            'operations' => $includeOperations ? $this->operationSummaries() : [],
            'backup' => [
                'available' => $this->isPrivateDirectoryAvailable($backupPath),
                'private' => true,
                'engine' => 'pdo-and-file-backup',
            ],
            'recovery' => [
                'available' => true,
                'requires_verified_backup' => true,
                'maintenance_preserved_on_failure' => true,
            ],
            'execution' => [
                'discovery' => true,
                'apply' => $this->authorization->allows($actor, 'updates.execute'),
                'requires_explicit_confirmation' => true,
                'message' => 'اجرای به‌روزرسانی فقط از موتور مستقل و پس از اعتبارسنجی بسته و بکاپ معتبر انجام می‌شود.',
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function operationSummaries(): array
    {
        $directory = (string) config('updater.operations_path', storage_path('updater/operations'));
        if (! $this->isPrivateDirectoryAvailable($directory)) {
            return [];
        }
        $files = glob(rtrim($directory, '\\/').DIRECTORY_SEPARATOR.'*.json') ?: [];
        usort($files, static fn (string $left, string $right): int => (int) @filemtime($right) <=> (int) @filemtime($left));
        $items = [];
        foreach (array_slice($files, 0, 20) as $file) {
            if (is_link($file)) {
                continue;
            }
            $data = json_decode((string) @file_get_contents($file), true);
            if (! is_array($data) || ! is_string($data['operation_id'] ?? null) || ! preg_match('/^[a-f0-9]{32}$/', $data['operation_id'])) {
                continue;
            }
            $items[] = [
                'operation_id' => $data['operation_id'],
                'mode' => in_array($data['mode'] ?? null, ['online', 'offline'], true) ? $data['mode'] : 'unknown',
                'status' => in_array($data['status'] ?? null, UpdateStateMachine::STATES, true) ? $data['status'] : 'unknown',
                'created_at' => is_string($data['created_at'] ?? null) ? $data['created_at'] : null,
                'updated_at' => is_string($data['updated_at'] ?? null) ? $data['updated_at'] : null,
                'error_code' => is_string($data['error_code'] ?? null) ? $data['error_code'] : null,
                'has_backup' => is_string($data['backup_path'] ?? null) && $data['backup_path'] !== '',
            ];
        }

        return $items;
    }

    private function isPrivateDirectoryAvailable(string $path): bool
    {
        try {
            DocumentRootResolver::assertOutside(base_path(), $path, public_path());
        } catch (Throwable) {
            return false;
        }

        return is_dir($path) && ! is_link($path);
    }
}
