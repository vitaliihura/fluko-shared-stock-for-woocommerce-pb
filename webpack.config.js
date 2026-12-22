/**
 * The wp-scripts defaults with two changes: entries live in assets/src and
 * the bundles land in assets/dist.
 */
const path = require('path');
const defaultConfig = require('@wordpress/scripts/config/webpack.config');
const WooCommerceDependencyExtractionWebpackPlugin = require('@woocommerce/dependency-extraction-webpack-plugin');

module.exports = {
    ...defaultConfig,
    entry: {
        'fluko-admin-ui': './assets/src/fluko-admin-ui.js',
        admin: './assets/src/admin.js',
        product: './assets/src/product.js',
    },
    output: {
        ...defaultConfig.output,
        path: path.resolve(__dirname, 'assets/dist'),
    },
    // WooCommerce packages come from the shop, not from the bundle.
    plugins: [
        ...defaultConfig.plugins.filter(
            (plugin) => plugin.constructor.name !== 'DependencyExtractionWebpackPlugin'
        ),
        new WooCommerceDependencyExtractionWebpackPlugin(),
    ],
};
