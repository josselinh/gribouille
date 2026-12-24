<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import type { RoomChannel } from '@/composables/useGameRoom';
import { BRUSH_SIZES, CANVAS_HEIGHT, CANVAS_WIDTH, clearCanvas, exportDrawing } from '@/lib/drawing';
import type { GameImpostorStroke } from '@/types/models';

/**
 * Shared 800×600 canvas for Impostor mode: always fits fully inside its parent (`[container-type:size]`, aligned top),
 * replays committed strokes, previews live strokes over Reverb whisper, and lets the active drawer add one stroke.
 */
const props = defineProps<{
    roundId: string;
    channel: RoomChannel | null;
    strokes: GameImpostorStroke[];
    canDraw: boolean;
    myColor: string;
    currentDrawerId: string | null;
    highlightedAuthorId?: string | null;
}>();

const emit = defineEmits<{
    submitStroke: [points: number[], size: number];
}>();

const canvas = ref<HTMLCanvasElement | null>(null);
const canvasArea = ref<HTMLElement | null>(null);
const size = ref<number>(BRUSH_SIZES[1]);
const leavesMoreRoomBelow = ref(false);
const wideLandscapeQuery = window.matchMedia('(min-width: 640px) and (orientation: landscape) and (min-height: 501px)');
const isWideLandscape = ref(wideLandscapeQuery.matches);
const isColumn = computed(() => props.canDraw && isWideLandscape.value && !leavesMoreRoomBelow.value);
const isBelowCompact = computed(() => props.canDraw && isWideLandscape.value && leavesMoreRoomBelow.value);

const TOOLS_ROW_HEIGHT_PX = 40;
const TOOLS_COLUMN_WIDTH_PX = 44;

const onWideLandscapeChange = (event: MediaQueryListEvent): void => {
    isWideLandscape.value = event.matches;
};

let canvasAreaObserver: ResizeObserver | null = null;
let context: CanvasRenderingContext2D | null = null;
let localPoints: number[] | null = null;
let liveStroke: { authorId: string; color: string; size: number; points: number[] } | null = null;
let lastWhisperAt = 0;
let submittedThisTurn = false;

function drawPolyline(ctx: CanvasRenderingContext2D, color: string, lineSize: number, points: number[], alpha: number): void {
    if (points.length < 2) {
        return;
    }
    ctx.save();
    ctx.globalAlpha = alpha;
    ctx.strokeStyle = color;
    ctx.fillStyle = color;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.lineWidth = lineSize;

    if (points.length === 2) {
        ctx.beginPath();
        ctx.arc(points[0]!, points[1]!, lineSize / 2, 0, Math.PI * 2);
        ctx.fill();
    } else {
        ctx.beginPath();
        ctx.moveTo(points[0]!, points[1]!);
        for (let index = 2; index < points.length; index += 2) {
            ctx.lineTo(points[index]!, points[index + 1]!);
        }
        ctx.stroke();
    }
    ctx.restore();
}

function render(options?: { ignoreHighlight?: boolean; includeLive?: boolean }): void {
    if (!context) {
        return;
    }
    clearCanvas(context);
    const highlight = options?.ignoreHighlight ? null : (props.highlightedAuthorId ?? null);
    const includeLive = options?.includeLive ?? true;

    for (const stroke of props.strokes) {
        drawPolyline(context, stroke.color, stroke.size, stroke.points, highlight === null || stroke.author_id === highlight ? 1 : 0.16);
    }
    if (includeLive && liveStroke && liveStroke.points.length >= 2) {
        drawPolyline(context, liveStroke.color, liveStroke.size, liveStroke.points, highlight === null || liveStroke.authorId === highlight ? 1 : 0.16);
    }
    if (includeLive && localPoints && localPoints.length >= 2) {
        drawPolyline(context, props.myColor, size.value, localPoints, 1);
    }
}

function logicalPoint(event: PointerEvent): [number, number] {
    const rect = canvas.value!.getBoundingClientRect();

    return [
        Math.round(Math.min(CANVAS_WIDTH, Math.max(0, ((event.clientX - rect.left) / rect.width) * CANVAS_WIDTH))),
        Math.round(Math.min(CANVAS_HEIGHT, Math.max(0, ((event.clientY - rect.top) / rect.height) * CANVAS_HEIGHT))),
    ];
}

