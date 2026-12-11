<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { uploadGameDrawing } from '@/api/gamePlays';
import AppIcon from '@/components/AppIcon.vue';
import type { RoomChannel } from '@/composables/useGameRoom';
import {
    BRUSH_SIZES,
    CANVAS_BACKGROUND,
    CANVAS_HEIGHT,
    CANVAS_WIDTH,
    clearCanvas,
    DRAWING_COLORS,
    exportDrawing,
    operationId,
    renderOperation,
    renderOperations,
    renderStrokeFrom,
    type DrawingOperation,
    type DrawingTool,
    type StrokeOperation,
} from '@/lib/drawing';
import type { GameTurn } from '@/types/models';

/**
 * The canvas of the room: the drawer draws on it with their tools (brush, eraser, fill, colours, sizes, undo, clear),
 * the others see the drawing appear. The drawer's device sends its operations to the room as whispers (`draw`), a few
 * times a second; a player arriving during a turn asks for the drawing (`sync-request`), which the drawer's device
 * sends back in parts (`sync`, the whispers being limited in size). The whispers being lost while a device is
 * disconnected, the `draw` ones are numbered within the turn (`n`, the `sync` ones telling the number of the last one
 * they include): a device seeing one missing, or subscribing again to the room after losing its connection, asks for
 * the drawing again. Whispers are only taken from the drawer of the
 * turn, as Reverb tells who sent them (`meta.user_id`), except by a drawer who reloaded their page during their turn:
 * they ask the others for their drawing, and the first player to answer sends it back to them (`to`). Once their turn
 * is over, the drawer's device sends the picture for the gallery.
 */
const props = defineProps<{
    gameId: string;
    channel: RoomChannel | null;
    turn: GameTurn | null;
    myId: string;
    /** While the organizer pauses the play, nobody draws. */
    isPaused?: boolean;
    /** Where the tools go on a phone in landscape (a selector), beside the canvas rather than under it. */
    toolsTarget?: string;
    /**
     * The canvas fits the room the page gives it (a size container giving `--canvas-width`: on a wider screen, and for
     * the drawer everywhere), its tools in a column on its right or, with `toolsBelow`, under it.
     */
    fitted?: boolean;
    /** Once fitted, the tools stand under the canvas (where they leave it more room) rather than in a column. */
    toolsBelow?: boolean;
    /** In a column, the tools stand on this many columns of `TOOLS_CELL_PX` (more when the room is low). */
    toolsColumns?: number;
}>();

/** The width of a column of the tools beside the canvas, a button with its gap. */
const TOOLS_CELL_PX = 40;
/** The grid of the tools in a column beside the canvas. */
const columnGrid = computed(() =>
    props.fitted && !props.toolsBelow ? { gridTemplateColumns: `repeat(${props.toolsColumns ?? 3}, minmax(0, 1fr))` } : undefined,
);

/** Classes of the tools that only apply while they stand in a column beside the fitted canvas. */
const inColumn = (classes: string): string => (props.fitted && !props.toolsBelow ? classes : '');
/** Classes of the tools that only apply while they stand under the fitted canvas. */
const inRow = (classes: string): string => (props.fitted && props.toolsBelow ? classes : '');

/** The tools move beside the canvas on a phone in landscape (the `phone-landscape` variant of `app.css`). */
const phoneLandscapeQuery = window.matchMedia('(orientation: landscape) and (max-height: 500px)');
const isPhoneLandscape = ref(phoneLandscapeQuery.matches);
const onOrientationChange = (event: MediaQueryListEvent): void => {
    isPhoneLandscape.value = event.matches;
};


/** An operation as sent to the room: compact, as the whispers are limited in size. */
type WireOperation =
    | { a: 'start'; id: string; c: string; s: number; p: number[] }
    | { a: 'more'; id: string; p: number[] }
    | { a: 'fill'; id: string; c: string; x: number; y: number }
    | { a: 'clear'; id: string }
    | { a: 'undo' };

interface WhisperMeta {
    user_id?: string;
}

/** How often the drawer's device sends what was drawn meanwhile. */
const FLUSH_INTERVAL_MS = 80;
/** Characters of the drawing per part of a `sync` whisper (Reverb refuses messages over 10 KB). */
const SYNC_PART_LENGTH = 7000;
/** How often a player who arrived during a turn asks for the drawing again until they get it. */
const SYNC_RETRY_MS = 3000;
/** Longest wait of a player before giving a returning drawer their drawing, so that one player only answers. */
const SYNC_ANSWER_MAX_DELAY_MS = 800;

