<?php

namespace App\Services;

use App\Contracts\Core\SiteConfiguration;
use App\Enums\ContentStatus;
use App\Models\MediaAsset;
use App\Models\Page;
use App\Models\Post;
use Generator;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SeoService
{
    public function __construct(private readonly SiteConfiguration $site) {}

    /** @return array{title: string, description: string, canonical: string, robots: string, og_title: string, og_description: string, og_image: ?string, site_name: string, type: string} */
    public function metadata(Post|Page $content, string $publicUrl): array
    {
        $payload = $content->publicPayload();
        $siteTitle = (string) $this->site->get('site.title', 'Modular CMS');
        $suffix = trim((string) $this->site->get('seo.title_suffix', ''));
        $title = trim((string) ($payload['meta_title'] ?: $payload['title'] ?: $siteTitle));
        if ($suffix !== '' && ! str_ends_with(mb_strtolower($title), mb_strtolower($suffix))) {
            $title .= ' | '.$suffix;
        }
        $description = trim((string) ($payload['meta_description'] ?: ($payload['excerpt'] ?? '') ?: $this->site->get('seo.description', $this->site->get('site.description', ''))));
        $robots = trim((string) ($payload['meta_robots'] ?: $this->site->get('seo.robots', 'index,follow')));
        $image = $this->absoluteImage($payload['og_image_url'] ?? null)
            ?? $this->absoluteImage($this->site->get('seo.default_og_image'))
            ?? $this->absoluteImage($payload['featured_media_reference'] ?? null);

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => trim((string) ($payload['canonical_url'] ?: $publicUrl)),
            'robots' => $robots,
            'og_title' => trim((string) ($payload['og_title'] ?: $title)),
            'og_description' => trim((string) ($payload['og_description'] ?: $description)),
            'og_image' => $image,
            'site_name' => $siteTitle,
            'type' => $content instanceof Post ? 'article' : 'website',
        ];
    }

    /** @return array<string, mixed> */
    public function structuredData(Post|Page $content, array $metadata): array
    {
        $payload = $content->publicPayload();
        $siteTitle = (string) $this->site->get('site.title', 'Modular CMS');
        $siteUrl = $this->siteUrl();
        $datePublished = $content->published_at?->toIso8601String();
        $dateModified = $this->publishedModifiedAt($content);

        if ($content instanceof Post) {
            return array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Article',
                'headline' => $metadata['og_title'],
                'description' => $metadata['og_description'],
                'mainEntityOfPage' => $metadata['canonical'],
                'datePublished' => $datePublished,
                'dateModified' => $dateModified,
                'image' => $metadata['og_image'],
                'publisher' => ['@type' => 'Organization', 'name' => $siteTitle, 'url' => $siteUrl],
            ], static fn (mixed $value): bool => $value !== null && $value !== '');
        }

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'WebPage',
            'name' => $metadata['og_title'],
            'description' => $metadata['og_description'],
            'url' => $metadata['canonical'],
            'datePublished' => $datePublished,
            'dateModified' => $dateModified,
            'isPartOf' => ['@type' => 'WebSite', 'name' => $siteTitle, 'url' => $siteUrl],
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    public function robotsText(): string
    {
        $configured = trim((string) $this->site->get('seo.robots_txt', ''));
        if (! $this->site->get('site.active', true)) {
            $configured = "User-agent: *\nDisallow: /\n";
        } elseif ($configured === '') {
            $configured = "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /api\nDisallow: /installer\n";
        }
        $configured = str_replace(["\r\n", "\r"], "\n", $configured);
        $configured = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $configured) ?? '';
        if (! preg_match('/^\s*Sitemap\s*:/im', $configured)) {
            $configured = rtrim($configured)."\nSitemap: ".$this->siteUrl()."/sitemap.xml\n";
        } else {
            $configured = rtrim($configured)."\n";
        }

        return $configured;
    }

    public function sitemapResponse(): StreamedResponse
    {
        return response()->stream(function (): void {
            echo '<?xml version="1.0" encoding="UTF-8"?>'."\n";
            echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
            if ($this->site->get('site.active', true)) {
                foreach ($this->publishedContent() as $content) {
                    $payload = $content->publicPayload();
                    if (! $this->isIndexable($payload['meta_robots'] ?? null)) {
                        continue;
                    }
                    $url = $this->publicUrl($content);
                    $metadata = $this->metadata($content, $url);
                    if (! $this->sameSite($metadata['canonical'])) {
                        continue;
                    }
                    echo '<url><loc>'.htmlspecialchars($metadata['canonical'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc>';
                    $lastModified = $this->publishedModifiedAt($content);
                    if ($lastModified !== null) {
                        echo '<lastmod>'.$lastModified.'</lastmod>';
                    }
                    echo '</url>';
                }
            }
            echo '</urlset>';
        }, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function isIndexable(?string $directive): bool
    {
        $directive = strtolower(trim($directive ?: (string) $this->site->get('seo.robots', 'index,follow')));

        return ! str_contains($directive, 'noindex');
    }

    public function publicUrl(Post|Page $content): string
    {
        $type = $content instanceof Post ? 'posts' : 'pages';
        $slug = (string) ($content->publicPayload()['slug'] ?? $content->slug);

        return $this->siteUrl().'/'.$type.'/'.rawurlencode($slug);
    }

    private function absoluteImage(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        if (filter_var($value, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            $siteHost = strtolower((string) parse_url($this->siteUrl(), PHP_URL_HOST));
            $valueHost = strtolower((string) parse_url($value, PHP_URL_HOST));
            $path = (string) parse_url($value, PHP_URL_PATH);
            if ($siteHost !== '' && $valueHost === $siteHost && preg_match('~\A/media/([0-9a-f-]{36})(?:/(?:optimized|thumbnail|original))?\z~i', $path, $matches) === 1) {
                $asset = MediaAsset::query()->find($matches[1]);
                if (! $asset || $asset->visibility !== 'public') {
                    return null;
                }
            }

            return $value;
        }
        if (str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
            if (preg_match('~\A/media/([0-9a-f-]{36})(?:/(?:optimized|thumbnail|original))?\z~i', $value, $matches) === 1) {
                $asset = MediaAsset::query()->find($matches[1]);
                if (! $asset || $asset->visibility !== 'public') {
                    return null;
                }
            }

            return $this->siteUrl().$value;
        }

        return null;
    }

    private function siteUrl(): string
    {
        $configured = rtrim((string) $this->site->get('site.url', config('app.url', 'http://localhost')), '/');
        $scheme = strtolower((string) parse_url($configured, PHP_URL_SCHEME));

        return filter_var($configured, FILTER_VALIDATE_URL) && in_array($scheme, ['http', 'https'], true)
            ? $configured
            : rtrim((string) config('app.url', 'http://localhost'), '/');
    }

    private function publishedModifiedAt(Post|Page $content): ?string
    {
        $modifiedAt = $content->publicPayload()['modified_at'] ?? null;
        if (is_string($modifiedAt) && $modifiedAt !== '') {
            try {
                return Carbon::parse($modifiedAt)->toIso8601String();
            } catch (\Throwable) {
                // Legacy or malformed snapshots fall back to their publication time.
            }
        }

        return $content->published_at?->toIso8601String();
    }

    private function sameSite(string $url): bool
    {
        $canonicalHost = strtolower((string) parse_url($url, PHP_URL_HOST));
        $siteHost = strtolower((string) parse_url($this->siteUrl(), PHP_URL_HOST));

        return $canonicalHost !== '' && $canonicalHost === $siteHost;
    }

    /** @return Generator<int, Post|Page> */
    private function publishedContent(): Generator
    {
        $statuses = [ContentStatus::Published, ContentStatus::PendingReview, ContentStatus::Approved, ContentStatus::Scheduled];
        foreach (Post::query()->whereIn('status', $statuses)->whereNotNull('published_snapshot')->orderBy('id')->cursor() as $post) {
            yield $post;
        }
        foreach (Page::query()->whereIn('status', $statuses)->whereNotNull('published_snapshot')->orderBy('id')->cursor() as $page) {
            yield $page;
        }
    }
}
