<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel\Health;

use Fluko\Stock\Kernel\PluginInfo;
use Fluko\Stock\Kernel\RunsInSafeMode;
use Fluko\Stock\Kernel\Log\LogLevel;
use Fluko\Stock\Kernel\Log\RecentErrors;

defined('ABSPATH') || exit;

/**
 * One email a day at most about critical errors. Sent from cron, never while
 * a visitor waits, so a broken mail server cannot break checkout.
 */
final class ErrorDigest implements RunsInSafeMode
{
    private const SETTINGS = 'fluko_stock_digest';
    private const SENT = 'fluko_stock_digest_sent';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly RecentErrors $recentErrors,
    ) {}

    public function register(): void
    {
        add_action('fluko_stock_daily', [$this, 'send']);
    }

    /**
     * @return array{enabled: bool, email: string}
     */
    public static function settings(): array
    {
        $stored = get_option(self::SETTINGS, []);
        $stored = is_array($stored) ? $stored : [];

        return [
            'enabled' => (bool) ($stored['enabled'] ?? true),
            'email' => sanitize_email((string) ($stored['email'] ?? '')),
        ];
    }

    public static function save(bool $enabled, string $email): void
    {
        update_option(self::SETTINGS, ['enabled' => $enabled, 'email' => sanitize_email($email)], false);
    }

    public function send(): void
    {
        $settings = self::settings();

        if (! $settings['enabled']) {
            return;
        }

        $lastSent = (int) get_option(self::SENT, 0);
        $since = max($lastSent, time() - DAY_IN_SECONDS);
        $entries = $this->recentErrors->since($since, LogLevel::Critical);

        if ($entries === []) {
            return;
        }

        $lines = [];

        foreach (array_slice($entries, 0, 3) as $entry) {
            $lines[] = sprintf('%s  %s  %s', wp_date('Y-m-d H:i', $entry['time']), strtoupper($entry['level']), $entry['message']);
        }

        $count = array_sum(array_column($entries, 'count'));
        $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);

        $subject = sprintf(
            /* translators: 1: site name, 2: plugin name */
            __('[%1$s] %2$s reported critical errors', 'fluko-shared-stock-for-woocommerce'),
            $site,
            $this->info->name,
        );

        $body = sprintf(
            /* translators: 1: plugin name, 2: number of errors, 3: list of errors, 4: link to the diagnostics screen */
            _n(
                "%1\$s logged %2\$d critical error in the last day.\n\n%3\$s\n\nDetails and the log: %4\$s",
                "%1\$s logged %2\$d critical errors in the last day.\n\n%3\$s\n\nDetails and the log: %4\$s",
                $count,
                'fluko-shared-stock-for-woocommerce',
            ),
            $this->info->name,
            $count,
            implode("\n", $lines),
            $this->info->settingsUrl('diagnostics'),
        );

        $to = $settings['email'] !== '' ? $settings['email'] : (string) get_option('admin_email');

        // Marked as sent even when mail fails: retrying every run would turn a
        // broken mail server into a flood once it recovers.
        update_option(self::SENT, time(), false);
        wp_mail($to, $subject, $body);
    }
}
