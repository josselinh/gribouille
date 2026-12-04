import type { RouterScrollBehavior } from 'vue-router';

/** Space left above a list scrolled into view, so that its border does not touch the edge of the screen. */
const LIST_TOP_MARGIN_PX = 16;

/**
 * Scrolling of the router: another page starts at the top, also when going back or forward (the former position is
 * not restored); a change of the query only (page of a list, filters, sorting) keeps the position,
 * `scrollToList()` handling the pagination.
 */
export const scrollBehavior: RouterScrollBehavior = (to, from) => {
    if (to.path !== from.path) {
        return { top: 0 };
    }

    return false;
};

/**
 * Brings the top of a list back into view when it was scrolled past, e.g. after asking for another page of it at its
 * bottom; a list whose top is still visible does not move. The sticky header covering the top of the screen, the list
 * is brought under it.
 */
export function scrollToList(list: Element): void {
    const headerBottom = Math.max(0, document.querySelector('.app-header')?.getBoundingClientRect().bottom ?? 0);
    const top = list.getBoundingClientRect().top - headerBottom;
    if (top >= 0) {
        return;
    }

    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    window.scrollTo({ top: window.scrollY + top - LIST_TOP_MARGIN_PX, behavior: prefersReducedMotion ? 'auto' : 'smooth' });
}

/** What keeps the page from scrolling (an open modal, an open header menu). */
const pageScrollLocks = new Set<symbol>();

/**
 * Keeps the page behind a modal or an open header menu from scrolling while one of them asks for it, so that closing a
 * menu does not unlock a modal still open; the scrollbar's room stays reserved, so that the page does not move.
 */
export function setPageScrollLocked(owner: symbol, isLocked: boolean): void {
    if (isLocked) {
        pageScrollLocks.add(owner);
    } else {
        pageScrollLocks.delete(owner);
    }
    const style = document.documentElement.style;
    style.overflow = pageScrollLocks.size > 0 ? 'hidden' : '';
    style.scrollbarGutter = pageScrollLocks.size > 0 ? 'stable' : '';
}
