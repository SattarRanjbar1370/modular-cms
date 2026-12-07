<?php

declare(strict_types=1);
use Updater\Manifest\ReleaseManifest;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$catalog = require dirname(__DIR__).'/bootstrap.php';
if (! class_exists('ZipArchive') || ! function_exists('sodium_crypto_sign_detached')) {
    fwrite(STDERR, "ZipArchive and Sodium are required.\n");
    exit(1);
}

$output = $argv[1] ?? sys_get_temp_dir().DIRECTORY_SEPARATOR.'modular-cms-test-package-'.bin2hex(random_bytes(4)).'.zip';
if (file_exists($output)) {
    fwrite(STDERR, "The output file already exists.\n");
    exit(1);
}
$content = "<?php\n\nreturn ['test' => true];\n";
$keyPair = sodium_crypto_sign_keypair();
$keyId = 'local-test-'.bin2hex(random_bytes(4));
$manifestData = [
    'manifest_version' => 1,
    'product_id' => $catalog->productId(),
    'version' => '0.3.0',
    'compatible_source_versions' => ['='.$catalog->version('core')->value],
    'minimum_php' => '8.3.0',
    'minimum_updater_version' => '4.1.0',
    'required_php_extensions' => ['openssl', 'sodium', 'zip'],
    'compatible_database_versions' => ['*'],
    'source_schema_version' => $catalog->version('schema')->value,
    'target_schema_version' => $catalog->version('schema')->value,
    'release_date' => gmdate(DATE_ATOM),
    'changelog' => 'Local verification package only.',
    'files' => [['path' => 'app/Services/UpdaterTest.php', 'size' => strlen($content), 'sha256' => hash('sha256', $content)]],
    'signature' => ['algorithm' => 'ed25519', 'key_id' => $keyId, 'value' => 'placeholder'],
    'database_changes' => [],
    'deprecated_files' => [],
    'protected_paths' => [],
];
$manifest = ReleaseManifest::fromArray($manifestData);
$manifestData['signature']['value'] = base64_encode(sodium_crypto_sign_detached($manifest->signedBytes(), sodium_crypto_sign_secretkey($keyPair)));
$zip = new ZipArchive;
if ($zip->open($output, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "The test package could not be created.\n");
    exit(1);
}
$zip->addFromString('manifest.json', json_encode($manifestData, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
$zip->addFromString('app/Services/UpdaterTest.php', $content);
$zip->close();
@chmod($output, 0600);

fwrite(STDOUT, "package={$output}\n");
fwrite(STDOUT, 'key_id='.$keyId."\n");
fwrite(STDOUT, 'public_key='.base64_encode(sodium_crypto_sign_publickey($keyPair))."\n");
