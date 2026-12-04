<?php

namespace Tests\Unit\Updater;

use PHPUnit\Framework\TestCase;
use Updater\Apply\FilesystemFileApplier;
use Updater\Manifest\ReleaseManifest;
use Updater\Package\VerifiedPackage;
use Updater\Security\ProtectedPathException;

final class FilesystemFileApplierTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'modular-cms-file-apply-'.bin2hex(random_bytes(6));
        mkdir($this->root.'/private/app', 0700, true);
        mkdir($this->root.'/public_html', 0700, true);
        file_put_contents($this->root.'/private/public-index.php', '<?php return "old";');
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
        parent::tearDown();
    }

    public function test_public_html_is_resolved_without_writing_private_project_root(): void
    {
        $content = '<?php return "new";';
        $package = $this->package('public/index.php', $content);

        (new FilesystemFileApplier($this->root.'/private', $this->root.'/public_html'))->apply($package);

        $this->assertSame($content, file_get_contents($this->root.'/public_html/index.php'));
        $this->assertFileDoesNotExist($this->root.'/private/index.php');
    }

    public function test_protected_environment_file_is_rejected_before_write(): void
    {
        $package = $this->package('.env', 'APP_KEY=do-not-touch');

        $this->expectException(ProtectedPathException::class);
        (new FilesystemFileApplier($this->root.'/private'))->apply($package);
    }

    private function package(string $path, string $content): VerifiedPackage
    {
        $operationId = bin2hex(random_bytes(16));
        $staging = $this->root.'/staging/'.$operationId;
        $target = $staging.'/'.str_replace('/', DIRECTORY_SEPARATOR, $path);
        mkdir(dirname($target), 0700, true);
        file_put_contents($target, $content);
        $data = [
            'manifest_version' => 1,
            'product_id' => 'modular-cms',
            'version' => '0.3.0',
            'compatible_source_versions' => ['>=0.2.0-dev'],
            'minimum_php' => '8.3.0',
            'minimum_updater_version' => '4.1.0',
            'required_php_extensions' => ['openssl'],
            'compatible_database_versions' => ['*'],
            'source_schema_version' => '0.5.0',
            'target_schema_version' => '0.5.0',
            'release_date' => '2026-12-01T00:00:00+00:00',
            'changelog' => 'File apply test.',
            'files' => [['path' => $path, 'size' => strlen($content), 'sha256' => hash('sha256', $content)]],
            'signature' => ['algorithm' => 'ed25519', 'key_id' => 'test', 'value' => 'test'],
            'database_changes' => [],
            'deprecated_files' => [],
            'protected_paths' => [],
        ];

        return new VerifiedPackage($operationId, $this->root.'/package.zip', $staging, ReleaseManifest::fromArray($data), strlen($content), strlen($content), 1);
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
