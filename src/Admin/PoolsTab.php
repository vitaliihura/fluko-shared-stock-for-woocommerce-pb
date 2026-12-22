<?php

declare(strict_types=1);

namespace Fluko\Stock\Admin;

use Fluko\Stock\Domain\Pool;
use Fluko\Stock\Domain\PoolBusy;
use Fluko\Stock\Domain\PoolMath;
use Fluko\Stock\Infrastructure\Stock\PoolEditor;
use Fluko\Stock\Infrastructure\Stock\PoolRepository;
use Fluko\Stock\Infrastructure\Stock\PoolSync;
use Fluko\Stock\Infrastructure\WooCommerce\StockSettings;
use Fluko\Stock\Kernel\Hooks;
use Fluko\Stock\Kernel\Module;
use Fluko\Stock\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * The list of shared stocks and the form of one of them. Saving goes through
 * admin-post, so a reload never sends the form twice.
 */
final class PoolsTab implements Module
{
    public const SAVE = 'fluko_stock_save_pool';
    public const DELETE = 'fluko_stock_delete_pool';

    private const PER_PAGE = 20;

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly PoolRepository $pools,
        private readonly PoolEditor $editor,
        private readonly PoolSync $sync,
    ) {}

    public function register(): void
    {
        $this->hooks->action('admin_post_' . self::SAVE, $this->save(...), 10, 0);
        $this->hooks->action('admin_post_' . self::DELETE, $this->delete(...), 10, 0);
    }

    /**
     * @param array<string, int|string> $args
     */
    public function url(array $args = []): string
    {
        return add_query_arg($args, $this->info->settingsUrl());
    }

    public function render(): void
    {
        $this->renderStoreProblems();

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read only routing.
        $edit = isset($_GET['edit']) ? sanitize_key(wp_unslash($_GET['edit'])) : '';
        $product = isset($_GET['product']) ? absint($_GET['product']) : 0;
        // phpcs:enable

        if ($edit === 'new') {
            $kept = Flash::takeForm();
            $this->renderForm(null, $kept !== null ? PoolForm::fromArray($kept) : $this->startWith($product));

            return;
        }

        if ((int) $edit > 0) {
            // Shows what is true now, also after stock was written past WooCommerce.
            $this->sync->sync((int) $edit);
            $pool = $this->pools->find((int) $edit);

            if ($pool !== null) {
                $kept = Flash::takeForm();
                $this->renderForm($pool, $kept !== null ? PoolForm::fromArray($kept) : new PoolForm($pool->id, $pool->name, $pool->quantity, $pool->quantity, $pool->packSizes));

                return;
            }
        }

        $this->renderList();
    }

    private function startWith(int $productId): PoolForm
    {
        $product = $productId > 0 ? wc_get_product($productId) : null;

        if (! $product instanceof \WC_Product || $this->editor->problems(0, [$productId]) !== []) {
            return new PoolForm();
        }

        return new PoolForm(name: $product->get_title(), packSizes: [$productId => 1.0]);
    }

    private function renderStoreProblems(): void
    {
        $problems = [];

        if (StockSettings::trackingOff()) {
            $problems[] = ['error', __('Stock management is off in WooCommerce, so shared stock does not work. Turn on "Enable stock management".', 'fluko-shared-stock-for-woocommerce')];
        } elseif (StockSettings::holdOff()) {
            $problems[] = ['warning', __('WooCommerce does not hold stock for unpaid orders. Two buyers who pay at the same moment can both get the last item. Set "Hold stock (minutes)" to 60, for example.', 'fluko-shared-stock-for-woocommerce')];
        }

        $translation = match (StockSettings::translation()) {
            'separate' => __('Products are translated with Polylang. Add every translation of a product to the same shared stock, otherwise sales of that translation are not counted.', 'fluko-shared-stock-for-woocommerce'),
            'copied' => __('Products are translated on this site. Sales of a translated product do not reach the shared stock, so use it only for products without translations.', 'fluko-shared-stock-for-woocommerce'),
            'none' => '',
        };

        if ($translation !== '') {
            printf('<div class="fluko-admin__message fluko-admin__message--warning" role="status"><p>%s</p></div>', esc_html($translation));
        }

        foreach ($problems as [$type, $text]) {
            printf(
                '<div class="fluko-admin__message fluko-admin__message--%s" role="status"><p>%s <a href="%s">%s</a></p></div>',
                esc_attr($type),
                esc_html($text),
                esc_url(StockSettings::url()),
                esc_html__('Open inventory settings', 'fluko-shared-stock-for-woocommerce'),
            );
        }
    }

    private function renderList(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read only list arguments.
        $search = isset($_GET['q']) ? sanitize_text_field(wp_unslash($_GET['q'])) : '';
        $page = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        // phpcs:enable
        $total = $this->pools->count($search);
        $page = min($page, max(1, (int) ceil($total / self::PER_PAGE)));
        $pools = $this->pools->page($search, $page, self::PER_PAGE);
        $empty = $total === 0 && $search === '';
        ?>
        <section class="fluko-admin__card">
            <div class="fluko-admin__card-head">
                <div>
                    <h2 class="fluko-admin__card-title"><?php esc_html_e('Shared stock', 'fluko-shared-stock-for-woocommerce'); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('One quantity for a product you sell as single items and in packs. Every sale updates all of them.', 'fluko-shared-stock-for-woocommerce'); ?></p>
                </div>
                <?php if (! $empty) : ?>
                    <a class="fluko-btn fluko-btn--ink" href="<?php echo esc_url($this->url(['edit' => 'new'])); ?>"><?php esc_html_e('Add shared stock', 'fluko-shared-stock-for-woocommerce'); ?></a>
                <?php endif; ?>
            </div>

            <?php if ($empty) : ?>
                <div class="fluko-admin__empty">
                    <p><?php esc_html_e('No shared stock yet. Add one and choose the products that sell from it.', 'fluko-shared-stock-for-woocommerce'); ?></p>
                    <a class="fluko-btn fluko-btn--accent" href="<?php echo esc_url($this->url(['edit' => 'new'])); ?>"><?php esc_html_e('Add shared stock', 'fluko-shared-stock-for-woocommerce'); ?></a>
                </div>
            <?php else : ?>
                <?php if ($total > self::PER_PAGE || $search !== '') : ?>
                    <form class="fluko-admin__filters" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
                        <input type="hidden" name="page" value="<?php echo esc_attr(SettingsPage::SLUG); ?>">
                        <div class="fluko-admin__field">
                            <label class="fluko-label" for="fluko-stock-search"><?php esc_html_e('Name', 'fluko-shared-stock-for-woocommerce'); ?></label>
                            <input class="fluko-field fluko-field--sm" type="search" id="fluko-stock-search" name="q" value="<?php echo esc_attr($search); ?>">
                        </div>
                        <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm"><?php esc_html_e('Search', 'fluko-shared-stock-for-woocommerce'); ?></button>
                    </form>
                <?php endif; ?>
                <?php if ($pools === []) : ?>
                    <div class="fluko-admin__empty"><p><?php esc_html_e('Nothing found with this name.', 'fluko-shared-stock-for-woocommerce'); ?></p></div>
                <?php else : ?>
                    <?php $this->renderRows($pools); ?>
                    <?php $this->renderPager($total, $page, count($pools), $search); ?>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <?php
    }

    /**
     * @param list<Pool> $pools
     */
    private function renderRows(array $pools): void
    {
        ?>
        <table class="fluko-rows fluko-rows--pairs">
            <thead>
                <tr>
                    <th><?php esc_html_e('Name', 'fluko-shared-stock-for-woocommerce'); ?></th>
                    <th><?php esc_html_e('Products', 'fluko-shared-stock-for-woocommerce'); ?></th>
                    <th><?php esc_html_e('Quantity', 'fluko-shared-stock-for-woocommerce'); ?></th>
                    <th><?php esc_html_e('Status', 'fluko-shared-stock-for-woocommerce'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pools as $pool) : ?>
                    <?php
                    $count = count($pool->packSizes);
                    $soldOut = count(array_filter($pool->packSizes, static fn(float $size): bool => PoolMath::packs($pool->quantity, $size) <= 0));
                    ?>
                    <tr>
                        <td><a href="<?php echo esc_url($this->url(['edit' => $pool->id])); ?>"><?php echo esc_html($pool->name); ?></a></td>
                        <td>
                            <?php
                            /* translators: %d: number of products. */
                            echo esc_html(sprintf(_n('%d product', '%d products', $count, 'fluko-shared-stock-for-woocommerce'), $count));
                    ?>
                        </td>
                        <td><?php echo esc_html(Format::quantity($pool->quantity)); ?></td>
                        <td>
                            <?php if ($count === 0) : ?>
                                <span class="fluko-badge"><?php esc_html_e('No products', 'fluko-shared-stock-for-woocommerce'); ?></span>
                            <?php elseif ($soldOut === $count) : ?>
                                <span class="fluko-badge fluko-badge--error"><?php esc_html_e('Out of stock', 'fluko-shared-stock-for-woocommerce'); ?></span>
                            <?php elseif ($soldOut > 0) : ?>
                                <span class="fluko-badge fluko-badge--warning"><?php esc_html_e('Some packs sold out', 'fluko-shared-stock-for-woocommerce'); ?></span>
                            <?php else : ?>
                                <span class="fluko-badge fluko-badge--ok"><?php esc_html_e('In stock', 'fluko-shared-stock-for-woocommerce'); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    private function renderPager(int $total, int $page, int $shown, string $search): void
    {
        if ($total <= self::PER_PAGE) {
            return;
        }

        $first = ($page - 1) * self::PER_PAGE + 1;
        $url = fn(int $to): string => $this->url(array_filter(['q' => $search, 'paged' => $to > 1 ? $to : '']));
        ?>
        <nav class="fluko-pager" aria-label="<?php esc_attr_e('Pages', 'fluko-shared-stock-for-woocommerce'); ?>">
            <span>
                <?php
                /* translators: 1: first row on the page, 2: last row on the page, 3: number of rows. */
                echo esc_html(sprintf(__('%1$d to %2$d of %3$s', 'fluko-shared-stock-for-woocommerce'), $first, $first + $shown - 1, number_format_i18n($total)));
        ?>
            </span>
            <span class="fluko-pager__links">
                <?php if ($page > 1) : ?>
                    <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($url($page - 1)); ?>" rel="prev"><?php esc_html_e('Previous', 'fluko-shared-stock-for-woocommerce'); ?></a>
                <?php endif; ?>
                <?php if ($first + $shown - 1 < $total) : ?>
                    <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($url($page + 1)); ?>" rel="next"><?php esc_html_e('Next', 'fluko-shared-stock-for-woocommerce'); ?></a>
                <?php endif; ?>
            </span>
        </nav>
        <?php
    }

    private function renderForm(?Pool $pool, PoolForm $form): void
    {
        $units = $form->quantity ?? 0.0;
        $main = PoolMath::mainProduct($form->packSizes);
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-fluko-settings data-fluko-stock-form>
            <input type="hidden" name="action" value="<?php echo esc_attr(self::SAVE); ?>">
            <input type="hidden" name="pool[id]" value="<?php echo esc_attr((string) ($pool->id ?? 0)); ?>">
            <input type="hidden" name="pool[shown]" value="<?php echo esc_attr(Format::input($form->shown)); ?>">
            <?php wp_nonce_field(self::SAVE); ?>
            <div class="fluko-admin__columns">
                <div class="fluko-admin__stack">
                    <section class="fluko-admin__card">
                        <div class="fluko-admin__card-head">
                            <h2 class="fluko-admin__card-title"><?php $pool === null ? esc_html_e('New shared stock', 'fluko-shared-stock-for-woocommerce') : esc_html_e('Edit shared stock', 'fluko-shared-stock-for-woocommerce'); ?></h2>
                            <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($this->url()); ?>"><?php esc_html_e('Back to the list', 'fluko-shared-stock-for-woocommerce'); ?></a>
                        </div>
                        <div class="fluko-admin__fields">
                            <div class="fluko-admin__field">
                                <label class="fluko-label" for="fluko-stock-name"><?php esc_html_e('Name', 'fluko-shared-stock-for-woocommerce'); ?></label>
                                <input class="fluko-field" type="text" id="fluko-stock-name" name="pool[name]" value="<?php echo esc_attr($form->name); ?>" maxlength="190" required aria-describedby="fluko-stock-name-hint">
                                <p class="fluko-admin__field-hint" id="fluko-stock-name-hint"><?php esc_html_e('Only you see it, for example "Orange juice 0.5 l".', 'fluko-shared-stock-for-woocommerce'); ?></p>
                            </div>
                            <div class="fluko-admin__field">
                                <label class="fluko-label" for="fluko-stock-quantity"><?php esc_html_e('Quantity in single items', 'fluko-shared-stock-for-woocommerce'); ?></label>
                                <input class="fluko-field fluko-stock__quantity" type="number" step="any" id="fluko-stock-quantity" name="pool[quantity]"
                                    value="<?php echo esc_attr($form->quantity === null ? '' : Format::input($form->quantity)); ?>" <?php echo $pool !== null ? 'required' : ''; ?> aria-describedby="fluko-stock-quantity-hint">
                                <p class="fluko-admin__field-hint" id="fluko-stock-quantity-hint">
                                    <?php $pool === null
                                        ? esc_html_e('Leave empty to take the current stock of the single item.', 'fluko-shared-stock-for-woocommerce')
                                        : esc_html_e('Sales made while this page is open stay counted.', 'fluko-shared-stock-for-woocommerce'); ?>
                                </p>
                            </div>
                        </div>
                    </section>

                    <section class="fluko-admin__card">
                        <h2 class="fluko-admin__card-title"><?php esc_html_e('Products', 'fluko-shared-stock-for-woocommerce'); ?></h2>
                        <p class="fluko-admin__hint"><?php esc_html_e('Add the single item and every pack: variations of one product, separate products or both.', 'fluko-shared-stock-for-woocommerce'); ?></p>
                        <div class="fluko-stock__members" data-fluko-stock-members role="list" aria-label="<?php esc_attr_e('Products', 'fluko-shared-stock-for-woocommerce'); ?>">
                            <?php foreach ($form->packSizes as $id => $size) : ?>
                                <?php $this->renderMember((string) $id, Format::product($id), Format::editUrl($id), $size, PoolMath::packs($units, $size > 0 ? $size : 1.0), $id === $main); ?>
                            <?php endforeach; ?>
                        </div>
                        <template data-fluko-stock-row>
                            <?php $this->renderMember('__id__', '', '', 1.0, 0, false); ?>
                        </template>
                        <div class="fluko-admin__field fluko-stock__add">
                            <label class="fluko-label" for="fluko-stock-add"><?php esc_html_e('Add a product or variation', 'fluko-shared-stock-for-woocommerce'); ?></label>
                            <select class="wc-product-search" id="fluko-stock-add" data-fluko-stock-add data-fluko-native
                                data-placeholder="<?php esc_attr_e('Type a name or SKU', 'fluko-shared-stock-for-woocommerce'); ?>"
                                data-action="woocommerce_json_search_products_and_variations" data-exclude_type="variable,grouped,external" data-allow_clear="true"></select>
                            <p class="fluko-admin__field-hint"><?php esc_html_e('Its own stock is replaced by the shared one when you save.', 'fluko-shared-stock-for-woocommerce'); ?></p>
                        </div>
                    </section>

                    <div class="fluko-admin__savebar" data-fluko-state="<?php echo $pool === null ? 'dirty' : 'clean'; ?>" <?php echo $pool === null ? 'data-fluko-new' : ''; ?>>
                        <span class="fluko-status <?php echo $pool === null ? 'fluko-status--warning' : 'fluko-status--ok'; ?>" data-fluko-dirty role="status"
                            data-clean="<?php esc_attr_e('All changes saved', 'fluko-shared-stock-for-woocommerce'); ?>"
                            data-many="<?php /* translators: %d: number of changed fields. */ esc_attr_e('Unsaved changes: %d', 'fluko-shared-stock-for-woocommerce'); ?>"><?php $pool === null ? esc_html_e('Not saved yet', 'fluko-shared-stock-for-woocommerce') : esc_html_e('All changes saved', 'fluko-shared-stock-for-woocommerce'); ?></span>
                        <button type="submit" class="fluko-btn fluko-btn--accent"><?php esc_html_e('Save', 'fluko-shared-stock-for-woocommerce'); ?></button>
                    </div>
                </div>

                <aside class="fluko-admin__stack">
                    <section class="fluko-admin__card fluko-admin__card--soft">
                        <h2 class="fluko-admin__card-title"><?php esc_html_e('How it counts', 'fluko-shared-stock-for-woocommerce'); ?></h2>
                        <div class="fluko-admin__stack fluko-stock__help">
                            <p><?php esc_html_e('With 17 bottles in stock the shop sells 17 single bottles or 1 pack of 12. After that pack is sold, 5 bottles are left.', 'fluko-shared-stock-for-woocommerce'); ?></p>
                            <p><?php esc_html_e('You can change the quantity here or in the stock field of the single item. The stock of packs is always calculated.', 'fluko-shared-stock-for-woocommerce'); ?></p>
                            <p><?php esc_html_e('An order remembers its pack size. If you change the size later, a return still brings back what was sold.', 'fluko-shared-stock-for-woocommerce'); ?></p>
                        </div>
                    </section>
                    <?php if ($pool !== null) : ?>
                        <section class="fluko-admin__card">
                            <h2 class="fluko-admin__card-title"><?php esc_html_e('Remove', 'fluko-shared-stock-for-woocommerce'); ?></h2>
                            <p class="fluko-admin__hint"><?php esc_html_e('The products stay in the shop with the stock they have now and stop affecting each other.', 'fluko-shared-stock-for-woocommerce'); ?></p>
                            <div class="fluko-admin__actions">
                                <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm" form="fluko-stock-delete"
                                    data-fluko-confirm="<?php esc_attr_e('Remove this shared stock? This cannot be undone.', 'fluko-shared-stock-for-woocommerce'); ?>"><?php esc_html_e('Remove shared stock', 'fluko-shared-stock-for-woocommerce'); ?></button>
                            </div>
                        </section>
                    <?php endif; ?>
                </aside>
            </div>
        </form>
        <?php if ($pool !== null) : ?>
            <form id="fluko-stock-delete" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" hidden>
                <input type="hidden" name="action" value="<?php echo esc_attr(self::DELETE); ?>">
                <input type="hidden" name="id" value="<?php echo esc_attr((string) $pool->id); ?>">
                <?php wp_nonce_field(self::DELETE . '_' . $pool->id); ?>
            </form>
        <?php endif; ?>
        <?php
    }

    private function renderMember(string $id, string $name, string $editUrl, float $size, int $packs, bool $main): void
    {
        $field = 'fluko-stock-size-' . $id;
        ?>
        <div class="fluko-stock__member" role="listitem" data-fluko-stock-member="<?php echo esc_attr($id); ?>">
            <div class="fluko-stock__member-name">
                <?php if ($editUrl !== '') : ?>
                    <a href="<?php echo esc_url($editUrl); ?>" data-fluko-stock-name><?php echo esc_html($name); ?></a>
                <?php else : ?>
                    <span data-fluko-stock-name><?php echo esc_html($name); ?></span>
                <?php endif; ?>
                <span class="fluko-badge" data-fluko-stock-main <?php echo $main ? '' : 'hidden'; ?>><?php esc_html_e('Single item', 'fluko-shared-stock-for-woocommerce'); ?></span>
            </div>
            <div class="fluko-stock__member-size">
                <label class="fluko-label" for="<?php echo esc_attr($field); ?>"><?php esc_html_e('Items in a pack', 'fluko-shared-stock-for-woocommerce'); ?></label>
                <input class="fluko-field fluko-field--sm" type="number" min="0.0001" step="any" required id="<?php echo esc_attr($field); ?>" name="pool[sizes][<?php echo esc_attr($id); ?>]" value="<?php echo esc_attr(Format::input($size)); ?>" data-fluko-stock-size>
            </div>
            <div class="fluko-stock__member-packs">
                <span class="fluko-label"><?php esc_html_e('Can be sold', 'fluko-shared-stock-for-woocommerce'); ?></span>
                <output class="fluko-stock__packs" for="fluko-stock-quantity <?php echo esc_attr($field); ?>" data-fluko-stock-packs><?php echo esc_html(number_format_i18n($packs)); ?></output>
            </div>
            <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-fluko-stock-remove><?php esc_html_e('Remove', 'fluko-shared-stock-for-woocommerce'); ?><span class="screen-reader-text" data-fluko-stock-name><?php echo esc_html(' ' . $name); ?></span></button>
        </div>
        <?php
    }

    private function save(): void
    {
        $this->authorize();
        check_admin_referer(self::SAVE);

        $raw = isset($_POST['pool']) && is_array($_POST['pool']) ? wp_unslash($_POST['pool']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PoolForm sanitises every field.
        $form = PoolForm::fromArray($raw);
        $back = $this->url(['edit' => $form->id > 0 ? $form->id : 'new']);
        $errors = $this->errors($form);

        if ($errors !== []) {
            foreach ($errors as $error) {
                Flash::add('error', $error);
            }

            Flash::keepForm($form->toArray());
            wp_safe_redirect($back);
            exit;
        }

        try {
            if ($form->id > 0) {
                $this->editor->update($form->id, $form->name, (float) $form->quantity - $form->shown, $form->packSizes);
                $id = $form->id;
            } else {
                $id = $this->editor->create($form->name, $form->quantity, $form->packSizes);
            }
        } catch (PoolBusy) {
            Flash::add('error', __('This stock is being updated by an order right now. Save once more.', 'fluko-shared-stock-for-woocommerce'));
            Flash::keepForm($form->toArray());
            wp_safe_redirect($back);
            exit;
        }

        Flash::add('success', __('Shared stock saved, the products are updated.', 'fluko-shared-stock-for-woocommerce'));
        wp_safe_redirect($this->url(['edit' => $id]));
        exit;
    }

    /**
     * @return list<string>
     */
    private function errors(PoolForm $form): array
    {
        $errors = [];

        if ($form->id > 0 && $this->pools->find($form->id) === null) {
            return [__('This shared stock was removed in the meantime.', 'fluko-shared-stock-for-woocommerce')];
        }

        if ($form->name === '') {
            $errors[] = __('Enter a name.', 'fluko-shared-stock-for-woocommerce');
        }

        if ($form->id > 0 && $form->quantity === null) {
            $errors[] = __('Enter the quantity as a number.', 'fluko-shared-stock-for-woocommerce');
        }

        if ($form->packSizes === []) {
            $errors[] = __('Add at least one product.', 'fluko-shared-stock-for-woocommerce');
        }

        foreach ($form->packSizes as $id => $size) {
            if ($size <= 0) {
                /* translators: %s: product name. */
                $errors[] = sprintf(__('%s: enter how many items are in a pack.', 'fluko-shared-stock-for-woocommerce'), Format::product($id));
            }
        }

        foreach ($this->editor->problems($form->id, array_keys($form->packSizes)) as $id => $problem) {
            $errors[] = match ($problem) {
                /* translators: %s: product name. */
                'taken' => sprintf(__('%s already belongs to another shared stock.', 'fluko-shared-stock-for-woocommerce'), Format::product($id)),
                /* translators: %s: product name. */
                'type' => sprintf(__('%s has no stock of its own. For a variable product add its variations.', 'fluko-shared-stock-for-woocommerce'), Format::product($id)),
                /* translators: %s: product number. */
                default => sprintf(__('Product %s no longer exists.', 'fluko-shared-stock-for-woocommerce'), '#' . $id),
            };
        }

        return $errors;
    }

    private function delete(): void
    {
        $this->authorize();

        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        check_admin_referer(self::DELETE . '_' . $id);

        try {
            $this->editor->delete($id);
            Flash::add('success', __('Shared stock removed. The products kept their stock.', 'fluko-shared-stock-for-woocommerce'));
            wp_safe_redirect($this->url());
        } catch (PoolBusy) {
            Flash::add('error', __('This stock is being updated by an order right now. Try once more.', 'fluko-shared-stock-for-woocommerce'));
            wp_safe_redirect($this->url(['edit' => $id]));
        }

        exit;
    }

    private function authorize(): void
    {
        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-shared-stock-for-woocommerce'), '', ['response' => 403]);
        }
    }
}
