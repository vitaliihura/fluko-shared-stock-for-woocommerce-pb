<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel;

use Fluko\Stock\Kernel\Log\Logger;

defined('ABSPATH') || exit;

/**
 * Turns the plugin down to settings and diagnostics after repeated failures,
 * so one broken integration cannot keep breaking every page of the site.
 */
final class SafeMode
{
    /** Autoloaded and kept while safe mode is off: it is read on every request. */
    public const OPTION = 'fluko_stock_safe_mode';
    private const COUNTER = 'fluko_stock_failures';
    private const THRESHOLD = 5;
    private const WINDOW = 10 * MINUTE_IN_SECONDS;

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Logger $logger,
    ) {}

    public function active(): bool
    {
        return $this->byConstant() || $this->state() !== null;
    }

    public function byConstant(): bool
    {
        return defined('FLUKO_STOCK_SAFE_MODE') && (bool) constant('FLUKO_STOCK_SAFE_MODE');
    }

    /**
     * @return array{since: int, reason: string}|null
     */
    public function state(): ?array
    {
        $state = get_option(self::OPTION);

        // An update ships fixes, so safe mode from the previous version ends with it.
        if (! is_array($state) || ($state['version'] ?? '') !== $this->info->version) {
            return null;
        }

        return [
            'since' => (int) ($state['since'] ?? 0),
            'reason' => (string) ($state['reason'] ?? ''),
        ];
    }

    public function recordFailure(string $where): void
    {
        if ($this->active()) {
            return;
        }

        $count = (int) get_transient(self::COUNTER) + 1;
        set_transient(self::COUNTER, $count, self::WINDOW);

        if ($count >= self::THRESHOLD) {
            $this->activate($where);
        }
    }

    public function activate(string $reason): void
    {
        update_option(self::OPTION, [
            'since' => time(),
            'reason' => $reason,
            'version' => $this->info->version,
        ], true);

        $this->logger->critical('Safe mode is on after repeated errors.', ['reason' => $reason]);
    }

    public function reset(): void
    {
        update_option(self::OPTION, [], true);
        delete_transient(self::COUNTER);

        $this->logger->notice('Safe mode was turned off by an administrator.');
    }
}