function whisperLive(points: number[]): void {
    if (!props.channel) {
        return;
    }
    const now = Date.now();
    if (now - lastWhisperAt < 75 && points.length > 2) {
        return;
    }
    lastWhisperAt = now;
    props.channel.whisper('impostor-stroke', { r: props.roundId, c: props.myColor, s: size.value, p: points.slice(-1200) });
}

function onPointerDown(event: PointerEvent): void {
    if (!props.canDraw || submittedThisTurn || localPoints !== null || event.button > 0 || !canvas.value) {
        return;
    }
    event.preventDefault();
    const [x, y] = logicalPoint(event);
    localPoints = [x, y];
    canvas.value.setPointerCapture(event.pointerId);
    render();
    whisperLive(localPoints);
}

function onPointerMove(event: PointerEvent): void {
    if (localPoints === null) {
        return;
    }
    for (const pointEvent of event.getCoalescedEvents?.() ?? [event]) {
        const [x, y] = logicalPoint(pointEvent);
        const lastX = localPoints[localPoints.length - 2]!;
        const lastY = localPoints[localPoints.length - 1]!;
        if (Math.abs(x - lastX) + Math.abs(y - lastY) >= 2 && localPoints.length < 3998) {
            localPoints.push(x, y);
        }
    }
    render();
    whisperLive(localPoints);
}

function onPointerUp(): void {
    if (localPoints === null || submittedThisTurn) {
        return;
    }
    const points = [...localPoints];
    localPoints = null;
    submittedThisTurn = true;
    render();
    emit('submitStroke', points, size.value);
}

function onRemoteStroke(data: { r?: string; c?: string; s?: number; p?: number[] }, meta?: { user_id?: string }): void {
    if (data.r !== props.roundId || !Array.isArray(data.p) || !meta?.user_id || meta.user_id !== props.currentDrawerId) {
        return;
    }
    liveStroke = {
        authorId: meta.user_id,
        color: typeof data.c === 'string' ? data.c : '#000000',
        size: typeof data.s === 'number' ? data.s : BRUSH_SIZES[1],
        points: data.p,
    };
    render();
}

function listen(channel: RoomChannel): void {
    channel.listenForWhisper('impostor-stroke', onRemoteStroke);
}

function stopListening(channel: RoomChannel): void {
    channel.stopListeningForWhisper('impostor-stroke', onRemoteStroke);
}

async function snapshot(): Promise<Blob | null> {
    if (!canvas.value) {
        return null;
    }
    render({ ignoreHighlight: true, includeLive: false });
    const blob = await exportDrawing(canvas.value);
    render();

    return blob;
}

defineExpose({ snapshot });

watch(
    () => [props.strokes.length, props.currentDrawerId, props.canDraw, props.highlightedAuthorId] as const,
    () => {
        liveStroke = null;
        if (props.canDraw) {
            submittedThisTurn = false;
        }
        render();
    },
);

watch(
    () => props.channel,
    (channel, previous) => {
        if (previous) {
            stopListening(previous);
        }
        if (channel) {
            listen(channel);
        }
    },
);

onMounted(() => {
    context = canvas.value!.getContext('2d', { willReadFrequently: true });
    if (props.channel) {
        listen(props.channel);
    }
    wideLandscapeQuery.addEventListener('change', onWideLandscapeChange);
    canvasAreaObserver = new ResizeObserver(([entry]) => {
        if (!entry || entry.contentRect.width === 0 || entry.contentRect.height === 0) {
            return;
        }
        const { width, height } = entry.contentRect;
        leavesMoreRoomBelow.value =
            Math.min(width, ((height - TOOLS_ROW_HEIGHT_PX) * 4) / 3) >
            Math.min(width - TOOLS_COLUMN_WIDTH_PX, (height * 4) / 3);
    });
    if (canvasArea.value) {
        canvasAreaObserver.observe(canvasArea.value);
    }
    render();
});

