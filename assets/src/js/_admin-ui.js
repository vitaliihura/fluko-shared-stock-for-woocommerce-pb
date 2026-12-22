// fluko-admin-ui 1.12.0
//
// Shared behaviour of Fluko admin screens, the script half of admin-ui.scss.
// Copied into every plugin as assets/src/js/_admin-ui.js and built into
// fluko-admin-ui.js; edit it here in the workshop, never in a plugin.
//
// Custom select. Every select.fluko-field inside .fluko-admin gets a
// select-only combobox (WAI-ARIA APG pattern) drawn over it. The native select
// stays in the form as the source of truth: it keeps its name, value and
// events, and the combobox only mirrors it. The native control remains when:
// - the script did not load or failed (each select is enhanced in its own
//   try block, a failure puts the select back as it was);
// - the browser lacks a feature the combobox needs;
// - the select is multiple or has size above 1;
// - the select or one of its ancestors carries data-fluko-native.
//
// Other scripts may set select.value or selectedIndex directly, the combobox
// follows. Option changes are picked up by a MutationObserver. For anything
// else window.flukoAdminUi.refresh(select) redraws one select.
//
// Dialog. A button with data-fluko-dialog-open="<id>" opens the dialog of that
// id with showModal(). A click on the backdrop or on an element with
// data-fluko-dialog-close closes it, and the focus goes back to the button
// that opened it. Scripts may open the dialog themselves; the closing rules
// still apply to every dialog.fluko-dialog.

const VERSION = '1.7.0';
const SELECTOR = '.fluko-admin select.fluko-field';
const TYPEAHEAD_MS = 500;
const PAGE_STEP = 10;
const GAP = 6;
const EDGE = 8;

const instances = new WeakMap();
// Selects that failed once stay native for the life of the page, otherwise
// the page observer would retry them on every DOM change.
const failed = new WeakSet();
let uid = 0;

function supported() {
    return (
        typeof window.MutationObserver === 'function' &&
        typeof window.Element.prototype.closest === 'function' &&
        typeof window.CSS !== 'undefined' &&
        window.CSS.supports('display', 'grid')
    );
}

const hasPopover =
    typeof window.HTMLElement !== 'undefined' &&
    typeof window.HTMLElement.prototype.showPopover === 'function';

function nextId(part) {
    uid += 1;
    return `fluko-select-${part}-${uid}`;
}

function eligible(select) {
    return (
        !instances.has(select) &&
        !failed.has(select) &&
        !select.multiple &&
        select.size <= 1 &&
        !select.closest('[data-fluko-native], [data-fluko-select]')
    );
}

/**
 * One enhanced select.
 *
 * @param {HTMLSelectElement} select Native select to mirror.
 */
