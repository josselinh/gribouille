import { onBeforeUnmount, ref } from 'vue';

/** How long an inline saved confirmation remains visible after a successful save. */
const SAVED_DURATION_MS = 2500;

/**
 * State of an inline save confirmation: `isSaved` turns true briefly after `showSaved()`,
 * allowing a form to display a subtle saved indicator beside its submit button instead of a toast.
 */
export function useSavedFeedback(durationMs = SAVED_DURATION_MS) {
    const isSaved = ref(false);
    let timeout: ReturnType<typeof setTimeout> | undefined;

    function showSaved(): void {
        isSaved.value = true;
        clearTimeout(timeout);
        timeout = setTimeout(() => (isSaved.value = false), durationMs);
    }

    onBeforeUnmount(() => clearTimeout(timeout));

    return { isSaved, showSaved };
}
