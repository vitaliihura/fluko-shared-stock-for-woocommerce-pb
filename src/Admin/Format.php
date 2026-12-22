<?php

declare(strict_types=1);

namespace Fluko\Stock\Admin;

defined('ABSPATH') || exit;

/**
 * Numbers and names as the screens of the plugin show them.
 */
final class Format
{
    /**
     * A quantity without trailing zeros, in the format of the site.
     */
    public static function quantity(float $quantity): string
    {
        return number_format_i18n($quantity, self::decimals($quantity));
    }

    /**
     * The same number for a number field, always with a dot.
     */
    public static function input(float $quantity): string
    {
        return number_format($quantity, self::decimals($quantity), '.', '');
    }

    public static function product(int $id): string
    {
        $product = wc_get_product($id);

        return $product instanceof \WC_Product
            ? html_entity_decode(wp_strip_all_tags($product->get_formatted_name()), ENT_QUOTES, 'UTF-8')
            : '#' . $id;
    }

    /**
     * The screen a product is edited on. Variations live on their parent.
     */
    public static function editUrl(int $id): string
    {
        $parent = (int) wp_get_post_parent_id($id);

        return (string) get_edit_post_link($parent > 0 ? $parent : $id, 'raw');
    }

    private static function decimals(float $quantity): int
    {
        for ($decimals = 0; $decimals < 4; $decimals++) {
            if (round($quantity, $decimals) === round($quantity, 4)) {
                return $decimals;
            }
        }

        return 4;
    }
}