function create(select) {
    const wrap = document.createElement('div');
    const button = document.createElement('div');
    const value = document.createElement('span');
    const list = document.createElement('div');
    const small = select.classList.contains('fluko-field--sm');
    const state = {
        open: false,
        active: -1,
        buffer: '',
        timer: 0,
        frame: 0,
        options: [],
    };

    wrap.className = 'fluko-select' + (small ? ' fluko-select--sm' : '');
    wrap.dataset.flukoSelect = '';

    button.className =
        'fluko-field fluko-select__button' + (small ? ' fluko-field--sm' : '');
    button.setAttribute('role', 'combobox');
    button.setAttribute('aria-haspopup', 'listbox');
    button.setAttribute('aria-expanded', 'false');
    button.id = nextId('button');
    value.className = 'fluko-select__value';
    button.appendChild(value);

    list.className = 'fluko-select__list';
    list.id = nextId('list');
    list.setAttribute('role', 'listbox');
    list.tabIndex = -1;
    if (hasPopover) {
        list.setAttribute('popover', 'manual');
    }
    button.setAttribute('aria-controls', list.id);

    // Labels: the label elements of the select name both parts, an
    // aria-label on the select is copied.
    const labelIds = Array.from(select.labels || []).map((label) => {
        if (!label.id) {
            label.id = nextId('label');
        }
        return label.id;
    });
    if (labelIds.length) {
        button.setAttribute('aria-labelledby', labelIds.join(' '));
        list.setAttribute('aria-labelledby', labelIds.join(' '));
    } else if (select.getAttribute('aria-label')) {
        button.setAttribute('aria-label', select.getAttribute('aria-label'));
        list.setAttribute('aria-label', select.getAttribute('aria-label'));
    }

    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(select);
    wrap.appendChild(button);
    wrap.appendChild(list);
    select.classList.add('fluko-select__native');
    // Out of the tab order and the accessibility tree: the combobox speaks
    // for it, otherwise screen readers would meet every option twice.
    select.tabIndex = -1;
    select.inert = true;
    select.setAttribute('aria-hidden', 'true');

    function enabled(index) {
        const option = state.options[index];
        return option && !option.disabled;
    }

    function step(from, delta) {
        let index = from;
        for (;;) {
            const next = index + delta;
            if (next < 0 || next >= state.options.length) {
                return index;
            }
            index = next;
            if (enabled(index)) {
                return index;
            }
        }
    }

    function edge(last) {
        return last ? step(state.options.length, -1) : step(-1, 1);
    }

    function syncAttributes() {
        const disabled = select.disabled;
        button.tabIndex = disabled ? -1 : 0;
        button.setAttribute('aria-disabled', disabled ? 'true' : 'false');
        wrap.classList.toggle('is-disabled', disabled);
        ['aria-invalid', 'aria-describedby', 'aria-required'].forEach(
            (name) => {
                if (select.hasAttribute(name)) {
                    button.setAttribute(name, select.getAttribute(name));
                } else {
                    button.removeAttribute(name);
                }
            }
        );
        if (select.required) {
            button.setAttribute('aria-required', 'true');
        }
        if (disabled && state.open) {
            close(false);
        }
    }

    function build() {
        list.textContent = '';
        state.options = [];
        let group = null;

        Array.from(select.options).forEach((option, index) => {
            if (option.hidden) {
                return;
            }
            const parent =
                option.parentElement.tagName === 'OPTGROUP'
                    ? option.parentElement
                    : null;
            if (parent !== (group && group.source)) {
                group = null;
                if (parent) {
                    const box = document.createElement('div');
                    const title = document.createElement('div');
                    box.setAttribute('role', 'group');
                    title.className = 'fluko-select__group';
                    title.id = nextId('group');
                    title.textContent = parent.label;
                    box.setAttribute('aria-labelledby', title.id);
                    box.appendChild(title);
                    list.appendChild(box);
                    group = { source: parent, node: box };
                }
            }
            const item = document.createElement('div');
            item.className = 'fluko-select__option';
            item.id = nextId('option');
            item.setAttribute('role', 'option');
            item.dataset.index = String(state.options.length);
            item.textContent = option.label || option.text;
            if (option.disabled || (parent && parent.disabled)) {
                item.setAttribute('aria-disabled', 'true');
            }
            (group ? group.node : list).appendChild(item);
            state.options.push({
                node: item,
                index,
                text: (option.label || option.text).trim().toLocaleLowerCase(),
                disabled: option.disabled || Boolean(parent && parent.disabled),
            });
        });
        render();
    }

    function current() {
        return state.options.findIndex(
            (entry) => entry.index === select.selectedIndex
        );
    }

    function render() {
        const selected = current();
        const option = select.options[select.selectedIndex];
        value.textContent = option ? option.label || option.text : '';
        state.options.forEach((entry, position) => {
            entry.node.setAttribute(
                'aria-selected',
                position === selected ? 'true' : 'false'
            );
        });
    }

    function setActive(index, scroll) {
        if (state.active >= 0 && state.options[state.active]) {
            state.options[state.active].node.classList.remove('is-active');
        }
        state.active = index;
        const entry = state.options[index];
        if (!entry) {
            button.removeAttribute('aria-activedescendant');
            return;
        }
        entry.node.classList.add('is-active');
        button.setAttribute('aria-activedescendant', entry.node.id);
        if (scroll) {
            const top = entry.node.offsetTop;
            const bottom = top + entry.node.offsetHeight;
            if (top < list.scrollTop) {
                list.scrollTop = top;
            } else if (bottom > list.scrollTop + list.clientHeight) {
                list.scrollTop = bottom - list.clientHeight;
            }
        }
    }

    function place() {
        state.frame = 0;
        if (!state.open || !hasPopover) {
            return;
        }
        const rect = button.getBoundingClientRect();
        const viewport = document.documentElement.clientWidth;
        // The list takes the width of its longest option, at least the field
        // and at most the viewport; measure it before placing.
        list.style.minWidth = `${rect.width}px`;
        list.style.maxWidth = `${viewport - EDGE * 2}px`;
        const width = list.offsetWidth;
        const height = list.offsetHeight;
        const below = window.innerHeight - rect.bottom - GAP - EDGE;
        const above = rect.top - GAP - EDGE;
        const up = height > below && above > below;
        let left =
            window.getComputedStyle(wrap).direction === 'rtl'
                ? rect.right - width
                : rect.left;
        left = Math.max(EDGE, Math.min(left, viewport - width - EDGE));
        list.style.left = `${left}px`;
        list.style.top = up
            ? `${Math.max(EDGE, rect.top - GAP - height)}px`
            : `${rect.bottom + GAP}px`;
        wrap.classList.toggle('is-up', up);
    }

    function schedule() {
        if (!state.frame) {
            state.frame = window.requestAnimationFrame(place);
        }
    }

    function outside(event) {
        if (!wrap.contains(event.target)) {
            close(false);
        }
    }

    function open(target) {
        if (state.open || select.disabled || !state.options.length) {
            return;
        }
        state.open = true;
        wrap.classList.add('is-open');
        button.setAttribute('aria-expanded', 'true');
        if (hasPopover) {
            list.showPopover();
            place();
        }
        const selected = current();
        let index = selected >= 0 && enabled(selected) ? selected : edge(false);
        if (target === 'first') {
            index = edge(false);
        } else if (target === 'last') {
            index = edge(true);
        }
        setActive(index, true);
        document.addEventListener('pointerdown', outside, true);
        window.addEventListener('scroll', schedule, true);
        window.addEventListener('resize', schedule);
    }

    function close(focus) {
        if (!state.open) {
            return;
        }
        state.open = false;
        wrap.classList.remove('is-open', 'is-up');
        button.setAttribute('aria-expanded', 'false');
        setActive(-1, false);
        if (hasPopover && list.matches(':popover-open')) {
            list.hidePopover();
        }
        document.removeEventListener('pointerdown', outside, true);
        window.removeEventListener('scroll', schedule, true);
        window.removeEventListener('resize', schedule);
        if (focus) {
            button.focus();
        }
    }

    function choose(index) {
        const entry = state.options[index];
        if (!entry || entry.disabled) {
            return;
        }
        if (select.selectedIndex !== entry.index) {
            select.selectedIndex = entry.index;
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
        render();
    }

    function typeahead(char) {
        window.clearTimeout(state.timer);
        state.timer = window.setTimeout(() => {
            state.buffer = '';
        }, TYPEAHEAD_MS);
        state.buffer += char.toLocaleLowerCase();
        // A repeated single letter cycles through the options that start with it.
        const repeated =
            state.buffer.length > 1 &&
            state.buffer.split('').every((c) => c === state.buffer[0]);
        const needle = repeated ? state.buffer[0] : state.buffer;
        const origin = state.open ? state.active : current();
        const order = state.options
            .map((entry, index) => index)
            .filter((index) => enabled(index));
        const from = order.indexOf(origin);
        const offset = repeated || needle.length === 1 ? 1 : 0;
        for (let i = 0; i < order.length; i += 1) {
            const index =
                order[(from + offset + i + order.length) % order.length];
            if (state.options[index].text.startsWith(needle)) {
                return index;
            }
        }
        return -1;
    }

    button.addEventListener('keydown', (event) => {
        if (select.disabled) {
            return;
        }
        const { key, altKey } = event;
        if (!state.open) {
            if (
                key === 'ArrowDown' ||
                key === 'ArrowUp' ||
                key === 'Enter' ||
                key === ' '
            ) {
                event.preventDefault();
                open();
            } else if (key === 'Home' || key === 'End') {
                event.preventDefault();
                open(key === 'Home' ? 'first' : 'last');
            } else if (
                key.length === 1 &&
                !event.ctrlKey &&
                !event.metaKey &&
                !altKey
            ) {
                const index = typeahead(key);
                if (index >= 0) {
                    event.preventDefault();
                    open();
                    setActive(index, true);
                }
            }
            return;
        }
        switch (key) {
            case 'ArrowDown':
                event.preventDefault();
                setActive(step(state.active, 1), true);
                break;
            case 'ArrowUp':
                event.preventDefault();
                if (altKey) {
                    choose(state.active);
                    close(true);
                } else {
                    setActive(step(state.active, -1), true);
                }
                break;
            case 'Home':
            case 'End':
                event.preventDefault();
                setActive(edge(key === 'End'), true);
                break;
            case 'PageDown':
            case 'PageUp': {
                event.preventDefault();
                let index = state.active;
                for (let i = 0; i < PAGE_STEP; i += 1) {
                    index = step(index, key === 'PageDown' ? 1 : -1);
                }
                setActive(index, true);
                break;
            }
            case 'Enter':
                event.preventDefault();
                choose(state.active);
                close(true);
                break;
            case ' ':
                event.preventDefault();
                if (state.buffer) {
                    const index = typeahead(' ');
                    if (index >= 0) {
                        setActive(index, true);
                    }
                } else {
                    choose(state.active);
                    close(true);
                }
                break;
            case 'Escape':
                event.preventDefault();
                event.stopPropagation();
                close(true);
                break;
            case 'Tab':
                choose(state.active);
                close(false);
                break;
            default:
                if (
                    key.length === 1 &&
                    !event.ctrlKey &&
                    !event.metaKey &&
                    !altKey
                ) {
                    const index = typeahead(key);
                    if (index >= 0) {
                        event.preventDefault();
                        setActive(index, true);
                    }
                }
        }
    });

    button.addEventListener('click', () => {
        if (state.open) {
            close(true);
        } else {
            open();
            button.focus();
        }
    });

    button.addEventListener('blur', (event) => {
        if (!wrap.contains(event.relatedTarget)) {
            close(false);
        }
    });

    // Keeps focus on the combobox while the pointer works in the list.
    // mousedown, not pointerdown: WebKit drops the click of a tap whose
    // pointerdown was cancelled.
    list.addEventListener('mousedown', (event) => event.preventDefault());
    list.addEventListener('click', (event) => {
        const item = event.target.closest('.fluko-select__option');
        if (item && item.getAttribute('aria-disabled') !== 'true') {
            choose(Number(item.dataset.index));
            close(true);
        }
    });
    list.addEventListener('pointermove', (event) => {
        const item = event.target.closest('.fluko-select__option');
        if (item && item.getAttribute('aria-disabled') !== 'true') {
            setActive(Number(item.dataset.index), false);
        }
    });

    // A label points at the hidden select; the click goes to the combobox.
    Array.from(select.labels || []).forEach((label) => {
        label.addEventListener('click', (event) => {
            event.preventDefault();
            if (!select.disabled) {
                button.focus();
            }
        });
    });

    select.addEventListener('change', render);
    select.addEventListener('focus', () => button.focus());
    select.addEventListener('invalid', () => {
        button.setAttribute('aria-invalid', 'true');
        button.focus();
    });
    if (select.form) {
        select.form.addEventListener('reset', () => window.setTimeout(render));
    }

    // Direct writes from other scripts redraw the combobox.
    ['value', 'selectedIndex'].forEach((prop) => {
        const native = Object.getOwnPropertyDescriptor(
            window.HTMLSelectElement.prototype,
            prop
        );
        if (!native || !native.set) {
            return;
        }
        Object.defineProperty(select, prop, {
            configurable: true,
            get() {
                return native.get.call(this);
            },
            set(next) {
                native.set.call(this, next);
                render();
            },
        });
    });

    const observer = new window.MutationObserver((records) => {
        const options = records.some(
            (record) => record.target !== select || record.type === 'childList'
        );
        syncAttributes();
        if (options) {
            build();
        } else {
            render();
        }
    });
    observer.observe(select, {
        childList: true,
        subtree: true,
        characterData: true,
        attributes: true,
        attributeFilter: [
            'disabled',
            'label',
            'hidden',
            'selected',
            'aria-invalid',
            'aria-describedby',
            'required',
        ],
    });

    syncAttributes();
    build();
    wrap.classList.add('is-ready');

    return {
        refresh() {
            syncAttributes();
            build();
        },
        destroy() {
            close(false);
            observer.disconnect();
            delete select.value;
            delete select.selectedIndex;
            select.classList.remove('fluko-select__native');
            select.removeAttribute('tabindex');
            select.removeAttribute('aria-hidden');
            select.inert = false;
            wrap.parentNode.insertBefore(select, wrap);
            wrap.remove();
            instances.delete(select);
        },
    };
}

function enhance(select) {
    try {
        instances.set(select, create(select));
    } catch (error) {
        // Put the native select back untouched and keep the page working.
        const wrap = select.closest('[data-fluko-select]');
        if (wrap && wrap.parentNode) {
            select.classList.remove('fluko-select__native');
            select.removeAttribute('tabindex');
            select.removeAttribute('aria-hidden');
            select.inert = false;
            wrap.parentNode.insertBefore(select, wrap);
            wrap.remove();
        }
        instances.delete(select);
        failed.add(select);
        // eslint-disable-next-line no-console
        console.warn('Fluko admin UI: native select kept.', error);
    }
}

function scan(root) {
    (root || document).querySelectorAll(SELECTOR).forEach((select) => {
        if (eligible(select)) {
            enhance(select);
        }
    });
}

// Room for the sticky save bar when a focused field scrolls into view: the
// stylesheet reads the variable as scroll-padding-bottom of the page.
function saveBarSpace() {
    const bar = document.querySelector('.fluko-admin .fluko-admin__savebar');

    if (!bar || !('ResizeObserver' in window)) {
        return;
    }

    const root = document.documentElement;
    const update = () => {
        const offset = parseFloat(window.getComputedStyle(bar).bottom) || 0;
        root.style.setProperty(
            '--fluko-savebar-space',
            `${Math.ceil(bar.offsetHeight + offset * 2)}px`
        );
    };

    new window.ResizeObserver(update).observe(bar);
}

// A scroll box marked data-fluko-fit in the side column ends level with the
// main column, so a long list does not make the page taller than its main
// content. The stylesheet height stays when the columns fold into one or
// without ResizeObserver; the box never gets shorter than the floor.
const FIT_FLOOR = 160;

function fitScrollBoxes() {
    if (!('ResizeObserver' in window)) {
        return;
    }

    document
        .querySelectorAll('.fluko-admin__columns [data-fluko-fit]')
        .forEach((box) => {
            const columns = box.closest('.fluko-admin__columns');
            const side = Array.from(columns.children).find((child) =>
                child.contains(box)
            );
            const main = Array.from(columns.children).find(
                (child) => child !== side
            );

            if (!side || !main) {
                return;
            }

            let frame = 0;
            const update = () => {
                frame = 0;
                box.style.maxHeight = '';

                // One column: the boxes stack, there is nothing to line up with.
                if (side.offsetTop !== main.offsetTop) {
                    return;
                }

                const room =
                    main.offsetHeight - (side.offsetHeight - box.offsetHeight);

                box.style.maxHeight = `${Math.floor(Math.max(room, FIT_FLOOR))}px`;
            };
            const schedule = () => {
                if (!frame) {
                    frame = window.requestAnimationFrame(update);
                }
            };

            new window.ResizeObserver(schedule).observe(main);
            window.addEventListener('resize', schedule);
            update();
        });
}

// Ordered lists. Up and down buttons move an item, focus stays on the
// moved item, the first and last buttons that lead nowhere are disabled and
// a live region names the new position. The list fires change, so save bars
// see the new order; the order itself is the DOM order of the items.
function orderButtons(list) {
    const items = Array.from(
        list.querySelectorAll(':scope > .fluko-order__item')
    );
    items.forEach((item, index) => {
        const up = item.querySelector('[data-fluko-move="up"]');
        const down = item.querySelector('[data-fluko-move="down"]');
        if (up) {
            up.disabled = index === 0;
        }
        if (down) {
            down.disabled = index === items.length - 1;
        }
    });
    return items;
}

function orderLists() {
    document
        .querySelectorAll('.fluko-admin [data-fluko-order]')
        .forEach(orderButtons);
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-fluko-move]');
        const item = button && button.closest('.fluko-order__item');
        const list = item && item.parentElement;
        if (!list || !list.matches('.fluko-admin [data-fluko-order]')) {
            return;
        }
        const up = button.dataset.flukoMove === 'up';
        const sibling = up
            ? item.previousElementSibling
            : item.nextElementSibling;
        if (!sibling) {
            return;
        }
        list.insertBefore(item, up ? sibling : sibling.nextElementSibling);
        const items = orderButtons(list);
        const target = button.disabled
            ? item.querySelector(`[data-fluko-move="${up ? 'down' : 'up'}"]`)
            : button;
        if (target) {
            target.focus();
        }
        const status = list.parentElement.querySelector(
            '[data-fluko-order-status]'
        );
        if (status && list.dataset.flukoMoved) {
            status.textContent = list.dataset.flukoMoved
                .replace('%1$s', item.dataset.flukoOrderLabel || '')
                .replace('%2$d', String(items.indexOf(item) + 1))
                .replace('%3$d', String(items.length));
        }
        list.dispatchEvent(new window.Event('change', { bubbles: true }));
    });
}

