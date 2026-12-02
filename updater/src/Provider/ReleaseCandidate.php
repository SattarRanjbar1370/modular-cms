<?php

declare(strict_types=1);

namespace Updater\Provider;

use Updater\Manifest\ReleaseManifest;

final readonly class ReleaseCandidate
{
    /** @param list<string> $assetUrls */
    public function __construct(
        public string $id,
        public string $tag,
        public bool $prerelease,
        public ?string $publishedAt,
        public ReleaseManifest $manifest,
        public array $assetUrls = [],
        public ?string $packageUrl = null,
        public ?int $packageSize = null,
        public ?string $packageName = null,
    ) {}

    public function tagMatchesManifest(): bool
    {
        $tag = preg_match('/^[vV]/', $this->tag) === 1 ? substr($this->tag, 1) : $this->tag;

        return $tag === $this->manifest->version()->value;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'tag' => $this->tag,
            'prerelease' => $this->prerelease,
            'published_at' => $this->publishedAt,
            'manifest' => $this->manifest->toArray(),
            'asset_urls' => $this->assetUrls,
            'package_url' => $this->packageUrl,
            'package_size' => $this->packageSize,
            'package_name' => $this->packageName,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        if (! isset($data['id'], $data['tag'], $data['manifest']) || ! is_string($data['id']) || ! is_string($data['tag']) || ! is_array($data['manifest'])) {
            throw new ReleaseProviderException('Cached release metadata is invalid.');
        }

        return new self(
            $data['id'],
            $data['tag'],
            (bool) ($data['prerelease'] ?? false),
            isset($data['published_at']) ? (string) $data['published_at'] : null,
            ReleaseManifest::fromArray($data['manifest']),
            is_array($data['asset_urls'] ?? null) ? array_values(array_filter($data['asset_urls'], 'is_string')) : [],
            isset($data['package_url']) ? (string) $data['package_url'] : null,
            isset($data['package_size']) ? (int) $data['package_size'] : null,
            isset($data['package_name']) ? (string) $data['package_name'] : null,
        );
    }
}
