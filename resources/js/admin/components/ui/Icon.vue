<template>
    <svg
        aria-hidden="true"
        :width="size"
        :height="size"
        viewBox="0 0 16 16"
        fill="none"
        stroke="currentColor"
        stroke-width="1.35"
        stroke-linecap="round"
        stroke-linejoin="round"
        class="shrink-0"
        v-html="ICONS[name] ?? ''"
    ></svg>
</template>

<script setup>
/**
 * The backoffice's own line icons, drawn on a 16px grid so they stay sharp
 * at the sizes the panel uses (14–16px).
 */
defineProps({
    name: { type: String, required: true },
    size: { type: [Number, String], default: 16 },
});

const ICONS = {
    home: '<path d="M2.5 7 8 2.5 13.5 7v6a.5.5 0 0 1-.5.5H10V10H6v3.5H3a.5.5 0 0 1-.5-.5Z"/>',
    pages: '<path d="M4 1.75h5.5L12.5 4.75V14.25H4Z"/><path d="M9.5 1.75v3h3"/><path d="M6.25 8.25h4M6.25 10.75h4"/>',
    collection: '<rect x="2" y="2.5" width="12" height="3.5" rx=".75"/><path d="M3 6v7.5h10V6"/><path d="M6.5 8.75h3"/>',
    media: '<rect x="2" y="2.5" width="12" height="11" rx="1"/><circle cx="5.75" cy="6" r="1.25"/><path d="m2.5 12 3.75-3.75L9 11l2-2 2.5 2.5"/>',
    inbox: '<path d="M2 9.5 3.75 3h8.5L14 9.5V13H2Z"/><path d="M2 9.5h3.5l.75 1.5h3.5l.75-1.5H14"/>',
    menu: '<path d="M2.5 4h11M2.5 8h11M2.5 12h7"/>',
    settings: '<circle cx="8" cy="8" r="2"/><path d="M8 1.75v1.5M8 12.75v1.5M14.25 8h-1.5M3.25 8h-1.5M12.4 3.6l-1.05 1.05M4.65 11.35 3.6 12.4M12.4 12.4l-1.05-1.05M4.65 4.65 3.6 3.6"/>',
    key: '<circle cx="5" cy="11" r="2.75"/><path d="m7 9 6-6M11 5l1.75 1.75M9.5 6.5l1.25 1.25"/>',
    webhook: '<circle cx="4" cy="11.5" r="1.75"/><circle cx="12" cy="11.5" r="1.75"/><circle cx="8" cy="4" r="1.75"/><path d="M7 5.5 4.75 9.75M9 5.5l2.25 4.25M5.75 11.5h4.5"/>',
    builder: '<rect x="2" y="2" width="5" height="5" rx=".75"/><rect x="9" y="2" width="5" height="5" rx=".75"/><rect x="2" y="9" width="5" height="5" rx=".75"/><path d="M11.5 9v5M9 11.5h5"/>',
    users: '<circle cx="6" cy="5.5" r="2.5"/><path d="M1.75 13.5c.5-2.4 2.2-3.75 4.25-3.75s3.75 1.35 4.25 3.75"/><path d="M10.5 3.25a2.4 2.4 0 0 1 0 4.6M12.25 9.9c1.1.6 1.8 1.8 2 3.6"/>',
    member: '<circle cx="8" cy="5.5" r="2.75"/><path d="M3 14c.6-2.75 2.5-4.25 5-4.25s4.4 1.5 5 4.25"/>',
    search: '<circle cx="7" cy="7" r="4.25"/><path d="m10.25 10.25 3.25 3.25"/>',
    plus: '<path d="M8 3v10M3 8h10"/>',
    chevronDown: '<path d="m4 6 4 4 4-4"/>',
    chevronRight: '<path d="m6 4 4 4-4 4"/>',
    chevronUpDown: '<path d="m5 6 3-3 3 3M5 10l3 3 3-3"/>',
    arrowLeft: '<path d="M13 8H3M7 4 3 8l4 4"/>',
    arrowUp: '<path d="M8 13V3M4 7l4-4 4 4"/>',
    arrowDown: '<path d="M8 3v10M4 9l4 4 4-4"/>',
    external: '<path d="M9 2.5h4.5V7M13.5 2.5 7.5 8.5"/><path d="M11.5 9.5v4h-9v-9h4"/>',
    dots: '<circle cx="3.5" cy="8" r=".6" fill="currentColor"/><circle cx="8" cy="8" r=".6" fill="currentColor"/><circle cx="12.5" cy="8" r=".6" fill="currentColor"/>',
    grip: '<circle cx="6" cy="4" r=".55" fill="currentColor"/><circle cx="10" cy="4" r=".55" fill="currentColor"/><circle cx="6" cy="8" r=".55" fill="currentColor"/><circle cx="10" cy="8" r=".55" fill="currentColor"/><circle cx="6" cy="12" r=".55" fill="currentColor"/><circle cx="10" cy="12" r=".55" fill="currentColor"/>',
    copy: '<rect x="5.5" y="5.5" width="8" height="8" rx="1"/><path d="M10.5 3V2.5h-8v8H3"/>',
    trash: '<path d="M2.5 4h11M6 4V2.5h4V4M3.75 4l.75 9.5h7l.75-9.5"/><path d="M6.75 7v4M9.25 7v4"/>',
    // Deleting for good ("Apagar já", "Apagar de vez"): the bin with a cross, so it never looks like "Apagar".
    trashForever: '<path d="M2.5 4h11M6 4V2.5h4V4M3.75 4l.75 9.5h7l.75-9.5"/><path d="m6.5 7.25 3 3M9.5 7.25l-3 3"/>',
    eye: '<path d="M1.5 8S3.75 3.5 8 3.5 14.5 8 14.5 8 12.25 12.5 8 12.5 1.5 8 1.5 8Z"/><circle cx="8" cy="8" r="2"/>',
    eyeOff: '<path d="M2 2l12 12M6.4 6.5A2 2 0 0 0 9.5 9.6M4.25 4.6C2.6 5.8 1.5 8 1.5 8S3.75 12.5 8 12.5c1.3 0 2.45-.42 3.4-1.03M7 3.58c.32-.05.66-.08 1-.08 4.25 0 6.5 4.5 6.5 4.5s-.5 1-1.45 2.1"/>',
    undo: '<path d="M5.5 3 2.5 6l3 3"/><path d="M2.5 6h7a4 4 0 0 1 0 8H7"/>',
    redo: '<path d="m10.5 3 3 3-3 3"/><path d="M13.5 6h-7a4 4 0 0 0 0 8H9"/>',
    desktop: '<rect x="1.75" y="2.5" width="12.5" height="8.5" rx="1"/><path d="M6 13.75h4M8 11v2.75"/>',
    tablet: '<rect x="3.25" y="1.75" width="9.5" height="12.5" rx="1.25"/><path d="M7.25 12h1.5"/>',
    phone: '<rect x="4.5" y="1.75" width="7" height="12.5" rx="1.25"/><path d="M7.25 12h1.5"/>',
    layers: '<path d="M8 2 14 5.25 8 8.5 2 5.25Z"/><path d="m2 8.25 6 3.25 6-3.25M2 11.25l6 3.25 6-3.25"/>',
    x: '<path d="m4 4 8 8M12 4l-8 8"/>',
    check: '<path d="m3 8.5 3 3 7-7"/>',
    globe: '<circle cx="8" cy="8" r="6.25"/><path d="M1.75 8h12.5M8 1.75c1.75 1.9 2.6 4 2.6 6.25S9.75 12.35 8 14.25C6.25 12.35 5.4 10.25 5.4 8S6.25 3.65 8 1.75Z"/>',
    logout: '<path d="M6 13.5H3a.5.5 0 0 1-.5-.5V3a.5.5 0 0 1 .5-.5h3M10.5 11 13.5 8l-3-3M13.5 8H6"/>',
    clock: '<circle cx="8" cy="8" r="6.25"/><path d="M8 4.5V8l2.25 1.5"/>',
    history: '<path d="M2.6 9.75A5.75 5.75 0 1 0 3.9 4"/><path d="M2.25 1.75V4.5H5"/><path d="M8 5v3.25l2 1.25"/>',
    folder: '<path d="M1.75 4V12.75a.5.5 0 0 0 .5.5h11.5a.5.5 0 0 0 .5-.5V5.5a.5.5 0 0 0-.5-.5H7.5L6 3.25H2.25a.5.5 0 0 0-.5.5Z"/>',
    sun: '<circle cx="8" cy="8" r="2.75"/><path d="M8 1.5v1.25M8 13.25v1.25M14.5 8h-1.25M2.75 8H1.5M12.6 3.4l-.9.9M4.3 11.7l-.9.9M12.6 12.6l-.9-.9M4.3 4.3l-.9-.9"/>',
    moon: '<path d="M13.25 9.75A5.75 5.75 0 0 1 6.25 2.75a5.75 5.75 0 1 0 7 7Z"/>',
    corner: '<path d="M4 2.5V9a1.5 1.5 0 0 0 1.5 1.5H12"/><path d="m9.5 8 2.5 2.5-2.5 2.5"/>',
    appearance: '<rect x="2" y="2.5" width="12" height="11" rx="1"/><path d="M2 5.5h12M2 10.5h12M4.25 4h2"/>',
    video: '<rect x="2" y="3" width="12" height="10" rx="1"/><path d="M6.75 5.9v4.2L10.25 8Z"/>',
    play: '<path d="M5.5 3.75v8.5L12.25 8Z" fill="currentColor"/>',
};
</script>
