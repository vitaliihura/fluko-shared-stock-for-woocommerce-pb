<?php

declare(strict_types=1);

namespace Fluko\Stock\Domain;

defined('ABSPATH') || exit;

/**
 * The arithmetic of a pool. Quantities are in base units, mirrors in packs.
 */
final class PoolMath
{
    /** Decimals of the pool tables. */
    public const PRECISION = 4;

    /**
     * Whole packs available. A negative pool, possible with backorders,
     * rounds away from zero: five units short is one pack short.
     */
    public static function packs(float $units, float $packSize): int
    {
        return (int) floor(round($units / $packSize, self::PRECISION));
    }

    /**
     * Moves every change made to the mirrors into the pool.
     *
     * Loose units survive: 17 units show one pack of 12, and selling that
     * pack leaves 5 units rather than 0.
     *
     * @param list<PoolMember> $members
     * @param int              $ignored Product whose change does not count, 0 for none.
     */
    public static function absorb(float $quantity, array $members, int $ignored = 0): float
    {
        foreach ($members as $member) {
            if ($member->productId !== $ignored) {
                $quantity += $member->change();
            }
        }

        return round($quantity, self::PRECISION);
    }

    /**
     * The product whose stock may be edited outside the plugin: the single
     * item. Stock of packs follows from the pool, so a value typed or
     * imported there would only repeat an old state.
     *
     * @param array<int, float> $packSizes Pack size by product id.
     */
    public static function mainProduct(array $packSizes): int
    {
        $singles = array_keys(array_filter($packSizes, static fn(float $size): bool => $size === 1.0));

        return $singles === [] ? 0 : min($singles);
    }

    /**
     * Units to add to the pool when packs come back that were sold with
     * another pack size than the product has now.
     */
    public static function sizeCorrection(float $packs, float $soldSize, float $currentSize): float
    {
        return round($packs * ($soldSize - $currentSize), self::PRECISION);
    }
}
