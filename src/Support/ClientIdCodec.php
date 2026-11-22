<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use RuntimeException;

/**
 * Client-mode identifier codec.
 *
 * `redact()` produces a non-reversible, keyed display token (HMAC of the raw id)
 * so ids cannot be enumerated. `handle()` produces an encrypted, opaque handle
 * that the HTTP controller can decrypt back to the raw id for detail fetches.
 *
 * Both depend on the application key and are deterministic per application, not
 * per request. The class holds only the container and resolves config lazily,
 * which keeps it Octane-safe.
 */
final class ClientIdCodec
{
    private const REDACT_PREFIX = 'redacted-';

    private const HANDLE_PREFIX = 'handle-';

    public function __construct(private readonly Container $container) {}

    private const CIPHER = 'aes-256-ctr';

    private const IV_BYTES = 16;

    public function redact(string $id): string
    {
        return self::REDACT_PREFIX.substr(hash_hmac('sha256', 'redact|'.$id, $this->applicationKey()), 0, 16);
    }

    /**
     * The short form of `redact()` that people read on screen. For display
     * only: look-ups use the handle.
     */
    public function label(string $id): string
    {
        return '#'.substr($this->redact($id), strlen(self::REDACT_PREFIX), 8);
    }

    /**
     * Deterministic authenticated encryption (synthetic IV): the IV is a keyed
     * MAC of the plaintext, so equal ids yield equal handles and any tampering
     * fails the MAC check on resolve.
     */
    public function handle(string $id): string
    {
        $iv = $this->syntheticIv($id);
        $cipher = openssl_encrypt($id, self::CIPHER, $this->subKey('encrypt'), OPENSSL_RAW_DATA, $iv);

        if ($cipher === false) {
            throw new RuntimeException('Unable to encode client handle.');
        }

        return self::HANDLE_PREFIX.rtrim(strtr(base64_encode($iv.$cipher), '+/', '-_'), '=');
    }

    public function resolve(string $handle): ?string
    {
        if (! str_starts_with($handle, self::HANDLE_PREFIX) || strlen($handle) > 512) {
            return null;
        }

        $decoded = base64_decode(strtr(substr($handle, strlen(self::HANDLE_PREFIX)), '-_', '+/'), true);

        if ($decoded === false || strlen($decoded) <= self::IV_BYTES) {
            return null;
        }

        $iv = substr($decoded, 0, self::IV_BYTES);
        $id = openssl_decrypt(substr($decoded, self::IV_BYTES), self::CIPHER, $this->subKey('encrypt'), OPENSSL_RAW_DATA, $iv);

        if ($id === false || ! hash_equals($this->syntheticIv($id), $iv)) {
            return null;
        }

        return $id;
    }

    private function syntheticIv(string $id): string
    {
        return substr(hash_hmac('sha256', 'handle|'.$id, $this->subKey('mac'), true), 0, self::IV_BYTES);
    }

    private function subKey(string $purpose): string
    {
        return hash_hmac('sha256', 'network-explorer|'.$purpose, $this->applicationKey(), true);
    }

    private function applicationKey(): string
    {
        $key = $this->repository()->get('app.key');

        if (! is_string($key) || $key === '') {
            return '';
        }

        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);

            if (is_string($decoded)) {
                return $decoded;
            }
        }

        return $key;
    }

    private function repository(): Repository
    {
        return $this->container->make('config');
    }
}
