<?php

declare(strict_types=1);

namespace Fluko\Stock\Infrastructure\Stock;

use Fluko\Stock\Domain\Pool;
use Fluko\Stock\Domain\PoolBusy;
use Fluko\Stock\Domain\PoolChange;
use Fluko\Stock\Domain\PoolMath;
use Fluko\Stock\Domain\PoolMember;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- stock must be read and written past every cache.

/**
 * Pools and their members.
 */
final class PoolRepository
{
    private const LOCK_TIMEOUT = 5;
    private const WRITE_ATTEMPTS = 5;

    /** @var array<int, array{pool: int, size: float}|null> */
    private array $membership = [];

    public static function poolsTable(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'fluko_stock_pools';
    }

    public static function membersTable(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'fluko_stock_members';
    }

    public static function createTables(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $collate = $wpdb->get_charset_collate();

        dbDelta('CREATE TABLE ' . self::poolsTable() . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(190) NOT NULL DEFAULT '',
            quantity decimal(19,4) NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY name (name)
        ) ENGINE=InnoDB {$collate};");
        dbDelta('CREATE TABLE ' . self::membersTable() . " (
            product_id bigint(20) unsigned NOT NULL,
            pool_id bigint(20) unsigned NOT NULL,
            pack_size decimal(19,4) NOT NULL DEFAULT 1,
            mirror decimal(19,4) NOT NULL DEFAULT 0,
            PRIMARY KEY  (product_id),
            KEY pool_id (pool_id)
        ) ENGINE=InnoDB {$collate};");

        foreach ([self::poolsTable(), self::membersTable()] as $table) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
                throw new \RuntimeException('Could not create the table ' . esc_html($table));
            }
        }
    }

    public function insert(string $name, float $quantity): int
    {
        global $wpdb;

        $wpdb->insert(self::poolsTable(), ['name' => $name, 'quantity' => $quantity], ['%s', '%f']);

        if ($wpdb->insert_id === 0) {
            throw new \RuntimeException('Could not write a shared stock.');
        }

        return (int) $wpdb->insert_id;
    }

    public function rename(int $poolId, string $name): void
    {
        global $wpdb;

        $wpdb->update(self::poolsTable(), ['name' => $name], ['id' => $poolId], ['%s'], ['%d']);
    }

    public function delete(int $poolId): void
    {
        global $wpdb;

        $wpdb->delete(self::membersTable(), ['pool_id' => $poolId], ['%d']);
        $wpdb->delete(self::poolsTable(), ['id' => $poolId], ['%d']);
        $this->membership = [];
    }

    /**
     * Adds a product whose WooCommerce stock is already set to $mirror packs.
     */
    public function addMember(int $poolId, int $productId, float $packSize, float $mirror): void
    {
        global $wpdb;

        $wpdb->replace(
            self::membersTable(),
            ['product_id' => $productId, 'pool_id' => $poolId, 'pack_size' => $packSize, 'mirror' => $mirror],
            ['%d', '%d', '%f', '%f'],
        );
        unset($this->membership[$productId]);
    }

    public function removeMember(int $productId): void
    {
        global $wpdb;

        $wpdb->delete(self::membersTable(), ['product_id' => $productId], ['%d']);
        unset($this->membership[$productId]);
    }

    public function resize(int $productId, float $packSize): void
    {
        global $wpdb;

        $wpdb->update(self::membersTable(), ['pack_size' => $packSize], ['product_id' => $productId], ['%f'], ['%d']);
        unset($this->membership[$productId]);
    }

    /**
     * Reads the membership of many products with one query.
     *
     * @param list<int> $productIds
     */
    public function prime(array $productIds): void
    {
        global $wpdb;

        $unknown = array_values(array_filter($productIds, fn(int $id): bool => $id > 0 && ! array_key_exists($id, $this->membership)));

        if ($unknown === []) {
            return;
        }

        // One %d for every id.
        $places = implode(',', array_fill(0, count($unknown), '%d'));
        $this->membership += array_fill_keys($unknown, null);

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $places holds only %d.
        foreach ((array) $wpdb->get_results($wpdb->prepare(
            "SELECT product_id, pool_id, pack_size FROM %i WHERE product_id IN ({$places})",
            self::membersTable(),
            ...$unknown,
        ), ARRAY_A) as $row) {
            $this->membership[(int) $row['product_id']] = ['pool' => (int) $row['pool_id'], 'size' => (float) $row['pack_size']];
        }
        // phpcs:enable
    }

    /**
     * @return array{pool: int, size: float}|null
     */
    public function membership(int $productId): ?array
    {
        global $wpdb;

        if (! array_key_exists($productId, $this->membership)) {
            $row = $wpdb->get_row($wpdb->prepare(
                'SELECT pool_id, pack_size FROM %i WHERE product_id = %d',
                self::membersTable(),
                $productId,
            ), ARRAY_A);
            $this->membership[$productId] = is_array($row)
                ? ['pool' => (int) $row['pool_id'], 'size' => (float) $row['pack_size']]
                : null;
        }

        return $this->membership[$productId];
    }

    public function find(int $poolId): ?Pool
    {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare('SELECT id, name, quantity FROM %i WHERE id = %d', self::poolsTable(), $poolId), ARRAY_A);

        return is_array($row)
            ? new Pool((int) $row['id'], (string) $row['name'], (float) $row['quantity'], $this->packSizes($poolId))
            : null;
    }

    /**
     * @return list<Pool>
     */
    public function page(string $search, int $page, int $perPage): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT id, name, quantity FROM %i WHERE name LIKE %s ORDER BY name, id LIMIT %d OFFSET %d',
            self::poolsTable(),
            '%' . $wpdb->esc_like($search) . '%',
            $perPage,
            max(0, $page - 1) * $perPage,
        ), ARRAY_A);
        $pools = [];

        foreach ((array) $rows as $row) {
            $pools[] = new Pool((int) $row['id'], (string) $row['name'], (float) $row['quantity'], $this->packSizes((int) $row['id']));
        }

        return $pools;
    }

    public function count(string $search = ''): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE name LIKE %s',
            self::poolsTable(),
            '%' . $wpdb->esc_like($search) . '%',
        ));
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        global $wpdb;

        return array_values(array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT id FROM %i ORDER BY id', self::poolsTable()))));
    }

    /**
     * @return array<int, float> Pack size by product id.
     */
    public function packSizes(int $poolId): array
    {
        global $wpdb;

        $sizes = [];

        foreach ((array) $wpdb->get_results($wpdb->prepare(
            'SELECT product_id, pack_size FROM %i WHERE pool_id = %d ORDER BY pack_size, product_id',
            self::membersTable(),
            $poolId,
        ), ARRAY_A) as $row) {
            $sizes[(int) $row['product_id']] = (float) $row['pack_size'];
        }

        return $sizes;
    }

    public function quantity(int $poolId): float
    {
        global $wpdb;

        return (float) $wpdb->get_var($wpdb->prepare('SELECT quantity FROM %i WHERE id = %d', self::poolsTable(), $poolId));
    }

    /**
     * Runs one piece of work on a pool at a time, across all requests. The
     * same request may nest calls.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     *
     * @throws PoolBusy
     */
    public function locked(int $poolId, \Closure $work): mixed
    {
        if (! $this->lock($poolId)) {
            throw new PoolBusy('The shared stock is busy.');
        }

        try {
            return $work();
        } finally {
            $this->unlock($poolId);
        }
    }

    /**
     * Every successful lock needs its own unlock. The database drops the
     * lock itself when the connection ends.
     */
    public function lock(int $poolId): bool
    {
        global $wpdb;

        // SQLite has no named locks. MySQL has to answer 1: it says 0 for a
        // busy pool and NULL for an error, and neither may pass for a lock.
        if (self::isSqlite()) {
            return true;
        }

        return (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', self::lockName($poolId), self::LOCK_TIMEOUT)) === '1';
    }

    public function unlock(int $poolId): void
    {
        global $wpdb;

        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::lockName($poolId)));
    }

    /**
     * Demo and test sites, WordPress Playground among them, run on SQLite.
     */
    private static function isSqlite(): bool
    {
        return defined('DB_ENGINE') && DB_ENGINE === 'sqlite';
    }

    private static function lockName(int $poolId): string
    {
        global $wpdb;

        return 'fluko_stock_' . md5($wpdb->dbname . $wpdb->prefix . $poolId);
    }

    /**
     * Brings the pool and all mirrors in line.
     *
     * The pool learns what happened from the difference between a mirror and
     * the stock WooCommerce has now, so it does not matter which code path
     * changed the stock or whether two requests did it at once: the first one
     * here takes both changes and the second finds nothing left to do.
     *
     * @param float $extra   Units to add on top of the differences.
     * @param int   $ignored Product whose own difference is dropped, 0 for none.
     *
     * @throws PoolBusy
     */
    public function reconcile(int $poolId, float $extra = 0.0, int $ignored = 0): PoolChange
    {
        return $this->locked($poolId, function () use ($poolId, $extra, $ignored): PoolChange {
            global $wpdb;

            $suppressed = $wpdb->suppress_errors(true);

            try {
                for ($attempt = 0; $attempt < self::WRITE_ATTEMPTS; $attempt++) {
                    $change = $this->tryReconcile($poolId, $extra, $ignored);

                    if ($change !== null) {
                        return $change;
                    }
                }
            } finally {
                $wpdb->suppress_errors($suppressed);
            }

            throw new PoolBusy('The shared stock could not be written.');
        });
    }

    private function tryReconcile(int $poolId, float $extra, int $ignored): ?PoolChange
    {
        global $wpdb;

        // Locking reads see the latest committed rows even inside a
        // transaction another plugin has opened. An empty stock means that
        // WooCommerce does not count this product, not that it is sold out.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.product_id, m.pack_size, m.mirror, pm.meta_value AS stock
             FROM %i m
             INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = m.product_id AND pm.meta_key = '_stock' AND pm.meta_value <> ''
             WHERE m.pool_id = %d
             ORDER BY m.product_id
             FOR UPDATE",
            self::membersTable(),
            $poolId,
        ), ARRAY_A);

        $failed = $wpdb->last_error !== '';
        $quantity = $wpdb->get_var($wpdb->prepare('SELECT quantity FROM %i WHERE id = %d FOR UPDATE', self::poolsTable(), $poolId));

        if ($failed || $wpdb->last_error !== '') {
            return null;
        }

        if ($quantity === null) {
            return new PoolChange(0.0, 0.0, []);
        }

        $before = (float) $quantity;
        $members = [];

        foreach ((array) $rows as $row) {
            $members[] = new PoolMember(
                (int) $row['product_id'],
                (float) $row['pack_size'],
                (float) $row['mirror'],
                (float) $row['stock'],
            );
        }

        $after = round(PoolMath::absorb($before, $members, $ignored) + $extra, PoolMath::PRECISION);

        if ($members === []) {
            $written = $after === $before
                || $wpdb->query($wpdb->prepare('UPDATE %i SET quantity = %f WHERE id = %d', self::poolsTable(), $after, $poolId)) !== false;

            return $written ? new PoolChange($before, $after, []) : null;
        }

        $rewritten = [];
        $dirty = $after !== $before;
        $mirrorCases = '';
        $stockCases = '';
        $ids = [];

        foreach ($members as $member) {
            $packs = PoolMath::packs($after, $member->packSize);
            $ids[] = $member->productId;
            $mirrorCases .= $wpdb->prepare(' WHEN %d THEN %f', $member->productId, $packs);
            $stockCases .= $wpdb->prepare(' WHEN %d THEN %f', $member->productId, $packs - $member->stock);

            if ((float) $packs !== $member->stock) {
                $rewritten[] = $member->productId;
            }

            $dirty = $dirty || (float) $packs !== $member->mirror;
        }

        if (! $dirty && $rewritten === []) {
            return new PoolChange($before, $after, []);
        }

        $list = implode(',', $ids);

        if (self::isSqlite()) {
            return $this->writeTableByTable($poolId, $after, $stockCases, $mirrorCases, $list)
                ? new PoolChange($before, $after, $rewritten)
                : null;
        }

        // One statement, so a crash never leaves the pool and the mirrors
        // half written. The stock moves by a difference: a sale that lands
        // between the read above and this write is kept and absorbed by the
        // request that made it. The join order takes the stock rows before
        // the pool row, the same order the WooCommerce reservation uses.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the cases are prepared above, the ids are integers.
        $written = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->postmeta} pm
             STRAIGHT_JOIN %i m ON m.product_id = pm.post_id
             STRAIGHT_JOIN %i p ON p.id = m.pool_id
             SET pm.meta_value = pm.meta_value + CASE m.product_id {$stockCases} ELSE 0 END,
                 m.mirror = CASE m.product_id {$mirrorCases} ELSE m.mirror END,
                 p.quantity = %f
             WHERE pm.meta_key = '_stock' AND pm.post_id IN ({$list}) AND m.pool_id = %d",
            self::membersTable(),
            self::poolsTable(),
            $after,
            $poolId,
        ));
        // phpcs:enable

        return $written === false ? null : new PoolChange($before, $after, $rewritten);
    }

    /**
     * SQLite cannot change several tables with one statement. The stock goes
     * first: if it fails, nothing has been counted and the next try starts
     * from the same numbers.
     *
     * @param string $stockCases  Prepared WHEN branches by product id.
     * @param string $mirrorCases Prepared WHEN branches by product id.
     * @param string $list        Integer product ids.
     */
    private function writeTableByTable(int $poolId, float $after, string $stockCases, string $mirrorCases, string $list): bool
    {
        global $wpdb;

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the cases are prepared by the caller, the ids are integers.
        return $wpdb->query(
            "UPDATE {$wpdb->postmeta}
             SET meta_value = CAST(ROUND(meta_value + CASE post_id {$stockCases} ELSE 0 END) AS SIGNED)
             WHERE meta_key = '_stock' AND post_id IN ({$list})",
        ) !== false
            && $wpdb->query($wpdb->prepare(
                "UPDATE %i SET mirror = CASE product_id {$mirrorCases} ELSE mirror END WHERE pool_id = %d AND product_id IN ({$list})",
                self::membersTable(),
                $poolId,
            )) !== false
            && $wpdb->query($wpdb->prepare('UPDATE %i SET quantity = %f WHERE id = %d', self::poolsTable(), $after, $poolId)) !== false;
        // phpcs:enable
    }
}
