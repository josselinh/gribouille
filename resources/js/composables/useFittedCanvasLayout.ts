import { onUnmounted, ref, toValue, watch, type MaybeRefOrGetter } from 'vue';
import type { ToolsColumnLayout } from '@/lib/drawing';

const BUTTON_HEIGHT_PX = 34;
const CHAT_BUTTON_COLUMN_HEIGHT_PX = 38;
const SHORT_CHAT_BUTTON_HEIGHT_PX = 34;

const SPACIOUS_COLUMN: ToolsColumnLayout = { columns: 3, buttonPx: 48, swatchPx: 40, gapPx: 8, groupGapPx: 12, showShadeLabels: true };
const MEDIUM_COLUMN: ToolsColumnLayout = { columns: 3, buttonPx: 40, swatchPx: 34, gapPx: 6, groupGapPx: 10, showShadeLabels: true };
const COMPACT_COLUMN: ToolsColumnLayout = { columns: 3, buttonPx: 36, swatchPx: 30, gapPx: 4, groupGapPx: 8, showShadeLabels: false };
const WIDE_SHORT_COLUMN: ToolsColumnLayout = { columns: 9, buttonPx: 42, swatchPx: 44, gapPx: 6, groupGapPx: 12, showShadeLabels: true, fillWidth: true, minWidthPx: 320 };
const WIDE_TIGHT_SHORT_COLUMN: ToolsColumnLayout = { columns: 9, buttonPx: 36, swatchPx: 34, gapPx: 5, groupGapPx: 8, showShadeLabels: true, fillWidth: true, minWidthPx: 320 };
const SHORT_COLUMN: ToolsColumnLayout = { columns: 6, buttonPx: 34, swatchPx: 30, gapPx: 5, groupGapPx: 8, showShadeLabels: true, fillWidth: true, minWidthPx: 204 };
const TIGHT_SHORT_COLUMN: ToolsColumnLayout = { columns: 6, buttonPx: 30, swatchPx: 26, gapPx: 4, groupGapPx: 6, showShadeLabels: true, fillWidth: true, minWidthPx: 196 };

function columnInnerWidth(layout: ToolsColumnLayout): number {
    return layout.minWidthPx ?? layout.columns * layout.buttonPx + (layout.columns - 1) * layout.gapPx;
}

export function columnReservedWidth(layout: ToolsColumnLayout): number {
    return columnInnerWidth(layout) + 8;
}

function columnHeight(layout: ToolsColumnLayout): number {
    if (layout.columns === 9) {
        return layout.buttonPx + layout.groupGapPx + (layout.swatchPx - 8) + layout.gapPx * 2 + layout.swatchPx + layout.groupGapPx + 42;
    }
    if (layout.columns === 6) {
        return 2 * layout.buttonPx + layout.gapPx + layout.groupGapPx + layout.swatchPx + layout.gapPx + 2 * layout.swatchPx + layout.gapPx + layout.groupGapPx + SHORT_CHAT_BUTTON_HEIGHT_PX;
    }

    return (
        3 * layout.buttonPx +
        2 * layout.gapPx +
        layout.groupGapPx +
        (layout.swatchPx - 2) +
        layout.gapPx +
        (layout.showShadeLabels ? 34 : 28) +
        layout.gapPx +
        3 * layout.swatchPx +
        2 * layout.gapPx +
        layout.groupGapPx +
        CHAT_BUTTON_COLUMN_HEIGHT_PX
    );
}

function splitColumnHeight(layout: ToolsColumnLayout): number {
    return (
        (layout.swatchPx - 2) +
        layout.gapPx +
        (layout.showShadeLabels ? 34 : 28) +
        layout.gapPx +
        3 * layout.swatchPx +
        2 * layout.gapPx +
        layout.groupGapPx +
        CHAT_BUTTON_COLUMN_HEIGHT_PX
    );
}

/**
 * Measures the canvas area (`canvasArea`) and chooses whether the drawer's tools stand in a column beside the canvas
 * (expanding buttons and gaps when spare horizontal room allows, without shrinking the canvas) or under it.
 */
