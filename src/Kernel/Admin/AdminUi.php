<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel\Admin;

use Fluko\Stock\Kernel\PluginInfo;
use Fluko\Stock\Kernel\RunsInSafeMode;

defined('ABSPATH') || exit;

/**
 * Fonts, components and the component script (custom selects) of Fluko admin
 * screens. Every Fluko plugin ships the same kit, and only one copy loads: the
 * newest kit version wins, whatever order the plugins load in.
 */
final class AdminUi implements RunsInSafeMode
{
    public const HANDLE = 'fluko-admin-ui';
    public const VERSION = '1.12.0';

    /** Locales that need the cyrillic subset preloaded. */
    private const CYRILLIC = ['uk', 'ru', 'be', 'bg', 'kk', 'mk', 'sr'];

    public function __construct(private readonly PluginInfo $info) {}

    public function register(): void
    {
        // Before screens enqueue the handle at the default priority.
        add_action('admin_enqueue_scripts', [$this, 'registerAssets'], 5);
    }

    public function registerAssets(): void
    {
        $registered = wp_styles()->query(self::HANDLE);

        if ($registered instanceof \_WP_Dependency && version_compare((string) $registered->ver, self::VERSION, '>=')) {
            return;
        }

        wp_deregister_style(self::HANDLE);
        wp_register_style(self::HANDLE, $this->info->url() . 'assets/dist/fluko-admin-ui.css', [], self::VERSION);
        // Kits before 1.2.0 have no script: a screen of such a plugin keeps
        // native selects when a newer kit registered the handle first.
        $asset = $this->info->dir() . 'assets/dist/fluko-admin-ui.asset.php';
        $deps = is_readable($asset) ? (array) ((require $asset)['dependencies'] ?? []) : [];
        wp_deregister_script(self::HANDLE);
        wp_register_script(self::HANDLE, $this->info->url() . 'assets/dist/fluko-admin-ui.js', $deps, self::VERSION, ['in_footer' => true, 'strategy' => 'defer']);
        // The fonts carry a content hash in their names, preload looks them up here.
        wp_styles()->add_data(self::HANDLE, 'fluko_fonts', [
            'dir' => $this->info->dir() . 'assets/dist/fonts/',
            'url' => $this->info->url() . 'assets/dist/fonts/',
        ]);
    }

    /**
     * Called by a Fluko screen from admin_enqueue_scripts.
     */
    public function enqueue(): void
    {
        wp_enqueue_style(self::HANDLE);
        if (wp_script_is(self::HANDLE, 'registered')) {
            wp_enqueue_script(self::HANDLE);
        }
        // Core prints the stylesheets at priority 20, preload goes first.
        add_action('admin_print_styles', [$this, 'preloadFonts'], 1);
    }

    /**
     * Preloads the two fonts of the interface language from whichever plugin
     * registered the kit. Other subsets load on demand.
     */
    public function preloadFonts(): void
    {
        $fonts = wp_styles()->get_data(self::HANDLE, 'fluko_fonts');

        if (! is_array($fonts) || ! isset($fonts['dir'], $fonts['url'])) {
            return;
        }

        $language = strtolower(substr(get_user_locale(), 0, 2));
        $subset = in_array($language, self::CYRILLIC, true) ? 'cyrillic' : 'latin';

        foreach (['inter', 'unbounded'] as $family) {
            $files = glob($fonts['dir'] . $family . '-' . $subset . '-wght-normal.*.woff2');

            if ($files === false || $files === []) {
                continue;
            }

            printf(
                '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
                esc_url($fonts['url'] . basename($files[0])),
            );
        }
    }
}
