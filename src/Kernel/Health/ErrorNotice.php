<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel\Health;

use Fluko\Stock\Kernel\Log\DebugMode;
use Fluko\Stock\Kernel\Log\LogLevel;
use Fluko\Stock\Kernel\Log\RecentErrors;
use Fluko\Stock\Kernel\PluginInfo;
use Fluko\Stock\Kernel\RunsInSafeMode;
use Fluko\Stock\Kernel\SafeMode;

defined('ABSPATH') || exit;

/**
 * Admin notices about errors. On the plugin screens for any error, on the
 * plugins list and dashboard only for critical ones. A dismissed notice comes
 * back only for a new error and goes away by itself after a quiet day.
 */
final class ErrorNotice implements RunsInSafeMode
{
    private const DISMISSED = 'fluko_stock_errors_dismissed';
    private const ACTION = 'fluko_stock_dismiss_errors';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly RecentErrors $recentErrors,
        private readonly DebugMode $debugMode,
        private readonly SafeMode $safeMode,
    ) {}

    public function register(): void
    {
        add_action('admin_notices', [$this, 'render']);
        add_action('admin_post_' . self::ACTION, [$this, 'dismiss']);
    }

    public function render(): void
    {
        if (! current_user_can($this->info->capability)) {
            return;
        }

        $screen = get_current_screen();
        $ownScreen = $this->info->isSettingsScreen();
        $wideScreen = $screen !== null && in_array($screen->id, ['plugins', 'dashboard'], true);

        if ($this->safeMode->active()) {
            $this->safeModeNotice();

            return;
        }

        if ($ownScreen) {
            $this->debugNotice();
        }

        $dismissed = (int) get_user_meta(get_current_user_id(), self::DISMISSED, true);
        $entries = $this->recentErrors->since(max($dismissed + 1, time() - DAY_IN_SECONDS), LogLevel::Error);

        if ($entries === []) {
            return;
        }

        $critical = array_filter(
            $entries,
            static fn(array $entry): bool => (LogLevel::tryFrom($entry['level']) ?? LogLevel::Error)->isAtLeast(LogLevel::Critical),
        ) !== [];

        if (! $ownScreen && ! ($wideScreen && $critical)) {
            return;
        }

        $count = array_sum(array_column($entries, 'count'));

        $message = esc_html(sprintf(
            /* translators: 1: plugin name, 2: number of errors, 3: latest error message */
            _n(
                '%1$s logged %2$d error in the last 24 hours. Latest: %3$s',
                '%1$s logged %2$d errors in the last 24 hours. Latest: %3$s',
                $count,
                'fluko-shared-stock-for-woocommerce',
            ),
            $this->info->name,
            $count,
            $entries[0]['message'],
        ));

        $message .= sprintf(
            ' <a href="%s">%s</a> | <a href="%s">%s</a>',
            esc_url($this->info->settingsUrl('diagnostics')),
            esc_html__('Open diagnostics', 'fluko-shared-stock-for-woocommerce'),
            esc_url(wp_nonce_url(admin_url('admin-post.php?action=' . self::ACTION), self::ACTION)),
            esc_html__('Dismiss', 'fluko-shared-stock-for-woocommerce'),
        );

        wp_admin_notice($message, ['type' => $critical ? 'error' : 'warning']);
    }

    public function dismiss(): void
    {
        check_admin_referer(self::ACTION);

        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-shared-stock-for-woocommerce'), '', ['response' => 403]);
        }

        update_user_meta(get_current_user_id(), self::DISMISSED, time());

        wp_safe_redirect(wp_get_referer() ?: admin_url());
        exit;
    }

    private function safeModeNotice(): void
    {
        $message = esc_html(sprintf(
            /* translators: %s: plugin name */
            __('%s is in safe mode after repeated errors. Its storefront features are off, the rest of the site works. Check the diagnostics, fix the cause and turn safe mode off.', 'fluko-shared-stock-for-woocommerce'),
            $this->info->name,
        ));

        $message .= sprintf(
            ' <a href="%s">%s</a>',
            esc_url($this->info->settingsUrl('diagnostics')),
            esc_html__('Open diagnostics', 'fluko-shared-stock-for-woocommerce'),
        );

        wp_admin_notice($message, ['type' => 'error']);
    }

    private function debugNotice(): void
    {
        $until = $this->debugMode->until();

        if ($this->debugMode->byConstant()) {
            $text = __('Debug logging is on, set in wp-config.php.', 'fluko-shared-stock-for-woocommerce');
        } elseif ($until !== null) {
            $text = sprintf(
                /* translators: %s: date and time */
                __('Debug logging is on until %s.', 'fluko-shared-stock-for-woocommerce'),
                wp_date((string) get_option('date_format') . ' ' . (string) get_option('time_format'), $until),
            );
        } else {
            return;
        }

        wp_admin_notice(esc_html($text), ['type' => 'info']);
    }
}
