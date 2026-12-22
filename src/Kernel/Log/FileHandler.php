<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel\Log;

defined('ABSPATH') || exit;

/**
 * One file per day in uploads, a new numbered part after 5 MB.
 *
 * Parts are added instead of renamed, and only file_put_contents writes:
 * Plugin Check rejects fopen, fwrite and rename.
 */
final class FileHandler implements Handler
{
    private const MAX_BYTES = 5 * MB_IN_BYTES;
    private const MAX_PARTS = 10;

    public function __construct(private readonly LogDirectory $directory) {}

    public function write(LogLevel $level, string $message, array $context): bool
    {
        if ($this->directory->ensure() === null) {
            return false;
        }

        $file = $this->currentFile(gmdate('Y-m-d'));

        if ($file === null) {
            return false;
        }

        $request = (string) ($context['request'] ?? '-');
        unset($context['request']);

        $line = sprintf(
            "%s %s [r:%s] %s%s\n",
            gmdate('c'),
            strtoupper($level->value),
            $request,
            $message,
            $context === [] ? '' : ' ' . wp_json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );

        return file_put_contents($file, $line, FILE_APPEND | LOCK_EX) !== false;
    }

    private function currentFile(string $date): ?string
    {
        for ($part = 1; $part <= self::MAX_PARTS; $part++) {
            $file = $this->directory->file($date, $part);

            if (! file_exists($file) || filesize($file) < self::MAX_BYTES) {
                return $file;
            }
        }

        // A day that fills 50 MB is a loop, not a story worth keeping.
        return null;
    }
}
