<?php

declare(strict_types=1);

namespace Updater\Security;

use Throwable;
use Updater\Manifest\ReleaseManifest;

final readonly class Ed25519SignatureVerifier implements SignatureVerifier
{
    public function __construct(private TrustStore $trustStore) {}

    public function verify(ReleaseManifest $manifest): void
    {
        if (! function_exists('sodium_crypto_sign_verify_detached')) {
            throw new SignatureVerificationException('Ed25519 verification is unavailable.');
        }
        $signature = $manifest->signature();
        if (($signature['algorithm'] ?? null) !== 'ed25519') {
            throw new SignatureVerificationException('The release signature algorithm is not allowed.');
        }
        $key = $this->trustStore->find((string) ($signature['key_id'] ?? ''));
        if ($key === null || $key->status !== 'active' || $key->algorithm !== 'ed25519') {
            throw new SignatureVerificationException('The release signing key is unknown or revoked.');
        }
        try {
            $publicKey = sodium_base642bin($key->publicKey, SODIUM_BASE64_VARIANT_ORIGINAL, '');
            $rawSignature = sodium_base642bin((string) $signature['value'], SODIUM_BASE64_VARIANT_ORIGINAL, '');
        } catch (Throwable $exception) {
            throw new SignatureVerificationException('The release signature encoding is invalid.', 0, $exception);
        }
        if (strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || strlen($rawSignature) !== SODIUM_CRYPTO_SIGN_BYTES || ! sodium_crypto_sign_verify_detached($rawSignature, $manifest->signedBytes(), $publicKey)) {
            throw new SignatureVerificationException('The release signature is invalid.');
        }
    }
}
