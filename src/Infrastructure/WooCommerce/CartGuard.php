<?php

declare(strict_types=1);

namespace Fluko\Stock\Infrastructure\WooCommerce;

use Fluko\Stock\Domain\PoolMath;
use Fluko\Stock\Infrastructure\Stock\PoolRepository;
use Fluko\Stock\Infrastructure\Stock\Reservations;
use Fluko\Stock\Kernel\Hooks;
use Fluko\Stock\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Adds up cart and order lines that sell from the same pool.
 *
 * WooCommerce compares each product with its own stock, so one pack and one
 * single item both pass although the pool has only enough for the pack.
 */
final class CartGuard implements Module
{
    public function __construct(
        private readonly Hooks $hooks,
        private readonly PoolRepository $pools,
        private readonly Reservations $reservations,
    ) {}

    public function register(): void
    {
        $this->hooks->filter('woocommerce_add_to_cart_validation', $this->validateAdd(...), 20, 4);
        // After WooCommerce has checked every line on its own at priority 1.
        $this->hooks->action('woocommerce_check_cart_items', $this->checkCart(...), 5, 0);
        $this->hooks->filter('woocommerce_store_api_product_quantity_maximum', $this->limitQuantity(...), 10, 3);
        $this->hooks->filter('woocommerce_pay_order_product_has_enough_stock', $this->orderHasEnough(...), 10, 3);
    }

    public function validateAdd(mixed $passed, mixed $productId, mixed $quantity, mixed $variationId = 0): mixed
    {
        $product = wc_get_product((int) $variationId > 0 ? (int) $variationId : (int) $productId);

        if (! $passed || ! $product instanceof \WC_Product) {
            return $passed;
        }

        $member = $this->limitedMember($product);

        if ($member === null) {
            return $passed;
        }

        $free = $this->freeUnits($member['pool']) - $this->cartUnits($member['pool']);

        if ((float) $quantity * $member['size'] <= $free) {
            return $passed;
        }

        wc_add_notice(sprintf(
            /* translators: 1: product name, 2: number of items */
            __('You cannot add that amount of "%1$s" to the cart: together with the items already in your cart only %2$s more can be ordered.', 'fluko-shared-stock-for-woocommerce'),
            $product->get_name(),
            (string) max(0, PoolMath::packs($free, $member['size'])),
        ), 'error');

        return false;
    }

    /**
     * Runs on the cart and checkout pages, when an order is placed and in the
     * Store API, which turns the notice into an error of the cart.
     */
    public function checkCart(): void
    {
        $names = [];

        foreach (WC()->cart === null ? [] : WC()->cart->get_cart() as $line) {
            $member = $line['data'] instanceof \WC_Product ? $this->limitedMember($line['data']) : null;

            if ($member !== null) {
                $names[$member['pool']][] = '"' . $line['data']->get_name() . '"';
            }
        }

        // A line that is too long on its own already has a message of WooCommerce.
        if ($names === [] || is_wp_error(WC()->cart->check_cart_item_stock())) {
            return;
        }

        foreach ($names as $pool => $products) {
            $needed = $this->cartUnits($pool);
            $free = max(0.0, $this->freeUnits($pool));

            if ($needed > $free) {
                wc_add_notice(sprintf(
                    /* translators: 1: product names, 2: number of single items in the cart, 3: number of single items in stock. */
                    __('Not enough stock for %1$s: your cart needs %2$s single items, only %3$s are left. Please reduce the quantity.', 'fluko-shared-stock-for-woocommerce'),
                    implode(', ', $products),
                    wc_format_localized_decimal((string) round($needed, 4)),
                    wc_format_localized_decimal((string) round($free, 4)),
                ), 'error');
            }
        }
    }

    public function limitQuantity(mixed $maximum, mixed $product, mixed $cartItem = null): mixed
    {
        $member = $product instanceof \WC_Product ? $this->limitedMember($product) : null;

        if ($member === null || ! is_array($cartItem)) {
            return $maximum;
        }

        $others = $this->cartUnits($member['pool'], (string) ($cartItem['key'] ?? ''));

        return min((float) $maximum, max(0, PoolMath::packs($this->freeUnits($member['pool']) - $others, $member['size'])));
    }

    public function orderHasEnough(mixed $enough, mixed $product, mixed $order): mixed
    {
        $member = $product instanceof \WC_Product ? $this->limitedMember($product) : null;

        if (! $enough || $member === null || ! $order instanceof \WC_Order) {
            return $enough;
        }

        $sizes = $this->pools->packSizes($member['pool']);
        $needed = 0.0;

        foreach ($order->get_items() as $item) {
            $sold = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;

            if ($sold instanceof \WC_Product) {
                $needed += $item->get_quantity() * ($sizes[$sold->get_stock_managed_by_id()] ?? 0);
            }
        }

        return $needed <= $this->reservations->freeUnits($member['pool'], $order->get_id());
    }

    /**
     * @return array{pool: int, size: float}|null
     */
    private function limitedMember(\WC_Product $product): ?array
    {
        return $product->managing_stock() && ! $product->backorders_allowed()
            ? $this->pools->membership($product->get_stock_managed_by_id())
            : null;
    }

    private function cartUnits(int $poolId, string $exceptKey = ''): float
    {
        $sizes = $this->pools->packSizes($poolId);
        $units = 0.0;

        foreach (WC()->cart === null ? [] : WC()->cart->get_cart() as $key => $line) {
            if ($key !== $exceptKey && $line['data'] instanceof \WC_Product) {
                $units += (float) $line['quantity'] * ($sizes[$line['data']->get_stock_managed_by_id()] ?? 0);
            }
        }

        return $units;
    }

    private function freeUnits(int $poolId): float
    {
        $session = WC()->session;
        $own = $session === null ? 0 : absint($session->get('order_awaiting_payment'));

        if ($own === 0 && $session !== null) {
            $own = absint($session->get('store_api_draft_order', 0));
        }

        return $this->reservations->freeUnits($poolId, $own);
    }
}
