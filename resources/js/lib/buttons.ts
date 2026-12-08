/** Keyboard focus ring of a button, also given to the buttons whose look is their own (sizes, Google). */
export const focusRingClass = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400';

/** Classes of a secondary button (the actions row of the title of a page, those of an edit page). */
export const secondaryButtonClass =
    'inline-flex items-center justify-center gap-2 rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-4 py-2.5 text-sm font-medium text-zinc-900 dark:text-zinc-100 hover:bg-zinc-50 dark:hover:bg-zinc-800 disabled:opacity-60 sm:py-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400';

/** Classes of a destructive secondary button (deletion, leaving). */
export const dangerButtonClass =
    'inline-flex items-center justify-center gap-2 rounded-lg border border-red-300 dark:border-red-900 bg-white dark:bg-zinc-900 px-4 py-2.5 text-sm font-medium text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40 disabled:opacity-60 sm:py-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400';

/** Classes of a primary button placed among secondary ones (e.g. "Invite" while nobody was invited yet). */
export const primaryButtonClass =
    'inline-flex items-center justify-center gap-2 rounded-lg border border-brand-600 bg-brand-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-brand-700 disabled:opacity-60 sm:py-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400';

/**
 * Classes of a button in the second colour of the style (`--color-accent-*`, amber by default) for an action that stands
 * out without competing with the primary button next to it (planning a game, beside exporting its words; finding a game,
 * beside browsing the lists). `sticker-button` gives it the outline of the primary buttons in the
 * "Colourful" style.
 */
export const accentButtonClass =
    'sticker-button inline-flex items-center justify-center gap-2 rounded-lg border border-accent-400 dark:border-accent-500 bg-accent-300 dark:bg-accent-400 px-4 py-2.5 text-sm font-medium text-zinc-900 dark:text-zinc-950 hover:bg-accent-400 dark:hover:bg-accent-300 disabled:opacity-60 sm:py-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400';

/**
 * Classes of an item of a header menu (`NavigationMenu`, `UserMenu`): the keyboard focus gets an inset ring, the light
 * background alone being too faint against the menu to show it.
 */
export const menuItemClass =
    'flex items-center gap-2.5 px-4 py-2 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800 focus-visible:bg-zinc-50 dark:focus-visible:bg-zinc-800 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400';

/** Classes of a round icon-only button of the header (navigation menu, search, notifications). */
export const headerIconButtonClass =
    'relative flex size-9 items-center justify-center rounded-full text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400';

/**
 * Label of a button that only shows its icon on phones (the actions row of the title of a page): the label stays read by
 * screen readers, and shown from `sm` (`max-sm:` rather than `sm:not-sr-only`, which would undo a `truncate`).
 */
export const labelHiddenOnPhonesClass = 'max-sm:sr-only';

/**
 * Classes of a small pill of a list's sorting or filter (`SortControl`, the filter of a collection's groups); the
 * active one is a darker neutral surface outlined in dark, the brand colour being kept for the page's main action. A radio input inside it gets the focus ring through `has-focus-visible`.
 */
export function listPillClass(isActive: boolean): string {
    return pillClass(isActive, 'px-2.5 py-0.5 text-xs');
}

/** Classes of a pill of the Explorer's filters and sort, larger than those of a list. */
export function explorerPillClass(isActive: boolean): string {
    return pillClass(isActive, 'px-3 py-1 text-sm');
}

function pillClass(isActive: boolean, sizeClass: string): string {
    return [
        'touch-target inline-flex shrink-0 cursor-pointer items-center whitespace-nowrap gap-1 rounded-full border transition-colors focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400 has-focus-visible:outline-2 has-focus-visible:outline-brand-600 dark:has-focus-visible:outline-brand-400',
        sizeClass,
        isActive ? 'border-zinc-700 dark:border-zinc-300 bg-zinc-100 dark:bg-zinc-800 text-zinc-900 dark:text-zinc-50' : 'border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 hover:bg-zinc-50 dark:hover:bg-zinc-800',
    ].join(' ');
}
