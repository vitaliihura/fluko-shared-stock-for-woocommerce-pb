<?php

/**
 * Removes plugin data when the plugin is deleted, but only if the owner asked
 * for it in the settings. Deleting a plugin to reinstall it must not wipe
 * its configuration.
 */

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

(static function (): void {
    $options = [
        'fluko_stock_options',
        'fluko_stock_schema_version',
        'fluko_stock_safe_mode',
        'fluko_stock_debug_until',
        'fluko_stock_recent_errors',
        'fluko_stock_digest',
        'fluko_stock_digest_sent',
        'fluko_stock_boot_failure',
    ];

    $cleanSite = static function () use ($options): void {
        $settings = get_option('fluko_stock_options', []);

        if (! is_array($settings) || empty($settings['delete_data'])) {
            return;
        }

        foreach ($options as $option) {
            delete_option($option);
        }

        global $wpdb;

        // Products keep the stock they have, only the links between them go.
        foreach (['fluko_stock_members', 'fluko_stock_pools'] as $table) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.
            $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . $table));
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce may be off here.
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'woocommerce_order_itemmeta'))) !== null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-off clean up.
            $wpdb->delete($wpdb->prefix . 'woocommerce_order_itemmeta', ['meta_key' => '_fluko_stock_pack_size'], ['%s']);
        }

        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions('fluko_stock_recalculate');
        }

        delete_transient('fluko_stock_failures');
        delete_transient('fluko_stock_migration_failed');
        wp_clear_scheduled_hook('fluko_stock_daily');

        // The plugin is not loaded here, so a moved log directory set through
        // the fluko_stock_log_directory filter is not seen.
        $uploads = wp_upload_dir(null, false);
        $directory = $uploads['basedir'] . '/fluko-logs';
        $found = glob($directory . '/*.log');

        foreach ($found === false ? [] : $found as $file) {
            if (preg_match('/^fluko-shared-stock-for-woocommerce(?:\.\d+)?-\d{4}-\d{2}-\d{2}-[a-f0-9]{16}\.log$/', basename($file)) === 1) {
                wp_delete_file($file);
            }
        }

        // The directory itself stays: other Fluko plugins may log there, and
        // removing it needs rmdir, which the catalogue checks reject.
    };

    if (! is_multisite()) {
        $cleanSite();
    } else {
        // Options and uploads are per site, so each site is cleaned separately.
        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $siteId) {
            switch_to_blog((int) $siteId);
            $cleanSite();
            restore_current_blog();
        }
    }

    delete_metadata('user', 0, 'fluko_stock_errors_dismissed', '', true);
})();
