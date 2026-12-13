import { ref } from 'vue';

const KEY = 'cms:theme';
const media = window.matchMedia('(prefers-color-scheme: dark)');

/** light | dark | system. "system" follows the computer's setting. */
export const theme = ref(localStorage.getItem(KEY) ?? 'system');

function apply() {
    const dark = theme.value === 'dark' || (theme.value === 'system' && media.matches);
    document.documentElement.classList.toggle('dark', dark);
}

export function setTheme(value) {
    theme.value = value;
    localStorage.setItem(KEY, value);
    apply();
}

media.addEventListener('change', apply);
apply();
