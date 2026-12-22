<?php

declare(strict_types=1);

namespace Fluko\Stock\Domain;

defined('ABSPATH') || exit;

/**
 * One shared stock and the products that sell from it.
 */
final class Pool
{
    /**
     * @param array<int, float> $packSizes Pack size by product id.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly float $quantity,
        public readonly array $packSizes,
    ) {}

    public function mainProduct(): int
    {
        return PoolMath::mainProduct($this->packSizes);
    }
}
