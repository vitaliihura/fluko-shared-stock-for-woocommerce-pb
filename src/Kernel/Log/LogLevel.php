<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel\Log;

defined('ABSPATH') || exit;

/**
 * PSR-3 level names with the weights WooCommerce uses, so both log backends
 * agree on what is more severe.
 */
enum LogLevel: string
{
    case Emergency = 'emergency';
    case Alert = 'alert';
    case Critical = 'critical';
    case Error = 'error';
    case Warning = 'warning';
    case Notice = 'notice';
    case Info = 'info';
    case Debug = 'debug';

    public function weight(): int
    {
        return match ($this) {
            self::Emergency => 800,
            self::Alert => 700,
            self::Critical => 600,
            self::Error => 500,
            self::Warning => 400,
            self::Notice => 300,
            self::Info => 200,
            self::Debug => 100,
        };
    }

    public function isAtLeast(self $other): bool
    {
        return $this->weight() >= $other->weight();
    }
}
