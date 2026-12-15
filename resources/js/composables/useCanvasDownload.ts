import { computed, ref, type Ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type GameRoomCanvas from '@/components/GameRoomCanvas.vue';
import { useToasts } from '@/composables/useToasts';

/**
 * Downloads the current drawing of a `GameRoomCanvas` as a PNG image, disabling the action while the canvas is blank
 * or a snapshot is already being exported.
 */
export function useCanvasDownload(canvasRef: Ref<InstanceType<typeof GameRoomCanvas> | null>, filename = 'gribouille-drawing.png') {
    const { t } = useI18n();
    const { showToast } = useToasts();

    const isDownloading = ref(false);
    const isBlank = computed(() => canvasRef.value?.isCanvasBlank ?? true);

    async function download(): Promise<void> {
        if (!canvasRef.value || isDownloading.value) {
            return;
        }
        isDownloading.value = true;
        try {
            const blob = await canvasRef.value.snapshot();
            if (!blob) {
                return;
            }
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = filename;
            document.body.append(link);
            link.click();
            link.remove();
            URL.revokeObjectURL(url);
            showToast(t('draw.downloaded'));
        } finally {
            isDownloading.value = false;
        }
    }

    return {
        isDownloading,
        isBlank,
        download,
    };
}
