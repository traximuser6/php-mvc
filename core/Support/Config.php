<?php

declare(strict_types=1);

namespace Core\Support;

/**
 * WHY: Centralised access to immutable config arrays loaded from /config.
 * Dot notation (app.name) keeps call-sites short and typed-loose but safe.
 */
final class Config
{
    /** @var array<string, array<string, mixed>> */
    private static array $items = [];

    public static function load(string $configPath): void
    {
        foreach (glob(rtrim($configPath, '/') . '/*.php') ?: [] as $file) {
            $key = basename($file, '.php');
            $value = require $file;
            self::$items[$key] = is_array($value) ? $value : [];
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        [$file, $nested] = array_pad(explode('.', $key, 2), 2, null);

        if (! array_key_exists($file, self::$items)) {
            return $default;
        }

        $value = self::$items[$file];

        if ($nested === null) {
            return $value;
        }

        foreach (explode('.', $nested) as $segment) {
            if (! is_array($value) || ! array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public static function set(string $key, mixed $value): void
    {
        [$file, $nested] = array_pad(explode('.', $key, 2), 2, null);

        if ($nested === null) {
            self::$items[$file] = is_array($value) ? $value : ['value' => $value];
            return;
        }

        self::$items[$file][$nested] = $value;
    }

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return self::$items;
    }
}
