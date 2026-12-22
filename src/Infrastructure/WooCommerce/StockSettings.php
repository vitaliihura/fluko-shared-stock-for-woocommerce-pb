<?php

declare(strict_types=1);

namespace Fluko\Stock\Infrastructure\WooCommerce;

defined('ABSPATH') || exit;

/**
 * What a shared stock depends on in the settings of the shop.
 */
final class StockSettings
{
    /**
     * WooCommerce does not count stock at all.
     */
    public static function trackingOff(): bool
    {
        return get_option('woocommerce_manage_stock') !== 'yes';
    }

    /**
     * Unpaid orders hold nothing: two buyers can pay for the last item.
     */
    public static function holdOff(): bool
    {
        return (int) get_option('woocommerce_hold_stock_minutes', 60) <= 0;
    }

    /**
     * How the shop translates products.
     *
     * Polylang alone leaves the stock of every translation to WooCommerce,
     * so translations share a stock like any other products. WPML and
     * Polylang for WooCommerce copy the stock between translations
     * themselves, past the events of WooCommerce, and are not supported.
     *
     * @return 'none'|'separate'|'copied'
     */
    public static function translation(): string
    {
        // Polylang answers the WPML filter too, so it is asked first.
        if (function_exists('pll_is_translated_post_type') && ! defined('PLLWC_VERSION')) {
            return pll_is_translated_post_type('product') ? 'separate' : 'none';
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the public API of WPML.
        return apply_filters('wpml_is_translated_post_type', false, 'product') ? 'copied' : 'none';
    }

    public static function url(): string
    {
        return admin_url('admin.php?page=wc-settings&tab=products&section=inventory');
    }
}
