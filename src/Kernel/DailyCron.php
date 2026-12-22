<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel;

defined('ABSPATH') || exit;

/**
 * One daily event for kernel chores: log cleanup and the error digest.
 * The main file clears it on deactivation.
 */
final class DailyCron implements RunsInSafeMode
{
    public const HOOK = 'fluko_stock_daily';

    public function register(): void
    {
        add_action('init', [$this, 'schedule']);
    }

    public function schedule(): void
    {
        if (wp_next_scheduled(self::HOOK) === false) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::HOOK);
        }
    }
}
