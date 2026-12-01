<?php

namespace App\Services;

use App\Contracts\Core\VersionInfo;

class CmsVersionService implements VersionInfo
{
    public function name(): string
    {
        return (string) config('cms.name', 'Modular CMS');
    }

    public function version(): string
    {
        return (string) config('cms.version', '0.2.0-dev');
    }

    public function details(): array
    {
        return ['name' => $this->name(), 'version' => $this->version(), 'status' => 'ready'];
    }
}
