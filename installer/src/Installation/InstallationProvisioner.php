<?php

declare(strict_types=1);

namespace Installer\Installation;

use App\Support\CoreSettingsCatalog;
use App\Support\PermissionCatalog;
use Installer\Database\DatabaseConfig;
use Installer\Database\DatabaseInspectionResult;
use Installer\Database\DatabasePreflight;
use Installer\Database\SchemaContract;
use Installer\Security\SetupTokenStore;
use Installer\Sql\SqlRunner;
use Installer\State\InstallationJournal;
use Installer\State\InstallationMarker;
use Installer\State\InstallationState;
use Installer\Support\Paths;
use PDO;
use Throwable;

final class InstallationProvisioner
{
    public function __construct(
        private readonly Paths $paths,
        private readonly InstallationMarker $marker,
        private readonly InstallationJournal $journal,
        private readonly EnvironmentFileWriter $environment,
        private readonly InstallationState $state,
        private readonly SetupTokenStore $tokens,
        private readonly DatabasePreflight $preflight,
        private readonly SqlRunner $sqlRunner,
        private readonly string $coreVersion,
        private readonly ?string $catalogRoot = null,
    ) {}

    public function complete(PDO $pdo, DatabaseConfig $database, InstallationInput $input): InstallationResult
    {
        if ($this->marker->isInstalled()) {
            throw new InstallationException('CMS_ALREADY_INSTALLED', 'The installation marker is active.');
        }

        $journal = $this->journal->current();
        $owner = $this->owner($pdo);
        $userCount = $this->userCount($pdo);
        $environmentHash = null;
        $recovered = $journal !== null;

        if ($journal !== null) {
            $this->assertJournal($journal, $input);
            $environmentHash = (string) ($journal['environment_hash'] ?? '');
            $this->environment->assertMatches($environmentHash, $database, $input);
            if ($owner !== null) {
                $this->assertProvisionedOwner($pdo, $owner, $journal, $input, $environmentHash);
            } elseif ($userCount > 0) {
                throw new InstallationException('INSTALLATION_OWNERSHIP_AMBIGUOUS', 'The database contains users without a recoverable installation journal.');
            } elseif (($journal['stage'] ?? null) === 'database_provisioned') {
                throw new InstallationException('INSTALLATION_RECOVERY_REQUIRED', 'The installation journal says the owner was created, but the owner record is missing.');
            }
        } elseif ($owner !== null || $userCount > 0) {
            $environmentHash = $this->existingEnvironmentHash();
            if ($owner !== null && $environmentHash !== null && $this->hasProvisioningEvidence($pdo, $owner, $input, $environmentHash)) {
                $recovered = true;
                $journal = [
                    'stage' => 'database_provisioned',
                    'installation_fingerprint' => $input->fingerprint(),
                    'owner_email_hash' => hash('sha256', $input->ownerEmail),
                    'owner_id' => (int) $owner['id'],
                    'environment_hash' => $environmentHash,
                    'updated_at' => gmdate(DATE_ATOM),
                ];
                $this->environment->assertMatches($environmentHash, $database, $input);
                $this->journal->write($journal);
            } else {
                throw new InstallationException('INSTALLATION_OWNERSHIP_AMBIGUOUS', 'The database already contains installation data and cannot be claimed safely.');
            }
        } else {
            if (is_file($this->paths->environmentFile()) || is_link($this->paths->environmentFile())) {
                throw new InstallationException('INSTALLATION_ENV_EXISTS', 'An existing environment file will not be overwritten.');
            }
            $environmentHash = $this->environment->create($database, $input);
            $journal = [
                'stage' => 'prepared',
                'installation_fingerprint' => $input->fingerprint(),
                'owner_email_hash' => hash('sha256', $input->ownerEmail),
                'environment_hash' => $environmentHash,
                'updated_at' => gmdate(DATE_ATOM),
            ];
            $this->journal->write($journal);
        }

        $this->state->beginInstallation();

        try {
            $this->sqlRunner->run($pdo, $database);
            $inspection = $this->preflight->inspect($pdo);
            $this->assertInitialized($inspection);

            $owner = $this->owner($pdo);
            if ($owner === null) {
                $ownerId = $this->provision($pdo, $input, (string) $environmentHash);
                $owner = $this->owner($pdo);
                if ($owner === null || (int) $owner['id'] !== $ownerId) {
                    throw new InstallationException('INSTALLATION_OWNER_FAILED', 'The owner record could not be verified.');
                }
                $journal = [
                    'stage' => 'database_provisioned',
                    'installation_fingerprint' => $input->fingerprint(),
                    'owner_email_hash' => hash('sha256', $input->ownerEmail),
                    'owner_id' => $ownerId,
                    'environment_hash' => $environmentHash,
                    'updated_at' => gmdate(DATE_ATOM),
                ];
                $this->journal->write($journal);
            } else {
                $this->assertProvisionedOwner($pdo, $owner, $journal ?? [], $input, (string) $environmentHash);
            }

            $this->environment->assertMatches((string) $environmentHash, $database, $input);
            $this->marker->activate();
            $this->tokens->invalidate();
            $this->journal->clear();
            $this->state->recordInstalled();

            return new InstallationResult((int) $owner['id'], (string) $owner['email'], $recovered);
        } catch (InstallationException $exception) {
            $this->state->recordFailure($exception->errorCode());
            throw $exception;
        } catch (Throwable) {
            $this->state->recordFailure('INSTALLATION_FAILED');
            throw new InstallationException('INSTALLATION_FAILED', 'The installation could not be completed safely.');
        }
    }

