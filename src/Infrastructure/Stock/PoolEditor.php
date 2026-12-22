<?php

declare(strict_types=1);

namespace Fluko\Stock\Infrastructure\Stock;

use Fluko\Stock\Domain\PoolBusy;
use Fluko\Stock\Domain\PoolMath;

defined('ABSPATH') || exit;

/**
 * Creates and changes shared stocks: what the plugin screen does.
 */
final class PoolEditor
{
    /** Product types that have no stock of their own to share. */
    private const WITHOUT_STOCK = ['variable', 'grouped', 'external'];

    public function __construct(
        private readonly PoolRepository $pools,
        private readonly PoolSync $sync,
    ) {}

    /**
     * Products that cannot join the pool: no stock of their own, or taken by
     * another one.
     *
     * @param list<int> $productIds
     *
     * @return array<int, 'missing'|'type'|'taken'>
     */
    public function problems(int $poolId, array $productIds): array
    {
        $problems = [];

        foreach ($productIds as $id) {
            $product = wc_get_product($id);
            $member = $this->pools->membership($id);

            if (! $product instanceof \WC_Product) {
                $problems[$id] = 'missing';
            } elseif (in_array($product->get_type(), self::WITHOUT_STOCK, true)) {
                $problems[$id] = 'type';
            } elseif ($member !== null && $member['pool'] !== $poolId) {
                $problems[$id] = 'taken';
            }
        }

        return $problems;
    }

    /**
     * @param array<int, float> $packSizes Pack size by product id.
     * @param float|null        $quantity  Units, null to take the stock of the single item.
     */
    public function create(string $name, ?float $quantity, array $packSizes): int
    {
        if ($quantity === null) {
            $main = wc_get_product(PoolMath::mainProduct($packSizes));
            $quantity = $main instanceof \WC_Product ? (float) $main->get_stock_quantity() : 0.0;
        }

        $poolId = $this->pools->insert($name, round($quantity, PoolMath::PRECISION));
        $this->update($poolId, $name, 0.0, $packSizes);

        return $poolId;
    }

    /**
     * @param float             $difference Units to add or take away. A difference and not a
     *                                      total: sales made while the form was open stay counted.
     * @param array<int, float> $packSizes  Pack size by product id.
     *
     * @throws PoolBusy
     */
    public function update(int $poolId, string $name, float $difference, array $packSizes): void
    {
        $this->pools->locked($poolId, function () use ($poolId, $name, $difference, $packSizes): void {
            // Sales are counted with the sizes they were made with.
            $this->sync->sync($poolId);
            $this->pools->rename($poolId, $name);

            $current = $this->pools->packSizes($poolId);

            foreach (array_diff_key($current, $packSizes) as $productId => $size) {
                $this->pools->removeMember($productId);
            }

            $quantity = $this->pools->quantity($poolId) + $difference;

            foreach ($packSizes as $productId => $size) {
                if (! isset($current[$productId])) {
                    $this->join($poolId, $productId, $size, PoolMath::packs($quantity, $size));
                } elseif ($current[$productId] !== $size) {
                    $this->pools->resize($productId, $size);
                }
            }

            $this->sync->sync($poolId, $difference);
        });
    }

    /**
     * Products keep the stock they have at this moment.
     */
    public function delete(int $poolId): void
    {
        $this->pools->locked($poolId, function () use ($poolId): void {
            $this->sync->sync($poolId);
            $this->pools->delete($poolId);
        });
    }

    private function join(int $poolId, int $productId, float $size, int $packs): void
    {
        $product = wc_get_product($productId);

        if (! $product instanceof \WC_Product) {
            return;
        }

        $product->set_manage_stock(true);
        $product->set_stock_quantity($packs);
        $product->save();

        // Written after the save: until this row exists the product is not a
        // member, so the save above is not taken for a sale.
        $this->pools->addMember($poolId, $productId, $size, $packs);
    }
}
