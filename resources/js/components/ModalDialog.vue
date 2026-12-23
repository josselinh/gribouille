<script setup lang="ts">
import { onBeforeUnmount, useId, useTemplateRef, watch } from 'vue';
import { lockPageScroll } from '@/lib/scroll';

/**
 * Modal built on the native <dialog> (focus trap, Esc, backdrop): a bottom sheet on phones, a centered card from
 * the `sm` breakpoint. The default slot holds the content, the `actions` slot the buttons (stacked full width on
 * phones, the first one at the bottom), the `title-end` slot a control at the right of the title (going back in the dialog). Esc and a click on the backdrop close it unless `isDismissible` is false.
 * Teleported to <body>, so that it shows above the page whatever the position of the button opening it. On phones, it
 * slides up from the bottom and back down when closed (`.modal-sheet` in `app.css`). `isWide` widens the card for
 * content that needs room, such as a list of words to copy; `isLarge` widens it further, for a grid of cards, gives it a
 * fixed height, so that it does not shrink and move its title when a filter leaves few results, and keeps its buttons
 * at the bottom while the content scrolls. Opening it focuses its first control, unless
 * `isDialogFocused` gives the focus to the dialog itself, so that a search field does not bring up the keyboard on phones.
 */
const isOpen = defineModel<boolean>('open', { required: true });

const props = withDefaults(
    defineProps<{
        title: string;
        role?: 'dialog' | 'alertdialog';
        isDismissible?: boolean;
        isWide?: boolean;
        isLarge?: boolean;
        hasStickyActions?: boolean;
        isDialogFocused?: boolean;
        isTranslucent?: boolean;
    }>(),
    { role: 'dialog', isDismissible: true, isWide: false, isLarge: false, hasStickyActions: true, isDialogFocused: false, isTranslucent: false },
);

const dialog = useTemplateRef<HTMLDialogElement>('dialog');
const titleId = useId();

watch(
    [isOpen, dialog],
    ([open, element]) => {
        if (!element) {
            return;
        }
        if (open && !element.open) {
            element.showModal();
            if (props.isDialogFocused) {
                element.focus();
            }
        } else if (!open && element.open) {
            element.close();
        }
        // The page behind must not scroll while the dialog is open (mostly visible on phones).
        lockPageScroll(open);
    },
    { immediate: true },
);

onBeforeUnmount(() => lockPageScroll(false));

function close(): void {
    if (props.isDismissible) {
        isOpen.value = false;
    }
}

/** Esc closes the dialog natively: keep the model in sync, or prevent it when not dismissible. */
function onCancel(event: Event): void {
    event.preventDefault();
    close();
}

/** A click on the backdrop targets the dialog itself, not its content. */
function onClick(event: MouseEvent): void {
    if (event.target === dialog.value) {
        close();
    }
}
</script>

<template>
    <Teleport to="body">
    <dialog
        ref="dialog"
        :role="role"
        :aria-labelledby="titleId"
        :tabindex="isDialogFocused ? -1 : undefined"
        class="modal-sheet outline-none mx-0 mt-auto mb-0 max-h-[90dvh] w-full max-w-none overflow-y-auto rounded-t-2xl p-0 text-left font-normal whitespace-normal text-zinc-900 dark:text-zinc-100 shadow-xl backdrop:bg-zinc-950/40 dark:backdrop:bg-black/60 sm:m-auto sm:rounded-2xl"
        :class="[
            isTranslucent ? 'bg-white/40 dark:bg-zinc-900/40 backdrop-blur-sm' : 'bg-white dark:bg-zinc-900',
            isLarge ? 'h-[90dvh] sm:max-w-5xl' : isWide ? 'sm:max-w-2xl' : 'sm:max-w-md',
        ]"
        @cancel="onCancel"
        @click="onClick"
    >
        <div class="px-5 pt-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] sm:p-6 phone-landscape:px-4 phone-landscape:py-2.5" :class="isLarge && 'flex min-h-full flex-col'">
            <div v-if="$slots['title-end']" class="flex items-center justify-between gap-4">
                <h2 :id="titleId" class="min-w-0 text-lg font-semibold">{{ title }}</h2>
                <div class="shrink-0">
                    <slot name="title-end" />
                </div>
            </div>
            <h2 v-else :id="titleId" class="text-lg font-semibold">{{ title }}</h2>
            <div class="mt-2 text-sm text-zinc-600 dark:text-zinc-400" :class="isLarge && 'flex-1'">
                <slot />
            </div>
            <div
                v-if="$slots.actions"
                class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"
                :class="
                    isLarge &&
                    (hasStickyActions
                        ? 'sticky bottom-0 z-20 -mx-5 -mb-[max(1.25rem,env(safe-area-inset-bottom))] border-t border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 px-5 pt-3 pb-[max(1.25rem,env(safe-area-inset-bottom))] sm:-mx-6 sm:-mb-6 sm:items-center sm:px-6 sm:pb-4'
                        : 'border-t border-zinc-200 dark:border-zinc-800 pt-4 sm:items-center')
                "
            >
                <slot name="actions" />
            </div>
        </div>
    </dialog>
    </Teleport>
</template>
