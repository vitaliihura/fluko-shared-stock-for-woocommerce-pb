# Fluko Shared Stock for WooCommerce

![Fluko Shared Stock for WooCommerce](.wordpress-org/banner-1544x500.png)

Sell single items, packs and cases from one stock in WooCommerce. Every sale,
refund and edit updates all of them, so the shop never sells more than it has.

The plugin is free, there is no paid version.

## What it does

You sell a drink as a single bottle, a pack of 6 and a case of 12, but there is
one pile of bottles in the warehouse. WooCommerce keeps a separate stock for
each of them, this plugin makes them share one. With 17 bottles left the shop
offers 17 single bottles, 2 packs of 6 or 1 case of 12. After the case is sold,
5 bottles are left and the packs are out of stock.

<img src=".wordpress-org/screenshot-1.png" alt="A shared stock of 17 bottles with the pack sizes and how many packs can be sold" width="820">

- Variations of one product, separate products or both share a stock, each with
  its own pack size. The size can be a fraction, for goods sold by weight or
  length.
- A paid order takes its items from the shared stock and every other product is
  updated at once.
- A cancelled order, a refund with restock and an edited order bring back
  exactly what was sold, even if the pack size was changed later.
- The cart adds up packs and singles: a case of 12 and 6 single bottles do not
  fit into 17.
- Orders placed at the same moment are counted one after another, and unpaid
  orders hold their items for as long as WooCommerce holds them.
- Every product keeps its normal WooCommerce stock field, so the catalogue,
  stock statuses and reports work as before.
- The quantity is changed on the plugin screen, in the stock field of the
  single item, by CSV import or through the REST API.
- Block and classic cart and checkout, High-Performance Order Storage on or
  off.
- A log of its own and a status in Site Health.
- Translations to Ukrainian and Russian.

| All shared stocks | The cart on Storefront |
|---|---|
| ![The list of shared stocks with quantity and status](.wordpress-org/screenshot-2.png) | ![A case and single bottles in the cart, counted together](.wordpress-org/screenshot-4.png) |

The variations of a product tell which stock they sell from:

<img src=".wordpress-org/screenshot-3.png" alt="The variations of a product with a note about the shared stock" width="560">

## Limits

- The stock is shared by the same goods in different packs. Bundles of
  different products and several warehouses are not supported.
- With Polylang, add every translation of a product to the same shared stock.
- With WPML or Polylang for WooCommerce, sales of a translation do not reach
  the shared stock. The plugin shows a warning on such sites.

## Requirements

- WordPress 6.7 or newer
- WooCommerce 10.0 or newer with stock management turned on
- PHP 8.1 or newer

## Installation

Download the archive from the release on this page and upload it on the
Plugins screen. Then open WooCommerce > Fluko Shared Stock, add a shared stock,
choose the products and enter how many items are in each pack.

## Help

Questions and bug reports go to support@vitaliihura.com. Security issues go to
the same address with Security in the subject, see [SECURITY.md](SECURITY.md).

## For developers

The compiled scripts and styles in `assets/dist` are built from `assets/src`:

```bash
npm ci && npm run build
```

Every hook appeared in 1.0.0, signatures stay stable within a minor version and
a new argument is only ever added at the end.

| Hook | Type | What it is for |
|---|---|---|
| `fluko_stock_loaded` | action | Runs after the plugin has built its modules, add-ons hook in here: `$plugin` |
| `fluko_stock_quantity_changed` | action | The shared quantity changed and all its products are updated: `$pool_id`, `$quantity`, `$previous` |
| `fluko_stock_accept_pack_stock` | filter | Whether a stock written to a pack from outside changes the shared stock, `false` by default: `$accept`, `$product_id`, `$pool_id` |
| `fluko_stock_log_directory` | filter | The folder of its own log files: `$directory` |
| `fluko_stock_log_retention_days` | filter | How many days its own log files are kept: `$days` |

For example, an email when a shared stock runs low:

```php
add_action( 'fluko_stock_quantity_changed', function ( int $pool_id, float $quantity, float $previous ) {
    if ( $quantity < 20 && $previous >= 20 ) {
        wp_mail( get_option( 'admin_email' ), 'Low stock', "Shared stock {$pool_id}: {$quantity}" );
    }
}, 10, 3 );
```

## License

GPL-2.0-or-later, see [LICENSE](LICENSE). The Inter and Unbounded fonts are
under the SIL Open Font License 1.1, see `licenses`.
