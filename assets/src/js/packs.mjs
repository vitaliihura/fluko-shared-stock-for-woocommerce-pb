/**
 * The same arithmetic the server does in Domain\PoolMath, for the preview.
 *
 * @param {number} units Quantity in single items.
 * @param {number} size  Items in a pack.
 * @return {number|null} Whole packs, null when a number is missing.
 */
export function packs(units, size) {
    if (!Number.isFinite(units) || !Number.isFinite(size) || size <= 0) {
        return null;
    }

    return Math.floor(Math.round((units / size) * 10000) / 10000);
}

/**
 * The product whose stock may be edited outside the plugin.
 *
 * @param {Array<[number, number]>} members Pairs of product id and pack size.
 * @return {number} Product id, 0 when nothing is sold singly.
 */
export function mainProduct(members) {
    const singles = members.filter(([, size]) => size === 1).map(([id]) => id);

    return singles.length ? Math.min(...singles) : 0;
}
