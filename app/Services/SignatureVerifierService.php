<?php

namespace App\Services;

use InvalidArgumentException;

class SignatureVerifierService
{
    public const ALGO_ECDSA_P256 = 'ECDSA_P256';
    public const ALGO_RSA_SHA256 = 'RSA_SHA256';
    public const ALGO_ED25519 = 'ED25519';

    /**
     * Normalize an incoming public key (PEM or base64 DER) and validate it.
     */
    public function normalizePublicKey(string $publicKey, string $algorithm = self::ALGO_ECDSA_P256): string
    {
        $trimmed = trim($publicKey);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Public key cannot be empty.');
        }

        if ($algorithm === self::ALGO_ED25519) {
            $raw = $this->extractEd25519RawKey($trimmed);
            return base64_encode($raw);
        }

        if (str_contains($trimmed, '-----BEGIN PUBLIC KEY-----')) {
            $body = preg_replace('/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\s+/', '', $trimmed);
            $der = base64_decode((string) $body, true);
            if ($der === false || $der === '') {
                throw new InvalidArgumentException('Malformed PEM public key.');
            }
        } else {
            $der = $this->decodeBase64($trimmed);
            if ($der === false || $der === '') {
                throw new InvalidArgumentException('Malformed base64 public key.');
            }
        }

        $pem = "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END PUBLIC KEY-----";

        $resource = openssl_pkey_get_public($pem);
        if ($resource === false) {
            throw new InvalidArgumentException('Invalid cryptographic public key.');
        }

        return $pem;
    }

    /**
     * Compute canonical SHA-256 fingerprint of a normalized public key.
     */
    public function fingerprint(string $normalizedPublicKey): string
    {
        return hash('sha256', trim($normalizedPublicKey));
    }

    /**
     * Verify a device's signature over the canonical challenge payload.
     */
    public function verifyChallengeSignature(
        string $nonce,
        string $licenseKey,
        string $installationUuid,
        ?string $timestamp,
        string $signatureB64,
        string $publicKey,
        string $algorithm = self::ALGO_ECDSA_P256
    ): bool {
        $signature = $this->decodeBase64($signatureB64);
        if ($signature === false || $signature === '') {
            return false;
        }

        $payload = ($timestamp !== null && $timestamp !== '')
            ? "{$nonce}|{$licenseKey}|{$installationUuid}|{$timestamp}"
            : "{$nonce}|{$licenseKey}|{$installationUuid}";

        try {
            $normalized = $this->normalizePublicKey($publicKey, $algorithm);
        } catch (InvalidArgumentException) {
            return false;
        }

        if ($algorithm === self::ALGO_ED25519) {
            if (!function_exists('sodium_crypto_sign_verify_detached')) {
                return false;
            }
            $rawKey = base64_decode($normalized, true);
            if ($rawKey === false || strlen($rawKey) !== 32 || strlen($signature) !== 64) {
                return false;
            }
            return sodium_crypto_sign_verify_detached($signature, $payload, $rawKey);
        }

        $resource = openssl_pkey_get_public($normalized);
        if ($resource === false) {
            return false;
        }

        return openssl_verify($payload, $signature, $resource, OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * Sign server response payload using application secret (HMAC-SHA256)
     * so clients can verify server authenticity and cache offline grace safely.
     */
    public function signServerResponse(array $payload, string $appSecret): string
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return hash_hmac('sha256', (string) $encoded, $appSecret);
    }

    private function decodeBase64(string $input): string|false
    {
        $clean = preg_replace('/\s+/', '', trim($input));
        if ($clean === null || $clean === '') {
            return false;
        }

        $standard = strtr($clean, '-_', '+/');
        $pad = strlen($standard) % 4;
        if ($pad > 0) {
            $standard .= str_repeat('=', 4 - $pad);
        }

        return base64_decode($standard, true);
    }

    private function extractEd25519RawKey(string $input): string
    {
        $clean = preg_replace('/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\s+/', '', $input);
        $bytes = $this->decodeBase64((string) $clean);
        if ($bytes === false) {
            throw new InvalidArgumentException('Invalid Ed25519 public key.');
        }

        // Support raw 32-byte Ed25519 key or 44-byte X.509 SPKI DER wrapper
        if (strlen($bytes) === 32) {
            return $bytes;
        }
        $spkiPrefix = hex2bin('302a300506032b6570032100');
        if (strlen($bytes) === 44 && $spkiPrefix !== false && str_starts_with($bytes, $spkiPrefix)) {
            return substr($bytes, 12);
        }

        throw new InvalidArgumentException('Unsupported Ed25519 public key length.');
    }
}
