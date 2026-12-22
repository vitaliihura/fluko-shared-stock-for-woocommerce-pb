<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel;

defined('ABSPATH') || exit;

/**
 * Last resort when the plugin cannot even build its services. Depends on
 * nothing but WordPress, because whatever failed may be the logger itself.
 */
final class BootFailure
{
    public static function handle(\Throwable $error, string $name, string $capability): void
    {
        $line = sprintf('%s: %s', $error::class, str_replace(["\r", "\n"], ' ', $error->getMessage()));
        $line = substr($line, 0, 300);

        update_option('fluko_stock_boot_failure', ['time' => time(), 'message' => $line], false);

        add_action('admin_notices', static function () use ($name, $capability, $line): void {
            if (! current_user_can($capability)) {
                return;
            }

            wp_admin_notice(
                esc_html(sprintf(
                    /* translators: 1: plugin name, 2: technical error message */
                    __('%1$s could not start and is switched off. The rest of the site keeps working. Error: %2$s', 'fluko-shared-stock-for-woocommerce'),
                    $name,
                    $line,
                )),
                ['type' => 'error'],
            );
        });
    }
}
