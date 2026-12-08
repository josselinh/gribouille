import { ref } from 'vue';
import type { Style, Theme } from '@/types/models';

/**
 * Applies the colour theme: the `dark` class on the root element drives every `dark:` variant. The user's choice
 * is saved on their account and remembered on this device, so that `app.blade.php` applies it before the first
 * paint (same storage key); "system" follows the operating system's setting, even when it changes.
 * Storage may be unavailable (private browsing): the theme is then applied on load only.
 */
export const THEME_STORAGE_KEY = 'theme';

const darkSchemeQuery = window.matchMedia('(prefers-color-scheme: dark)');

/** Reactive, so that the theme choice of the navigation menu shows the one in use. */
const activeTheme = ref<Theme>(readStoredTheme());

function readStoredTheme(): Theme {
    try {
        const stored = localStorage.getItem(THEME_STORAGE_KEY);

        return stored === 'light' || stored === 'dark' ? stored : 'system';
    } catch {
        return 'system';
    }
}

function render(): void {
    const isDark = activeTheme.value === 'dark' || (activeTheme.value === 'system' && darkSchemeQuery.matches);
    document.documentElement.classList.toggle('dark', isDark);
    syncThemeColor();
}

/**
 * Gives the browser (title bar of the installed web app, address bar on phones) the background colour of the header,
 * which depends on the theme and the style. The colour is read from the page's own classes, converted to RGB
 * through a canvas because the theme colours are written in oklch.
 */
function syncThemeColor(): void {
    const meta = document.querySelector<HTMLMetaElement>('meta[name="theme-color"]');
    const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    if (!meta || !context) {
        return;
    }

    const probe = document.createElement('div');
    probe.className = 'hidden bg-white dark:bg-zinc-900';
    document.body.append(probe);
    context.fillStyle = getComputedStyle(probe).backgroundColor;
    probe.remove();

    context.fillRect(0, 0, 1, 1);
    const [red, green, blue] = context.getImageData(0, 0, 1, 1).data;
    meta.content = `rgb(${red} ${green} ${blue})`;
}

/** The theme in use on this device: the account's once logged in, otherwise the one last chosen here. */
export function currentTheme(): Theme {
    return activeTheme.value;
}

export function applyTheme(theme: Theme): void {
    activeTheme.value = theme;
    try {
        localStorage.setItem(THEME_STORAGE_KEY, theme);
    } catch {
        // Storage unavailable.
    }
    render();
}

darkSchemeQuery.addEventListener('change', render);
render();

/**
 * Applies the visual style: the `style-colorful`, `style-christmas`, `style-spring`, `style-summer` or `style-autumn` class on
 * the root element switches to the matching look of `app.css` (the sober look has none). Like the theme, it is saved on the account and remembered on this device for `app.blade.php`.
 */
export const STYLE_STORAGE_KEY = 'style';

/** Reactive, so that the style choice of the navigation menu shows the one in use. */
const activeStyle = ref<Style>(readStoredStyle());

function readStoredStyle(): Style {
    try {
        const stored = localStorage.getItem(STYLE_STORAGE_KEY);

        return stored === 'sober' || stored === 'colorful' || stored === 'spring' || stored === 'summer' || stored === 'autumn' ? stored : 'christmas';
    } catch {
        return 'christmas';
    }
}

/**
 * The logo of a style: the easel holds a Christmas tree on cranberry in the Christmas style, a blossoming branch on
 * leaf green in the spring style, a sun over the sea on sea blue in the summer style, a tree in autumn colours on rust
 * in the autumn style, a landscape on violet otherwise. It is the home page's logo and the tab's icon; `app.blade.php` picks the same icon before the first paint.
 */
export function styleLogoUrl(style: Style): string {
    if (style === 'christmas' || style === 'spring' || style === 'summer' || style === 'autumn') {
        return `/icons/icon-${style}.svg`;
    }

    return '/icons/icon.svg';
}

/** The style in use on this device: the account's once logged in, otherwise the one last chosen here. */
export function currentStyle(): Style {
    return activeStyle.value;
}

export function applyStyle(style: Style): void {
    activeStyle.value = style;
    try {
        localStorage.setItem(STYLE_STORAGE_KEY, style);
    } catch {
        // Storage unavailable.
    }
    document.documentElement.classList.toggle('style-colorful', style === 'colorful');
    document.documentElement.classList.toggle('style-christmas', style === 'christmas');
    document.documentElement.classList.toggle('style-spring', style === 'spring');
    document.documentElement.classList.toggle('style-summer', style === 'summer');
    document.documentElement.classList.toggle('style-autumn', style === 'autumn');
    document.querySelector<HTMLLinkElement>('link[rel="icon"][type="image/svg+xml"]')?.setAttribute('href', styleLogoUrl(style));
    syncThemeColor();
}
