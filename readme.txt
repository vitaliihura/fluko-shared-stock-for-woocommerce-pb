=== Fluko Shared Stock for WooCommerce ===
Contributors: vitaliihura
Tags: shared stock,pack quantity,case pack,inventory,woocommerce stock
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sell single items, packs and cases from one stock. Every sale, refund and edit updates all of them, so the shop never sells more than it has.

== Description ==

You sell a drink as a single bottle, a pack of 6 and a case of 12, but there is one pile of bottles in the warehouse. WooCommerce keeps a separate stock for each of them. This plugin makes them share one stock counted in single items.

With 17 bottles left the shop offers 17 single bottles, 2 packs of 6 or 1 case of 12. After the case is sold, 5 bottles are left and the packs are out of stock.

= What can share a stock =

* Variations of one product, for example Single, Pack of 6 and Case of 12.
* Separate products, for example a bottle and a gift box with 4 bottles.
* Both together.

Each product has its own pack size. The pack size can be a fraction, for goods sold by weight or length.

= How it counts =

* A paid order takes its items from the shared stock and every other product is updated at once.
* A cancelled order, a refund with restock and an edited order bring back exactly what was sold. The order remembers its pack size, so a later change of the size does not spoil old orders.
* The cart adds up packs and singles. A customer cannot put a case of 12 and 6 single bottles into the cart when 17 are left.
* Unpaid orders hold items of the whole stock for as long as WooCommerce holds them.
* Orders placed at the same moment are counted one after another.

Every product keeps its normal WooCommerce stock field with the number of whole packs, so the catalogue, stock statuses and stock reports work as before.

= Where to change the quantity =

In WooCommerce > Fluko Shared Stock, in the stock field of the single item, by CSV import or through the REST API. The stock of packs is always calculated, so a number typed or imported for a pack is replaced.

If you remove a shared stock or the plugin, the products keep the stock they have at that moment.

= Limits =

* The stock is shared by the same goods in different packs. Bundles of different products and several warehouses are not supported.
* Products translated with Polylang: add every translation to the same shared stock, then sales in all languages are counted together.
* Products translated with WPML or with Polylang for WooCommerce: sales of a translation do not reach the shared stock. The plugin shows a warning on such sites.

= Logs and diagnostics =

The plugin keeps its own log of errors and warnings and reports problems in Tools > Site Health. WooCommerce > Fluko Shared Stock > Diagnostics shows recent errors, the log and a debug mode that switches itself off. No personal data, card numbers or API keys are written to the log.

= Privacy =

The plugin stores no personal data and sends nothing to other sites.

= Source code =

The full source, including the uncompressed JavaScript and SCSS in `assets/src`, is in this plugin and on GitHub: https://github.com/vitaliihura/fluko-shared-stock-for-woocommerce-pb. To build the assets run `npm ci && npm run build`.

= Fonts =

The settings screens use the Inter and Unbounded fonts, bundled with the plugin and loaded only on its own admin screens. Both are licensed under the SIL Open Font License 1.1: https://openfontlicense.org.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`.
2. Activate it through the Plugins screen.
3. Open WooCommerce > Fluko Shared Stock, add a shared stock, choose the products and enter how many items are in each pack.

== Frequently Asked Questions ==

= What are the requirements? =

WordPress 6.7, WooCommerce 10.0 and PHP 8.1 or newer. Stock management must be on in WooCommerce > Settings > Products > Inventory.

= Which quantity is used when I create a shared stock? =

The one you type. If you leave the field empty, the current stock of the single item is taken.

= Can I share a stock without a single item? =

Yes. Give every pack its size, for example 6 and 12, and enter the quantity in single items on the Fluko Shared Stock screen.

= Why can I not type the stock of a pack? =

It is calculated: 17 bottles are 1 case of 12. Change the quantity of the single item or of the shared stock instead. A developer can allow it with the `fluko_stock_accept_pack_stock` filter.

= What happens to a product with backorders? =

WooCommerce lets customers order it beyond the stock, and the shared stock goes below zero, like the stock of any product with backorders.

= Can two customers buy the last item at the same time? =

WooCommerce holds the items of an order that waits for payment. Keep "Hold stock (minutes)" filled in the inventory settings: when it is empty nothing is held, and the plugin warns you about that.

= Does it work with the block cart and checkout? =

Yes, with the block and the classic cart and checkout, and with High-Performance Order Storage on or off.

== Screenshots ==

1. One shared stock: the quantity in single items, the products and how many packs can be sold.
2. All shared stocks with their quantity and status.
3. The variations of a product tell which stock they sell from.
4. The cart counts packs and single items together.

== Changelog ==

= 1.0.0 =
* First release.