const canvas = ref<HTMLCanvasElement | null>(null);
let context: CanvasRenderingContext2D | null = null;

const operations: DrawingOperation[] = [];
const operationsCount = ref(0);
let currentStroke: StrokeOperation | null = null;
let pending: WireOperation[] = [];
let isSynced = true;
let syncParts: string[] = [];
let syncSenderId: string | null = null;
let syncRetryTimer: number | undefined;
let syncAnswerTimer: number | undefined;
let flushTimer: number | undefined;
let uploadedTurnId: string | null = null;
/** The number of the last `draw` whisper of the turn: sent by the drawer's device, received by the others. */
let sentCount = 0;
let receivedCount = 0;

const tool = ref<DrawingTool>('brush');
const color = ref<string>(DRAWING_COLORS[0]);
const size = ref<number>(BRUSH_SIZES[1]);

const isDrawing = computed(() => props.turn?.status === 'drawing' && props.turn.drawer_id === props.myId);
/** Whether the drawer may draw now: not while the play is paused. */
const canDraw = computed(() => isDrawing.value && !props.isPaused);
/**
 * Whether what the page puts after the tools shows: for the drawer of the turn, also while the play is paused (their
 * tools hidden), when the chat stays open to everyone.
 */
const showsToolsEnd = computed(
    () => props.turn !== null && props.turn.drawer_id === props.myId && props.turn.status !== 'ended' && (canDraw.value || props.isPaused),
);
const turnId = computed(() => props.turn?.id ?? null);

/** The drawing as this device shows it, for a report. */
async function snapshot(): Promise<Blob | null> {
    if (!canvas.value) {
        return null;
    }
    render();

    return exportDrawing(canvas.value);
}

defineExpose({ snapshot });

function render(): void {
    if (context) {
        renderOperations(context, operations);
    }
    operationsCount.value = operations.length;
}

/**
 * Starts the canvas of a turn: blank, or, for a player entering the room during it, waiting for its drawing (from the
 * drawer, or from the others for a drawer coming back to their turn).
 */
function resetForTurn(isEntering: boolean): void {
    operations.length = 0;
    currentStroke = null;
    pending = [];
    sentCount = 0;
    receivedCount = 0;
    stopSyncing();
    render();
    const turn = props.turn;
    isSynced = turn === null || turn.status !== 'drawing' || (turn.drawer_id === props.myId && !isEntering);
    if (!isSynced) {
        startSyncing();
    }
}

/** Asks for the drawing of the turn until it comes, what this device shows being incomplete. */
function startSyncing(): void {
    stopSyncing();
    isSynced = false;
    requestSync();
    syncRetryTimer = window.setInterval(() => (isSynced ? window.clearInterval(syncRetryTimer) : requestSync()), SYNC_RETRY_MS);
}

/** Whether this device watches the turn being drawn, rather than drawing it. */
function watchesDrawing(): boolean {
    return props.turn !== null && props.turn.status === 'drawing' && props.turn.drawer_id !== props.myId;
}

function stopSyncing(): void {
    syncParts = [];
    syncSenderId = null;
    window.clearInterval(syncRetryTimer);
    window.clearTimeout(syncAnswerTimer);
}

function requestSync(): void {
    if (props.channel && turnId.value) {
        props.channel.whisper('sync-request', { t: turnId.value });
    }
}

/* Drawing, on the drawer's device. */

function logicalPoint(event: PointerEvent): [number, number] {
    const rect = canvas.value!.getBoundingClientRect();

    return [
        Math.round(Math.min(CANVAS_WIDTH, Math.max(0, ((event.clientX - rect.left) / rect.width) * CANVAS_WIDTH))),
        Math.round(Math.min(CANVAS_HEIGHT, Math.max(0, ((event.clientY - rect.top) / rect.height) * CANVAS_HEIGHT))),
    ];
}

