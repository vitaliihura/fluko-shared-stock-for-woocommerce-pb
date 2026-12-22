<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel\Log;

defined('ABSPATH') || exit;

/**
 * Verbose logging that switches itself off. Logs left running fill disks
 * and keep data nobody reads.
 */
final class DebugMode
{
    public const DURATIONS = [HOUR_IN_SECONDS, DAY_IN_SECONDS, WEEK_IN_SECONDS];

    private const OPTION = 'fluko_stock_debug_until';

    public function enabled(): bool
    {
        return $this->byConstant() || $this->until() !== null;
    }

    public function byConstant(): bool
    {
        return defined('FLUKO_STOCK_DEBUG') && (bool) constant('FLUKO_STOCK_DEBUG');
    }

    /**
     * Timestamp when debug logging ends, null when it is off.
     */
    public function until(): ?int
    {
        $until = (int) get_option(self::OPTION, 0);

        if ($until === 0) {
            return null;
        }

        if ($until <= time()) {
            delete_option(self::OPTION);

            return null;
        }

        return $until;
    }

    public function enable(int $seconds): void
    {
        if (! in_array($seconds, self::DURATIONS, true)) {
            $seconds = DAY_IN_SECONDS;
        }

        update_option(self::OPTION, time() + $seconds, false);
    }

    public function disable(): void
    {
        delete_option(self::OPTION);
    }
}
