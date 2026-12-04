<?php

declare(strict_types=1);

namespace Updater\Backup;

final readonly class BackupArtifact
{
    public function __construct(public string $operationId, public string $path, public BackupManifest $manifest) {}
}
