/**
 * Slideshow block (resources/views/blocks/slideshow.blade.php, styles in resources/css/site/slideshow.css).
 *
 * Shows the controls the view keeps hidden for visitors without JavaScript, and runs the carousel:
 * - the arrows, the bars (one per slide) and the left and right arrow keys change slide; so does a swipe;
 * - with "Passar sozinho" (data-autoplay) it moves on when the progress bar of the current slide ends, unless the
 *   visitor prefers reduced motion (then it starts paused). It waits while the mouse is over it or a control has
 *   keyboard focus, and the pause button stops it until pressed again;
 * - only the video of the slide on screen plays, and none plays while paused or with reduced motion (the
 *   cover image shows instead).
 * The page editor replaces the blocks while you edit, so a MutationObserver starts every slideshow that appears
 * and stops the ones that leave (their listeners go with their elements).
 */
const SWIPE_DISTANCE = 40;

const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
const running = new Map();

function setUp(section) {
    const slides = [...section.querySelectorAll('[data-slide]')];
    const controls = section.querySelector('[data-slideshow-controls]');
    if (slides.length === 0 || !controls) {
        return null;
    }

    const track = section.querySelector('[data-slideshow-track]');
    const dots = [...section.querySelectorAll('[data-slide-dot]')];
    const toggle = section.querySelector('[data-slideshow-toggle]');
    const counters = [...section.querySelectorAll('[data-slideshow-counter]')];
    const autoplay = section.hasAttribute('data-autoplay') && slides.length > 1;
    const total = slides.length;
    const padded = (number) => String(number).padStart(2, '0');

    let current = Math.max(0, slides.findIndex((slide) => slide.hasAttribute('data-current')));
    // Paused by the visitor (the pause button), or from the start when they prefer reduced motion.
    let paused = reducedMotion.matches;
    let hovered = false;
    let focused = false;

    controls.hidden = false;

    function playVideos() {
        slides.forEach((slide, index) => {
            const video = slide.querySelector('[data-slide-video]');
            if (!video) {
                return;
            }
            if (index === current && !paused) {
                video.play().catch(() => {});
            } else {
                video.pause();
            }
        });
    }

    function render() {
        const rotating = autoplay && !paused;
        section.toggleAttribute('data-rotating', rotating);
        section.toggleAttribute('data-held', hovered || focused);
        // A screen reader announces a slide the visitor chose, never one that changed on its own.
        track.setAttribute('aria-live', rotating ? 'off' : 'polite');

        slides.forEach((slide, index) => slide.toggleAttribute('data-current', index === current));
        dots.forEach((dot, index) => dot.setAttribute('aria-current', String(index === current)));
        counters.forEach((counter) => {
            counter.textContent = counter.dataset.slideshowCounter === 'long'
                ? `${padded(current + 1)} / ${padded(total)}`
                : `${current + 1}/${total}`;
        });

        if (toggle) {
            const label = paused ? toggle.dataset.labelPlay : toggle.dataset.labelPause;
            toggle.setAttribute('aria-label', label);
            toggle.toggleAttribute('data-paused', paused);
        }
        playVideos();
    }

    function go(index) {
        current = (index + total) % total;
        render();
    }

    const listeners = new AbortController();
    const on = (target, type, handler) => target.addEventListener(type, handler, { signal: listeners.signal });

    section.querySelector('[data-slideshow-prev]')?.addEventListener('click', () => go(current - 1));
    section.querySelector('[data-slideshow-next]')?.addEventListener('click', () => go(current + 1));
    dots.forEach((dot, index) => dot.addEventListener('click', () => go(index)));
    toggle?.addEventListener('click', () => {
        paused = !paused;
        render();
    });

    // The progress bar of the current slide is the timer (it waits on its own while data-held is set).
    section.addEventListener('animationend', (event) => {
        if (event.animationName === 'slideshow-progress' && autoplay && !paused) {
            go(current + 1);
        }
    });

    section.addEventListener('pointerenter', (event) => {
        if (event.pointerType === 'mouse') {
            hovered = true;
            render();
        }
    });
    section.addEventListener('pointerleave', (event) => {
        if (event.pointerType === 'mouse') {
            hovered = false;
            render();
        }
    });
    // Only keyboard focus holds it: a click or a tap on a bar must not leave it waiting for good.
    section.addEventListener('focusin', (event) => {
        focused = event.target.matches(':focus-visible');
        render();
    });
    section.addEventListener('focusout', (event) => {
        if (!section.contains(event.relatedTarget)) {
            focused = false;
            render();
        }
    });

    section.addEventListener('keydown', (event) => {
        if (total < 2 || event.target.closest('a, input, textarea, select')) {
            return;
        }
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            go(current + (event.key === 'ArrowRight' ? 1 : -1));
        }
    });

    // Swipe with a finger or a pen; vertical moves still scroll the page (touch-action: pan-y on the track).
    let start = null;
    track.addEventListener('pointerdown', (event) => {
        if (event.pointerType !== 'mouse' && total > 1) {
            start = { x: event.clientX, y: event.clientY };
        }
    });
    track.addEventListener('pointercancel', () => (start = null));
    track.addEventListener('pointerup', (event) => {
        if (!start) {
            return;
        }
        const dx = event.clientX - start.x;
        const dy = event.clientY - start.y;
        start = null;
        if (Math.abs(dx) > SWIPE_DISTANCE && Math.abs(dx) > Math.abs(dy)) {
            go(current + (dx < 0 ? 1 : -1));
        }
    });

    // A visitor who switches reduced motion on while the page is open gets a still slideshow.
    on(reducedMotion, 'change', () => {
        if (reducedMotion.matches) {
            paused = true;
            render();
        }
    });

    render();

    return () => {
        listeners.abort();
        slides.forEach((slide) => slide.querySelector('[data-slide-video]')?.pause());
    };
}

function startAll() {
    document.querySelectorAll('[data-slideshow]').forEach((section) => {
        if (!running.has(section)) {
            running.set(section, setUp(section));
        }
    });
}

function stopRemoved() {
    running.forEach((stop, section) => {
        if (!section.isConnected) {
            stop?.();
            running.delete(section);
        }
    });
}

export function setUpSlideshows() {
    startAll();

    const blocks = document.querySelector('[data-cms-blocks]');
    if (blocks) {
        new MutationObserver(() => {
            stopRemoved();
            startAll();
        }).observe(blocks, { childList: true, subtree: true });
    }
}
