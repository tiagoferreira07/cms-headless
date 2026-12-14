/**
 * Header of the client's site (resources/views/site/_header.blade.php, _menu-item.blade.php, styles in
 * resources/css/site/header.css).
 *
 * - Writes the real heights of the header and of the announcement bar on <html> (--header-h, --announcement-h):
 *   the slideshow that opens a page uses them to sit behind the header and to fill the screen.
 * - Sets data-scrolled on the header once the page has moved, so a transparent sticky header turns solid.
 * - The main menu (#menu-principal) opens in one of two ways, from data-nav-mode on the header:
 *   "bar" (layouts clássico, centrado, flutuante): below 1024 px the menu button opens a panel under the bar and
 *   sub-menus open as an accordion; from 1024 px the links sit in a row and sub-menus drop down, with the mouse
 *   (hover), a click or tap on the item's button, or the keyboard (Enter or Space on the button).
 *   "overlay" (layout ecrã inteiro): the "Menu" button opens a dark screen over the page at every width. While it
 *   is open the rest of the page is inert, Tab stays inside the header, and the page behind does not scroll.
 * Esc closes what is open and puts the focus back on its button; choosing a link closes everything.
 */
const LARGE_SCREEN = '(min-width: 64rem)';
const HOVER_CLOSE_DELAY = 200;
const SCROLLED_AFTER = 8;
const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])';

const root = document.documentElement;

function trackHeights(header) {
    const announcement = document.querySelector('[data-site-announcement]');
    const write = () => {
        root.style.setProperty('--header-h', `${header.offsetHeight}px`);
        root.style.setProperty('--announcement-h', `${announcement ? announcement.offsetHeight : 0}px`);
    };

    write();
    const observer = new ResizeObserver(write);
    observer.observe(header);
    if (announcement) {
        observer.observe(announcement);
    }
}

function trackScroll(header) {
    let queued = false;
    const update = () => {
        queued = false;
        header.toggleAttribute('data-scrolled', window.scrollY > SCROLLED_AFTER);
    };

    update();
    window.addEventListener(
        'scroll',
        () => {
            if (!queued) {
                queued = true;
                requestAnimationFrame(update);
            }
        },
        { passive: true },
    );
}

function setUpMenu(header) {
    const toggle = header.querySelector('[data-nav-toggle]');
    const nav = header.querySelector('[data-site-nav]');
    if (!toggle || !nav) {
        return;
    }

    const isOverlay = header.dataset.navMode === 'overlay';
    const bar = header.querySelector('.site-header-bar');
    const toggleLabel = toggle.querySelector('[data-nav-toggle-label]');
    const items = [...nav.querySelectorAll('[data-nav-item]')];
    const largeScreen = window.matchMedia(LARGE_SCREEN);
    const closeTimers = new Map();
    let inertElements = [];

    const buttonOf = (item) => item.querySelector('[data-submenu-toggle]');
    const isOpen = (item) => item.hasAttribute('data-open');
    const isPanelOpen = () => nav.hasAttribute('data-open');
    // Sub-menus drop down (one at a time, also with the mouse) only in the bar, from 1024 px.
    const dropsDown = () => !isOverlay && largeScreen.matches;

    /** The overlay covers the page: everything outside the header becomes inert, and the page stops scrolling. */
    function setPageInert(inert) {
        if (inert) {
            root.style.setProperty('--menu-top', `${bar.getBoundingClientRect().bottom}px`);
            inertElements = [...document.body.children].filter((element) => element !== header && !element.inert);
            inertElements.forEach((element) => (element.inert = true));
        } else {
            inertElements.forEach((element) => (element.inert = false));
            inertElements = [];
        }
        root.toggleAttribute('data-menu-locked', inert);
    }

    function setPanel(open) {
        if (open === isPanelOpen()) {
            return;
        }
        nav.toggleAttribute('data-open', open);
        header.toggleAttribute('data-menu-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggleLabel.textContent = open ? 'Fechar' : 'Menu';
        if (isOverlay) {
            setPageInert(open);
        }
    }

    /** openedBy: "hover" (mouse over the item) or "click" (button, keyboard or touch). */
    function setSubmenu(item, open, openedBy = 'click') {
        clearTimeout(closeTimers.get(item));
        if (open && dropsDown()) {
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

    toggle.addEventListener('click', () => setPanel(!isPanelOpen()));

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
            if (event.pointerType !== 'mouse' || !dropsDown()) {
                return;
            }
            clearTimeout(closeTimers.get(item));
            if (!isOpen(item)) {
                setSubmenu(item, true, 'hover');
            }
        });

        item.addEventListener('pointerleave', (event) => {
            if (event.pointerType !== 'mouse' || !dropsDown() || item.dataset.openedBy !== 'hover') {
                return;
            }
            closeTimers.set(item, setTimeout(() => setSubmenu(item, false), HOVER_CLOSE_DELAY));
        });

        // A drop-down closes once the focus has left it (Tab past its last link).
        item.addEventListener('focusout', (event) => {
            if (dropsDown() && isOpen(item) && !item.contains(event.relatedTarget)) {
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
        if (event.key === 'Tab' && isOverlay && isPanelOpen()) {
            // Keep the focus inside the header (the bar and the menu) while the overlay is open.
            const focusable = [...header.querySelectorAll(FOCUSABLE)].filter((element) => element.getClientRects().length > 0);
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && (document.activeElement === first || !header.contains(document.activeElement))) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && (document.activeElement === last || !header.contains(document.activeElement))) {
                event.preventDefault();
                first.focus();
            }
            return;
        }
        if (event.key !== 'Escape') {
            return;
        }
        const openItem = items.find(isOpen);
        if (dropsDown() && openItem) {
            const focusWasInside = openItem.contains(document.activeElement);
            setSubmenu(openItem, false);
            if (focusWasInside) {
                buttonOf(openItem).focus();
            }
        } else if (isPanelOpen()) {
            const focusWasInside = header.contains(document.activeElement) || isOverlay;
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

export function setUpHeaders() {
    document.querySelectorAll('[data-site-header]').forEach((header) => {
        trackHeights(header);
        trackScroll(header);
        setUpMenu(header);
    });
}
