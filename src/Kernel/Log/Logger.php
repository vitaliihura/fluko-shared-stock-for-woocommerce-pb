<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel\Log;

defined('ABSPATH') || exit;

/**
 * Plugin log. Warnings and worse are always written; notice, info and debug
 * only while debug mode is on. Never throws.
 */
final class Logger
{
    public function __construct(
        private readonly Handler $handler,
        private readonly Redactor $redactor,
        private readonly RequestId $requestId,
        private readonly DebugMode $debugMode,
        private readonly RecentErrors $recentErrors,
    ) {}

    /** @param array<string, mixed> $context */
    public function emergency(string $message, array $context = []): void
    {
        $this->log(LogLevel::Emergency, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function alert(string $message, array $context = []): void
    {
        $this->log(LogLevel::Alert, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function critical(string $message, array $context = []): void
    {
        $this->log(LogLevel::Critical, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function error(string $message, array $context = []): void
    {
        $this->log(LogLevel::Error, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function warning(string $message, array $context = []): void
    {
        $this->log(LogLevel::Warning, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function notice(string $message, array $context = []): void
    {
        $this->log(LogLevel::Notice, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function info(string $message, array $context = []): void
    {
        $this->log(LogLevel::Info, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function debug(string $message, array $context = []): void
    {
        $this->log(LogLevel::Debug, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function log(LogLevel $level, string $message, array $context = []): void
    {
        $important = $level->isAtLeast(LogLevel::Warning);

        try {
            $verbose = $this->debugMode->enabled();

            if (! $important && ! $verbose) {
                return;
            }

            $message = Redactor::line($message, 500);
            $request = $this->requestId->short();
            $context = ['request' => $request] + $this->redactor->redact($context, $verbose);

            // The buffer goes first: owners must hear about errors even when
            // WooCommerce logging is off or the file cannot be written.
            if ($important) {
                $this->recentErrors->add($level, $message, $request);
            }

            if (! $this->handler->write($level, $message, $context) && $important) {
                $this->recentErrors->add(LogLevel::Warning, 'The plugin log could not be written.', $request);
            }
        } catch (\Throwable) {
            // Logging is the last line of defence and must never break the request.
        }
    }
}
