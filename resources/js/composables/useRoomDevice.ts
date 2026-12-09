import { onMounted, onUnmounted, ref } from 'vue';

/**
 * What the room of a game asks of the device: the screen kept on while it is shown (Wake Lock, where supported), the
 * height left above the on-screen keyboard (`--room-height`, from `visualViewport`, so that the guess field stays in
 * view), and full screen where the browser offers it (not on iPhones).
 */
export function useRoomDevice() {
    const canGoFullscreen = ref(typeof document !== 'undefined' && document.fullscreenEnabled === true);
    const isFullscreen = ref(false);
    let wakeLock: WakeLockSentinel | null = null;

    async function keepScreenOn(): Promise<void> {
        if (!('wakeLock' in navigator) || document.visibilityState !== 'visible' || (wakeLock !== null && !wakeLock.released)) {
            return;
        }
        try {
            wakeLock = await navigator.wakeLock.request('screen');
        } catch {
            wakeLock = null;
        }
    }

    function updateHeight(): void {
        const height = window.visualViewport?.height ?? window.innerHeight;
        document.documentElement.style.setProperty('--room-height', `${height}px`);
        if (window.visualViewport && window.visualViewport.offsetTop > 0) {
            window.scrollTo(0, 0);
        }
    }

    function updateFullscreen(): void {
        isFullscreen.value = document.fullscreenElement !== null;
    }

    async function toggleFullscreen(): Promise<void> {
        try {
            if (document.fullscreenElement) {
                await document.exitFullscreen();
            } else {
                await document.documentElement.requestFullscreen({ navigationUI: 'hide' });
            }
        } catch {
            canGoFullscreen.value = false;
        }
    }

    function onVisibilityChange(): void {
        void keepScreenOn();
    }

    onMounted(() => {
        void keepScreenOn();
        updateHeight();
        window.visualViewport?.addEventListener('resize', updateHeight);
        window.visualViewport?.addEventListener('scroll', updateHeight);
        window.addEventListener('resize', updateHeight);
        document.addEventListener('visibilitychange', onVisibilityChange);
        document.addEventListener('fullscreenchange', updateFullscreen);
    });

    onUnmounted(() => {
        void wakeLock?.release();
        window.visualViewport?.removeEventListener('resize', updateHeight);
        window.visualViewport?.removeEventListener('scroll', updateHeight);
        window.removeEventListener('resize', updateHeight);
        document.removeEventListener('visibilitychange', onVisibilityChange);
        document.removeEventListener('fullscreenchange', updateFullscreen);
        document.documentElement.style.removeProperty('--room-height');
        if (document.fullscreenElement) {
            void document.exitFullscreen();
        }
    });

    return { canGoFullscreen, isFullscreen, toggleFullscreen };
}