onUnmounted(() => {
    wideLandscapeQuery.removeEventListener('change', onWideLandscapeChange);
    canvasAreaObserver?.disconnect();
    if (props.channel) {
        stopListening(props.channel);
    }
});
</script>

<template>
    <div class="flex min-h-0 w-full flex-col gap-2 landscape:flex-1">
        <div
            ref="canvasArea"
            class="flex min-h-0 w-full gap-2 landscape:flex-1"
            :class="[
                isColumn ? 'flex-row items-start justify-center' : 'flex-col',
                isWideLandscape && canDraw ? '[container-type:size]' : '',
            ]"
            :style="
                isWideLandscape && canDraw
                    ? {
                          '--canvas-width': isColumn
                              ? `min(calc(100cqw - ${TOOLS_COLUMN_WIDTH_PX}px), calc(100cqh * 4 / 3))`
                              : `min(100cqw, calc((100cqh - ${TOOLS_ROW_HEIGHT_PX}px) * 4 / 3))`,
                      }
                    : undefined
            "
        >
            <div
                class="flex min-h-0 items-center justify-center"
                :class="
                    isWideLandscape && canDraw
                        ? isColumn
                            ? 'h-full w-(--canvas-width) shrink-0'
                            : 'w-full'
                        : 'w-full [container-type:size] portrait:aspect-[4/3] landscape:flex-1'
                "
            >
                <div
                    class="relative aspect-[4/3] overflow-hidden rounded-lg border border-zinc-300 bg-white shadow-xs dark:border-zinc-600"
                    :class="isWideLandscape && canDraw ? 'w-(--canvas-width)' : 'w-[min(100cqw,calc(100cqh*4/3))]'"
                >
                    <canvas
                        ref="canvas"
                        :width="CANVAS_WIDTH"
                        :height="CANVAS_HEIGHT"
                        class="block size-full touch-none select-none"
                        :class="{ 'cursor-crosshair': canDraw }"
                        :aria-label="$t('room.canvas.label')"
                        role="img"
                        @pointerdown="onPointerDown"
                        @pointermove="onPointerMove"
                        @pointerup="onPointerUp"
                        @pointercancel="onPointerUp"
                        @lostpointercapture="onPointerUp"
                    />
                    <slot name="overlay" />
                </div>
            </div>

            <div
                v-if="canDraw"
                class="flex shrink-0 items-center justify-center gap-2"
                :class="isColumn ? 'w-9 flex-col pt-0.5' : isBelowCompact ? 'w-full' : ''"
                :aria-label="$t('room.tools.label')"
                role="toolbar"
            >
                <span
                    class="size-3.5 shrink-0 rounded-full border border-zinc-300 dark:border-zinc-600"
                    :style="{ backgroundColor: myColor }"
                    :title="$t('room.impostor.oneStrokeHint')"
                />
                <span v-if="!isColumn" class="truncate text-xs font-medium text-zinc-600 dark:text-zinc-400">
                    {{ $t('room.impostor.oneStrokeHint') }}
                </span>
                <div class="flex shrink-0 items-center gap-1" :class="isColumn ? 'flex-col' : ''">
                    <button
                        v-for="brushSize in BRUSH_SIZES"
                        :key="brushSize"
                        type="button"
                        class="flex items-center justify-center rounded-lg border transition-colors phone-landscape:size-7"
                        :class="[
                            isColumn ? 'size-9' : 'size-8',
                            size === brushSize
                                ? 'border-brand-600 bg-brand-50 dark:border-brand-400 dark:bg-brand-950'
                                : 'border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900',
                        ]"
                        :aria-pressed="size === brushSize"
                        :title="$t('room.tools.size', { size: brushSize })"
                        @click="size = brushSize"
                    >
                        <span
                            class="rounded-full bg-zinc-800 dark:bg-zinc-100"
                            :style="{ width: `${Math.max(4, brushSize / 2)}px`, height: `${Math.max(4, brushSize / 2)}px` }"
                        />
                    </button>
                </div>
            </div>
        </div>

        <slot name="footer" />
    </div>
</template>
