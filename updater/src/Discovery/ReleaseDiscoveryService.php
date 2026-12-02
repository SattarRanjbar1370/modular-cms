<?php

declare(strict_types=1);

namespace Updater\Discovery;

use Throwable;
use Updater\Audit\AuditLogger;
use Updater\Cache\ReleaseCache;
use Updater\Provider\ReleaseCandidate;
use Updater\Provider\ReleaseProvider;
use Updater\State\UpdateStateMachine;
use Updater\Version\VersionCatalog;

final readonly class ReleaseDiscoveryService
{
    public function __construct(
        private ReleaseProvider $provider,
        private VersionCatalog $installed,
        private ReleaseCache $cache,
        private UpdateStateMachine $states,
        private AuditLogger $audit,
        private string $phpVersion = PHP_VERSION,
        private ?string $databaseVersion = null,
        private int $cacheTtlSeconds = 3600,
    ) {}

    public function check(bool $includePrerelease = false, bool $force = false): DiscoveryResult
    {
        if ($this->states->current() !== 'idle') {
            if (! $this->states->canTransitionTo('checking')) {
                return new DiscoveryResult(DiscoveryResult::FAILED, reason: 'busy');
            }
            $this->states->transition('checking');
        } else {
            $this->states->transition('checking');
        }
        $fromCache = false;

        try {
            $cacheKey = $this->provider->cacheKey($includePrerelease);
            $payload = ! $force ? $this->cache->load($cacheKey, $this->cacheTtlSeconds) : null;
            if ($payload !== null && isset($payload['releases']) && is_array($payload['releases'])) {
                try {
                    $releases = array_map(static fn (mixed $release): ReleaseCandidate => ReleaseCandidate::fromArray($release), $payload['releases']);
                    $fromCache = true;
                } catch (Throwable) {
                    $this->cache->clear($cacheKey);
                    $releases = $this->provider->releases($includePrerelease);
                }
            } else {
                $releases = $this->provider->releases($includePrerelease);
            }
            if (! $fromCache) {
                $this->cache->store($cacheKey, ['releases' => array_map(static fn (ReleaseCandidate $release): array => $release->toArray(), $releases)]);
            }
            $compatible = array_values(array_filter($releases, fn (ReleaseCandidate $release): bool => $release->manifest->isCompatibleWith($this->installed, $this->phpVersion, $this->databaseVersion)));
            if ($compatible === []) {
                $this->states->transition('idle');
                $result = new DiscoveryResult(DiscoveryResult::INCOMPATIBLE, fromCache: $fromCache, reason: 'no_compatible_release');
                $this->audit->record('updater.release_check', ['result' => $result->status, 'from_cache' => $fromCache]);

                return $result;
            }
            usort($compatible, static fn (ReleaseCandidate $left, ReleaseCandidate $right): int => $right->manifest->version()->compare($left->manifest->version()));
            $current = $this->installed->version('core');
            $newer = array_values(array_filter($compatible, static fn (ReleaseCandidate $release): bool => $release->manifest->version()->isGreaterThan($current)));
            if ($newer === []) {
                $this->states->transition('idle');
                $result = new DiscoveryResult(DiscoveryResult::UP_TO_DATE, fromCache: $fromCache, reason: 'no_newer_release');
                $this->audit->record('updater.release_check', ['result' => $result->status, 'from_cache' => $fromCache]);

                return $result;
            }
            $this->states->transition('update_available');
            $result = new DiscoveryResult(DiscoveryResult::UPDATE_AVAILABLE, $newer[0], $fromCache);
            $this->audit->record('updater.release_check', ['result' => $result->status, 'from_cache' => $fromCache, 'version' => $newer[0]->manifest->version()->value]);

            return $result;
        } catch (Throwable) {
            if ($this->states->current() === 'checking') {
                $this->states->transition('failed');
            }
            $this->audit->record('updater.release_check_failed', ['from_cache' => $fromCache, 'reason' => 'provider_error']);

            return new DiscoveryResult(DiscoveryResult::FAILED, fromCache: $fromCache, reason: 'provider_error');
        }
    }
}
