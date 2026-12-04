<?php

declare(strict_types=1);

/**
 * Fallback PSR-4 autoloader used when `composer dump-autoload` has not been run.
 * WHY: MiniMVC has zero external dependencies; it must still boot without vendor/.
 */
spl_autoload_register(static function (string $class): void {
    $prefixes = [
        'App\\'  => __DIR__ . '/../app/',
        'Core\\' => __DIR__ . '/../core/',
    ];

    foreach ($prefixes as $prefix => $baseDir) {
        if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
            continue;
        }

        $relativeClass = substr($class, strlen($prefix));
        $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

        if (is_file($file)) {
            require $file;
        }
    }
});

if (is_file(__DIR__ . '/Support/helpers.php')) {
    require_once __DIR__ . '/Support/helpers.php';
}