function onPointerDown(event: PointerEvent): void {
    if (!canDraw.value || context === null || event.button > 0) {
        return;
    }
    event.preventDefault();
    // A returning drawer drawing before getting their drawing back starts again from what they see.
    if (!isSynced) {
        isSynced = true;
        stopSyncing();
    }
    const [x, y] = logicalPoint(event);
    if (tool.value === 'fill') {
        const fill: DrawingOperation = {
            id: operationId(),
            kind: 'fill',
            color: color.value,
            x,
            y,
        };
        operations.push(fill);
        renderOperation(context, fill);
        operationsCount.value = operations.length;
        queue({ a: 'fill', id: fill.id, c: fill.color, x, y });

        return;
    }
    canvas.value!.setPointerCapture(event.pointerId);
    currentStroke = {
        id: operationId(),
        kind: 'stroke',
        color: tool.value === 'eraser' ? CANVAS_BACKGROUND : color.value,
        size: size.value,
        points: [x, y],
    };
    operations.push(currentStroke);
    renderStrokeFrom(context, currentStroke, 0);
    operationsCount.value = operations.length;
    queue({
        a: 'start',
        id: currentStroke.id,
        c: currentStroke.color,
        s: currentStroke.size,
        p: [x, y],
    });
}

function onPointerMove(event: PointerEvent): void {
    if (currentStroke === null || context === null) {
        return;
    }
    const stroke = currentStroke;
    const added: number[] = [];
    for (const pointEvent of event.getCoalescedEvents?.() ?? [event]) {
        const [x, y] = logicalPoint(pointEvent);
        const lastX = stroke.points[stroke.points.length - 2]!;
        const lastY = stroke.points[stroke.points.length - 1]!;
        if (Math.abs(x - lastX) + Math.abs(y - lastY) >= 2) {
            stroke.points.push(x, y);
            added.push(x, y);
        }
    }
    if (added.length > 0) {
        renderStrokeFrom(context, stroke, stroke.points.length / 2 - added.length / 2);
        queue({ a: 'more', id: stroke.id, p: added });
    }
}

function onPointerUp(): void {
    currentStroke = null;
}

function undo(): void {
    if (currentStroke !== null || operations.length === 0) {
        return;
    }
    operations.pop();
    render();
    queue({ a: 'undo' });
}

function clear(): void {
    if (operations.length === 0 || operations[operations.length - 1]!.kind === 'clear') {
        return;
    }
    const operation: DrawingOperation = { id: operationId(), kind: 'clear' };
    operations.push(operation);
    render();
    queue({ a: 'clear', id: operation.id });
}

/** Adds an operation to those to send, merging the points of a stroke being drawn. */
function queue(operation: WireOperation): void {
    const last = pending[pending.length - 1];
    if (operation.a === 'more' && last !== undefined && (last.a === 'more' || last.a === 'start') && last.id === operation.id) {
        last.p.push(...operation.p);
    } else {
        pending.push(operation);
    }
}

function flush(): void {
    if (pending.length === 0 || props.channel === null || turnId.value === null) {
        return;
    }
    sentCount++;
    props.channel.whisper('draw', { t: turnId.value, n: sentCount, ops: pending });
    pending = [];
}

/**
 * Sends the whole drawing to a player who arrived during the turn, in parts: the drawer to anyone, the others (one of
 * them, after a random wait) to a drawer who came back.
 */
function onSyncRequest(data: { t?: string }, meta?: WhisperMeta): void {
    if (!isSynced || data.t !== turnId.value || props.channel === null || props.turn === null) {
        return;
    }
    if (isDrawing.value) {
        flush();
        sendDrawing(null);
    } else if (meta?.user_id === props.turn.drawer_id) {
        window.clearTimeout(syncAnswerTimer);
        syncAnswerTimer = window.setTimeout(() => sendDrawing(props.turn?.drawer_id ?? null), Math.random() * SYNC_ANSWER_MAX_DELAY_MS);
    }
}

function sendDrawing(to: string | null): void {
    if (props.channel === null || turnId.value === null) {
        return;
    }
    const serialized = JSON.stringify(operations);
    const total = Math.max(1, Math.ceil(serialized.length / SYNC_PART_LENGTH));
    for (let part = 0; part < total; part++) {
        props.channel.whisper('sync', {
            t: turnId.value,
            to,
            n: isDrawing.value ? sentCount : receivedCount,
            part,
            total,
            data: serialized.slice(part * SYNC_PART_LENGTH, (part + 1) * SYNC_PART_LENGTH),
        });
    }
}

/* Watching, on the other devices. */

function isFromDrawer(meta: WhisperMeta | undefined, data: { t?: string }): boolean {
    return props.turn !== null && meta?.user_id === props.turn.drawer_id && data.t === props.turn.id && props.turn.drawer_id !== props.myId;
}