function dialogs() {
    const openers = new WeakMap();
    // Where the press began: a text selection dragged out of a field ends
    // with a click on the dialog itself, which must not close it.
    let pressed = null;

    document.addEventListener('pointerdown', (event) => {
        pressed = event.target;
    });

    document.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-fluko-dialog-open]');

        if (opener) {
            const dialog = document.getElementById(
                opener.dataset.flukoDialogOpen
            );

            if (dialog && typeof dialog.showModal === 'function') {
                event.preventDefault();
                openers.set(dialog, opener);
                if (!dialog.open) {
                    dialog.showModal();
                }
            }

            return;
        }

        const dialog = event.target.closest('dialog.fluko-dialog');

        if (!dialog) {
            return;
        }

        // A click on the backdrop lands on the dialog element itself.
        if (
            (event.target === dialog && pressed === dialog) ||
            event.target.closest('[data-fluko-dialog-close]')
        ) {
            dialog.close();
        }
    });

    document.addEventListener(
        'close',
        (event) => {
            const dialog = event.target;

            if (!(dialog instanceof window.HTMLElement)) {
                return;
            }

            const opener = openers.get(dialog);

            if (opener && opener.isConnected) {
                opener.focus();
            }

            openers.delete(dialog);
        },
        true
    );
}

// Hints of fluko-tip show on keyboard focus. Focus that a script gives back
// after a mouse action, for example when a dialog closed by a click returns
// it to its button, counts as keyboard focus in browsers, and the hint would
// hang there. Such focus marks the element quiet until it loses focus.
function tips() {
    let pointer = false;

    document.addEventListener(
        'pointerdown',
        () => {
            pointer = true;
        },
        true
    );
    document.addEventListener(
        'keydown',
        () => {
            pointer = false;
        },
        true
    );
    document.addEventListener('focusin', (event) => {
        const tip = event.target.closest?.('.fluko-tip');

        if (tip && pointer) {
            tip.setAttribute('data-fluko-tip-quiet', '');
        }
    });
    document.addEventListener('focusout', (event) => {
        event.target.removeAttribute?.('data-fluko-tip-quiet');
    });
}

function start() {
    scan(document);
    dialogs();
    tips();
    orderLists();
    saveBarSpace();
    fitScrollBoxes();
    // Screens that add fields later, for example after an AJAX refresh.
    let pending = 0;
    new window.MutationObserver(() => {
        if (!pending) {
            pending = window.requestAnimationFrame(() => {
                pending = 0;
                scan(document);
            });
        }
    }).observe(document.body, { childList: true, subtree: true });
}

// Each Fluko plugin ships this file; only the newest copy runs.
const loaded = window.flukoAdminUi;
if (
    supported() &&
    !(
        loaded &&
        String(loaded.version).localeCompare(VERSION, undefined, {
            numeric: true,
        }) >= 0
    )
) {
    window.flukoAdminUi = {
        version: VERSION,
        enhance: scan,
        refresh(select) {
            const instance = instances.get(select);
            if (instance) {
                instance.refresh();
            }
        },
        restore(select) {
            const instance = instances.get(select);
            if (instance) {
                instance.destroy();
            }
        },
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
}
