<?php

namespace Tests\Unit\Updater;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Updater\Audit\AuditLogger;
use Updater\Cache\ReleaseCache;
use Updater\Discovery\DiscoveryResult;
use Updater\Discovery\ReleaseDiscoveryService;
use Updater\Http\DownloadResult;
use Updater\Http\HostAllowlist;
use Updater\Http\HttpResponse;
use Updater\Http\HttpTransport;
use Updater\Manifest\ManifestValidationException;
use Updater\Manifest\ReleaseManifest;
use Updater\Provider\GitHubReleaseProvider;
use Updater\Provider\ReleaseCandidate;
use Updater\Provider\ReleaseProvider;
use Updater\Provider\ReleaseProviderException;
use Updater\State\UpdateStateMachine;
use Updater\Version\SemanticVersion;
use Updater\Version\VersionCatalog;

class UpdaterArchitectureTest extends TestCase
{
    public function test_semantic_versions_compare_prereleases_and_constraints(): void
    {
        $this->assertLessThan(0, SemanticVersion::fromString('1.0.0-rc.1')->compare(SemanticVersion::fromString('1.0.0')));
        $this->assertTrue(SemanticVersion::fromString('1.4.2')->satisfies('^1.2.0'));
        $this->assertFalse(SemanticVersion::fromString('2.0.0')->satisfies('^1.2.0'));
        $this->assertTrue(SemanticVersion::fromString('8.3.4')->satisfies('8.3.x'));
        $this->assertFalse(SemanticVersion::isValidConstraint('not-a-version'));
    }

    public function test_canonical_version_catalog_contains_all_components(): void
    {
        $catalog = VersionCatalog::fromProjectRoot(dirname(__DIR__, 3));

        $this->assertSame('modular-cms', $catalog->productId());
        $this->assertSame('0.2.0-dev', $catalog->version('core')->value);
        $this->assertSame(6, $catalog->schemaSqlLevel());
        $this->assertSame('4.1.0', $catalog->version('updater')->value);
    }

    public function test_manifest_requires_integrity_and_traversal_safe_file_metadata(): void
    {
        $manifest = ReleaseManifest::fromArray($this->manifest(['version' => '0.3.0']));

        $this->assertSame('0.3.0', $manifest->version()->value);
        $this->assertTrue($manifest->isCompatibleWith(VersionCatalog::fromProjectRoot(dirname(__DIR__, 3)), '8.3.0', '8.0.35'));
        $this->assertFalse($manifest->isCompatibleWith(VersionCatalog::fromProjectRoot(dirname(__DIR__, 3)), '8.3.0'));

        $this->expectException(ManifestValidationException::class);
        ReleaseManifest::fromArray($this->manifest(['files' => [['path' => '../.env', 'size' => 1, 'sha256' => str_repeat('a', 64)]]]));
    }

    public function test_github_provider_filters_prereleases_and_validates_manifest(): void
    {
        $transport = new FakeHttpTransport;
        $transport->responses['https://api.github.com/repos/acme/modular-cms/releases?per_page=20'] = new HttpResponse(200, json_encode([
            ['id' => 1, 'tag_name' => 'v0.3.0-beta', 'prerelease' => true, 'manifest' => $this->manifest(['version' => '0.3.0-beta'])],
            ['id' => 2, 'tag_name' => 'v0.3.0', 'prerelease' => false, 'manifest' => $this->manifest(['version' => '0.3.0'])],
        ], JSON_THROW_ON_ERROR));
        $provider = new GitHubReleaseProvider($transport, 'acme', 'modular-cms');

        $releases = $provider->releases();

        $this->assertCount(1, $releases);
        $this->assertSame('0.3.0', $releases[0]->manifest->version()->value);
        $this->assertSame('github:acme/modular-cms:stable', $provider->cacheKey());
        $this->assertCount(1, $transport->requested);
    }

    public function test_release_transport_rejects_ssrf_hosts_and_rate_limited_api_response(): void
    {
        $allowlist = new HostAllowlist;
        $this->expectException(InvalidArgumentException::class);
        $allowlist->assertAllowed('http://127.0.0.1/private');
    }

    public function test_github_provider_reports_rate_limit_as_controlled_error(): void
    {
        $transport = new FakeHttpTransport;
        $transport->responses['https://api.github.com/repos/acme/modular-cms/releases?per_page=20'] = new HttpResponse(200, '[]', ['x-ratelimit-remaining' => '0']);
        $provider = new GitHubReleaseProvider($transport, 'acme', 'modular-cms');

        $this->expectException(ReleaseProviderException::class);
        $provider->releases();
    }

    public function test_discovery_reports_update_and_reuses_cache_without_network(): void
    {
        $provider = new FakeReleaseProvider([new ReleaseCandidate('1', 'v0.3.0', false, null, ReleaseManifest::fromArray($this->manifest(['version' => '0.3.0'])))]);
        $cache = new MemoryReleaseCache;
        $states = new UpdateStateMachine;
        $audit = new RecordingAuditLogger;
        $service = new ReleaseDiscoveryService($provider, VersionCatalog::fromProjectRoot(dirname(__DIR__, 3)), $cache, $states, $audit, '8.3.0', '8.0.35');

        $first = $service->check();
        $second = $service->check();

        $this->assertTrue($first->hasUpdate());
        $this->assertFalse($first->fromCache);
        $this->assertTrue($second->hasUpdate());
        $this->assertTrue($second->fromCache);
        $this->assertSame(1, $provider->calls);
        $this->assertSame('update_available', $states->current());
        $this->assertSame('updater.release_check', $audit->actions[0]);
    }

