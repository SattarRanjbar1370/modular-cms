<?php

declare(strict_types=1);

namespace Updater\Provider;

use JsonException;
use Updater\Http\HostAllowlist;
use Updater\Http\HttpTransport;
use Updater\Manifest\ManifestValidationException;
use Updater\Manifest\ReleaseManifest;

final readonly class GitHubReleaseProvider implements ReleaseProvider
{
    private string $endpoint;

    public function __construct(
        private HttpTransport $transport,
        private string $owner,
        private string $repository,
        private HostAllowlist $allowlist = new HostAllowlist,
        private int $timeoutSeconds = 10,
    ) {
        if (preg_match('/^[A-Za-z0-9_.-]+$/', $this->owner) !== 1 || preg_match('/^[A-Za-z0-9_.-]+$/', $this->repository) !== 1) {
            throw new ReleaseProviderException('The GitHub repository identifier is invalid.');
        }
        $this->endpoint = "https://api.github.com/repos/{$this->owner}/{$this->repository}/releases?per_page=20";
        $this->allowlist->assertAllowed($this->endpoint);
    }

    /** @return list<ReleaseCandidate> */
    public function releases(bool $includePrerelease = false): array
    {
        $response = $this->transport->get($this->endpoint, $this->timeoutSeconds);
        if (($response->headers['x-ratelimit-remaining'] ?? null) === '0') {
            throw new ReleaseProviderException('The GitHub API rate limit was reached.');
        }
        if ($response->status !== 200) {
            throw new ReleaseProviderException('The GitHub release API returned an unexpected response.');
        }
        try {
            $releases = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new ReleaseProviderException('The GitHub release response is invalid.', 0, $exception);
        }
        if (! is_array($releases) || ! array_is_list($releases)) {
            throw new ReleaseProviderException('The GitHub release response has an invalid shape.');
        }

        $candidates = [];
        foreach ($releases as $release) {
            if (! is_array($release) || (bool) ($release['draft'] ?? false) || (! $includePrerelease && (bool) ($release['prerelease'] ?? false))) {
                continue;
            }
            try {
                $manifestData = $release['manifest'] ?? $release['manifest_json'] ?? null;
                if (is_string($manifestData)) {
                    $manifestData = ReleaseManifest::fromJson($manifestData);
                }
                if (! is_array($manifestData)) {
                    $manifestUrl = $this->manifestUrl($release['assets'] ?? []);
                    if ($manifestUrl === null) {
                        continue;
                    }
                    $manifestResponse = $this->transport->get($manifestUrl, $this->timeoutSeconds);
                    if ($manifestResponse->status !== 200) {
                        continue;
                    }
                    $manifestData = ReleaseManifest::fromJson($manifestResponse->body);
                }
                $manifest = ReleaseManifest::fromArray($manifestData);
            } catch (ManifestValidationException|\InvalidArgumentException) {
                continue;
            }
            $package = $this->packageAsset($release['assets'] ?? []);
            $candidate = new ReleaseCandidate(
                (string) ($release['id'] ?? $release['tag_name'] ?? ''),
                (string) ($release['tag_name'] ?? ''),
                (bool) ($release['prerelease'] ?? false),
                isset($release['published_at']) ? (string) $release['published_at'] : null,
                $manifest,
                $this->assetUrls($release['assets'] ?? []),
                $package['url'],
                $package['size'],
                $package['name'],
            );
            if (! $candidate->tagMatchesManifest()) {
                continue;
            }
            $candidates[] = $candidate;
        }

        return $candidates;
    }

    public function cacheKey(bool $includePrerelease = false): string
    {
        return 'github:'.strtolower($this->owner.'/'.$this->repository).($includePrerelease ? ':prerelease' : ':stable');
    }

    private function manifestUrl(mixed $assets): ?string
    {
        if (! is_array($assets)) {
            return null;
        }
        foreach ($assets as $asset) {
            if (is_array($asset) && ($asset['name'] ?? null) === 'manifest.json' && is_string($asset['browser_download_url'] ?? null)) {
                $this->allowlist->assertAllowed($asset['browser_download_url']);

                return $asset['browser_download_url'];
            }
        }

        return null;
    }

    /** @param mixed $assets @return array{url: string, size: ?int, name: string} */
    private function packageAsset(mixed $assets): array
    {
        if (! is_array($assets)) {
            return ['url' => '', 'size' => null, 'name' => ''];
        }
        foreach ($assets as $asset) {
            if (! is_array($asset) || ($asset['name'] ?? null) === 'manifest.json' || ! is_string($asset['name'] ?? null) || ! str_ends_with(strtolower($asset['name']), '.zip') || ! is_string($asset['browser_download_url'] ?? null)) {
                continue;
            }
            try {
                $this->allowlist->assertAllowed($asset['browser_download_url']);
            } catch (\InvalidArgumentException) {
                continue;
            }

            return ['url' => $asset['browser_download_url'], 'size' => isset($asset['size']) ? (int) $asset['size'] : null, 'name' => $asset['name']];
        }

        return ['url' => '', 'size' => null, 'name' => ''];
    }

    /** @param mixed $assets @return list<string> */
    private function assetUrls(mixed $assets): array
    {
        if (! is_array($assets)) {
            return [];
        }
        $urls = [];
        foreach ($assets as $asset) {
            if (! is_array($asset) || ! is_string($asset['browser_download_url'] ?? null)) {
                continue;
            }
            try {
                $this->allowlist->assertAllowed($asset['browser_download_url']);
                $urls[] = $asset['browser_download_url'];
            } catch (\InvalidArgumentException) {
                continue;
            }
        }

        return $urls;
    }
}