function onDraw(data: { t?: string; n?: number; ops?: WireOperation[] }, meta?: WhisperMeta): void {
    if (!isFromDrawer(meta, data) || !isSynced || !Array.isArray(data.ops) || context === null) {
        return;
    }
    // A whisper went missing (or the drawer came back and started again): the whole drawing is asked for.
    if (typeof data.n === 'number') {
        if (data.n !== receivedCount + 1) {
            startSyncing();

            return;
        }
        receivedCount = data.n;
    }
    for (const operation of data.ops) {
        applyWireOperation(operation);
    }
    operationsCount.value = operations.length;
}

function applyWireOperation(operation: WireOperation): void {
    if (context === null) {
        return;
    }
    if (operation.a === 'start') {
        const stroke: StrokeOperation = {
            id: operation.id,
            kind: 'stroke',
            color: operation.c,
            size: operation.s,
            points: [...operation.p],
        };
        operations.push(stroke);
        renderStrokeFrom(context, stroke, 0);
    } else if (operation.a === 'more') {
        const stroke = lastStroke(operation.id);
        if (stroke) {
            const from = stroke.points.length / 2;
            stroke.points.push(...operation.p);
            renderStrokeFrom(context, stroke, from);
        }
    } else if (operation.a === 'fill') {
        const fill: DrawingOperation = {
            id: operation.id,
            kind: 'fill',
            color: operation.c,
            x: operation.x,
            y: operation.y,
        };
        operations.push(fill);
        renderOperation(context, fill);
    } else if (operation.a === 'clear') {
        operations.push({ id: operation.id, kind: 'clear' });
        clearCanvas(context);
    } else {
        operations.pop();
        renderOperations(context, operations);
    }
}

function lastStroke(id: string): StrokeOperation | null {
    for (let index = operations.length - 1; index >= 0; index--) {
        const candidate = operations[index]!;
        if (candidate.kind === 'stroke' && candidate.id === id) {
            return candidate;
        }
    }

    return null;
}

function onSync(data: { t?: string; to?: string | null; n?: number; part?: number; total?: number; data?: string }, meta?: WhisperMeta): void {
    if (props.turn === null || data.t !== props.turn.id) {
        return;
    }
    // Another player already gives the returning drawer their drawing.
    if (data.to === props.turn.drawer_id && meta?.user_id !== props.myId) {
        window.clearTimeout(syncAnswerTimer);
    }
    const isForMe = props.turn.drawer_id === props.myId ? data.to === props.myId && meta?.user_id !== undefined : isFromDrawer(meta, data);
    if (!isForMe || isSynced || typeof data.part !== 'number' || typeof data.total !== 'number' || typeof data.data !== 'string') {
        return;
    }
    // The parts of the first player answering only.
    syncSenderId ??= meta?.user_id ?? null;
    if (meta?.user_id !== syncSenderId) {
        return;
    }
    syncParts[data.part] = data.data;
    if (syncParts.filter((part) => part !== undefined).length < data.total) {
        return;
    }
    try {
        const received = JSON.parse(syncParts.join('')) as DrawingOperation[];
        operations.splice(0, operations.length, ...received);
        const count = typeof data.n === 'number' ? data.n : 0;
        if (props.turn.drawer_id === props.myId) {
            sentCount = count;
        } else {
            receivedCount = count;
        }
        isSynced = true;
        stopSyncing();
        render();
    } catch {
        syncParts = [];
        syncSenderId = null;
    }
}

/* The gallery: the drawer's device sends the picture once their turn is over. */

watch(
    () => props.turn?.status,
    async (status) => {
        const turn = props.turn;
        if (
            status !== 'ended' ||
            turn === null ||
            turn.drawer_id !== props.myId ||
            turn.word === null ||
            uploadedTurnId === turn.id ||
            operations.length === 0 ||
            !canvas.value
        ) {
            return;
        }
        uploadedTurnId = turn.id;
        currentStroke = null;
        flush();
        render();
        const picture = await exportDrawing(canvas.value);
        if (picture) {
            void uploadGameDrawing(props.gameId, turn.id, picture).catch(() => undefined);
        }
    },
);

watch(turnId, (current, previous) => {
    if (current !== previous) {
        resetForTurn(false);
    }
});

