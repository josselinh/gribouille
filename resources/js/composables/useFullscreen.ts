import { onUnmounted, ref } from 'vue';

/**
 * Toggles browser fullscreen on the document root when supported (`document.fullscreenEnabled`), falling back to an
 * in-app fullscreen state (e.g. on iPhone, where WebKit exposes `requestFullscreen` but disables the Fullscreen API).
 */
export function useFullscreen() {
    const isSupported = typeof document !== 'undefined';
    const supportsNativeFullscreen =
        isSupported &&
        document.fullscreenEnabled === true &&
        typeof document.documentElement.requestFullscreen === 'function';
    const isFullscreen = ref(isSupported && document.fullscreenElement !== null);

    function syncFullscreen(): void {
        isFullscreen.value = document.fullscreenElement !== null;
    }

    async function toggleFullscreen(): Promise<void> {
        if (!isSupported) {
            return;
        }

        if (!supportsNativeFullscreen) {
            isFullscreen.value = !isFullscreen.value;
            return;
        }

        if (isFullscreen.value) {
            if (document.fullscreenElement !== null) {
                try {
                    await document.exitFullscreen();
                } catch {
                    // Fall through to reset state to match document.fullscreenElement.
                }
            }
            syncFullscreen();
            return;
        }

        try {
            await document.documentElement.requestFullscreen();
            syncFullscreen();
        } catch {
            // Fall back to in-app fullscreen if the browser rejects the request.
            isFullscreen.value = true;
        }
    }

    if (supportsNativeFullscreen) {
        document.addEventListener('fullscreenchange', syncFullscreen);
        onUnmounted(() => document.removeEventListener('fullscreenchange', syncFullscreen));
    }

    return {
        isFullscreen,
        isSupported,
        toggleFullscreen,
    };
}
