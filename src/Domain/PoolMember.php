<?php

declare(strict_types=1);

namespace Fluko\Stock\Domain;

defined('ABSPATH') || exit;

/**
 * One product or variation that sells from a pool.
 *
 * Its own WooCommerce stock is a mirror: how many whole packs the pool still
 * holds. $mirror is the value the plugin wrote last, $stock is what the
 * database has now; a difference means somebody sold, returned or edited.
 */
final class PoolMember
{
    public function __construct(
        public readonly int $productId,
        public readonly float $packSize,
        public readonly float $mirror,
        public readonly float $stock,
    ) {
        if ($packSize <= 0) {
            throw new \InvalidArgumentException('Pack size must be positive.');
        }
    }

    /**
     * Units the pool gained or lost through this product.
     */
    public function change(): float
    {
        return ($this->stock - $this->mirror) * $this->packSize;
    }
}