function listen(channel: RoomChannel): void {
    channel.listenForWhisper('draw', onDraw).listenForWhisper('sync', onSync).listenForWhisper('sync-request', onSyncRequest);
    // A whisper sent before the subscription is confirmed is lost: the drawing is asked again once it is, and once
    // subscribed again after a lost connection, those of the drawer sent meanwhile being lost too.
    channel.subscribed(() => {
        if (!isSynced) {
            requestSync();
        } else if (watchesDrawing()) {
            startSyncing();
        }
    });
}

function stopListening(channel: RoomChannel): void {
    channel.stopListeningForWhisper('draw', onDraw).stopListeningForWhisper('sync', onSync).stopListeningForWhisper('sync-request', onSyncRequest);
}

watch(
    () => props.channel,
    (channel, previous) => {
        if (previous) {
            stopListening(previous);
        }
        if (channel) {
            listen(channel);
            if (!isSynced) {
                requestSync();
            }
        }
    },
);

onMounted(() => {
    context = canvas.value!.getContext('2d', { willReadFrequently: true });
    if (props.channel) {
        listen(props.channel);
    }
    resetForTurn(true);
    flushTimer = window.setInterval(flush, FLUSH_INTERVAL_MS);
    phoneLandscapeQuery.addEventListener('change', onOrientationChange);
});

onUnmounted(() => {
    window.clearInterval(flushTimer);
    phoneLandscapeQuery.removeEventListener('change', onOrientationChange);
    stopSyncing();
    if (props.channel) {
        stopListening(props.channel);
    }
});

const toolButtonClass = (isActive: boolean): string =>
    [
        'flex size-8 shrink-0 items-center sm:size-9 justify-center rounded-lg border text-zinc-700 dark:text-zinc-200',
        isActive
            ? 'border-brand-600 bg-brand-50 dark:border-brand-400 dark:bg-brand-950'
            : 'border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900',
    ].join(' ');
</script>

