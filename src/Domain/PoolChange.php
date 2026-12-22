<?php

declare(strict_types=1);

namespace Fluko\Stock\Domain;

defined('ABSPATH') || exit;

/**
 * What one recalculation of a pool did.
 */
final class PoolChange
{
    /**
     * @param list<int> $rewritten Products whose WooCommerce stock was written.
     */
    public function __construct(
        public readonly float $before,
        public readonly float $after,
        public readonly array $rewritten,
    ) {}
}
