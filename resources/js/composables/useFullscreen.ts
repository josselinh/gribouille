import { onUnmounted, ref } from 'vue';

/**
 * Toggles browser fullscreen on the document root and tracks whether fullscreen is currently active.
 */
export function useFullscreen() {
    const isSupported = typeof document !== 'undefined' && typeof document.documentElement.requestFullscreen === 'function';
    const isFullscreen = ref(typeof document !== 'undefined' && document.fullscreenElement !== null);

    function syncFullscreen(): void {
        isFullscreen.value = document.fullscreenElement !== null;
    }

    async function toggleFullscreen(): Promise<void> {
        if (!isSupported) {
            return;
        }

        try {
            if (document.fullscreenElement !== null) {
                await document.exitFullscreen();
            } else {
                await document.documentElement.requestFullscreen();
            }
        } catch {
            syncFullscreen();
        }
    }

    if (typeof document !== 'undefined') {
        document.addEventListener('fullscreenchange', syncFullscreen);
        onUnmounted(() => document.removeEventListener('fullscreenchange', syncFullscreen));
    }

    return {
        isFullscreen,
        isSupported,
        toggleFullscreen,
    };
}
