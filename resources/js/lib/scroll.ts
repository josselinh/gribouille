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

/** Scroll position of the page when it was locked, given back when it is unlocked. */
let lockedScrollY: number | null = null;

/**
 * Keeps the page behind a modal or an open header menu from scrolling, one at most being open at a time (a modal makes
 * the rest of the page inert, a menu's backdrop covers the other menus). `overflow: hidden` alone does not stop a
 * finger on every touch screen (Safari on iOS): the body is fixed where it was scrolled to, and scrolled back there
 * when unlocked. The scrollbar's room stays reserved, so that the page does not move.
 */
export function lockPageScroll(isLocked: boolean): void {
    const root = document.documentElement.style;
    const body = document.body.style;
    if (isLocked && lockedScrollY === null) {
        lockedScrollY = window.scrollY;
        const hasVerticalScrollbar = document.documentElement.scrollHeight > window.innerHeight;
        root.overflow = 'hidden';
        if (hasVerticalScrollbar) {
            root.scrollbarGutter = 'stable';
        }
        Object.assign(body, { position: 'fixed', top: `-${lockedScrollY}px`, left: '0', right: '0' });
    } else if (!isLocked && lockedScrollY !== null) {
        const scrollY = lockedScrollY;
        lockedScrollY = null;
        root.overflow = '';
        root.scrollbarGutter = '';
        Object.assign(body, { position: '', top: '', left: '', right: '' });
        window.scrollTo({ top: scrollY, behavior: 'instant' });
    }
}
