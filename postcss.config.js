/**
 * Own PostCSS config so autoprefixer reads .browserslistrc. Without this file
 * wp-scripts uses its preset, which prefixes for the WordPress list only.
 */
module.exports = ({ env }) => ({
    plugins: [
        require('autoprefixer'),
        ...(env === 'production'
            ? [require('cssnano')({ preset: ['default', { discardComments: { removeAll: true } }] })]
            : []),
    ],
});
