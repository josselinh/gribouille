import { computed, type ComputedRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { useToasts } from '@/composables/useToasts';
import { applyDrawingToolsPosition, currentDrawingToolsPosition } from '@/lib/drawingToolsPosition';
import { useAuthStore } from '@/stores/auth';
import type { DrawingToolsPosition } from '@/types/models';

/** The drawing tools position choices, in the order they are offered. */
export const DRAWING_TOOLS_POSITIONS: DrawingToolsPosition[] = ['right', 'left', 'split'];

const NEXT_POSITION: Record<DrawingToolsPosition, DrawingToolsPosition> = {
    right: 'left',
    left: 'split',
    split: 'right',
};

/**
 * Changing where the drawing tools stand beside the canvas: applied at once and remembered on this device;
 * a verified user's choice is also saved on their account (optimistic, reverted on failure), so that it follows
 * them on their next games and other devices.
 */
export function useDrawingToolsPosition(): {
    toolsPosition: ComputedRef<DrawingToolsPosition>;
    changeToolsPosition: (nextPosition: DrawingToolsPosition) => Promise<void>;
    toggleToolsPosition: () => Promise<void>;
} {
    const auth = useAuthStore();
    const { showToast } = useToasts();
    const { t } = useI18n();

    async function changeToolsPosition(nextPosition: DrawingToolsPosition): Promise<void> {
        const previousPosition = currentDrawingToolsPosition();
        if (nextPosition === previousPosition) {
            return;
        }
        applyDrawingToolsPosition(nextPosition);
        if (!auth.isAuthenticated || !auth.isVerified) {
            return;
        }
        try {
            await auth.updatePreferences({ drawing_tools_position: nextPosition });
            showToast(t('profile.preferences.saved'));
        } catch {
            applyDrawingToolsPosition(previousPosition);
            showToast(t('profile.preferences.failed'), 'error');
        }
    }

    function toggleToolsPosition(): Promise<void> {
        return changeToolsPosition(NEXT_POSITION[currentDrawingToolsPosition()]);
    }

    return {
        toolsPosition: computed(currentDrawingToolsPosition),
        changeToolsPosition,
        toggleToolsPosition,
    };
}
