<?php

declare(strict_types=1);

namespace Fluko\Stock\Kernel;

defined('ABSPATH') || exit;

/**
 * Facts about the plugin that kernel services need. Values are fixed at boot,
 * so nothing else on the site can change them later.
 */
final class PluginInfo
{
    public function __construct(
        public readonly string $file,
        public readonly string $version,
        public readonly string $slug,
        public readonly string $name,
        public readonly string $capability,
        public readonly bool $woo,
        private readonly string $settingsPage,
    ) {}

    public function dir(): string
    {
        return plugin_dir_path($this->file);
    }

    public function url(): string
    {
        return plugin_dir_url($this->file);
    }

    public function settingsUrl(string $tab = ''): string
    {
        $url = admin_url('admin.php?page=' . $this->settingsPage);

        return $tab === '' ? $url : add_query_arg('tab', $tab, $url);
    }

    public function isSettingsScreen(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, picks the screen.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';

        return $page === $this->settingsPage;
    }
}
