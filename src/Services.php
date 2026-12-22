<?php

declare(strict_types=1);

namespace Fluko\Stock;

use Fluko\Stock\Kernel\Admin\AdminUi;
use Fluko\Stock\Kernel\Admin\Diagnostics;
use Fluko\Stock\Kernel\Container;
use Fluko\Stock\Kernel\Hooks;
use Fluko\Stock\Kernel\Kernel;
use Fluko\Stock\Kernel\Log\DebugMode;
use Fluko\Stock\Kernel\Log\Logger;
use Fluko\Stock\Kernel\Module;
use Fluko\Stock\Kernel\PluginInfo;
use Fluko\Stock\Kernel\SafeMode;

defined('ABSPATH') || exit;

/**
 * Every service of the plugin and the order modules start in. Adding a
 * feature means one factory here and one line in modules().
 */
final class Services
{
    public static function container(string $file): Container
    {
        $info = new PluginInfo(
            file: $file,
            version: VERSION,
            slug: 'fluko-shared-stock-for-woocommerce',
            name: 'Fluko Shared Stock for WooCommerce',
            capability: 'manage_woocommerce',
            woo: true,
            settingsPage: Admin\SettingsPage::SLUG,
        );

        $c = new Container();

        Kernel::register($c, $info, logKeys: []);

        $c->set(Infrastructure\Schema\Migrator::class, static fn(Container $c) => new Infrastructure\Schema\Migrator(
            $c->get(Logger::class),
        ));
        $c->set(Admin\PoolsTab::class, static fn(Container $c) => new Admin\PoolsTab(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Stock\PoolRepository::class),
            $c->get(Infrastructure\Stock\PoolEditor::class),
            $c->get(Infrastructure\Stock\PoolSync::class),
        ));
        $c->set(Admin\ProductPanel::class, static fn(Container $c) => new Admin\ProductPanel(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Stock\PoolRepository::class),
        ));
        $c->set(Admin\SettingsPage::class, static fn(Container $c) => new Admin\SettingsPage(
            $c->get(PluginInfo::class),
            $c->get(AdminUi::class),
            $c->get(SafeMode::class),
            $c->get(Diagnostics::class),
            $c->get(Admin\PoolsTab::class),
        ));
        $c->set(Api\StatusController::class, static fn(Container $c) => new Api\StatusController(
            $c->get(PluginInfo::class),
            $c->get(SafeMode::class),
            $c->get(DebugMode::class),
            $c->get(Logger::class),
        ));
        $c->set(Infrastructure\WooCommerce\Compatibility::class, static fn(Container $c) => new Infrastructure\WooCommerce\Compatibility(
            $c->get(PluginInfo::class),
        ));

        $c->set(Infrastructure\Stock\PoolRepository::class, static fn(Container $c) => new Infrastructure\Stock\PoolRepository());
        $c->set(Infrastructure\Stock\PoolSync::class, static fn(Container $c) => new Infrastructure\Stock\PoolSync(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Stock\PoolRepository::class),
            $c->get(Logger::class),
        ));
        $c->set(Infrastructure\Stock\SoldPacks::class, static fn(Container $c) => new Infrastructure\Stock\SoldPacks(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Stock\PoolRepository::class),
            $c->get(Infrastructure\Stock\PoolSync::class),
        ));
        $c->set(Infrastructure\Stock\PoolEditor::class, static fn(Container $c) => new Infrastructure\Stock\PoolEditor(
            $c->get(Infrastructure\Stock\PoolRepository::class),
            $c->get(Infrastructure\Stock\PoolSync::class),
        ));
        $c->set(Infrastructure\Stock\Reservations::class, static fn(Container $c) => new Infrastructure\Stock\Reservations(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Stock\PoolRepository::class),
            $c->get(Logger::class),
        ));
        $c->set(Infrastructure\WooCommerce\CartGuard::class, static fn(Container $c) => new Infrastructure\WooCommerce\CartGuard(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Stock\PoolRepository::class),
            $c->get(Infrastructure\Stock\Reservations::class),
        ));

        return $c;
    }

    /**
     * @return list<class-string<Module>>
     */
    public static function modules(PluginInfo $info): array
    {
        return [
            ...Kernel::modules($info),
            Infrastructure\Schema\Migrator::class,
            Infrastructure\WooCommerce\Compatibility::class,
            Infrastructure\Stock\PoolSync::class,
            Infrastructure\Stock\SoldPacks::class,
            Infrastructure\Stock\Reservations::class,
            Infrastructure\WooCommerce\CartGuard::class,
            Admin\SettingsPage::class,
            Admin\PoolsTab::class,
            Admin\ProductPanel::class,
            Api\StatusController::class,
        ];
    }
}
