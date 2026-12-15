import { onMounted, onUnmounted } from 'vue';

/**
 * What the room of a game asks of the device: the screen kept on while it is shown (Wake Lock, where supported), the
 * visible part of the screen, above the on-screen keyboard (`--room-top` and `--room-height`, from `visualViewport`, on
 * which the fixed room is laid so that the guess field stays in view, even when the browser pans that part to show the
 * focused field; `--room-bottom`, the height hidden under it, on which its bottom sheets stand), and the page itself
 * kept still (`room-shown` on `<html>`: the body, at least `100vh` high, would otherwise scroll by the height of the
 * address bar of phones).
 */
export function useRoomDevice() {
    let wakeLock: WakeLockSentinel | null = null;
    let fullscreenSyncTimer: number | undefined;
    let fullscreenSyncFrame: number | undefined;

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

    function updateVisibleArea(): void {
        const height = window.visualViewport?.height ?? window.innerHeight;
        const top = window.visualViewport?.offsetTop ?? 0;
        const bottom = Math.max(0, document.documentElement.clientHeight - top - height);
        document.documentElement.style.setProperty('--room-height', `${height}px`);
        document.documentElement.style.setProperty('--room-top', `${top}px`);
        document.documentElement.style.setProperty('--room-bottom', `${bottom}px`);
    }

    function onVisibilityChange(): void {
        void keepScreenOn();
    }

    function onFullscreenChange(): void {
        updateVisibleArea();
        if (fullscreenSyncFrame !== undefined) {
            window.cancelAnimationFrame(fullscreenSyncFrame);
        }
        fullscreenSyncFrame = window.requestAnimationFrame(() => {
            fullscreenSyncFrame = undefined;
            updateVisibleArea();
        });
        window.clearTimeout(fullscreenSyncTimer);
        fullscreenSyncTimer = window.setTimeout(updateVisibleArea, 150);
    }

    onMounted(() => {
        void keepScreenOn();
        document.documentElement.classList.add('room-shown');
        updateVisibleArea();
        window.visualViewport?.addEventListener('resize', updateVisibleArea);
        window.visualViewport?.addEventListener('scroll', updateVisibleArea);
        window.addEventListener('resize', updateVisibleArea);
        document.addEventListener('visibilitychange', onVisibilityChange);
        document.addEventListener('fullscreenchange', onFullscreenChange);
    });

    onUnmounted(() => {
        void wakeLock?.release();
        if (fullscreenSyncFrame !== undefined) {
            window.cancelAnimationFrame(fullscreenSyncFrame);
        }
        window.clearTimeout(fullscreenSyncTimer);
        window.visualViewport?.removeEventListener('resize', updateVisibleArea);
        window.visualViewport?.removeEventListener('scroll', updateVisibleArea);
        window.removeEventListener('resize', updateVisibleArea);
        document.removeEventListener('visibilitychange', onVisibilityChange);
        document.removeEventListener('fullscreenchange', onFullscreenChange);
        document.documentElement.style.removeProperty('--room-height');
        document.documentElement.style.removeProperty('--room-top');
        document.documentElement.style.removeProperty('--room-bottom');
        document.documentElement.classList.remove('room-shown');
    });
}