    public function test_discovery_rejects_downgrade_and_incompatible_release(): void
    {
        $catalog = VersionCatalog::fromProjectRoot(dirname(__DIR__, 3));
        $downgrade = new FakeReleaseProvider([new ReleaseCandidate('1', 'v0.1.0', false, null, ReleaseManifest::fromArray($this->manifest(['version' => '0.1.0'])))]);
        $service = new ReleaseDiscoveryService($downgrade, $catalog, new MemoryReleaseCache, new UpdateStateMachine, new RecordingAuditLogger, '8.3.0', '8.0.35');
        $this->assertSame(DiscoveryResult::UP_TO_DATE, $service->check()->status);

        $incompatible = new FakeReleaseProvider([new ReleaseCandidate('2', 'v0.3.0', false, null, ReleaseManifest::fromArray($this->manifest(['version' => '0.3.0', 'compatible_source_versions' => ['^9.0.0']])))]);
        $service = new ReleaseDiscoveryService($incompatible, $catalog, new MemoryReleaseCache, new UpdateStateMachine, new RecordingAuditLogger, '8.3.0', '8.0.35');
        $this->assertSame(DiscoveryResult::INCOMPATIBLE, $service->check()->status);
    }

    public function test_provider_failure_is_safe_and_does_not_expose_exception_details(): void
    {
        $service = new ReleaseDiscoveryService(new FailingReleaseProvider, VersionCatalog::fromProjectRoot(dirname(__DIR__, 3)), new MemoryReleaseCache, new UpdateStateMachine, new RecordingAuditLogger, '8.3.0', '8.0.35');

        $result = $service->check();

        $this->assertSame(DiscoveryResult::FAILED, $result->status);
        $this->assertSame('provider_error', $result->reason);
    }

    public function test_state_machine_rejects_unapproved_transitions(): void
    {
        $states = new UpdateStateMachine;
        $states->transition('checking');
        $this->assertTrue($states->canTransitionTo('update_available'));
        $this->expectException(InvalidArgumentException::class);
        $states->transition('applying');
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function manifest(array $overrides = []): array
    {
        return array_replace_recursive([
            'manifest_version' => 1,
            'product_id' => 'modular-cms',
            'version' => '0.3.0',
            'compatible_source_versions' => ['>=0.2.0-dev'],
            'minimum_php' => '8.3.0',
            'minimum_updater_version' => '4.1.0',
            'required_php_extensions' => ['openssl', 'sodium'],
            'compatible_database_versions' => ['*'],
            'source_schema_version' => '0.6.0',
            'target_schema_version' => '0.6.0',
            'release_date' => '2026-12-01T00:00:00+00:00',
            'changelog' => 'Security and maintenance updates.',
            'files' => [['path' => 'app/Services/Example.php', 'size' => 12, 'sha256' => str_repeat('a', 64)]],
            'signature' => ['algorithm' => 'ed25519', 'key_id' => 'release-2026', 'value' => 'test-signature'],
            'database_changes' => ['0006_updater_metadata'],
            'deprecated_files' => ['old/Example.php'],
            'protected_paths' => ['.env', 'storage'],
        ], $overrides);
    }
}

final class FakeHttpTransport implements HttpTransport
{
    /** @var array<string, HttpResponse> */
    public array $responses = [];

    /** @var list<string> */
    public array $requested = [];

    public function get(string $url, int $timeoutSeconds = 10): HttpResponse
    {
        $this->requested[] = $url;
        if (! isset($this->responses[$url])) {
            throw new RuntimeException('Unexpected fake request.');
        }

        return $this->responses[$url];
    }

    public function download(string $url, string $destination, int $maxBytes, ?int $expectedBytes = null, int $connectTimeoutSeconds = 10, int $timeoutSeconds = 300): DownloadResult
    {
        throw new RuntimeException('Fake download not configured.');
    }
}

final class FakeReleaseProvider implements ReleaseProvider
{
    /** @param list<ReleaseCandidate> $releases */
    public function __construct(private array $releases, public int $calls = 0) {}

    public function releases(bool $includePrerelease = false): array
    {
        $this->calls++;

        return $this->releases;
    }

    public function cacheKey(bool $includePrerelease = false): string
    {
        return 'fake';
    }
}

final class FailingReleaseProvider implements ReleaseProvider
{
    public function releases(bool $includePrerelease = false): array
    {
        throw new RuntimeException('network details must not escape');
    }

    public function cacheKey(bool $includePrerelease = false): string
    {
        return 'failing';
    }
}

final class MemoryReleaseCache implements ReleaseCache
{
    /** @var array<string, array<string, mixed>> */
    private array $values = [];

    public function load(string $key, int $maxAgeSeconds): ?array
    {
        return $this->values[$key] ?? null;
    }

    public function store(string $key, array $payload): void
    {
        $this->values[$key] = $payload;
    }

    public function clear(string $key): void
    {
        unset($this->values[$key]);
    }
}

final class RecordingAuditLogger implements AuditLogger
{
    /** @var list<string> */
    public array $actions = [];

    public function record(string $action, array $metadata = []): void
    {
        $this->actions[] = $action;
    }
}
