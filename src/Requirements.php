<?php

declare(strict_types=1);

namespace Fluko\Stock;

defined('ABSPATH') || exit;

/**
 * Environment gate. Runs before the autoloader, so it stays dependency free.
 */
final class Requirements
{
    private const MIN_PHP = '8.1';
    private const MIN_WP = '6.7';
    private const MIN_WC = '10.0';

    public static function met(): bool
    {
        return self::failures() === [];
    }

    /**
     * PHP and WordPress only. Safe to call while the plugin file is included,
     * unlike the dependency checks, which need every plugin loaded first.
     */
    public static function platformMet(): bool
    {
        return self::platformFailures() === [];
    }

    /**
     * @return list<string> Human readable names of what is missing.
     */
    public static function failures(): array
    {
        $failures = self::platformFailures();

        if (! defined('WC_VERSION') || version_compare(WC_VERSION, self::MIN_WC, '<')) {
            $failures[] = 'WooCommerce ' . self::MIN_WC;
        }

        return $failures;
    }

    /**
     * @return list<string>
     */
    private static function platformFailures(): array
    {
        $failures = [];

        if (version_compare(PHP_VERSION, self::MIN_PHP, '<')) {
            $failures[] = 'PHP ' . self::MIN_PHP;
        }

        if (version_compare(get_bloginfo('version'), self::MIN_WP, '<')) {
            $failures[] = 'WordPress ' . self::MIN_WP;
        }

        return $failures;
    }

    /**
     * Stops activation with a readable explanation instead of leaving a plugin
     * switched on that cannot work.
     */
    public static function blockActivation(): void
    {
        $failures = self::failures();

        if ($failures === []) {
            return;
        }

        wp_die(
            esc_html(self::message($failures)),
            esc_html__('Plugin cannot be activated', 'fluko-shared-stock-for-woocommerce'),
            ['back_link' => true],
        );
    }

    public static function renderNotice(): void
    {
        $failures = self::failures();

        if ($failures === []) {
            return;
        }

        printf(
            '<div class="notice notice-error"><p>%s</p></div>',
            esc_html(self::message($failures)),
        );
    }

    /**
     * @param list<string> $failures
     */
    private static function message(array $failures): string
    {
        return sprintf(
            /* translators: 1: plugin name, 2: comma separated list of requirements */
            __('%1$s is not running. It needs %2$s.', 'fluko-shared-stock-for-woocommerce'),
            'Fluko Shared Stock for WooCommerce',
            implode(', ', $failures),
        );
    }
}
