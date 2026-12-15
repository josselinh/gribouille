import { ref } from 'vue';
import type { DrawingToolsPosition } from '@/types/models';

const STORAGE_KEY = 'drawingToolsPosition';

function readStoredPosition(): DrawingToolsPosition {
    try {
        const stored = localStorage.getItem(STORAGE_KEY);
        if (stored === 'left' || stored === 'split') {
            return stored;
        }

        return 'right';
    } catch {
        return 'right';
    }
}

const position = ref<DrawingToolsPosition>(readStoredPosition());

export function currentDrawingToolsPosition(): DrawingToolsPosition {
    return position.value;
}

/** Applies the drawing tools position immediately and remembers it on this device. */
export function applyDrawingToolsPosition(nextPosition: DrawingToolsPosition): void {
    position.value = nextPosition;
    try {
        localStorage.setItem(STORAGE_KEY, nextPosition);
    } catch {
        // Private browsing: the choice lasts as long as the page.
    }
}
