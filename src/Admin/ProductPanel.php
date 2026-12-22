<?php

declare(strict_types=1);

namespace Fluko\Stock\Admin;

use Fluko\Stock\Domain\PoolMath;
use Fluko\Stock\Infrastructure\Stock\PoolRepository;
use Fluko\Stock\Kernel\Hooks;
use Fluko\Stock\Kernel\Module;
use Fluko\Stock\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Tells on the product screen and in the product list that the stock is
 * shared, and leads to the screen where it is edited.
 */
final class ProductPanel implements Module
{
    private const HANDLE = 'fluko-stock-product';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly PoolRepository $pools,
    ) {}

    public function register(): void
    {
        $this->hooks->action('woocommerce_product_options_stock_fields', $this->renderProduct(...), 10, 0);
        $this->hooks->action('woocommerce_variation_options_inventory', $this->renderVariation(...), 10, 3);
        $this->hooks->filter('woocommerce_admin_stock_html', $this->markInList(...), 10, 2);
        $this->hooks->action('admin_enqueue_scripts', $this->enqueue(...));
    }

    public function enqueue(mixed $hook): void
    {
        $screen = get_current_screen();

        if ($screen === null || $screen->post_type !== 'product' || ! in_array($hook, ['post.php', 'post-new.php'], true)) {
            return;
        }

        $asset = AssetFile::read($this->info, 'product');
        wp_enqueue_style(self::HANDLE, $this->info->url() . 'assets/dist/product.css', [], $asset['version']);
        wp_enqueue_script(self::HANDLE, $this->info->url() . 'assets/dist/product.js', $asset['dependencies'], $asset['version'], ['in_footer' => true]);
    }

    public function renderProduct(): void
    {
        global $product_object;

        if ($product_object instanceof \WC_Product && $product_object->get_id() > 0 && ! $product_object->is_type('variable')) {
            $this->render($product_object->get_id(), 'form-field');
        }
    }

    public function renderVariation(mixed $loop, mixed $data, mixed $post): void
    {
        if ($post instanceof \WP_Post) {
            $this->render($post->ID, 'form-row form-row-full');
        }
    }

    private function render(int $productId, string $class): void
    {
        $member = $this->pools->membership($productId);

        if ($member === null) {
            printf(
                '<p class="%s fluko-stock-note"><a href="%s">%s</a></p>',
                esc_attr($class),
                esc_url(add_query_arg(['edit' => 'new', 'product' => $productId], $this->info->settingsUrl())),
                esc_html__('Share this stock with packs or other products', 'fluko-shared-stock-for-woocommerce'),
            );

            return;
        }

        $pool = $this->pools->find($member['pool']);

        if ($pool === null) {
            return;
        }

        $main = PoolMath::mainProduct($pool->packSizes) === $productId;
        ?>
        <div class="<?php echo esc_attr($class); ?> fluko-stock-note fluko-stock-note--member" data-fluko-stock-note="<?php echo $main ? 'main' : 'pack'; ?>">
            <strong><?php esc_html_e('Shared stock:', 'fluko-shared-stock-for-woocommerce'); ?>
                <a href="<?php echo esc_url(add_query_arg('edit', $pool->id, $this->info->settingsUrl())); ?>"><?php echo esc_html($pool->name); ?></a></strong>
            <span>
                <?php
                echo esc_html($main
                    ? __('A new quantity here changes the stock of all packs.', 'fluko-shared-stock-for-woocommerce')
                    : sprintf(
                        /* translators: 1: quantity in stock, 2: number of items in a pack. */
                        __('The quantity is calculated: %1$s in stock, %2$s in a pack.', 'fluko-shared-stock-for-woocommerce'),
                        Format::quantity($pool->quantity),
                        Format::quantity($member['size']),
                    ));
        ?>
            </span>
        </div>
        <?php
    }

    public function markInList(mixed $html, mixed $product): mixed
    {
        if (! is_string($html) || ! $product instanceof \WC_Product || $product->is_type('variable')) {
            return $html;
        }

        $this->pools->prime($this->listed());
        $member = $this->pools->membership($product->get_id());

        return $member === null ? $html : $html . sprintf(
            '<br><a href="%s">%s</a>',
            esc_url(add_query_arg('edit', $member['pool'], $this->info->settingsUrl())),
            esc_html__('Shared stock', 'fluko-shared-stock-for-woocommerce'),
        );
    }

    /**
     * Products of the list being printed, to read their membership at once.
     *
     * @return list<int>
     */
    private function listed(): array
    {
        global $wp_query;

        return $wp_query instanceof \WP_Query
            ? array_values(array_map(static fn(mixed $post): int => $post instanceof \WP_Post ? $post->ID : (int) $post, $wp_query->posts ?? []))
            : [];
    }
}
