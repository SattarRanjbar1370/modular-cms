<?php

declare(strict_types=1);

namespace Installer\Diagnostics;

final class DiagnosticResult
{
    /** @param array<string, scalar|array|null> $details */
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly string $description,
        public readonly string $status,
        public readonly string $importance,
        public readonly string $remediation,
        public readonly array $details = [],
    ) {}

    public function blocksInstallation(): bool
    {
        return $this->status === 'failed' && $this->importance === 'critical';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status,
            'importance' => $this->importance,
            'remediation' => $this->remediation,
            'details' => $this->details,
        ];
    }
}
