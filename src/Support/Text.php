<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

/**
 * Reads the package's translations as strings.
 */
final class Text
{
    private const NAMESPACE = 'filament-network-explorer::network-explorer.';

    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $line = trans(self::NAMESPACE.$key, $replace);

        return is_string($line) ? $line : $key;
    }

    /**
     * A nested block of translations, for the browser.
     *
     * @return array<array-key, mixed>
     */
    public static function block(string $key): array
    {
        $lines = trans(self::NAMESPACE.$key);
        $fallback = trans(self::NAMESPACE.$key, [], 'en');

        // A partly translated locale keeps English for the lines it lacks.
        return array_replace_recursive(is_array($fallback) ? $fallback : [], is_array($lines) ? $lines : []);
    }

    /**
     * A translation when there is one, otherwise the value itself. Custom
     * sources may add labels the package has never heard of.
     */
    public static function getOr(string $key, string $fallback): string
    {
        return trans()->has(self::NAMESPACE.$key) ? self::get($key) : $fallback;
    }
}
