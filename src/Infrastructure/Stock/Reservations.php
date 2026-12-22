<?php

declare(strict_types=1);

namespace Fluko\Stock\Infrastructure\Stock;

use Fluko\Stock\Kernel\Hooks;
use Fluko\Stock\Kernel\Log\Logger;
use Fluko\Stock\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Makes WooCommerce stock holds count for every member of a pool.
 *
 * The core query knows holds of one product. Here it is widened to the whole
 * pool and converted into packs of the product it was asked about.
 */
final class Reservations implements Module
{
    /** @var array{order: int, left: array<int, true>}|null Set while WooCommerce places holds for an order. */
    private ?array $placing = null;

    private bool $inUnits = false;

    public function __construct(
        private readonly Hooks $hooks,
        private readonly PoolRepository $pools,
        private readonly Logger $logger,
    ) {}

    public function register(): void
    {
        $this->hooks->filter('woocommerce_query_for_reserved_stock', $this->widen(...), 10, 3);
        // The only hook that runs right before the holds of an order are placed.
        $this->hooks->filter('woocommerce_order_hold_stock_minutes', $this->beforePlacing(...), PHP_INT_MAX, 2);
    }

    /**
     * Units of the pool nobody has bought or put on hold.
     */
    public function freeUnits(int $poolId, int $exceptOrder = 0): float
    {
        $first = array_key_first($this->pools->packSizes($poolId));
        $product = $first === null ? null : wc_get_product($first);

        if (! $product instanceof \WC_Product) {
            return 0.0;
        }

        $this->inUnits = true;

        try {
            $held = (float) wc_get_held_stock_quantity($product, $exceptOrder);
        } finally {
            $this->inUnits = false;
        }

        return $this->pools->quantity($poolId) - $held;
    }

    public function beforePlacing(mixed $minutes, mixed $order): mixed
    {
        global $wpdb;

        $this->placing = null;

        if ((int) $minutes <= 0 || ! $order instanceof \WC_Order) {
            return $minutes;
        }

        $left = [];

        foreach ($order->get_items() as $item) {
            $product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;

            if ($product instanceof \WC_Product && $this->pools->membership($product->get_stock_managed_by_id()) !== null) {
                $left[$product->get_stock_managed_by_id()] = true;
            }
        }

        if ($left === []) {
            return $minutes;
        }

        // Holds of an earlier attempt would count against the new ones, also
        // for products that have left the cart since.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- holds are never cached.
        $wpdb->query($wpdb->prepare(
            "DELETE holds FROM {$wpdb->wc_reserved_stock} holds
             INNER JOIN %i members ON members.product_id = holds.product_id
             WHERE holds.order_id = %d",
            PoolRepository::membersTable(),
            $order->get_id(),
        ));
        $this->placing = ['order' => $order->get_id(), 'left' => $left];

        return $minutes;
    }

    public function widen(mixed $query, mixed $productId, mixed $exceptOrder): mixed
    {
        global $wpdb;

        $productId = (int) $productId;
        $exceptOrder = (int) $exceptOrder;
        $member = $this->pools->membership($productId);

        if (! is_string($query) || $member === null) {
            return $query;
        }

        $placing = $this->takePlacing($productId, $exceptOrder);
        $sizes = $this->pools->packSizes($member['pool']);
        $cases = '';

        foreach ($sizes as $id => $size) {
            $cases .= $wpdb->prepare(' WHEN %d THEN %f', $id, $size);
        }

        $replacements = [
            'SUM( stock_table.`stock_quantity` )' => "SUM( stock_table.`stock_quantity` * CASE stock_table.`product_id` {$cases} ELSE 0 END )",
            "stock_table.`product_id` = {$productId}" => 'stock_table.`product_id` IN ( ' . implode(', ', array_keys($sizes)) . ' )',
        ];

        if ($placing) {
            // An order can hold a pack and a single item of the same pool.
            // Its other lines count, only the line being placed does not.
            $replacements["stock_table.`order_id` != {$exceptOrder}"] = "( stock_table.`order_id` != {$exceptOrder} OR stock_table.`product_id` != {$productId} )";
        }

        $held = $query;

        foreach ($replacements as $from => $to) {
            if (substr_count($held, $from) !== 1) {
                $this->logger->error('The WooCommerce reservation query has an unknown form.', ['part' => $from]);

                return $query;
            }

            $held = str_replace($from, $to, $held);
        }

        // Older WooCommerce stops counting a hold as soon as the order is
        // paid, a moment before the stock goes down, and sells the last item
        // twice. Counting it until WooCommerce deletes it closes the gap.
        $held = str_replace(
            "IN ( 'wc-checkout-draft', 'wc-pending' )",
            "IN ( 'wc-checkout-draft', 'wc-pending', 'wc-failed', 'wc-on-hold', 'wc-processing', 'wc-completed' )",
            $held,
        );

        if ($this->inUnits) {
            return $held;
        }

        // The pool row is locked first and stays locked until the hold is
        // written, so two orders for different packs wait for each other.
        $poolLock = $placing ? 'FOR UPDATE' : '';
        $heldLock = $placing ? 'LOCK IN SHARE MODE' : '';

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- built from prepared parts and the core query.
        return $wpdb->prepare('SELECT FLOOR( pool.quantity / %f )', $member['size'])
            . " - FLOOR( ( pool.quantity - ( {$held} {$heldLock} ) ) / " . $wpdb->prepare('%f )', $member['size'])
            . $wpdb->prepare(' FROM ( SELECT quantity FROM %i WHERE id = %d LIMIT 1 ', PoolRepository::poolsTable(), $member['pool'])
            . "{$poolLock} ) pool";
        // phpcs:enable
    }

    private function takePlacing(int $productId, int $orderId): bool
    {
        if ($this->placing === null || $this->placing['order'] !== $orderId || ! isset($this->placing['left'][$productId])) {
            return false;
        }

        // WooCommerce asks once per product while placing, later questions
        // about the same order come from ordinary checks.
        unset($this->placing['left'][$productId]);

        if ($this->placing['left'] === []) {
            $this->placing = null;
        }

        return true;
    }
}
