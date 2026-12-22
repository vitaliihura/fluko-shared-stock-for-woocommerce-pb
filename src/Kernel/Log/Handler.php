<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel\Log;

defined('ABSPATH') || exit;

/**
 * Where log records end up.
 */
interface Handler
{
    /**
     * @param array<string, mixed> $context Already redacted.
     *
     * @return bool False when the record could not be stored.
     */
    public function write(LogLevel $level, string $message, array $context): bool;
}
