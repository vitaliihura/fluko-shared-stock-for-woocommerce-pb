<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel;

use Fluko\Stock\Kernel\Admin\AdminUi;
use Fluko\Stock\Kernel\Admin\Diagnostics;
use Fluko\Stock\Kernel\Health\ErrorDigest;
use Fluko\Stock\Kernel\Health\ErrorNotice;
use Fluko\Stock\Kernel\Health\SiteHealth;
use Fluko\Stock\Kernel\Log\DebugMode;
use Fluko\Stock\Kernel\Log\FileHandler;
use Fluko\Stock\Kernel\Log\LogCleanup;
use Fluko\Stock\Kernel\Log\LogDirectory;
use Fluko\Stock\Kernel\Log\Logger;
use Fluko\Stock\Kernel\Log\RecentErrors;
use Fluko\Stock\Kernel\Log\Redactor;
use Fluko\Stock\Kernel\Log\RequestId;
use Fluko\Stock\Kernel\Log\WcHandler;

defined('ABSPATH') || exit;

/**
 * Wires the shared services every plugin gets: log, error guard, safe mode,
 * health reporting and diagnostics. The kernel is copied from the workshop
 * template; local edits get lost on the next sync.
 */
final class Kernel
{
    /**
     * @param list<string> $logKeys Extra context keys the plugin logs.
     */
    public static function register(Container $c, PluginInfo $info, array $logKeys = []): void
    {
        $c->set(PluginInfo::class, static fn() => $info);
        $c->set(RequestId::class, static fn() => new RequestId());
        $c->set(DebugMode::class, static fn() => new DebugMode());
        $c->set(RecentErrors::class, static fn() => new RecentErrors());
        $c->set(Redactor::class, static fn() => new Redactor($logKeys));

        if (! $info->woo) {
            $c->set(LogDirectory::class, static fn() => new LogDirectory($info->slug));
            $c->set(LogCleanup::class, static fn(Container $c) => new LogCleanup(
                $c->get(LogDirectory::class),
                $c->get(Logger::class),
            ));
        }

        $c->set(Logger::class, static fn(Container $c) => new Logger(
            $info->woo ? new WcHandler($info->slug) : new FileHandler($c->get(LogDirectory::class)),
            $c->get(Redactor::class),
            $c->get(RequestId::class),
            $c->get(DebugMode::class),
            $c->get(RecentErrors::class),
        ));

        $c->set(SafeMode::class, static fn(Container $c) => new SafeMode($info, $c->get(Logger::class)));
        $c->set(ErrorGuard::class, static fn(Container $c) => new ErrorGuard(
            $c->get(Logger::class),
            $c->get(SafeMode::class),
        ));
        $c->set(Hooks::class, static fn(Container $c) => new Hooks($c->get(ErrorGuard::class)));
        $c->set(DailyCron::class, static fn() => new DailyCron());
        $c->set(Privacy::class, static fn() => new Privacy($info));

        $c->set(SiteHealth::class, static fn(Container $c) => new SiteHealth(
            $info,
            $c->get(RecentErrors::class),
            $c->get(DebugMode::class),
            $c->get(SafeMode::class),
            self::directory($c),
        ));
        $c->set(ErrorNotice::class, static fn(Container $c) => new ErrorNotice(
            $info,
            $c->get(RecentErrors::class),
            $c->get(DebugMode::class),
            $c->get(SafeMode::class),
        ));
        $c->set(ErrorDigest::class, static fn(Container $c) => new ErrorDigest($info, $c->get(RecentErrors::class)));
        $c->set(AdminUi::class, static fn() => new AdminUi($info));
        $c->set(Diagnostics::class, static fn(Container $c) => new Diagnostics(
            $info,
            $c->get(DebugMode::class),
            $c->get(SafeMode::class),
            $c->get(RecentErrors::class),
            self::directory($c),
        ));
    }

    /**
     * @return list<class-string<Module>>
     */
    public static function modules(PluginInfo $info): array
    {
        $modules = [
            DailyCron::class,
            Privacy::class,
            SiteHealth::class,
            ErrorNotice::class,
            ErrorDigest::class,
            AdminUi::class,
            Diagnostics::class,
        ];

        if (! $info->woo) {
            $modules[] = LogCleanup::class;
        }

        return $modules;
    }

    private static function directory(Container $c): ?LogDirectory
    {
        return $c->has(LogDirectory::class) ? $c->get(LogDirectory::class) : null;
    }
}
