import { computed, reactive } from 'vue';

const HISTORY_LIMIT = 100;
const COALESCE_MS = 700;

/** A short random id for a new block, the one the preview uses in data-block-id. */
export function newBlockId() {
    return Math.random().toString(36).slice(2, 10);
}

/** Empty data for a block, with one item in each repeater so the preview shows something. */
export function emptyData(definition) {
    const data = {};
    for (const field of definition?.fields ?? []) {
        if (field.type === 'repeater') {
            data[field.handle] = [emptyData({ fields: field.options?.fields ?? [] })];
        } else if (field.type === 'boolean') {
            data[field.handle] = false;
        } else {
            data[field.handle] = null;
        }
    }
    return data;
}

const clone = (value) => JSON.parse(JSON.stringify(value));

/**
 * The page being edited, with undo and redo.
 *
 * Every change goes through `change()`, which keeps a snapshot of the page
 * before it. Typing in the same field within 700 ms counts as one change, so
 * undo goes back a word or sentence, not a letter. While `readonly()` is true
 * (a viewer), nothing changes the page.
 */
export function createEditor({ readonly = () => false } = {}) {
    const state = reactive({
        page: null,
        savedJson: '',
        selectedId: null,
        past: [],
        future: [],
    });

    let lastKey = null;
    let lastAt = 0;

    const selected = computed(() => state.page?.blocks.find((b) => b.id === state.selectedId) ?? null);
    const dirty = computed(() => state.page !== null && JSON.stringify(snapshot()) !== state.savedJson);

    function snapshot() {
        const { title, slug, parent_id, blocks, seo } = state.page;
        return { title, slug, parent_id, blocks, seo };
    }

    function load(page) {
        state.page = clone(page);
        state.page.blocks ??= [];
        state.page.seo ??= {};
        state.savedJson = JSON.stringify(snapshot());
        state.past = [];
        state.future = [];
        state.selectedId = null;
    }

    function markSaved() {
        state.savedJson = JSON.stringify(snapshot());
    }

    /** Runs `mutate` on the page, recording the previous state for undo. */
    function change(mutate, key = null) {
        if (readonly()) {
            return false;
        }
        const now = Date.now();
        const coalesce = key !== null && key === lastKey && now - lastAt < COALESCE_MS;
        if (!coalesce) {
            state.past.push(clone(snapshot()));
            if (state.past.length > HISTORY_LIMIT) {
                state.past.shift();
            }
        }
        state.future = [];
        lastKey = key;
        lastAt = now;
        mutate(state.page);
        return true;
    }

    function restore(from, to) {
        if (!from.length) {
            return;
        }
        to.push(clone(snapshot()));
        Object.assign(state.page, from.pop());
        lastKey = null;
        if (state.selectedId && !state.page.blocks.some((b) => b.id === state.selectedId)) {
            state.selectedId = null;
        }
    }

    const undo = () => restore(state.past, state.future);
    const redo = () => restore(state.future, state.past);

    function indexOf(id) {
        return state.page.blocks.findIndex((b) => b.id === id);
    }

    function addBlock(definition, at = null) {
        const block = { id: newBlockId(), type: definition.type, data: { ...emptyData(definition), ...clone(definition.example ?? {}) } };
        if (change((page) => page.blocks.splice(at ?? page.blocks.length, 0, block))) {
            state.selectedId = block.id;
        }
        return block;
    }

    function setField(id, handle, value) {
        change((page) => {
            const block = page.blocks.find((b) => b.id === id);
            block.data = { ...block.data, [handle]: value };
        }, `${id}.${handle}`);
    }

    function moveBlock(id, toIndex) {
        const from = indexOf(id);
        if (from < 0 || toIndex < 0 || toIndex >= state.page.blocks.length || from === toIndex) {
            return;
        }
        change((page) => {
            const [block] = page.blocks.splice(from, 1);
            page.blocks.splice(toIndex, 0, block);
        });
    }

    function duplicateBlock(id) {
        const from = indexOf(id);
        const copy = { ...clone(state.page.blocks[from]), id: newBlockId() };
        if (change((page) => page.blocks.splice(from + 1, 0, copy))) {
            state.selectedId = copy.id;
        }
    }

    function removeBlock(id) {
        const from = indexOf(id);
        if (!change((page) => page.blocks.splice(from, 1))) {
            return;
        }
        if (state.selectedId === id) {
            state.selectedId = state.page.blocks[Math.min(from, state.page.blocks.length - 1)]?.id ?? null;
        }
    }

    function toggleHidden(id) {
        change((page) => {
            const block = page.blocks.find((b) => b.id === id);
            block.hidden = !block.hidden;
        });
    }

    function setPage(key, value) {
        change((page) => (page[key] = value), `page.${key}`);
    }

    function setSeo(key, value) {
        change((page) => (page.seo = { ...page.seo, [key]: value }), `seo.${key}`);
    }

    return {
        state,
        selected,
        dirty,
        snapshot,
        load,
        markSaved,
        undo,
        redo,
        addBlock,
        setField,
        moveBlock,
        duplicateBlock,
        removeBlock,
        toggleHidden,
        setPage,
        setSeo,
    };
}
