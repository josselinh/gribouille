import { readonly, ref } from 'vue';

/** `info` for a neutral message, e.g. an option that needs an account. */
export type ToastTone = 'success' | 'error' | 'info';

export interface Toast {
    id: number;
    message: string;
    tone: ToastTone;
}

const DEFAULT_DURATION_MS = 2500;

const toasts = ref<Toast[]>([]);
const timers = new Map<number, number>();
let nextId = 1;

function dismissToast(id: number): void {
    const timer = timers.get(id);
    if (timer !== undefined) {
        window.clearTimeout(timer);
        timers.delete(id);
    }
    toasts.value = toasts.value.filter((toast) => toast.id !== id);
}

/**
 * Shows a short notification at the bottom of the screen (`ToastStack`), removed after a few seconds.
 * At most one toast is shown at a time; a new toast replaces the previous one unless an error is still visible.
 */
function showToast(message: string, tone: ToastTone = 'success', durationMs = DEFAULT_DURATION_MS): void {
    if (tone !== 'error' && toasts.value.some((toast) => toast.tone === 'error')) {
        return;
    }
    for (const existing of toasts.value) {
        const timer = timers.get(existing.id);
        if (timer !== undefined) {
            window.clearTimeout(timer);
            timers.delete(existing.id);
        }
    }
    const id = nextId++;
    toasts.value = [{ id, message, tone }];
    timers.set(
        id,
        window.setTimeout(() => dismissToast(id), durationMs),
    );
}

/** Notifications shared by the whole application. */
export function useToasts() {
    return { toasts: readonly(toasts), showToast, dismissToast };
}
