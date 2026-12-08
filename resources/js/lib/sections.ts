/**
 * Panel holding a list of a page (cards of the Explorer, groups of a collection, words of a
 * group) or a section of an edit page, so that each stands apart from the next. On phones it spans the whole
 * width of the screen, without side borders, so that its content keeps the width of the page.
 */
export const listPanelClass =
    '-mx-4 border-y border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 px-4 py-5 shadow-xs sm:mx-0 sm:rounded-xl sm:border sm:p-6';

/**
 * Header of a section holding a grid of cards, which goes without a panel, the cards being boxes of their own: the
 * title with its total on the left, an optional button at the end, like `listPanelHeaderClass` but without its line.
 */
export const cardSectionHeaderClass = 'flex flex-wrap items-center justify-between gap-x-4 gap-y-2';

/** Title of such a section, the size of the other titles of a page's sections. */
export const cardSectionTitleClass = 'text-xl font-semibold';

/**
 * Panel holding a creation form (a group, a collection, a game): a card set apart from the edges of the screen at every
 * width, unlike a list panel.
 */
export const formPanelClass = 'rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-6 shadow-sm';

/**
 * Header of a list panel, underlined across it: the title with its total on the left, an optional button at the end
 * (the search and the sorting of a list go under it). The same height with or without actions, so that the line falls at the same place.
 */
export const listPanelHeaderClass =
    'flex min-h-12 flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-zinc-200 pb-3 dark:border-zinc-800';
