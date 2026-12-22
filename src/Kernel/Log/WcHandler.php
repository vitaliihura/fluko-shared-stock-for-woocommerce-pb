<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel\Log;

defined('ABSPATH') || exit;

/**
 * WooCommerce keeps the file, rotation, retention and the log viewer, so an
 * extension has no log file of its own.
 */
final class WcHandler implements Handler
{
    public function __construct(private readonly string $source) {}

    public function write(LogLevel $level, string $message, array $context): bool
    {
        if (! function_exists('wc_get_logger')) {
            return false;
        }

        wc_get_logger()->log($level->value, $message, ['source' => $this->source] + $context);

        return true;
    }
}
