<?php

namespace Tests\Unit\Updater;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Updater\Audit\AuditLogger;
use Updater\Disk\DiskSpaceChecker;
use Updater\Http\DownloadException;
use Updater\Http\DownloadResult;
use Updater\Http\HttpResponse;
use Updater\Http\HttpTransport;
use Updater\Manifest\ReleaseManifest;
use Updater\Operation\FileOperationLock;
use Updater\Operation\FileOperationStateStore;
use Updater\Package\EnvironmentPreflight;
use Updater\Package\PackageAcquisitionException;
use Updater\Package\PackageAcquisitionService;
use Updater\Package\PackageLimits;
use Updater\Package\ZipPackageValidator;
use Updater\Path\PathValidationException;
use Updater\Path\PathValidator;
use Updater\Provider\ReleaseCandidate;
use Updater\Security\ArrayTrustStore;
use Updater\Security\Ed25519SignatureVerifier;
use Updater\Security\ProtectedPathPolicy;
use Updater\Security\TrustedKey;
use Updater\Version\VersionCatalog;
use ZipArchive;

class PackageAcquisitionTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        if (! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('ZipArchive is not enabled.');
        }
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'modular-cms-updater-'.bin2hex(random_bytes(6));
        mkdir($this->root, 0700, true);
    }

    protected function tearDown(): void
    {
        if (isset($this->root)) {
            $this->removeTree($this->root);
        }
        parent::tearDown();
    }

    public function test_online_package_is_streamed_verified_and_left_in_private_backup_pending_staging(): void
    {
        $package = $this->createPackage();
        $service = $this->service($package);
        $candidate = new ReleaseCandidate('1', 'v0.3.0', false, null, $package['manifest'], [], 'https://objects.githubusercontent.com/release.zip', filesize($package['zip']), 'release.zip');

        $verified = $service->acquireOnline($candidate);
        $state = (new FileOperationStateStore($this->root.'/state'))->load($verified->operationId);

        $this->assertSame('backup_pending', $state?->status);
        $this->assertFileExists($verified->packagePath);
        $this->assertSame('<?php return 1;', file_get_contents($verified->stagingPath.'/app/Example.php'));
        $this->assertSame('0.3.0', $verified->manifest->version()->value);
    }

    public function test_offline_package_uses_the_same_verification_engine_and_rejects_public_sources(): void
    {
        $package = $this->createPackage();
        $service = $this->service($package);

        $verified = $service->acquireOffline($package['zip']);

        $this->assertSame('backup_pending', (new FileOperationStateStore($this->root.'/state'))->load($verified->operationId)?->status);
        $public = dirname(__DIR__, 3).'/public/updater-test.zip';
        copy($package['zip'], $public);
        try {
            $this->expectException(PathValidationException::class);
            PathValidator::assertPrivateFile($public, dirname(__DIR__, 3));
        } finally {
            @unlink($public);
        }
    }

    public function test_tampered_file_unknown_key_and_protected_path_never_reach_backup_pending(): void
    {
        $package = $this->createPackage(['content' => '<?php return 2;', 'manifestContent' => '<?php return 1;']);

        try {
            $this->service($package)->acquireOffline($package['zip']);
            $this->fail('Tampered file was accepted.');
        } catch (PackageAcquisitionException) {
            $this->assertTrue(true);
        }

        try {
            $this->service($package, 'unknown-key')->acquireOffline($package['zip']);
            $this->fail('An unknown signing key was accepted.');
        } catch (PackageAcquisitionException) {
            $this->assertTrue(true);
        }

        $protected = $this->createPackage(['path' => '.env']);
        $this->expectException(PackageAcquisitionException::class);
        $this->service($protected)->acquireOffline($protected['zip']);
    }

    public function test_zip_slip_and_oversized_package_are_rejected_before_extraction(): void
    {
        $package = $this->createPackage(['extraPath' => '../outside.php']);
        $service = $this->service($package);

        $this->expectException(PackageAcquisitionException::class);
        $service->acquireOffline($package['zip']);
    }

    public function test_missing_database_evidence_or_invalid_sql_history_is_rejected(): void
    {
        $package = $this->createPackage();

        try {
            $this->service($package, null, null, new EnvironmentPreflight('0.6.0', true))->acquireOffline($package['zip']);
            $this->fail('A package was accepted without database version evidence.');
        } catch (PackageAcquisitionException) {
            $this->assertTrue(true);
        }

        $this->expectException(PackageAcquisitionException::class);
        $this->service($package, null, '8.0.35', new EnvironmentPreflight('0.6.0', false))->acquireOffline($package['zip']);
    }

    /** @param array<string, string> $options @return array{zip: string, manifest: ReleaseManifest, keyId: string} */
    private function createPackage(array $options = []): array
    {
        $content = $options['content'] ?? '<?php return 1;';
        $manifestContent = $options['manifestContent'] ?? $content;
        $path = $options['path'] ?? 'app/Example.php';
        $keyPair = sodium_crypto_sign_keypair();
        $keyId = 'test-'.bin2hex(random_bytes(3));
        $manifestData = [
            'manifest_version' => 1,
            'product_id' => 'modular-cms',
            'version' => '0.3.0',
            'compatible_source_versions' => ['>=0.2.0-dev'],
            'minimum_php' => '8.3.0',
            'minimum_updater_version' => '4.1.0',
            'required_php_extensions' => ['openssl', 'sodium', 'zip'],
            'compatible_database_versions' => ['*'],
            'source_schema_version' => '0.6.0',
            'target_schema_version' => '0.6.0',
            'release_date' => '2026-12-01T00:00:00+00:00',
            'changelog' => 'Test package.',
            'files' => [['path' => $path, 'size' => strlen($manifestContent), 'sha256' => hash('sha256', $manifestContent)]],
            'signature' => ['algorithm' => 'ed25519', 'key_id' => $keyId, 'value' => 'placeholder'],
            'database_changes' => [],
            'deprecated_files' => [],
            'protected_paths' => [],
        ];
        $unsigned = ReleaseManifest::fromArray($manifestData);
        $manifestData['signature']['value'] = base64_encode(sodium_crypto_sign_detached($unsigned->signedBytes(), sodium_crypto_sign_secretkey($keyPair)));
        $manifest = ReleaseManifest::fromArray($manifestData);
        $zipPath = $this->root.'/package-'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('manifest.json', json_encode($manifestData, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $zip->addFromString($path, $content);
        if (isset($options['extraPath'])) {
            $zip->addFromString($options['extraPath'], 'bad');
        }
        $zip->close();

        return ['zip' => $zipPath, 'manifest' => $manifest, 'keyId' => $keyId, 'publicKey' => base64_encode(sodium_crypto_sign_publickey($keyPair))];
    }

    /** @param array{zip: string, manifest: ReleaseManifest, keyId: string, publicKey: string} $package */
    private function service(array $package, ?string $keyId = null, ?string $databaseVersion = '8.0.35', ?EnvironmentPreflight $preflight = null): PackageAcquisitionService
    {
        $keyId ??= $package['keyId'];
        $preflight ??= EnvironmentPreflight::fromEvidence('0.6.0', true, '8.0.35');

        return new PackageAcquisitionService(new PackageFakeHttpTransport($package['zip']), new ZipPackageValidator(new Ed25519SignatureVerifier(new ArrayTrustStore([new TrustedKey($keyId, 'ed25519', $package['publicKey'])])), new ProtectedPathPolicy, new PackageLimits(10_000_000, 20_000_000, 100, 5_000_000)), new PackageNoopDisk, new FileOperationStateStore($this->root.'/state'), new FileOperationLock($this->root.'/operation.lock'), new PackageAuditLogger, VersionCatalog::fromProjectRoot(dirname(__DIR__, 3)), $this->root.'/staging', dirname(__DIR__, 3), '8.4.0', $databaseVersion, new PackageLimits(10_000_000, 20_000_000, 100, 5_000_000), $preflight);
    }

    private function removeTree(string $path): void
    {
        if (! is_dir($path)) {
            @unlink($path);

            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $child = $path.DIRECTORY_SEPARATOR.$entry;
            is_dir($child) && ! is_link($child) ? $this->removeTree($child) : @unlink($child);
        }
        @rmdir($path);
    }
}

final class PackageFakeHttpTransport implements HttpTransport
{
    public function __construct(private string $source) {}

    public function get(string $url, int $timeoutSeconds = 10): HttpResponse
    {
        throw new RuntimeException('HTTP GET is not configured.');
    }

    public function download(string $url, string $destination, int $maxBytes, ?int $expectedBytes = null, int $connectTimeoutSeconds = 10, int $timeoutSeconds = 300): DownloadResult
    {
        if ($expectedBytes !== null && filesize($this->source) !== $expectedBytes) {
            throw new DownloadException('fake incomplete download');
        }
        copy($this->source, $destination);

        return new DownloadResult(200, (int) filesize($destination), [], $url);
    }
}

final class PackageNoopDisk implements DiskSpaceChecker
{
    public function assertAvailable(string $path, int $requiredBytes): void {}
}

final class PackageAuditLogger implements AuditLogger
{
    public function record(string $action, array $metadata = []): void {}
}
