<?php

declare(strict_types=1);

namespace Fluko\Stock\Admin;

defined('ABSPATH') || exit;

/**
 * Single source of truth for stored options: defaults live here, and every
 * value passes through sanitize before it reaches the database.
 */
final class Settings
{
    public const OPTION = 'fluko_stock_options';

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'delete_data' => false,
        ];
    }

    /**
     * @param mixed $input Raw submitted value.
     *
     * @return array<string, mixed>
     */
    public static function sanitize($input): array
    {
        return ['delete_data' => is_array($input) && ! empty($input['delete_data'])];
    }

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        $stored = get_option(self::OPTION, []);

        return array_merge(self::defaults(), is_array($stored) ? $stored : []);
    }
}
