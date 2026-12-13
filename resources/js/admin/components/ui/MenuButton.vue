<template>
    <span class="inline-flex">
        <button
            ref="trigger"
            type="button"
            class="btn btn-ghost btn-icon text-muted"
            :class="buttonClass"
            :title="label"
            :aria-label="label"
            aria-haspopup="menu"
            :aria-expanded="open"
            :popovertarget="id"
        >
            <Icon name="dots" :size="iconSize" />
        </button>
        <div
            :id="id"
            ref="menu"
            popover
            role="menu"
            :aria-label="label"
            class="fixed m-0 min-w-52 rounded-ui border border-line bg-surface p-1 text-ink shadow-pop"
            :style="position"
            @beforetoggle="onBeforeToggle"
            @toggle="onToggle"
            @keydown="onKeydown"
        >
            <template v-for="(item, index) in items" :key="index">
                <div v-if="item.separator" role="separator" class="mx-1 my-1 h-px bg-line"></div>
                <button
                    v-else
                    type="button"
                    role="menuitem"
                    class="flex h-8 w-full items-center gap-2.5 rounded-[4px] px-2 text-left text-[13px] whitespace-nowrap outline-none hover:bg-hover focus-visible:bg-hover disabled:cursor-not-allowed disabled:opacity-45"
                    :class="item.danger ? 'text-danger' : ''"
                    :disabled="item.disabled"
                    @click="choose(item)"
                >
                    <Icon v-if="item.icon" :name="item.icon" :size="14" :class="item.danger ? '' : 'text-muted'" />
                    {{ item.label }}
                </button>
            </template>
        </div>
    </span>
</template>

<script setup>
import { nextTick, onBeforeUnmount, ref, useId } from 'vue';
import Icon from './Icon.vue';

/**
 * A "⋯" button that opens a short list of actions. The list is a native
 * popover, so it sits above everything (tables that scroll sideways do not
 * cut it), closes with Esc or a click outside, and gives focus back to the
 * button.
 *
 * items: [{ label, icon?, danger?, disabled?, onSelect }] or { separator: true }.
 */
defineProps({
    label: { type: String, required: true },
    items: { type: Array, required: true },
    buttonClass: { type: [String, Array, Object], default: '' },
    iconSize: { type: Number, default: 16 },
});

const id = `menu-${useId()}`;
const trigger = ref(null);
const menu = ref(null);
const open = ref(false);
const position = ref({});

const GAP = 4;
const MARGIN = 8;

/** Right-aligned under the button; moved above it when there is no room below. */
function onBeforeToggle(event) {
    if (event.newState !== 'open') {
        return;
    }
    const button = trigger.value.getBoundingClientRect();
    // clientWidth leaves out the page's scrollbar, so the list lines up with the button's right edge.
    position.value = { top: `${button.bottom + GAP}px`, right: `${document.documentElement.clientWidth - button.right}px`, bottom: 'auto', left: 'auto' };
}

/* The list is placed once, when it opens: scrolling or resizing closes it rather than leave it behind. */
function hide() {
    menu.value?.hidePopover();
}

function watchViewport(on) {
    const method = on ? 'addEventListener' : 'removeEventListener';
    window[method]('scroll', hide, { capture: true, passive: true });
    window[method]('resize', hide);
}

async function onToggle(event) {
    open.value = event.newState === 'open';
    watchViewport(open.value);
    if (!open.value) {
        return;
    }
    await nextTick();
    const box = menu.value.getBoundingClientRect();
    if (box.bottom > window.innerHeight - MARGIN) {
        const button = trigger.value.getBoundingClientRect();
        position.value = { ...position.value, top: `${Math.max(MARGIN, button.top - GAP - box.height)}px` };
    }
    menuItems()[0]?.focus({ preventScroll: true });
}

function menuItems() {
    return [...(menu.value?.querySelectorAll('[role=menuitem]:not(:disabled)') ?? [])];
}

function onKeydown(event) {
    const items = menuItems();
    const index = items.indexOf(document.activeElement);
    const next = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: items.length - 1 }[event.key];
    if (next === undefined || !items.length) {
        return;
    }
    event.preventDefault();
    items[(next + items.length) % items.length].focus();
}

function choose(item) {
    hide();
    trigger.value.focus();
    item.onSelect?.();
}

onBeforeUnmount(() => watchViewport(false));
</script>
