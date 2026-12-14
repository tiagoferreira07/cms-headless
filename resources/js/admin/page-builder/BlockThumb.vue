<template>
    <svg viewBox="0 0 120 72" class="block h-auto w-full" aria-hidden="true" v-html="SHAPES[type] ?? SHAPES.default"></svg>
</template>

<script setup>
/** A small wireframe of each base component, for the "Adicionar" catalog. */
defineProps({ type: { type: String, required: true } });

const ink = 'fill="#c9c9c4"';
const dark = 'fill="#8d8d88"';
const soft = 'fill="#e4e4df"';
const line = (x, y, w, attrs = ink) => `<rect x="${x}" y="${y}" width="${w}" height="3" rx="1.5" ${attrs}/>`;

const SHAPES = {
    hero: `${line(10, 16, 46, dark)}${line(10, 23, 38, dark)}${line(10, 34, 44)}${line(10, 40, 36)}<rect x="10" y="50" width="20" height="7" rx="2" ${dark}/><rect x="66" y="12" width="44" height="48" rx="2" ${soft}/>`,
    text: `${line(22, 14, 40, dark)}${line(22, 26, 76)}${line(22, 32, 72)}${line(22, 38, 76)}${line(22, 44, 60)}${line(22, 54, 70)}`,
    'image-text': `<rect x="10" y="12" width="46" height="48" rx="2" ${soft}/>${line(66, 20, 38, dark)}${line(66, 31, 44)}${line(66, 37, 40)}${line(66, 43, 44)}${line(66, 49, 30)}`,
    cards: `${line(10, 10, 34, dark)}${[10, 44, 78].map((x) => `<rect x="${x}" y="22" width="32" height="40" rx="2" fill="none" stroke="#c9c9c4"/>${line(x + 5, 30, 18, dark)}${line(x + 5, 38, 22)}${line(x + 5, 44, 16)}`).join('')}`,
    gallery: [10, 44, 78].flatMap((x) => [14, 40].map((y) => `<rect x="${x}" y="${y}" width="32" height="22" rx="2" ${soft}/>`)).join(''),
    testimonials: `${[10, 62].map((x) => `<rect x="${x}" y="14" width="48" height="44" rx="2" ${soft}/><text x="${x + 6}" y="30" font-size="16" font-family="Georgia" fill="#8d8d88">“</text>${line(x + 6, 33, 36, dark)}${line(x + 6, 39, 30, dark)}${line(x + 6, 48, 20)}`).join('')}`,
    faq: `${line(10, 10, 36, dark)}${[22, 34, 46, 58].map((y) => `${line(10, y, 70, dark)}<path d="M104 ${y - 1}l3 3 3-3" stroke="#8d8d88" fill="none"/><rect x="10" y="${y + 7}" width="100" height="1" ${soft}/>`).join('')}`,
    cta: `<rect x="8" y="16" width="104" height="40" rx="3" fill="#3a3a3d"/>${line(18, 28, 44, 'fill="#ffffff"')}${line(18, 36, 30, 'fill="#8d8d88"')}<rect x="80" y="30" width="22" height="10" rx="2" fill="#ffffff"/>`,
    'contact-form': `${line(30, 8, 40, dark)}${[18, 30].map((y) => `<rect x="30" y="${y}" width="60" height="8" rx="1.5" fill="none" stroke="#c9c9c4"/>`).join('')}<rect x="30" y="42" width="60" height="16" rx="1.5" fill="none" stroke="#c9c9c4"/><rect x="30" y="61" width="18" height="7" rx="2" ${dark}/>`,
    slideshow: `<rect x="8" y="10" width="104" height="52" rx="3" fill="#3a3a3d"/>${line(16, 28, 48, 'fill="#ffffff"')}${line(16, 35, 36, 'fill="#ffffff"')}${line(16, 43, 28, 'fill="#8d8d88"')}${[16, 33, 50].map((x, i) => `<rect x="${x}" y="54" width="14" height="2" rx="1" ${i ? 'fill="#8d8d88"' : 'fill="#ffffff"'}/>`).join('')}<circle cx="92" cy="53" r="4" fill="none" stroke="#8d8d88"/><circle cx="103" cy="53" r="4" fill="none" stroke="#8d8d88"/>`,
    'collection-list': `${line(10, 10, 34, dark)}${[10, 44, 78].map((x) => `<rect x="${x}" y="20" width="32" height="24" rx="2" ${soft}/>${line(x, 49, 26, dark)}${line(x, 55, 20)}`).join('')}`,
    default: `<rect x="10" y="12" width="100" height="48" rx="2" ${soft}/>`,
};
</script>
