<?php

declare(strict_types=1);

namespace Fluko\Stock\Infrastructure\Stock;

use Fluko\Stock\Domain\PoolBusy;
use Fluko\Stock\Domain\PoolMath;
use Fluko\Stock\Extension\PublicHooks;
use Fluko\Stock\Kernel\DailyCron;
use Fluko\Stock\Kernel\Hooks;
use Fluko\Stock\Kernel\Log\Logger;
use Fluko\Stock\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Passes every stock change of one member on to the pool and the others.
 *
 * WooCommerce keeps counting in packs of the product it handles, so sales,
 * cancellations, refunds and order edits need no pack size of their own.
 */
final class PoolSync implements Module
{
    /** Background job that repeats a recalculation the pool was too busy for. */
    public const RETRY = 'fluko_stock_recalculate';

    private const GROUP = 'fluko-stock';
    private const RETRY_DELAY = 30;

    private bool $spreading = false;

    /** @var array<int, true> Products whose stock an order is moving right now. */
    private array $moved = [];

    /** @var array<int, float> Units to add with the next change of a product. */
    private array $corrections = [];

    /** @var array<int, int> Pool locked for a write WooCommerce makes, by product id. */
    private array $writing = [];

    public function __construct(
        private readonly Hooks $hooks,
        private readonly PoolRepository $pools,
        private readonly Logger $logger,
    ) {}

    public function register(): void
    {
        $this->hooks->filter('woocommerce_update_product_stock_query', $this->beforeWrite(...), PHP_INT_MAX, 4);
        $this->hooks->action('woocommerce_updated_product_stock', $this->afterWrite(...), PHP_INT_MIN);
        $this->hooks->action('woocommerce_product_set_stock', $this->onStockChanged(...));
        $this->hooks->action('woocommerce_variation_set_stock', $this->onStockChanged(...));
        $this->hooks->action('woocommerce_before_product_object_save', $this->keepManaged(...));
        $this->hooks->action('deleted_post', $this->onPostDeleted(...));
        $this->hooks->action(self::RETRY, $this->retry(...), 10, 3);
        $this->hooks->action(DailyCron::HOOK, $this->recalculateAll(...), 10, 0);
    }

    /**
     * Orders move stock by a difference, everything else writes a total. The
     * query filter is the only place that tells one from the other.
     *
     * The write itself waits for the pool. WooCommerce does not repeat a
     * query the database cancelled because of a deadlock, so a sale that
     * met the recalculation of another request would be lost.
     */
    public function beforeWrite(mixed $sql, mixed $productId, mixed $stock, mixed $operation): mixed
    {
        if ($this->spreading) {
            // The number is already there, only the hooks around are needed.
            return 'SELECT 0';
        }

        $id = (int) $productId;

        if (in_array($operation, ['increase', 'decrease'], true)) {
            $this->moved[$id] = true;
        }

        $member = $this->pools->membership($id);

        if ($member !== null && ! isset($this->writing[$id]) && $this->pools->lock($member['pool'])) {
            $this->writing[$id] = $member['pool'];
        }

        return $sql;
    }

    public function afterWrite(mixed $productId): void
    {
        $id = (int) $productId;

        if (isset($this->writing[$id])) {
            $this->pools->unlock($this->writing[$id]);
            unset($this->writing[$id]);
        }
    }

    /**
     * Units to add when the stock of this product changes next.
     */
    public function correctNext(int $productId, float $units): void
    {
        $this->corrections[$productId] = $units;
    }

    public function onStockChanged(\WC_Product $product): void
    {
        if ($this->spreading) {
            return;
        }

        $id = $product->get_id();
        $moved = isset($this->moved[$id]);
        $extra = $this->corrections[$id] ?? 0.0;
        unset($this->moved[$id], $this->corrections[$id]);

        $member = $this->pools->membership($id);

        if ($member === null) {
            return;
        }

        $ignored = 0;

        if (! $moved && PoolMath::mainProduct($this->pools->packSizes($member['pool'])) !== $id
            && ! PublicHooks::bool(PublicHooks::ACCEPT_PACK_STOCK, false, $id, $member['pool'])) {
            $ignored = $id;
        }

        $this->sync($member['pool'], $extra, $ignored);
    }

    public function sync(int $poolId, float $extra = 0.0, int $ignored = 0): void
    {
        try {
            $change = $this->pools->reconcile($poolId, $extra, $ignored);
        } catch (PoolBusy) {
            // Nothing is lost: the difference stays in the stock and the
            // background job or the next change of any member picks it up.
            $this->logger->warning('Shared stock is busy, it will be recalculated in the background.', ['pool' => $poolId]);
            as_schedule_single_action(time() + self::RETRY_DELAY, self::RETRY, [$poolId, $extra, $ignored], self::GROUP);

            return;
        }

        $this->spreading = true;

        try {
            foreach ($change->rewritten as $productId) {
                // The number is already in the database, beforeWrite() drops
                // the query. The call makes WooCommerce refresh caches, the
                // lookup table and the stock status and tell other plugins.
                wc_update_product_stock($productId, 0, 'increase');
            }
        } finally {
            $this->spreading = false;
        }

        if ($change->after !== $change->before) {
            PublicHooks::action(PublicHooks::QUANTITY_CHANGED, $poolId, $change->after, $change->before);
        }
    }

    public function retry(mixed $poolId, mixed $extra = 0, mixed $ignored = 0): void
    {
        $this->sync((int) $poolId, (float) $extra, (int) $ignored);
    }

    /**
     * Picks up what was written past WooCommerce or while the plugin was off.
     */
    public function recalculateAll(): void
    {
        foreach ($this->pools->ids() as $poolId) {
            $this->sync($poolId);
        }
    }

    /**
     * WooCommerce empties the stock of a product that stops counting it.
     * Members always count: leaving a pool happens on the plugin screen.
     */
    public function keepManaged(mixed $product): void
    {
        if (! $product instanceof \WC_Product || $product->get_manage_stock('edit') === true || $product->get_id() === 0
            || $this->pools->membership($product->get_id()) === null) {
            return;
        }

        $stock = get_post_meta($product->get_id(), '_stock', true);
        $product->set_manage_stock(true);
        $product->set_stock_quantity(is_numeric($stock) ? (float) $stock : 0);
        $product->set_stock_status((float) $stock > 0 ? 'instock' : 'outofstock');
    }

    public function onPostDeleted(mixed $postId): void
    {
        if ($this->pools->membership((int) $postId) !== null) {
            $this->pools->removeMember((int) $postId);
        }
    }
}
