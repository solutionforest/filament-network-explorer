<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Crypt;
use Throwable;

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

    public function redact(string $id): string
    {
        return self::REDACT_PREFIX.substr($this->hash($id), 0, 16);
    }

    public function handle(string $id): string
    {
        $encrypted = Crypt::encryptString($id);
        $encoded = rtrim(strtr(base64_encode($encrypted), '+/', '-_'), '=');

        return self::HANDLE_PREFIX.$encoded;
    }

    public function resolve(string $handle): ?string
    {
        if (! str_starts_with($handle, self::HANDLE_PREFIX)) {
            return null;
        }

        $encoded = substr($handle, strlen(self::HANDLE_PREFIX));
        $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);

        if ($decoded === false) {
            return null;
        }

        try {
            return Crypt::decryptString($decoded);
        } catch (Throwable) {
            return null;
        }
    }

    private function hash(string $id): string
    {
        return hash_hmac('sha256', $id, $this->applicationKey());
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