    private function provision(PDO $pdo, InstallationInput $input, string $environmentHash): int
    {
        $this->loadCatalogs();
        $passwordHash = password_hash($input->ownerPassword, PASSWORD_BCRYPT, ['cost' => 12]);
        if (! is_string($passwordHash)) {
            throw new InstallationException('INSTALLATION_OWNER_FAILED', 'The owner password could not be protected.');
        }
        $now = gmdate('Y-m-d H:i:s');
        $fingerprint = $input->fingerprint();

        try {
            $pdo->beginTransaction();
            if ($this->owner($pdo) !== null || $this->userCount($pdo) > 0) {
                throw new InstallationException('INSTALLATION_OWNERSHIP_AMBIGUOUS', 'The database ownership changed during installation.');
            }
            $permissions = $this->syncPermissions($pdo, $now);
            $roles = $this->syncRoles($pdo, $now);
            $statement = $pdo->prepare('INSERT INTO `users` (`name`, `email`, `password`, `status`, `created_at`, `updated_at`) VALUES (:name, :email, :password, \'active\', :created_at, :updated_at)');
            $statement->execute(['name' => $input->ownerName, 'email' => $input->ownerEmail, 'password' => $passwordHash, 'created_at' => $now, 'updated_at' => $now]);
            $ownerId = (int) $pdo->lastInsertId();
            $rolePermission = $pdo->prepare('INSERT INTO `role_permissions` (`role_id`, `permission_id`, `effect`, `starts_at`, `ends_at`) VALUES (:role_id, :permission_id, \'allow\', NULL, NULL) ON DUPLICATE KEY UPDATE `effect` = \'allow\', `starts_at` = NULL, `ends_at` = NULL');
            foreach ($permissions as $permission) {
                foreach ($roles as $role) {
                    foreach ($role['patterns'] as $pattern) {
                        if (! PermissionCatalog::matches((string) $pattern, (string) $permission['slug'])) {
                            continue;
                        }
                        $rolePermission->execute(['role_id' => $role['id'], 'permission_id' => $permission['id']]);
                        break;
                    }
                }
            }
            $ownerRoleId = (int) $roles['owner']['id'];
            $roleUser = $pdo->prepare('INSERT INTO `role_user` (`user_id`, `role_id`, `effect`, `starts_at`, `ends_at`) VALUES (:user_id, :role_id, \'allow\', NULL, NULL)');
            $roleUser->execute(['user_id' => $ownerId, 'role_id' => $ownerRoleId]);
            $ownerRecord = $pdo->prepare('INSERT INTO `site_owners` (`id`, `user_id`, `created_at`, `updated_at`) VALUES (1, :user_id, :created_at, :updated_at)');
            $ownerRecord->execute(['user_id' => $ownerId, 'created_at' => $now, 'updated_at' => $now]);
            $this->syncSettings($pdo, $input, $now);
            $this->syncModules($pdo, $now);
            $metadata = json_encode([
                'installation_fingerprint' => $fingerprint,
                'environment_hash' => $environmentHash,
                'owner_id' => $ownerId,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            $event = $pdo->prepare('INSERT INTO `security_events` (`id`, `event`, `subject_type`, `subject_id`, `success`, `metadata`, `created_at`) VALUES (:id, \'installation.provisioned\', \'user\', :subject_id, 1, :metadata, :created_at)');
            $event->execute(['id' => $this->uuid(), 'subject_id' => (string) $ownerId, 'metadata' => $metadata, 'created_at' => $now]);
            $audit = $pdo->prepare('INSERT INTO `audit_logs` (`action`, `target_type`, `target_id`, `metadata`, `created_at`, `updated_at`) VALUES (\'installation.provisioned\', \'user\', :target_id, :metadata, :created_at, :updated_at)');
            $audit->execute(['target_id' => (string) $ownerId, 'metadata' => $metadata, 'created_at' => $now, 'updated_at' => $now]);
            $pdo->commit();

            return $ownerId;
        } catch (InstallationException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        } catch (Throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new InstallationException('INSTALLATION_OWNER_FAILED', 'The owner and initial CMS data could not be created.');
        }
    }

    /** @return array<string, int> */
    private function syncPermissions(PDO $pdo, string $now): array
    {
        $permissions = [];
        $statement = $pdo->prepare('SELECT `id` FROM `permissions` WHERE `slug` = :slug');
        $insert = $pdo->prepare('INSERT INTO `permissions` (`slug`, `domain`, `action`, `description`, `is_owner_only`, `is_future`, `created_at`, `updated_at`) VALUES (:slug, :domain, :action, :description, :is_owner_only, :is_future, :created_at, :updated_at)');
        $update = $pdo->prepare('UPDATE `permissions` SET `domain` = :domain, `action` = :action, `description` = :description, `is_owner_only` = :is_owner_only, `is_future` = :is_future, `updated_at` = :updated_at WHERE `id` = :id');
        foreach (PermissionCatalog::definitions() as $definition) {
            $statement->execute(['slug' => $definition['slug']]);
            $id = $statement->fetchColumn();
            $values = ['domain' => $definition['domain'], 'action' => $definition['action'], 'description' => $definition['description'], 'is_owner_only' => (int) $definition['is_owner_only'], 'is_future' => (int) $definition['is_future'], 'updated_at' => $now];
            if ($id === false) {
                $insert->execute(['slug' => $definition['slug'], ...$values, 'created_at' => $now]);
                $id = $pdo->lastInsertId();
            } else {
                $update->execute([...$values, 'id' => (int) $id]);
            }
            $permissions[] = ['id' => (int) $id, 'slug' => (string) $definition['slug']];
        }

        return $permissions;
    }

    /** @return array<string, array{id:int,patterns:list<string>}> */
    private function syncRoles(PDO $pdo, string $now): array
    {
        $roles = [];
        $statement = $pdo->prepare('SELECT `id` FROM `roles` WHERE `slug` = :slug');
        $insert = $pdo->prepare('INSERT INTO `roles` (`name`, `slug`, `subject_type`, `is_system`, `is_owner_role`, `created_at`, `updated_at`) VALUES (:name, :slug, :subject_type, 1, :is_owner_role, :created_at, :updated_at)');
        $update = $pdo->prepare('UPDATE `roles` SET `name` = :name, `subject_type` = :subject_type, `is_system` = 1, `is_owner_role` = :is_owner_role, `updated_at` = :updated_at WHERE `id` = :id');
        foreach (PermissionCatalog::roles() as $definition) {
            $statement->execute(['slug' => $definition['slug']]);
            $id = $statement->fetchColumn();
            $values = ['name' => $definition['name'], 'subject_type' => $definition['subject_type'], 'is_owner_role' => (int) $definition['is_owner_role'], 'updated_at' => $now];
            if ($id === false) {
                $insert->execute(['slug' => $definition['slug'], ...$values, 'created_at' => $now]);
                $id = $pdo->lastInsertId();
            } else {
                $update->execute([...$values, 'id' => (int) $id]);
            }
            $roles[(string) $definition['slug']] = ['id' => (int) $id, 'patterns' => $definition['patterns']];
        }

        return $roles;
    }

    private function syncSettings(PDO $pdo, InstallationInput $input, string $now): void
    {
        $values = [
            'site.title' => $input->siteName,
            'site.url' => $input->siteUrl,
            'site.locale' => $input->locale,
            'site.timezone' => $input->timezone,
        ];
        $select = $pdo->prepare('SELECT `id` FROM `settings` WHERE `namespace` = :namespace AND `key` = :key');
        $insert = $pdo->prepare('INSERT INTO `settings` (`namespace`, `key`, `type`, `value`, `default_value`, `validation_rules`, `description`, `is_public`, `is_sensitive`, `is_protected`, `created_at`, `updated_at`) VALUES (:namespace, :key, :type, :value, :default_value, :validation_rules, :description, :is_public, :is_sensitive, :is_protected, :created_at, :updated_at)');
        $update = $pdo->prepare('UPDATE `settings` SET `type` = :type, `default_value` = :default_value, `validation_rules` = :validation_rules, `description` = :description, `is_public` = :is_public, `is_sensitive` = :is_sensitive, `is_protected` = :is_protected, `updated_at` = :updated_at WHERE `id` = :id');
        foreach (CoreSettingsCatalog::definitions() as $definition) {
            $key = (string) $definition['key'];
            $namespace = (string) $definition['namespace'];
            $value = array_key_exists($key, $values) ? $values[$key] : $definition['default'];
            $encoded = $this->encodeSetting($value, (string) $definition['type']);
            $default = $this->encodeSetting($definition['default'], (string) $definition['type']);
            $rules = json_encode($definition['rules'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $select->execute(['namespace' => $namespace, 'key' => $key]);
            $id = $select->fetchColumn();
            $data = ['type' => $definition['type'], 'default_value' => $default, 'validation_rules' => $rules, 'description' => $definition['description'], 'is_public' => (int) $definition['is_public'], 'is_sensitive' => (int) $definition['is_sensitive'], 'is_protected' => (int) $definition['is_protected'], 'updated_at' => $now];
            if ($id === false) {
                $insert->execute(['namespace' => $namespace, 'key' => $key, 'value' => $encoded, ...$data, 'created_at' => $now]);
            } else {
                $update->execute([...$data, 'id' => (int) $id]);
            }
        }
    }

    private function syncModules(PDO $pdo, string $now): void
    {
        $modules = [
            ['slug' => 'core-foundation', 'name' => 'Modular CMS Core', 'description' => 'Core contracts and shared services.', 'services' => ['App\\Contracts\\Core\\SiteConfiguration', 'App\\Contracts\\Core\\ModuleRegistry', 'App\\Contracts\\Core\\VersionInfo', 'App\\Contracts\\Core\\HealthStatus'], 'settings' => ['site.*', 'seo.*'], 'permissions' => ['settings.*', 'system.view']],
            ['slug' => 'content-management', 'name' => 'Content Management', 'description' => 'Posts, pages and taxonomy services.', 'services' => ['App\\Services\\ContentService', 'App\\Services\\TaxonomyService'], 'settings' => [], 'permissions' => ['posts.*', 'pages.*', 'categories.*', 'tags.*']],
        ];
        $select = $pdo->prepare('SELECT `id` FROM `modules` WHERE `slug` = :slug');
        $insert = $pdo->prepare('INSERT INTO `modules` (`slug`, `name`, `version`, `description`, `status`, `config`, `dependencies`, `minimum_core_version`, `permissions`, `settings`, `services`, `events`, `health_status`, `health_details`, `is_core`, `installed_at`, `created_at`, `updated_at`) VALUES (:slug, :name, :version, :description, \'enabled\', NULL, NULL, NULL, :permissions, :settings, :services, NULL, \'healthy\', NULL, 1, :installed_at, :created_at, :updated_at)');
        $update = $pdo->prepare('UPDATE `modules` SET `name` = :name, `version` = :version, `description` = :description, `status` = \'enabled\', `permissions` = :permissions, `settings` = :settings, `services` = :services, `health_status` = \'healthy\', `is_core` = 1, `updated_at` = :updated_at WHERE `id` = :id');
        foreach ($modules as $module) {
            $payload = ['name' => $module['name'], 'version' => $this->coreVersion, 'description' => $module['description'], 'permissions' => json_encode($module['permissions'], JSON_THROW_ON_ERROR), 'settings' => json_encode($module['settings'], JSON_THROW_ON_ERROR), 'services' => json_encode($module['services'], JSON_THROW_ON_ERROR), 'updated_at' => $now];
            $select->execute(['slug' => $module['slug']]);
            $id = $select->fetchColumn();
            if ($id === false) {
                $insert->execute(['slug' => $module['slug'], ...$payload, 'installed_at' => $now, 'created_at' => $now]);
            } else {
                $update->execute([...$payload, 'id' => (int) $id]);
            }
        }
    }

    private function assertInitialized(DatabaseInspectionResult $inspection): void
    {
        if ($inspection->status !== 'cms_initialized' || ! $inspection->canProceed || count($inspection->history) !== count(SchemaContract::versions()) || $inspection->missingStructure !== []) {
            throw new InstallationException('INSTALLATION_SCHEMA_NOT_READY', 'The complete CMS schema and SQL history are not ready.');
        }
        foreach ($inspection->history as $record) {
            if (($record['status'] ?? null) !== 'applied') {
                throw new InstallationException('INSTALLATION_SCHEMA_NOT_READY', 'The SQL history is not complete.');
            }
        }
    }

    /** @param array<string, mixed> $journal */
    private function assertJournal(array $journal, InstallationInput $input): void
    {
        if (! in_array(($journal['stage'] ?? null), ['prepared', 'database_provisioned'], true)
            || ! is_string($journal['installation_fingerprint'] ?? null)
            || ! hash_equals($input->fingerprint(), (string) $journal['installation_fingerprint'])
            || ! is_string($journal['environment_hash'] ?? null)
            || preg_match('/\A[a-f0-9]{64}\z/', (string) $journal['environment_hash']) !== 1
            || ! hash_equals(hash('sha256', $input->ownerEmail), (string) ($journal['owner_email_hash'] ?? ''))) {
            throw new InstallationException('INSTALLATION_RECOVERY_REQUIRED', 'The pending installation record is invalid or was changed.');
        }
    }

    /** @param array<string, mixed> $owner @param array<string, mixed> $journal */
    private function assertProvisionedOwner(PDO $pdo, array $owner, array $journal, InstallationInput $input, string $environmentHash): void
    {
        if ((string) ($owner['email'] ?? '') !== $input->ownerEmail
            || ($owner['status'] ?? null) !== 'active'
            || ! isset($journal['owner_id'])
            || (int) $journal['owner_id'] !== (int) $owner['id']
            || ! $this->hasProvisioningEvidence($pdo, $owner, $input, $environmentHash)) {
            throw new InstallationException('INSTALLATION_RECOVERY_REQUIRED', 'The existing owner cannot be verified as this installation.');
        }
    }

    /** @return array<string, mixed>|null */
    private function owner(PDO $pdo): ?array
    {
        if (! $this->tableExists($pdo, 'site_owners') || ! $this->tableExists($pdo, 'users')) {
            return null;
        }
        $statement = $pdo->query('SELECT u.id, u.name, u.email, u.status FROM `site_owners` so INNER JOIN `users` u ON u.id = so.user_id WHERE so.id = 1 LIMIT 1');
        $owner = $statement->fetch();

        return is_array($owner) ? $owner : null;
    }

    private function userCount(PDO $pdo): int
    {
        if (! $this->tableExists($pdo, 'users')) {
            return 0;
        }

        return (int) $pdo->query('SELECT COUNT(*) FROM `users`')->fetchColumn();
    }

    private function tableExists(PDO $pdo, string $table): bool
    {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND TABLE_TYPE = \'BASE TABLE\'');
        $statement->execute(['table_name' => $table]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function existingEnvironmentHash(): ?string
    {
        $file = $this->paths->environmentFile();
        if (is_link($file) || ! is_file($file)) {
            return null;
        }

        $hash = hash_file('sha256', $file);

        return is_string($hash) ? $hash : null;
    }

    /** @param array<string, mixed> $owner */
    private function hasProvisioningEvidence(PDO $pdo, array $owner, InstallationInput $input, string $environmentHash): bool
    {
        $statement = $pdo->query("SELECT `metadata` FROM `security_events` WHERE `event` = 'installation.provisioned' AND `success` = 1 ORDER BY `created_at` DESC");
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $metadata) {
            $decoded = is_string($metadata) ? json_decode($metadata, true) : null;
            if (is_array($decoded)
                && ($decoded['owner_id'] ?? null) === (int) $owner['id']
                && ($decoded['environment_hash'] ?? null) === $environmentHash
                && is_string($decoded['installation_fingerprint'] ?? null)
                && hash_equals($input->fingerprint(), $decoded['installation_fingerprint'])) {
                return true;
            }
        }

        return false;
    }

    private function encodeSetting(mixed $value, string $type): ?string
    {
        if ($value === null) {
            return null;
        }

        return in_array($type, ['integer', 'boolean', 'json'], true)
            ? json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
            : (string) $value;
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private function loadCatalogs(): void
    {
        $root = $this->catalogRoot ?? $this->paths->projectRoot();
        require_once $root.'/app/Support/PermissionCatalog.php';
        require_once $root.'/app/Support/CoreSettingsCatalog.php';
    }
}
