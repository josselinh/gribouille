import { nextTick, ref } from 'vue';

/** Keys that move the focus between the items of an open menu. */
const NAVIGATION_KEYS = ['ArrowDown', 'ArrowUp', 'Home', 'End'];

/**
 * State and keyboard behaviour of a header menu (a button with `aria-haspopup="menu"` followed by a `role="menu"` list
 * of `role="menuitem"` or `role="menuitemradio"` entries), as the ARIA menu pattern expects: the arrows open the menu from its button and move the
 * focus between its items (Home and End reach the first and last), Escape closes it and gives the focus back to the
 * button, and the menu closes when the focus leaves it. `onKeydown` and `onFocusOut` go on the element wrapping the
 * button and the menu.
 */
export function useDropdownMenu() {
    const isOpen = ref(false);

    function close(): void {
        isOpen.value = false;
    }

    function toggle(): void {
        isOpen.value = !isOpen.value;
    }

    /** Closes the menu when the focus leaves it (click elsewhere, Tab). */
    function onFocusOut(event: FocusEvent): void {
        const container = event.currentTarget as HTMLElement;
        if (!container.contains(event.relatedTarget as Node | null)) {
            close();
        }
    }

    async function onKeydown(event: KeyboardEvent): Promise<void> {
        const container = event.currentTarget as HTMLElement;

        if (event.key === 'Escape') {
            if (isOpen.value) {
                close();
                container.querySelector<HTMLElement>('[aria-haspopup="menu"]')?.focus();
            }

            return;
        }

        if (!NAVIGATION_KEYS.includes(event.key) || (!isOpen.value && (event.key === 'Home' || event.key === 'End'))) {
            return;
        }

        event.preventDefault();
        if (!isOpen.value) {
            isOpen.value = true;
            await nextTick();
        }

        const items = Array.from(container.querySelectorAll<HTMLElement>('[role="menuitem"], [role="menuitemradio"]'));
        if (items.length === 0) {
            return;
        }

        const index = items.indexOf(document.activeElement as HTMLElement);
        const lastIndex = items.length - 1;
        const nextIndex = {
            ArrowDown: index === -1 || index === lastIndex ? 0 : index + 1,
            ArrowUp: index <= 0 ? lastIndex : index - 1,
            Home: 0,
            End: lastIndex,
        }[event.key]!;

        items[nextIndex]!.focus();
    }

    return { isOpen, close, toggle, onFocusOut, onKeydown };
}
