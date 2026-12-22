<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel\Log;

use Fluko\Stock\Extension\PublicHooks;
use Fluko\Stock\Kernel\RunsInSafeMode;

defined('ABSPATH') || exit;

/**
 * Deletes log files older than the retention period once a day.
 */
final class LogCleanup implements RunsInSafeMode
{
    public const RETENTION_DAYS = 30;

    public function __construct(
        private readonly LogDirectory $directory,
        private readonly Logger $logger,
    ) {}

    public function register(): void
    {
        add_action('fluko_stock_daily', [$this, 'run']);
    }

    public function run(): void
    {
        $days = max(1, PublicHooks::int(PublicHooks::LOG_RETENTION_DAYS, self::RETENTION_DAYS));
        $oldest = gmdate('Y-m-d', time() - $days * DAY_IN_SECONDS);
        $deleted = 0;

        foreach ($this->directory->files() as $date => $files) {
            if ($date >= $oldest) {
                continue;
            }

            foreach ($files as $file) {
                wp_delete_file($file);
                $deleted++;
            }
        }

        if ($deleted > 0) {
            $this->logger->info('Old log files were deleted.', ['deleted' => $deleted]);
        }
    }
}
