<?php

declare(strict_types=1);

namespace Installer\Sql;

final class SqlVersion
{
    public function __construct(
        public readonly int $version,
        public readonly string $filename,
        public readonly string $path,
        public readonly string $checksum,
    ) {}

    /** @return array{version:int,filename:string,checksum:string} */
    public function toArray(): array
    {
        return [
            'version' => $this->version,
            'filename' => $this->filename,
            'checksum' => $this->checksum,
        ];
    }
}
