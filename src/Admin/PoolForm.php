<?php

declare(strict_types=1);

namespace Fluko\Stock\Admin;

defined('ABSPATH') || exit;

/**
 * The values of the shared stock form, read from a request.
 */
final class PoolForm
{
    private const MAX_QUANTITY = 1e12;

    /**
     * @param float|null        $quantity  Null when the field was left empty.
     * @param float             $shown     The quantity the form was opened with.
     * @param array<int, float> $packSizes Pack size by product id, 0 for one that is not a number.
     */
    public function __construct(
        public readonly int $id = 0,
        public readonly string $name = '',
        public readonly ?float $quantity = null,
        public readonly float $shown = 0.0,
        public readonly array $packSizes = [],
    ) {}

    /**
     * @param array<array-key, mixed> $raw Unslashed form values.
     */
    public static function fromArray(array $raw): self
    {
        $sizes = [];

        foreach (is_array($raw['sizes'] ?? null) ? $raw['sizes'] : [] as $id => $size) {
            if ((int) $id > 0) {
                $size = self::number($size);
                $sizes[(int) $id] = $size !== null && $size > 0 ? $size : 0.0;
            }
        }

        return new self(
            id: max(0, (int) self::text($raw['id'] ?? '')),
            name: mb_substr(sanitize_text_field(self::text($raw['name'] ?? '')), 0, 190),
            quantity: self::number($raw['quantity'] ?? ''),
            shown: self::number($raw['shown'] ?? '') ?? 0.0,
            packSizes: $sizes,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'quantity' => $this->quantity === null ? '' : (string) $this->quantity,
            'shown' => (string) $this->shown,
            'sizes' => $this->packSizes,
        ];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function number(mixed $value): ?float
    {
        $value = str_replace(',', '.', self::text($value));

        return is_numeric($value) && abs((float) $value) < self::MAX_QUANTITY ? round((float) $value, 4) : null;
    }
}