export function useFittedCanvasLayout(options?: { isSplit?: MaybeRefOrGetter<boolean>; compactRowHeight?: number }) {
    const canvasArea = ref<HTMLElement | null>(null);
    const leavesMoreRoomBelow = ref(false);
    const toolsRowHeight = ref(0);
    const toolsLayout = ref<ToolsColumnLayout>(COMPACT_COLUMN);
    let lastSize: { width: number; height: number } | null = null;

    function reservedWidth(layout: ToolsColumnLayout): number {
        const single = columnReservedWidth(layout);

        return toValue(options?.isSplit) ? single * 2 : single;
    }

    function recompute(width: number, height: number): void {
        if (options?.compactRowHeight !== undefined) {
            toolsRowHeight.value = options.compactRowHeight;
        } else {
            const rowToolPx = width < 360 ? 28 : width < 400 ? 32 : width < 640 ? 36 : 40;
            const rowSwatchPx = width < 360 ? 32 : 36;
            toolsRowHeight.value = rowToolPx + 8 + 34 + 8 + rowSwatchPx + 8 + BUTTON_HEIGHT_PX + 10;
        }

        const isSplit = Boolean(toValue(options?.isSplit));
        const freeWidth = Math.max(0, width - (height * 4) / 3);

        if (isSplit) {
            leavesMoreRoomBelow.value =
                Math.min(width, ((height - toolsRowHeight.value) * 4) / 3) > Math.min(width - reservedWidth(COMPACT_COLUMN), (height * 4) / 3);
            toolsLayout.value =
                [SPACIOUS_COLUMN, MEDIUM_COLUMN, COMPACT_COLUMN].find(
                    (preset) => reservedWidth(preset) <= freeWidth && splitColumnHeight(preset) <= height,
                ) ?? COMPACT_COLUMN;

            return;
        }

        const minCol = columnHeight(COMPACT_COLUMN) <= height
            ? COMPACT_COLUMN
            : columnHeight(SHORT_COLUMN) <= height
              ? SHORT_COLUMN
              : TIGHT_SHORT_COLUMN;
        leavesMoreRoomBelow.value = Math.min(width, ((height - toolsRowHeight.value) * 4) / 3) > Math.min(width - reservedWidth(minCol), (height * 4) / 3);

        const wideShort = columnHeight(WIDE_SHORT_COLUMN) <= height ? WIDE_SHORT_COLUMN : WIDE_TIGHT_SHORT_COLUMN;
        if (columnHeight(SPACIOUS_COLUMN) <= height) {
            toolsLayout.value =
                [SPACIOUS_COLUMN, MEDIUM_COLUMN, COMPACT_COLUMN].find(
                    (preset) => reservedWidth(preset) <= freeWidth && columnHeight(preset) <= height,
                ) ?? COMPACT_COLUMN;
        } else if (reservedWidth(wideShort) <= freeWidth) {
            toolsLayout.value = wideShort;
        } else {
            toolsLayout.value =
                [MEDIUM_COLUMN, COMPACT_COLUMN].find(
                    (preset) => reservedWidth(preset) <= freeWidth && columnHeight(preset) <= height,
                ) ?? minCol;
        }
    }

    const canvasAreaObserver = new ResizeObserver(([entry]) => {
        if (!entry || entry.contentRect.width === 0 || entry.contentRect.height === 0) {
            return;
        }
        lastSize = { width: entry.contentRect.width, height: entry.contentRect.height };
        recompute(lastSize.width, lastSize.height);
    });

    watch(
        () => toValue(options?.isSplit),
        () => {
            if (lastSize) {
                recompute(lastSize.width, lastSize.height);
            }
        },
    );

    watch(canvasArea, (element) => {
        canvasAreaObserver.disconnect();
        if (element) {
            canvasAreaObserver.observe(element);
        }
    });

    onUnmounted(() => canvasAreaObserver.disconnect());

    return {
        canvasArea,
        leavesMoreRoomBelow,
        toolsRowHeight,
        toolsLayout,
        columnReservedWidth: reservedWidth,
    };
}
