import { onMounted, onUnmounted } from 'vue';

/**
 * What the room of a game asks of the device: the screen kept on while it is shown (Wake Lock, where supported), the
 * height left above the on-screen keyboard (`--room-height`, from `visualViewport`, so that the guess field stays in
 * view).
 */
export function useRoomDevice() {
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
    });

    onUnmounted(() => {
        void wakeLock?.release();
        window.visualViewport?.removeEventListener('resize', updateHeight);
        window.visualViewport?.removeEventListener('scroll', updateHeight);
        window.removeEventListener('resize', updateHeight);
        document.removeEventListener('visibilitychange', onVisibilityChange);
        document.documentElement.style.removeProperty('--room-height');
    });
}
