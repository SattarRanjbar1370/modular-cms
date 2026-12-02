<?php

declare(strict_types=1);

use Installer\Database\DatabaseLock;
use Installer\Database\DatabasePreflight;
use Installer\Database\PdoConnectionFactory;
use Installer\Diagnostics\DiagnosticsGate;
use Installer\Diagnostics\EnvironmentDiagnostics;
use Installer\Http\InstallerApplication;
use Installer\Installation\EnvironmentFileWriter;
use Installer\Installation\InstallationProvisioner;
use Installer\Security\AttemptLimiter;
use Installer\Security\InstallationLock;
use Installer\Security\SessionManager;
use Installer\Security\SetupTokenStore;
use Installer\Sql\SqlHistoryStore;
use Installer\Sql\SqlRunner;
use Installer\Sql\SqlVersionCatalog;
use Installer\State\InstallationJournal;
use Installer\State\InstallationMarker;
use Installer\State\InstallationState;
use Installer\Support\Paths;

spl_autoload_register(static function (string $class): void {
    $prefix = 'Installer\\';
    if (! str_starts_with($class, $prefix)) {
        return;
    }

    $relative = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
    $file = __DIR__.'/src/'.$relative.'.php';
    if (is_file($file)) {
        require_once $file;
    }
});

$config = require __DIR__.'/config.php';
$paths = new Paths(defined('INSTALLER_PROJECT_ROOT') ? (string) constant('INSTALLER_PROJECT_ROOT') : dirname(__DIR__));
$sourcePaths = new Paths(dirname(__DIR__));
$marker = new InstallationMarker($paths);
$catalog = new SqlVersionCatalog($sourcePaths);
$diagnostics = new EnvironmentDiagnostics($paths, $config);
$diagnosticsGate = new DiagnosticsGate($diagnostics);
$state = new InstallationState($paths, $marker);
$tokens = new SetupTokenStore($paths);
$databasePreflight = new DatabasePreflight;
$sqlRunner = new SqlRunner($catalog, $databasePreflight, new SqlHistoryStore, new DatabaseLock, $marker, $diagnosticsGate);

return new InstallerApplication(
    $config,
    $paths,
    $tokens,
    $state,
    new SessionManager($paths, (int) $config['session_ttl']),
    new AttemptLimiter($paths, (int) $config['login_window'], (int) $config['login_attempts']),
    new InstallationLock($paths),
    $diagnostics,
    $diagnosticsGate,
    $marker,
    new PdoConnectionFactory,
    $databasePreflight,
    $catalog,
    $sqlRunner,
    new InstallationProvisioner($paths, $marker, new InstallationJournal($paths), new EnvironmentFileWriter($paths), $state, $tokens, $databasePreflight, $sqlRunner, (string) $config['core_version'], $sourcePaths->projectRoot()),
);
