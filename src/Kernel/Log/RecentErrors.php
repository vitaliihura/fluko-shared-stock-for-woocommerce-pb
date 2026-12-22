<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel\Log;

defined('ABSPATH') || exit;

/**
 * The last warnings and errors, kept in an option so Site Health, notices and
 * the digest work even when the log file is off or unwritable.
 *
 * @phpstan-type Entry array{time: int, level: string, message: string, request: string, count: int}
 */
final class RecentErrors
{
    private const OPTION = 'fluko_stock_recent_errors';
    public const LIMIT = 20;
    private const QUIET = MINUTE_IN_SECONDS;

    public function add(LogLevel $level, string $message, string $request): void
    {
        $entries = $this->all();
        $now = time();
        $message = substr($message, 0, 300);
        $entry = ['time' => $now, 'level' => $level->value, 'message' => $message, 'request' => $request, 'count' => 1];

        // Errors come in sets: a failed request to an outside service logs
        // one warning and the step that sent it another. The whole list is searched, so
        // such a set in a loop does not write the option on every request.
        foreach ($entries as $index => $seen) {
            if ($seen['level'] !== $level->value || $seen['message'] !== $message) {
                continue;
            }

            if ($now - $seen['time'] < self::QUIET) {
                return;
            }

            $entry['count'] = $seen['count'] + 1;
            unset($entries[$index]);

            break;
        }

        array_unshift($entries, $entry);
        update_option(self::OPTION, array_slice($entries, 0, self::LIMIT), false);
    }

    /**
     * @return list<Entry> Newest first.
     */
    public function all(): array
    {
        $stored = get_option(self::OPTION, []);
        $entries = [];

        foreach (is_array($stored) ? $stored : [] as $entry) {
            if (is_array($entry) && isset($entry['time'], $entry['level'], $entry['message'])) {
                $entries[] = [
                    'time' => (int) $entry['time'],
                    'level' => (string) $entry['level'],
                    'message' => (string) $entry['message'],
                    'request' => (string) ($entry['request'] ?? ''),
                    'count' => max(1, (int) ($entry['count'] ?? 1)),
                ];
            }
        }

        return $entries;
    }

    /**
     * @return list<Entry>
     */
    public function since(int $time, LogLevel $minimum): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn(array $entry): bool => $entry['time'] >= $time
                && (LogLevel::tryFrom($entry['level']) ?? LogLevel::Error)->isAtLeast($minimum),
        ));
    }

    public function worstSince(int $time): ?LogLevel
    {
        $worst = null;

        foreach ($this->since($time, LogLevel::Warning) as $entry) {
            $level = LogLevel::tryFrom($entry['level']) ?? LogLevel::Error;

            if ($worst === null || $level->isAtLeast($worst)) {
                $worst = $level;
            }
        }

        return $worst;
    }

    public function clear(): void
    {
        delete_option(self::OPTION);
    }
}
