<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppHeader from '@/components/AppHeader.vue';
import GameRoomCanvas from '@/components/GameRoomCanvas.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import { useCanvasDownload } from '@/composables/useCanvasDownload';
import { useDrawingToolsPosition } from '@/composables/useDrawingToolsPosition';
import { useFittedCanvasLayout } from '@/composables/useFittedCanvasLayout';
import { useFullscreen } from '@/composables/useFullscreen';
import { usePageTitle } from '@/composables/usePageTitle';
import { useRoomDevice } from '@/composables/useRoomDevice';

/**
 * Free-draw / practice room: reproduces the game room layout (`AppHeader`, full-viewport fitted canvas and adaptive
 * tool column/row) outside a match, with a button in the room controls to download the picture as PNG.
 */
const { t } = useI18n();
usePageTitle(() => t('draw.title'));
useRoomDevice();

const { isFullscreen, isSupported: isFullscreenSupported, toggleFullscreen } = useFullscreen();
const { toolsPosition, toggleToolsPosition } = useDrawingToolsPosition();
const { canvasArea, leavesMoreRoomBelow, toolsRowHeight, toolsLayout, columnReservedWidth } = useFittedCanvasLayout({
    isSplit: () => toolsPosition.value === 'split',
});

const canvasRef = ref<InstanceType<typeof GameRoomCanvas> | null>(null);
const { isDownloading, isBlank, download } = useCanvasDownload(canvasRef);
</script>

<template>
    <div
        class="fixed inset-x-0 flex flex-col overflow-hidden bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100"
        style="top: var(--room-top, 0); height: var(--room-height, 100dvh)"
    >
        <AppHeader v-if="!isFullscreen" class="shrink-0" />
        <h1 class="sr-only">{{ $t('draw.title') }}</h1>

        <main class="relative mx-auto flex min-h-0 w-full max-w-5xl flex-1 flex-col gap-1 overflow-y-auto px-2 pt-1 pb-2 sm:px-4 sm:pb-3">
            <div class="flex min-h-9 shrink-0 items-center gap-2">
                <div class="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-3">
                    <span class="font-medium">{{ $t('draw.title') }}</span>
                    <span class="hidden text-xs text-zinc-500 sm:inline dark:text-zinc-400">{{ $t('draw.subtitle') }}</span>
                </div>
                <GameRoomControls
                    :shows-sounds="false"
                    :shows-tools-position="!leavesMoreRoomBelow"
                    :tools-position="toolsPosition"
                    shows-download
                    :can-download="!isBlank && !isDownloading"
                    :shows-fullscreen="isFullscreenSupported"
                    :is-fullscreen="isFullscreen"
                    @toggle-tools-position="toggleToolsPosition"
                    @download="download"
                    @toggle-fullscreen="toggleFullscreen"
                />
            </div>

            <div
                ref="canvasArea"
                class="relative min-h-0 flex-1 [container-type:size]"
                :class="
                    leavesMoreRoomBelow
                        ? '[--canvas-width:min(100cqw,calc((100cqh-var(--tools-row))*4/3))]'
                        : '[--canvas-width:min(calc(100cqw-var(--tools-column)),calc(100cqh*4/3))]'
                "
                :style="{ '--tools-row': `${toolsRowHeight}px`, '--tools-column': `${columnReservedWidth(toolsLayout)}px` }"
            >
                <GameRoomCanvas
                    ref="canvasRef"
                    sandbox
                    fitted
                    :tools-below="leavesMoreRoomBelow"
                    :tools-position="toolsPosition"
                    :tools-layout="toolsLayout"
                />
            </div>
        </main>
    </div>
</template>
