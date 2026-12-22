<?php

declare(strict_types=1);

namespace Fluko\Stock\Infrastructure\Stock;

use Fluko\Stock\Domain\PoolMath;
use Fluko\Stock\Kernel\Hooks;
use Fluko\Stock\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Remembers the pack size every order line was sold with, so a return gives
 * back the units that left even when the pack has another size by then.
 */
final class SoldPacks implements Module
{
    public const META = '_fluko_stock_pack_size';

    public function __construct(
        private readonly Hooks $hooks,
        private readonly PoolRepository $pools,
        private readonly PoolSync $sync,
    ) {}

    public function register(): void
    {
        $this->hooks->action('woocommerce_reduce_order_item_stock', $this->remember(...));
        $this->hooks->action('woocommerce_restore_order_item_stock', $this->afterRestore(...), 10, 3);
        $this->hooks->action('woocommerce_restock_refunded_item', $this->afterRefund(...), 10, 5);
        $this->hooks->filter('woocommerce_prevent_adjust_line_item_product_stock', $this->beforeAdjust(...), PHP_INT_MAX, 3);
        $this->hooks->filter('woocommerce_hidden_order_itemmeta', $this->hideMeta(...));
    }

    public function remember(mixed $item): void
    {
        $member = $this->memberOf($item);

        if ($member !== null && $item instanceof \WC_Order_Item_Product) {
            $item->update_meta_data(self::META, (string) $member['size']);
            $item->save_meta_data();
        }
    }

    public function afterRestore(mixed $item, mixed $newStock, mixed $oldStock): void
    {
        $this->correct($item, (float) $newStock - (float) $oldStock);
    }

    public function afterRefund(mixed $productId, mixed $oldStock, mixed $newStock, mixed $order, mixed $product): void
    {
        if (! $order instanceof \WC_Order || ! $product instanceof \WC_Product) {
            return;
        }

        foreach ($order->get_items() as $item) {
            $sold = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;

            if ($sold instanceof \WC_Product && $sold->get_id() === $product->get_id()) {
                $this->correct($item, (float) $newStock - (float) $oldStock);

                return;
            }
        }
    }

    /**
     * WooCommerce has no hook after an edited order line, so the correction
     * is prepared here, with the same arithmetic WooCommerce does next.
     */
    public function beforeAdjust(mixed $prevent, mixed $item, mixed $quantity): mixed
    {
        $member = $this->memberOf($item);

        if ($prevent || $member === null || ! $item instanceof \WC_Order_Item_Product) {
            return $prevent;
        }

        $product = $item->get_product();

        if (! $product instanceof \WC_Product || ! $product->managing_stock()) {
            return $prevent;
        }

        $quantity = (float) wc_stock_amount((float) $quantity >= 0 ? $quantity : $item->get_quantity());
        $reduced = (float) wc_stock_amount($item->get_meta('_reduced_stock', true));
        $refunded = (float) wc_stock_amount($item->get_meta('_restock_refunded_items', true));
        $taken = $quantity === 0.0 ? -$reduced : $quantity - $refunded - $reduced;

        if ($taken === 0.0) {
            return $prevent;
        }

        if ($reduced === 0.0) {
            $item->update_meta_data(self::META, (string) $member['size']);

            return $prevent;
        }

        $extra = PoolMath::sizeCorrection(-$taken, $this->soldSize($item, $member['size']), $member['size']);

        if ($extra !== 0.0) {
            $this->sync->correctNext($product->get_stock_managed_by_id(), $extra);
        }

        return $prevent;
    }

    /**
     * @param mixed $hidden
     */
    public function hideMeta(mixed $hidden): mixed
    {
        if (is_array($hidden)) {
            $hidden[] = self::META;
        }

        return $hidden;
    }

    private function correct(mixed $item, float $packs): void
    {
        $member = $this->memberOf($item);

        if ($member === null || ! $item instanceof \WC_Order_Item_Product) {
            return;
        }

        $extra = PoolMath::sizeCorrection($packs, $this->soldSize($item, $member['size']), $member['size']);

        if ($extra !== 0.0) {
            $this->sync->sync($member['pool'], $extra);
        }
    }

    private function soldSize(\WC_Order_Item_Product $item, float $current): float
    {
        $sold = $item->get_meta(self::META, true);

        return is_numeric($sold) && (float) $sold > 0 ? (float) $sold : $current;
    }

    /**
     * @return array{pool: int, size: float}|null
     */
    private function memberOf(mixed $item): ?array
    {
        $product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;

        return $product instanceof \WC_Product ? $this->pools->membership($product->get_stock_managed_by_id()) : null;
    }
}
