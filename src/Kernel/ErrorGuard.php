<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel;

use Fluko\Stock\Kernel\Log\Logger;

defined('ABSPATH') || exit;

/**
 * Catches anything a module throws so the rest of the site keeps running.
 *
 * Not for payments: a payment step that fails must stop the operation, not
 * fall back to a default value.
 */
final class ErrorGuard
{
    public function __construct(
        private readonly Logger $logger,
        private readonly SafeMode $safeMode,
    ) {}

    /**
     * @template T
     *
     * @param callable(): T $callback
     * @param T             $fallback
     *
     * @return T
     */
    public function run(string $where, callable $callback, mixed $fallback = null): mixed
    {
        try {
            return $callback();
        } catch (\Throwable $error) {
            $this->logger->error('Unexpected error, the step was skipped.', [
                'hook' => $where,
                'exception' => $error,
            ]);
            $this->safeMode->recordFailure($where);

            return $fallback;
        }
    }

    public function boot(string $module, callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $error) {
            $this->logger->critical('A module failed to start and was switched off.', [
                'module' => $module,
                'exception' => $error,
            ]);
            $this->safeMode->recordFailure($module);
        }
    }
}
