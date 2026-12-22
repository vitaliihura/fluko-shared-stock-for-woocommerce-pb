/**
 * Plugin page behaviour. Every part looks for its own data attribute and
 * does nothing when it is absent.
 */
import './admin.scss';
import { mainProduct, packs } from './js/packs.mjs';

document.addEventListener('click', (event) => {
    const confirmed = event.target.closest('[data-fluko-confirm]');

    // eslint-disable-next-line no-alert -- a plain confirm keeps the action one click away.
    if (confirmed && !window.confirm(confirmed.dataset.flukoConfirm)) {
        event.preventDefault();
    }
});

/**
 * The unsaved changes counter in the save bar.
 *
 * @param {HTMLFormElement} form The settings form.
 */
function trackChanges(form) {
    const status = form.querySelector('[data-fluko-dirty]');
    const bar = form.querySelector('.fluko-admin__savebar');

    // A new record starts dirty and stays so until it is saved.
    if (!status || !bar || bar.dataset.flukoNew !== undefined) {
        return;
    }

    const values = () =>
        new Map(
            Array.from(form.elements)
                .filter((el) => el.name && el.type !== 'hidden')
                .map((el) => [el.name, el.value])
        );
    const initial = values();

    form.addEventListener('input', () => {
        const now = values();
        const count = [...new Set([...initial.keys(), ...now.keys()])].filter(
            (name) => initial.get(name) !== now.get(name)
        ).length;

        bar.dataset.flukoState = count === 0 ? 'clean' : 'dirty';
        // One phrase for any number: Ukrainian and Russian plurals need more than two forms.
        status.textContent =
            count === 0
                ? status.dataset.clean
                : status.dataset.many.replace('%d', count);
        status.classList.toggle('fluko-status--ok', count === 0);
        status.classList.toggle('fluko-status--warning', count > 0);
    });
}

/**
 * Products of a shared stock: adding, removing and the live number of packs.
 *
 * @param {HTMLFormElement} form The shared stock form.
 */
function stockForm(form) {
    const list = form.querySelector('[data-fluko-stock-members]');
    const row = form.querySelector('[data-fluko-stock-row]');
    const search = form.querySelector('[data-fluko-stock-add]');
    const quantity = form.elements.namedItem('pool[quantity]');
    const format = new Intl.NumberFormat(document.documentElement.lang);
    const members = () =>
        Array.from(list.querySelectorAll('[data-fluko-stock-member]'));
    const size = (member) =>
        parseFloat(member.querySelector('[data-fluko-stock-size]').value);

    const update = () => {
        const main = mainProduct(
            members().map((member) => [
                Number(member.dataset.flukoStockMember),
                size(member),
            ])
        );

        members().forEach((member) => {
            const count = packs(parseFloat(quantity.value), size(member));

            member.querySelector('[data-fluko-stock-packs]').textContent =
                count === null ? '?' : format.format(count);
            member.querySelector('[data-fluko-stock-main]').hidden =
                Number(member.dataset.flukoStockMember) !== main;
        });
    };
    const changed = () =>
        list.dispatchEvent(new Event('input', { bubbles: true }));

    const add = (id, name) => {
        const present = members().find(
            (member) => member.dataset.flukoStockMember === id
        );

        if (!present) {
            const holder = document.createElement('div');
            holder.innerHTML = row.innerHTML.replaceAll(
                '__id__',
                String(parseInt(id, 10))
            );
            holder
                .querySelectorAll('[data-fluko-stock-name]')
                .forEach((el) => (el.textContent = name));
            list.append(...holder.children);
            changed();
        }

        const field = (present || list.lastElementChild).querySelector(
            '[data-fluko-stock-size]'
        );
        field.focus();
        field.select();
    };

    form.addEventListener('input', update);
    list.addEventListener('click', (event) => {
        const button = event.target.closest('[data-fluko-stock-remove]');

        if (button) {
            button.closest('[data-fluko-stock-member]').remove();
            changed();
            // The focused button is gone, the search is the next thing to use.
            form.querySelector('.fluko-stock__add .select2-selection')?.focus();
        }
    });

    // The product search is the select2 of WooCommerce and speaks jQuery.
    window.jQuery(search).on('select2:select', ({ params }) => {
        const name = document.createElement('div');
        name.innerHTML = params.data.text;
        window.jQuery(search).val(null).trigger('change');
        // select2 takes the focus back when it closes.
        setTimeout(() => add(String(params.data.id), name.textContent));
    });

    // select2 leaves its own field without a name for screen readers.
    window.jQuery(() => {
        form.querySelector(`#select2-${search.id}-container`)?.setAttribute(
            'aria-label',
            search.labels[0].textContent
        );
    });

    update();
}

document.querySelectorAll('[data-fluko-settings]').forEach(trackChanges);
document.querySelectorAll('[data-fluko-stock-form]').forEach(stockForm);
