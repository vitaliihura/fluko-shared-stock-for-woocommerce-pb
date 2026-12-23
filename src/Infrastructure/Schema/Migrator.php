<?php

declare(strict_types=1);

namespace Fluko\Stock\Infrastructure\Schema;

use Fluko\Stock\Infrastructure\Stock\PoolRepository;
use Fluko\Stock\Kernel\Log\Logger;
use Fluko\Stock\Kernel\Module;
use Fluko\Stock\Kernel\SafeMode;

defined('ABSPATH') || exit;

/**
 * Schema versioning.
 *
 * Migrations run on plugins_loaded rather than on activation: the activation
 * hook does not fire when a plugin is updated, so activation based migrations
 * silently skip every release after the first. An update that lands under
 * traffic must not run the steps in every request at once: one request takes
 * a database lock and migrates, the others go on with the schema they find.
 * Every step is safe to run again.
 */
final class Migrator implements Module
{
    private const OPTION = 'fluko_stock_schema_version';
    private const CURRENT = 1;
    /**
     * A failed step waits this long before the next try, so a broken
     * migration runs once a minute instead of in every request. It is still
     * an error of the plugin: one that keeps failing turns on safe mode.
     */
    private const RETRY_AFTER = MINUTE_IN_SECONDS;
    private const FAILED = 'fluko_stock_migration_failed';
    public const LOCK = 'fluko_stock_migrate';

    public function __construct(private readonly Logger $logger) {}

    public function register(): void
    {
        // Called straight away rather than hooked: modules register from within
        // plugins_loaded, so any hook on that same action has already fired.
        // The check below is a single option read on requests that need nothing.
        $this->migrate();
    }

    public function migrate(): void
    {
        $installed = (int) get_option(self::OPTION, 0);

        if ($installed >= self::CURRENT || get_transient(self::FAILED) !== false) {
            return;
        }

        global $wpdb;
        // A named lock belongs to the whole database server. Another site
        // migrating at the same second only moves this one to its next request.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a named lock is not data.
        $acquired = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', self::LOCK));

        // Only 0 means that another request holds the lock. A database without
        // named locks answers something else, SQLite says '1=1'. The steps are
        // safe to repeat, so they run there without a lock.
        if ((string) $acquired === '0') {
            return;
        }

        try {
            $this->runSteps($installed);
        } catch (\Throwable $error) {
            set_transient(self::FAILED, 1, self::RETRY_AFTER);

            throw $error;
        } finally {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a named lock is not data.
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::LOCK));
        }
    }

    private function runSteps(int $installed): void
    {
        $this->logger->info('Schema migration started.', ['from_version' => $installed, 'to_version' => self::CURRENT]);

        foreach ($this->steps() as $version => $step) {
            if ($version <= $installed) {
                continue;
            }

            try {
                $step();
            } catch (\Throwable $error) {
                // The version stays at the last finished step, so the next
                // request retries from here instead of skipping it.
                $this->logger->error('Schema migration step failed.', ['step' => $version, 'exception' => $error]);

                throw $error;
            }

            update_option(self::OPTION, $version, true);
        }

        $this->logger->info('Schema migration finished.', ['to_version' => self::CURRENT]);
    }

    /**
     * @return array<int, callable(): void>
     */
    private function steps(): array
    {
        return [
            1 => static function (): void {
                // Safe mode is read on every request: an empty autoloaded
                // record while it is off costs no query, a missing one does.
                add_option(SafeMode::OPTION, [], '', true);
                PoolRepository::createTables();
            },
        ];
    }
}
