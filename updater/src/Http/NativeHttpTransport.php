<?php

declare(strict_types=1);

namespace Updater\Http;

use RuntimeException;
use Updater\Path\PathValidator;

final readonly class NativeHttpTransport implements HttpTransport
{
    public function __construct(private HostAllowlist $allowlist = new HostAllowlist, private int $maxBodyBytes = 2_000_000, private int $maxRedirects = 3) {}

    public function get(string $url, int $timeoutSeconds = 10): HttpResponse
    {
        [$stream, $status, $headers] = $this->open($url, $timeoutSeconds, $timeoutSeconds);
        try {
            if ($status < 200 || $status >= 300) {
                throw new RuntimeException('The release provider returned an unexpected response.');
            }
            $body = $this->read($stream, $this->maxBodyBytes);

            return new HttpResponse($status, $body, $headers);
        } finally {
            fclose($stream);
        }
    }

    public function download(string $url, string $destination, int $maxBytes, ?int $expectedBytes = null, int $connectTimeoutSeconds = 10, int $timeoutSeconds = 300): DownloadResult
    {
        PathValidator::assertNoSymlinkComponents($destination);
        if (is_link($destination) || file_exists($destination)) {
            throw new DownloadException('The download destination is not available.');
        }
        [$stream, $status, $headers, $finalUrl] = $this->open($url, $connectTimeoutSeconds, $timeoutSeconds);
        $output = @fopen($destination, 'xb');
        if ($output === false) {
            fclose($stream);
            throw new DownloadException('The private download destination cannot be opened.');
        }
        $bytes = 0;
        $completed = false;
        try {
            if ($status < 200 || $status >= 300) {
                throw new DownloadException('The release asset returned an unexpected response.');
            }
            $contentLength = isset($headers['content-length']) ? (int) $headers['content-length'] : null;
            if ($contentLength !== null && $contentLength > $maxBytes) {
                throw new DownloadException('The release asset exceeds the configured size limit.');
            }
            while (! feof($stream)) {
                $chunk = fread($stream, 8192);
                if ($chunk === false) {
                    throw new DownloadException('The release asset download was interrupted.');
                }
                if ($chunk === '') {
                    $meta = stream_get_meta_data($stream);
                    if (($meta['timed_out'] ?? false) === true) {
                        throw new DownloadException('The release asset download timed out.');
                    }

                    continue;
                }
                $bytes += strlen($chunk);
                if ($bytes > $maxBytes) {
                    throw new DownloadException('The release asset exceeds the configured size limit.');
                }
                if (fwrite($output, $chunk) !== strlen($chunk)) {
                    throw new DownloadException('The release asset could not be written completely.');
                }
            }
            if ($expectedBytes !== null && $bytes !== $expectedBytes) {
                throw new DownloadException('The release asset download is incomplete.');
            }
            if (! fflush($output)) {
                throw new DownloadException('The release asset could not be flushed completely.');
            }
            $completed = true;

            return new DownloadResult($status, $bytes, $headers, $finalUrl);
        } finally {
            fclose($stream);
            fclose($output);
            if (! $completed) {
                @unlink($destination);
            }
        }
    }

    /** @return array{resource, int, array<string, string>, string} */
    private function open(string $url, int $connectTimeoutSeconds, int $timeoutSeconds): array
    {
        if (! extension_loaded('openssl')) {
            throw new DownloadException('TLS support is unavailable on this PHP installation.');
        }
        $current = $url;
        for ($redirect = 0; $redirect <= $this->maxRedirects; $redirect++) {
            $this->allowlist->assertAllowed($current);
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'timeout' => max(1, $connectTimeoutSeconds),
                    'ignore_errors' => true,
                    'follow_location' => 0,
                    'max_redirects' => 0,
                    'header' => "Accept: application/vnd.github+json\r\nUser-Agent: ModularCMS-Updater/4.2\r\n",
                ],
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                    'allow_self_signed' => false,
                    'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
                ],
            ]);
            $stream = @fopen($current, 'rb', false, $context);
            if ($stream === false) {
                throw new DownloadException('The release provider could not be reached.');
            }
            stream_set_timeout($stream, max(1, $timeoutSeconds));
            [$status, $headers] = $this->headers($http_response_header ?? []);
            if (in_array($status, [301, 302, 303, 307, 308], true) && isset($headers['location'])) {
                fclose($stream);
                if ($redirect === $this->maxRedirects) {
                    throw new DownloadException('The release asset redirected too many times.');
                }
                $current = $this->resolveUrl($current, $headers['location']);

                continue;
            }

            return [$stream, $status, $headers, $current];
        }

        throw new DownloadException('The release asset redirect chain is invalid.');
    }

    /** @param list<string> $rawHeaders @return array{int, array<string, string>} */
    private function headers(array $rawHeaders): array
    {
        $headers = [];
        $status = 0;
        foreach ($rawHeaders as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header, $match) === 1) {
                $status = (int) $match[1];

                continue;
            }
            if (str_contains($header, ':')) {
                [$name, $value] = explode(':', $header, 2);
                $headers[strtolower(trim($name))] = trim($value);
            }
        }

        return [$status, $headers];
    }

    private function read(mixed $stream, int $maxBytes): string
    {
        $body = '';
        while (! feof($stream)) {
            $chunk = fread($stream, 8192);
            if ($chunk === false) {
                throw new RuntimeException('The release response was interrupted.');
            }
            if ($chunk === '') {
                $meta = stream_get_meta_data($stream);
                if (($meta['timed_out'] ?? false) === true) {
                    throw new RuntimeException('The release response timed out.');
                }

                continue;
            }
            $body .= $chunk;
            if (strlen($body) > $maxBytes) {
                throw new RuntimeException('The release response exceeds the configured size limit.');
            }
        }

        return $body;
    }

    private function resolveUrl(string $base, string $location): string
    {
        if (parse_url($location, PHP_URL_SCHEME) !== null) {
            return $location;
        }
        $parts = parse_url($base);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            throw new DownloadException('The release redirect is invalid.');
        }
        if (str_starts_with($location, '/')) {
            if (str_starts_with($location, '//')) {
                return $parts['scheme'].':'.$location;
            }

            return $parts['scheme'].'://'.$parts['host'].$location;
        }
        $path = dirname((string) ($parts['path'] ?? '/')).'/'.$location;

        return $parts['scheme'].'://'.$parts['host'].'/'.ltrim($path, '/');
    }
}