<template>
    <!-- Fitted, the canvas takes the width the page gives it (`--canvas-width`), its tools in a column on its right or under
         it; otherwise, in portrait, the tools stand under the canvas, and on a phone in landscape, the canvas takes the
         whole height, keeping its proportions (size container), and its tools move to the place the page gives them
         (`toolsTarget`, above the chat). -->
    <div
        class="flex flex-col gap-2"
        :class="[fitted ? 'h-full' : 'phone-landscape:h-full phone-landscape:[container-type:size]', inColumn('flex-row items-start')]"
    >
        <canvas
            ref="canvas"
            :width="CANVAS_WIDTH"
            :height="CANVAS_HEIGHT"
            class="aspect-[4/3] min-w-0 touch-none rounded-lg border border-zinc-200 bg-white select-none dark:border-zinc-700"
            :class="[fitted ? 'w-(--canvas-width)' : 'mx-auto w-full phone-landscape:w-[min(100cqw,calc(100cqh*4/3))]', { 'cursor-crosshair': canDraw }]"
            :aria-label="$t('room.canvas.label')"
            role="img"
            @pointerdown="onPointerDown"
            @pointermove="onPointerMove"
            @pointerup="onPointerUp"
            @pointercancel="onPointerUp"
            @lostpointercapture="onPointerUp"
        />

        <!-- The tools of the drawer, then what the page puts after them, once fitted (in a column centred between the canvas
             and the edge of the room, or under it); not fitted, on a phone in landscape, they have moved out of it. -->
        <div
            class="flex flex-col"
            :class="[
                fitted ? (toolsBelow ? '' : 'mx-auto shrink-0') : 'phone-landscape:hidden',
                { hidden: !canDraw && !(showsToolsEnd && fitted) },
            ]"
            :style="fitted && !toolsBelow ? { width: `${(toolsColumns ?? 3) * TOOLS_CELL_PX - 4}px` } : undefined"
        >
            <Teleport v-if="canDraw" :to="toolsTarget" :disabled="!toolsTarget || !isPhoneLandscape || fitted" defer>
                <div class="flex flex-col gap-2" :aria-label="$t('room.tools.label')" role="toolbar">
                    <div class="relative flex items-center gap-1 overflow-x-auto [scrollbar-width:none] sm:gap-1.5 phone-landscape:flex-wrap phone-landscape:overflow-visible"
                        :class="[inColumn('grid! gap-1! overflow-visible'), inRow('flex-wrap overflow-visible')]"
                        :style="columnGrid"
                    >
                        <button
                            type="button"
                            :class="toolButtonClass(tool === 'brush')"
                            :aria-pressed="tool === 'brush'"
                            :title="$t('room.tools.brush')"
                            @click="tool = 'brush'"
                        >
                            <AppIcon name="brush" />
                            <span class="sr-only">{{ $t('room.tools.brush') }}</span>
                        </button>
                        <button
                            type="button"
                            :class="toolButtonClass(tool === 'eraser')"
                            :aria-pressed="tool === 'eraser'"
                            :title="$t('room.tools.eraser')"
                            @click="tool = 'eraser'"
                        >
                            <AppIcon name="eraser" />
                            <span class="sr-only">{{ $t('room.tools.eraser') }}</span>
                        </button>
                        <button
                            type="button"
                            :class="toolButtonClass(tool === 'fill')"
                            :aria-pressed="tool === 'fill'"
                            :title="$t('room.tools.fill')"
                            @click="tool = 'fill'"
                        >
                            <AppIcon name="fill" />
                            <span class="sr-only">{{ $t('room.tools.fill') }}</span>
                        </button>
                        <span class="mx-1 h-6 w-px shrink-0 bg-zinc-200 phone-landscape:hidden dark:bg-zinc-700" :class="inColumn('hidden')" aria-hidden="true" />
                        <button
                            v-for="brushSize in BRUSH_SIZES"
                            :key="brushSize"
                            type="button"
                            :class="toolButtonClass(size === brushSize)"
                            :aria-pressed="size === brushSize"
                            :title="$t('room.tools.size', { size: brushSize })"
                            @click="size = brushSize"
                        >
                            <span
                                class="rounded-full bg-zinc-800 dark:bg-zinc-100"
                                :style="{
                                    width: `${Math.max(4, brushSize / 2)}px`,
                                    height: `${Math.max(4, brushSize / 2)}px`,
                                }"
                            />
                            <span class="sr-only">{{ $t('room.tools.size', { size: brushSize }) }}</span>
                        </button>
                        <span class="mx-1 h-6 w-px shrink-0 bg-zinc-200 phone-landscape:hidden dark:bg-zinc-700" :class="inColumn('hidden')" aria-hidden="true" />
                        <button type="button" :class="toolButtonClass(false)" :disabled="operationsCount === 0" :title="$t('room.tools.undo')" @click="undo">
                            <AppIcon name="undo" />
                            <span class="sr-only">{{ $t('room.tools.undo') }}</span>
                        </button>
                        <button
                            type="button"
                            :class="toolButtonClass(false)"
                            :disabled="operationsCount === 0"
                            :title="$t('room.tools.clear')"
                            @click="clear"
                        >
                            <AppIcon name="delete" />
                            <span class="sr-only">{{ $t('room.tools.clear') }}</span>
                        </button>
                    </div>
                    <div
                        class="grid grid-cols-8 gap-1.5 sm:flex sm:flex-wrap"
                        :class="[inColumn('grid! gap-1!'), inRow('flex! flex-wrap')]"
                        :style="columnGrid"
                        role="radiogroup" :aria-label="$t('room.tools.colors')">
                        <button
                            v-for="swatch in DRAWING_COLORS"
                            :key="swatch"
                            type="button"
                            role="radio"
                            :aria-checked="color === swatch"
                            :aria-label="swatch"
                            class="h-8 rounded-md border sm:w-8"
                            :class="[
                                inColumn('w-auto!'),
                                inRow('w-8'),
                                color === swatch
                                    ? 'border-brand-600 ring-2 ring-brand-600 dark:border-brand-400 dark:ring-brand-400'
                                    : 'border-zinc-300 dark:border-zinc-600',
                            ]"
                            :style="{ backgroundColor: swatch }"
                            @click="
                                color = swatch;
                                tool = tool === 'eraser' ? 'brush' : tool;
                            "
                        />
                    </div>
                </div>
            </Teleport>
            <!-- What the page puts under the tools of the drawer, on a wider screen only. -->
            <div v-if="showsToolsEnd && fitted && $slots['tools-end']" class="flex gap-2" :class="[toolsBelow ? 'mt-2' : 'flex-col', canDraw && !toolsBelow && 'mt-3']">
                <slot name="tools-end" />
            </div>
        </div>
    </div>
</template>
