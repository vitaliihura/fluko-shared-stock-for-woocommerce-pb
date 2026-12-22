/**
 * Product screen: stock fields of a product that sells from a shared stock.
 * A pack shows its stock but does not take a new one, and stock tracking
 * stays on for every member. The server enforces both, this only shows it.
 */
import './product.scss';

function lock() {
    document.querySelectorAll('[data-fluko-stock-note]').forEach((note) => {
        const box = note.closest(
            '.woocommerce_variation, #inventory_product_data'
        );
        const quantity = box?.querySelector(
            '[name="_stock"], [name^="variable_stock["]'
        );
        const tracking = box?.querySelector(
            '[name="_manage_stock"], [name^="variable_manage_stock["]'
        );

        if (quantity && note.dataset.flukoStockNote === 'pack') {
            quantity.readOnly = true;
        }

        tracking?.addEventListener('click', (event) => event.preventDefault());
    });
}

lock();
window
    .jQuery('#woocommerce-product-data')
    .on('woocommerce_variations_loaded', lock);
