<?php

declare(strict_types=1);

namespace Fluko\Stock;

defined('ABSPATH') || exit;

/**
 * Minimal PSR-4 loader for this plugin only.
 *
 * Composer is pulled in instead as soon as the plugin gains runtime
 * dependencies; until then a loader this size beats shipping a vendor tree.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = __NAMESPACE__ . '\\';

    if (! str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';

    if (is_readable($path)) {
        require_once $path;
    }
});
