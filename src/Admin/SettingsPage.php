<?php

declare(strict_types=1);

namespace Fluko\Stock\Admin;

use Fluko\Stock\Kernel\Admin\AdminUi;
use Fluko\Stock\Kernel\Admin\Diagnostics;
use Fluko\Stock\Kernel\PluginInfo;
use Fluko\Stock\Kernel\RunsInSafeMode;
use Fluko\Stock\Kernel\SafeMode;

defined('ABSPATH') || exit;

/**
 * The plugin screen: shared stocks, settings and diagnostics.
 *
 * Every translated string is produced on or after init: calling translation
 * functions earlier triggers the _load_textdomain_just_in_time notice.
 */
final class SettingsPage implements RunsInSafeMode
{
    public const SLUG = 'fluko-stock';

    private const OPTION_GROUP = 'fluko_stock_settings';
    private const HANDLE = 'fluko-stock-admin';

    private string $hook = '';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly AdminUi $adminUi,
        private readonly SafeMode $safeMode,
        private readonly Diagnostics $diagnostics,
        private readonly PoolsTab $pools,
    ) {}

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addPage']);
        add_action('admin_init', [$this, 'registerSettings']);
        // options.php asks for manage_options by default, a shop manager
        // saves the settings with the right of the screen instead.
        add_filter('option_page_capability_' . self::OPTION_GROUP, fn(): string => $this->info->capability);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        add_filter('plugin_action_links_' . plugin_basename($this->info->file), [$this, 'addActionLink']);
    }

    public function addPage(): void
    {
        $hook = add_submenu_page(
            'woocommerce',
            // The brand stays in the menu, as on every Fluko screen.
            __('Fluko Shared Stock', 'fluko-shared-stock-for-woocommerce'),
            __('Fluko Shared Stock', 'fluko-shared-stock-for-woocommerce'),
            $this->info->capability,
            self::SLUG,
            [$this, 'render'],
        );

        if (is_string($hook)) {
            $this->hook = $hook;
        }
    }

    /**
     * @param array<string, string> $links
     *
     * @return array<string, string>
     */
    public function addActionLink(array $links): array
    {
        $settings = sprintf('<a href="%s">%s</a>', esc_url($this->info->settingsUrl()), esc_html__('Shared stock', 'fluko-shared-stock-for-woocommerce'));

        return ['settings' => $settings] + $links;
    }

    public function registerSettings(): void
    {
        register_setting(
            self::OPTION_GROUP,
            Settings::OPTION,
            [
                'type' => 'array',
                'sanitize_callback' => [Settings::class, 'sanitize'],
                'default' => Settings::defaults(),
            ],
        );
    }

    /**
     * Assets load on this screen only. A plugin that enqueues globally slows
     * down every other admin page for no reason.
     */
    public function enqueueAssets(string $hook): void
    {
        if ($this->hook === '' || $hook !== $this->hook) {
            return;
        }

        $this->adminUi->enqueue();
        $asset = AssetFile::read($this->info, 'admin');

        // The product search of WooCommerce and its styles.
        wp_enqueue_script('wc-enhanced-select');
        wp_enqueue_style('woocommerce_admin_styles');
        wp_enqueue_style(self::HANDLE, $this->info->url() . 'assets/dist/admin.css', [AdminUi::HANDLE, 'woocommerce_admin_styles'], $asset['version']);
        wp_enqueue_script(self::HANDLE, $this->info->url() . 'assets/dist/admin.js', [...$asset['dependencies'], 'wc-enhanced-select'], $asset['version'], ['in_footer' => true]);
    }

    public function render(): void
    {
        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to open this page.', 'fluko-shared-stock-for-woocommerce'));
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, picks the tab.
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'stock';
        $tabs = [
            'stock' => __('Shared stock', 'fluko-shared-stock-for-woocommerce'),
            'settings' => __('Settings', 'fluko-shared-stock-for-woocommerce'),
            'diagnostics' => __('Diagnostics', 'fluko-shared-stock-for-woocommerce'),
        ];
        $tab = isset($tabs[$tab]) ? $tab : 'stock';
        ?>
        <div class="wrap fluko-admin fluko-stock">
            <header class="fluko-admin__hero">
                <div class="fluko-admin__hero-text">
                    <span class="fluko-admin__brand">Fluko</span>
                    <span class="fluko-admin__version">
                        <?php
                        /* translators: %s: plugin version. */
                        echo esc_html(sprintf(__('version %s', 'fluko-shared-stock-for-woocommerce'), $this->info->version));
        ?>
                    </span>
                    <h1 class="fluko-admin__title"><?php esc_html_e('Shared Stock', 'fluko-shared-stock-for-woocommerce'); ?></h1>
                    <p class="fluko-admin__lead"><?php esc_html_e('One stock for single items and packs.', 'fluko-shared-stock-for-woocommerce'); ?></p>
                    <?php if ($this->safeMode->active()) : ?>
                        <div class="fluko-admin__hero-meta">
                            <span class="fluko-admin__hero-pill fluko-admin__hero-pill--error"><?php esc_html_e('Safe mode', 'fluko-shared-stock-for-woocommerce'); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </header>
            <hr class="wp-header-end">

            <div class="fluko-admin__bar">
            <nav class="fluko-admin__tabs" aria-label="<?php esc_attr_e('Plugin sections', 'fluko-shared-stock-for-woocommerce'); ?>">
                <?php foreach ($tabs as $id => $label) : ?>
                    <a href="<?php echo esc_url($this->info->settingsUrl($id === 'stock' ? '' : $id)); ?>"
                        <?php echo $id === $tab ? 'aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </nav>
            </div>
            <?php Flash::render(); ?>

            <?php if ($tab === 'diagnostics') : ?>
                <?php $this->renderDiagnosticsSaved(); ?>
                <?php $this->diagnostics->render(); ?>
            <?php elseif ($tab === 'settings') : ?>
                <?php $this->renderSettings(); ?>
            <?php else : ?>
                <?php $this->pools->render(); ?>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * The diagnostics forms post to admin-post.php and come back with
     * updated=1: debug logging, the digest, clearing the list or leaving
     * safe mode.
     */
    private function renderDiagnosticsSaved(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only flag set by the diagnostics redirect.
        if (! isset($_GET['updated'])) {
            return;
        }

        printf(
            '<div class="fluko-admin__message fluko-admin__message--success" role="status"><p>%s</p></div>',
            esc_html__('Saved.', 'fluko-shared-stock-for-woocommerce'),
        );
    }

    private function renderSettings(): void
    {
        $settings = Settings::all();
        $fields = [
            'delete_data' => __('Delete all plugin data and logs when the plugin is deleted', 'fluko-shared-stock-for-woocommerce'),
        ];
        ?>
        <form action="options.php" method="post" class="fluko-admin__card fluko-stock__settings">
            <?php settings_fields(self::OPTION_GROUP); ?>
            <h2 class="fluko-admin__card-title"><?php esc_html_e('General', 'fluko-shared-stock-for-woocommerce'); ?></h2>
            <p class="fluko-admin__hint"><?php esc_html_e('Products keep their stock in any case. Only the shared stocks and the log of the plugin are deleted.', 'fluko-shared-stock-for-woocommerce'); ?></p>
            <div class="fluko-admin__fields">
                <?php foreach ($fields as $key => $label) : ?>
                    <label class="fluko-check">
                        <input type="checkbox" class="fluko-check__input" id="<?php echo esc_attr('fluko-stock-' . str_replace('_', '-', $key)); ?>"
                            name="<?php echo esc_attr(Settings::OPTION . '[' . $key . ']'); ?>" value="1" <?php checked(! empty($settings[$key])); ?>>
                        <span><?php echo esc_html($label); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="fluko-admin__actions">
                <button type="submit" class="fluko-btn fluko-btn--accent"><?php esc_html_e('Save changes', 'fluko-shared-stock-for-woocommerce'); ?></button>
            </div>
        </form>
        <?php
    }
}
