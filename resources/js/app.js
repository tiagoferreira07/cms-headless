/**
 * Main menu of the client's site (resources/views/site/default.blade.php and _menu-item.blade.php).
 *
 * Below 1024 px the "Menu" button opens and closes the panel with the links, and each top item with
 * sub-items opens them as an accordion. From 1024 px the sub-menus drop down: they open with the mouse
 * (hover), with a click or tap on the item's button, and with the keyboard (Enter or Space on the button).
 * Esc closes what is open and puts the focus back on its button; choosing a link closes everything.
 * The CSS that shows and hides the panel and the sub-menus is in resources/css/app.css.
 */
const LARGE_SCREEN = '(min-width: 64rem)';
const HOVER_CLOSE_DELAY = 200;

function setUpMenu(header) {
    const toggle = header.querySelector('[data-nav-toggle]');
    const nav = header.querySelector('[data-site-nav]');
    if (!toggle || !nav) {
        return;
    }

    const toggleLabel = toggle.querySelector('[data-nav-toggle-label]');
    const items = [...nav.querySelectorAll('[data-nav-item]')];
    const largeScreen = window.matchMedia(LARGE_SCREEN);
    const closeTimers = new Map();

    const buttonOf = (item) => item.querySelector('[data-submenu-toggle]');
    const isOpen = (item) => item.hasAttribute('data-open');

    function setPanel(open) {
        nav.toggleAttribute('data-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggleLabel.textContent = open ? 'Fechar' : 'Menu';
    }

    /** openedBy: "hover" (mouse over the item) or "click" (button, keyboard or touch). */
    function setSubmenu(item, open, openedBy = 'click') {
        clearTimeout(closeTimers.get(item));
        if (open && largeScreen.matches) {
            items.filter((other) => other !== item).forEach((other) => setSubmenu(other, false));
        }
        item.toggleAttribute('data-open', open);
        if (open) {
            item.dataset.openedBy = openedBy;
        } else {
            delete item.dataset.openedBy;
        }
        buttonOf(item).setAttribute('aria-expanded', String(open));
    }

    function closeAll() {
        items.forEach((item) => setSubmenu(item, false));
        setPanel(false);
    }

    toggle.addEventListener('click', () => setPanel(!nav.hasAttribute('data-open')));

    items.forEach((item) => {
        buttonOf(item).addEventListener('click', () => {
            // A click on a sub-menu the mouse already opened keeps it open (and pinned) instead of closing it.
            if (isOpen(item) && item.dataset.openedBy === 'hover') {
                item.dataset.openedBy = 'click';
                return;
            }
            setSubmenu(item, !isOpen(item));
        });

        item.addEventListener('pointerenter', (event) => {
            if (event.pointerType !== 'mouse' || !largeScreen.matches) {
                return;
            }
            clearTimeout(closeTimers.get(item));
            if (!isOpen(item)) {
                setSubmenu(item, true, 'hover');
            }
        });

        item.addEventListener('pointerleave', (event) => {
            if (event.pointerType !== 'mouse' || !largeScreen.matches || item.dataset.openedBy !== 'hover') {
                return;
            }
            closeTimers.set(item, setTimeout(() => setSubmenu(item, false), HOVER_CLOSE_DELAY));
        });

        // On a large screen a sub-menu closes once the focus has left it (Tab past its last link).
        item.addEventListener('focusout', (event) => {
            if (largeScreen.matches && isOpen(item) && !item.contains(event.relatedTarget)) {
                setSubmenu(item, false);
            }
        });
    });

    nav.addEventListener('click', (event) => {
        if (event.target.closest('a')) {
            closeAll();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }
        const openItem = items.find(isOpen);
        if (largeScreen.matches && openItem) {
            const focusWasInside = openItem.contains(document.activeElement);
            setSubmenu(openItem, false);
            if (focusWasInside) {
                buttonOf(openItem).focus();
            }
        } else if (nav.hasAttribute('data-open')) {
            const focusWasInside = header.contains(document.activeElement);
            closeAll();
            if (focusWasInside) {
                toggle.focus();
            }
        }
    });

    document.addEventListener('click', (event) => {
        if (!header.contains(event.target)) {
            closeAll();
        }
    });

    // Crossing 1024 px (rotating a tablet, resizing a window) starts again with everything closed.
    largeScreen.addEventListener('change', closeAll);
}

document.querySelectorAll('[data-site-header]').forEach(setUpMenu);
