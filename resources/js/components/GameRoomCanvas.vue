<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, onUnmounted, ref, watch } from 'vue';
import { uploadGameDrawing } from '@/api/gamePlays';
import AppIcon, { type IconName } from '@/components/AppIcon.vue';
import type { RoomChannel } from '@/composables/useGameRoom';
import {
    BRUSH_SIZES,
    CANVAS_BACKGROUND,
    CANVAS_HEIGHT,
    CANVAS_WIDTH,
    clearCanvas,
    COLOR_SHADES,
    exportDrawing,
    FIXED_DRAWING_COLORS,
    operationId,
    renderOperation,
    renderOperations,
    renderStrokeFrom,
    SHADED_DRAWING_COLORS,
    type ColorShade,
    type DrawingOperation,
    type DrawingTool,
    type StrokeOperation,
    type ToolsColumnLayout,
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
const props = withDefaults(
    defineProps<{
        gameId?: string;
        channel?: RoomChannel | null;
        turn?: GameTurn | null;
        myId?: string;
        /** Free-draw mode outside a game: always drawable, no WebSocket sync or upload. */
        sandbox?: boolean;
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
        /** When `fitted` and `toolsBelow`, uses a compact 2-row horizontal toolbar (desktop/wide-landscape). */
        compactToolsBelow?: boolean;
        /** In a column beside a fitted canvas, its adaptive button/swatch sizes and gaps. */
        toolsLayout?: ToolsColumnLayout;
    }>(),
    {
        gameId: '',
        channel: null,
        turn: null,
        myId: '',
        sandbox: false,
    },
);

const emit = defineEmits<{ modified: [] }>();

const DEFAULT_TOOLS_LAYOUT: ToolsColumnLayout = {
    columns: 3,
    buttonPx: 36,
    swatchPx: 30,
    gapPx: 4,
    groupGapPx: 8,
    showShadeLabels: false,
};

const layout = computed(() => props.toolsLayout ?? DEFAULT_TOOLS_LAYOUT);
const isColumn = computed(() => props.fitted && !props.toolsBelow);
const isCompactBelow = computed(() => Boolean(props.fitted && props.toolsBelow && props.compactToolsBelow));
const isNineColumn = computed(() => isColumn.value && layout.value.columns === 9);
const columnInnerWidth = computed(() => layout.value.columns * layout.value.buttonPx + (layout.value.columns - 1) * layout.value.gapPx);
const isSpaciousIcons = computed(() => isColumn.value && layout.value.buttonPx >= 44);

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
const lastOperationKind = ref<DrawingOperation['kind'] | null>(null);
let undoneOperations: DrawingOperation[] = [];
const undoneCount = ref(0);
let currentStroke: StrokeOperation | null = null;
let pending: WireOperation[] = [];
let isSynced = true;
let syncParts: string[] = [];
let syncSenderId: string | null = null;
let syncRetryTimer: number | undefined;
let syncAnswerTimer: number | undefined;
let flushTimer: number | undefined;
let uploadedTurnId: string | null = null;
let activeDrawTurnId: string | null = null;
/** The number of the last `draw` whisper of the turn: sent by the drawer's device, received by the others. */
let sentCount = 0;
let receivedCount = 0;

const tool = ref<DrawingTool>('brush');
const shade = ref<ColorShade>('normal');
const color = ref<string>(FIXED_DRAWING_COLORS[0]!.hex);
const size = ref<number>(BRUSH_SIZES[1]);

const visibleShadedColors = computed(() => SHADED_DRAWING_COLORS.map((family) => family.shades[shade.value]));

/** Switches between dark/normal/light shades; if a shaded hue is active, updates it to the same hue in the chosen shade. */
function selectShade(nextShade: ColorShade): void {
    shade.value = nextShade;
    const family = SHADED_DRAWING_COLORS.find((candidate) => Object.values(candidate.shades).some((swatch) => swatch.hex === color.value));
    if (family) {
        color.value = family.shades[nextShade].hex;
    }
}

function selectColor(hex: string): void {
    color.value = hex;
    tool.value = tool.value === 'eraser' ? 'brush' : tool.value;
}

const isDrawing = computed(() => props.sandbox || (props.turn?.status === 'drawing' && props.turn.drawer_id === props.myId));
/** Whether the drawer may draw now: not while the play is paused. */
const canDraw = computed(() => isDrawing.value && !props.isPaused);

const brushCursor = ref<{ x: number; y: number; scale: number } | null>(null);
const showBrushCursor = computed(() => canDraw.value && brushCursor.value !== null && (tool.value === 'brush' || tool.value === 'eraser'));
const brushCursorStyle = computed(() => {
    if (!brushCursor.value) {
        return undefined;
    }
    const diameter = Math.max(4, size.value * brushCursor.value.scale);

    return {
        left: `${brushCursor.value.x}px`,
        top: `${brushCursor.value.y}px`,
        width: `${diameter}px`,
        height: `${diameter}px`,
        backgroundColor: tool.value === 'eraser' ? CANVAS_BACKGROUND : color.value,
    };
});

function updateBrushCursor(event: PointerEvent): void {
    if (!canDraw.value || event.pointerType === 'touch' || !canvas.value) {
        brushCursor.value = null;

        return;
    }
    const rect = canvas.value.getBoundingClientRect();
    if (rect.width === 0) {
        return;
    }
    brushCursor.value = {
        x: event.clientX - rect.left,
        y: event.clientY - rect.top,
        scale: rect.width / CANVAS_WIDTH,
    };
}

function clearBrushCursor(): void {
    brushCursor.value = null;
}
const isCanvasBlank = computed(() => operationsCount.value === 0 || lastOperationKind.value === 'clear');
/** Whether what the page puts after the tools shows: while the drawer draws. */
const showsToolsEnd = computed(() => canDraw.value);
const turnId = computed(() => props.turn?.id ?? null);

/** The drawing as this device shows it, for a report. */
async function snapshot(): Promise<Blob | null> {
    if (!canvas.value) {
        return null;
    }
    render();

    return exportDrawing(canvas.value);
}

/** Clears the canvas and local history (used when moving to a new Telephone drawing step). */
function reset(): void {
    resetForTurn(false);
}

defineExpose({ snapshot, isCanvasBlank, reset });

function clearRedoStack(): void {
    undoneOperations = [];
    undoneCount.value = 0;
}

function render(): void {
    if (context) {
        renderOperations(context, operations);
    }
    operationsCount.value = operations.length;
    lastOperationKind.value = operations[operations.length - 1]?.kind ?? null;
}

/**
 * Starts the canvas of a turn: blank, or, for a player entering the room during it, waiting for its drawing (from the
 * drawer, or from the others for a drawer coming back to their turn).
 */
function resetForTurn(isEntering: boolean): void {
    operations.length = 0;
    clearRedoStack();
    currentStroke = null;
    pending = [];
    sentCount = 0;
    receivedCount = 0;
    stopSyncing();
    render();
    const turn = props.turn;
    isSynced = props.sandbox || turn === null || turn.status !== 'drawing' || (turn.drawer_id === props.myId && !isEntering);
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
    clearRedoStack();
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
        lastOperationKind.value = 'fill';
        queue({ a: 'fill', id: fill.id, c: fill.color, x, y });
        emit('modified');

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
    lastOperationKind.value = 'stroke';
    queue({
        a: 'start',
        id: currentStroke.id,
        c: currentStroke.color,
        s: currentStroke.size,
        p: [x, y],
    });
}

function onPointerMove(event: PointerEvent): void {
    updateBrushCursor(event);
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
    if (currentStroke !== null) {
        currentStroke = null;
        emit('modified');
    }
}

/** Maximum coordinate numbers per wire chunk when replaying a redone stroke (stays well under Reverb's 10 KB limit). */
const MAX_REDO_STROKE_COORDS = 600;

function undo(): void {
    if (currentStroke !== null || operations.length === 0) {
        return;
    }
    undoneOperations.push(operations.pop()!);
    undoneCount.value = undoneOperations.length;
    render();
    queue({ a: 'undo' });
    emit('modified');
}

function redo(): void {
    if (currentStroke !== null || undoneOperations.length === 0 || context === null) {
        return;
    }
    const operation = undoneOperations.pop()!;
    undoneCount.value = undoneOperations.length;
    operations.push(operation);
    renderOperation(context, operation);
    operationsCount.value = operations.length;
    lastOperationKind.value = operation.kind;
    if (operation.kind === 'fill') {
        queue({ a: 'fill', id: operation.id, c: operation.color, x: operation.x, y: operation.y });
    } else if (operation.kind === 'clear') {
        queue({ a: 'clear', id: operation.id });
    } else if (operation.points.length === 0) {
        queue({ a: 'start', id: operation.id, c: operation.color, s: operation.size, p: [] });
    } else {
        for (let offset = 0; offset < operation.points.length; offset += MAX_REDO_STROKE_COORDS) {
            const chunk = operation.points.slice(offset, offset + MAX_REDO_STROKE_COORDS);
            if (offset === 0) {
                queue({ a: 'start', id: operation.id, c: operation.color, s: operation.size, p: chunk });
            } else {
                flush();
                queue({ a: 'more', id: operation.id, p: chunk });
            }
        }
    }
    emit('modified');
}

function clear(): void {
    if (operations.length === 0 || operations[operations.length - 1]!.kind === 'clear') {
        return;
    }
    clearRedoStack();
    const operation: DrawingOperation = { id: operationId(), kind: 'clear' };
    operations.push(operation);
    render();
    queue({ a: 'clear', id: operation.id });
    emit('modified');
}

/** Adds an operation to those to send, merging the points of a stroke being drawn. */
function queue(operation: WireOperation): void {
    if (props.sandbox) {
        return;
    }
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
    lastOperationKind.value = operations[operations.length - 1]?.kind ?? null;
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
            clearRedoStack();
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

function uploadCanvasSnapshot(turnIdToUpload: string): void {
    if (uploadedTurnId === turnIdToUpload || operations.length === 0 || !canvas.value || !props.gameId) {
        return;
    }
    uploadedTurnId = turnIdToUpload;
    currentStroke = null;
    flush();
    render();
    const copy = document.createElement('canvas');
    copy.width = canvas.value.width;
    copy.height = canvas.value.height;
    const copyContext = copy.getContext('2d');
    if (!copyContext) {
        return;
    }
    copyContext.drawImage(canvas.value, 0, 0);
    void exportDrawing(copy).then((picture) => {
        if (picture && props.gameId) {
            void uploadGameDrawing(props.gameId, turnIdToUpload, picture).catch(() => undefined);
        }
    });
}

watch(
    () => [props.turn?.id, props.turn?.status, props.turn?.drawer_id, props.turn?.word, props.turn?.end_reason] as const,
    ([id, status, drawerId, word, endReason]) => {
        if (endReason === 'reported') {
            if (activeDrawTurnId === id) {
                activeDrawTurnId = null;
            }
            return;
        }
        if (id && status === 'drawing' && drawerId === props.myId && word !== null) {
            activeDrawTurnId = id;
        }
    },
    { immediate: true },
);

watch(
    () => props.turn?.status,
    (status) => {
        const turn = props.turn;
        if (
            status !== 'ended' ||
            turn === null ||
            turn.drawer_id !== props.myId ||
            turn.word === null ||
            turn.end_reason === 'reported'
        ) {
            return;
        }
        uploadCanvasSnapshot(turn.id);
    },
);

watch(turnId, (current, previous) => {
    if (current !== previous) {
        if (previous && activeDrawTurnId === previous && uploadedTurnId !== previous) {
            uploadCanvasSnapshot(previous);
        }
        resetForTurn(false);
    }
});

onBeforeUnmount(() => {
    if (activeDrawTurnId && uploadedTurnId !== activeDrawTurnId) {
        uploadCanvasSnapshot(activeDrawTurnId);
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
        'flex shrink-0 items-center justify-center rounded-lg border text-zinc-700 transition-colors duration-150 disabled:opacity-40 dark:text-zinc-200',
        isColumn.value ? 'w-full' : isCompactBelow.value ? 'size-9' : 'size-7 min-[360px]:size-8 min-[400px]:size-9 sm:size-10',
        isActive
            ? 'border-brand-600 bg-brand-50 dark:border-brand-400 dark:bg-brand-950'
            : 'border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900',
    ].join(' ');

const swatchClass = (hex: string): string =>
    [
        'w-full rounded-md border focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400',
        color.value === hex ? 'border-brand-600 ring-2 ring-brand-600 dark:border-brand-400 dark:ring-brand-400' : 'border-zinc-300 dark:border-zinc-600',
    ].join(' ');

const shadeButtonClass = (isActive: boolean): string =>
    [
        'flex items-center justify-center rounded-md px-0.5 font-medium transition-colors duration-150 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400',
        isActive
            ? 'bg-white text-zinc-900 ring-1 ring-zinc-300 dark:bg-zinc-900 dark:text-zinc-100 dark:ring-zinc-600'
            : 'text-zinc-600 hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-zinc-100',
    ].join(' ');

const SHADE_ICONS: Record<ColorShade, IconName> = {
    dark: 'shade-dark',
    normal: 'shade-normal',
    light: 'shade-light',
};
</script>

<template>
    <!-- Fitted, the canvas takes the width the page gives it (`--canvas-width`), its tools in a column on its right or under
         it; otherwise, in portrait, the tools stand under the canvas, and on a phone in landscape, the canvas takes the
         whole height, keeping its proportions (size container), and its tools move to the place the page gives them
         (`toolsTarget`, above the chat). -->
    <div
        class="flex gap-2"
        :class="[
            fitted ? 'h-full' : 'phone-landscape:h-full phone-landscape:[container-type:size]',
            isColumn ? 'flex-row items-start' : 'flex-col',
        ]"
    >
        <div
            class="relative aspect-[4/3] min-w-0 shrink-0"
            :class="[
                fitted ? (toolsBelow ? 'mx-auto w-(--canvas-width)' : 'w-(--canvas-width)') : 'mx-auto w-full phone-landscape:w-[min(100cqw,calc(100cqh*4/3))]',
            ]"
        >
            <canvas
                ref="canvas"
                :width="CANVAS_WIDTH"
                :height="CANVAS_HEIGHT"
                class="block size-full touch-none rounded-lg border border-zinc-300 bg-white shadow-xs select-none dark:border-zinc-600"
                :class="{ 'cursor-none': showBrushCursor, 'cursor-crosshair': canDraw && !showBrushCursor }"
                :aria-label="$t('room.canvas.label')"
                role="img"
                @pointerdown="onPointerDown"
                @pointerenter="updateBrushCursor"
                @pointermove="onPointerMove"
                @pointerleave="clearBrushCursor"
                @pointerup="onPointerUp"
                @pointercancel="onPointerUp"
                @lostpointercapture="onPointerUp"
            />
            <div
                v-if="showBrushCursor"
                aria-hidden="true"
                class="pointer-events-none absolute -translate-x-1/2 -translate-y-1/2 rounded-full border border-zinc-900/80 opacity-80 ring-1 ring-white/80"
                :style="brushCursorStyle"
            />
            <slot name="canvas-overlay" />
        </div>

        <!-- The tools of the drawer, then what the page puts after them, once fitted (in a column centred between the canvas
             and the edge of the room, or under it); not fitted, on a phone in landscape, they have moved out of it. -->
        <div
            :class="[
                'flex flex-col',
                fitted ? (toolsBelow ? 'w-full' : layout.fillWidth ? 'mx-auto my-auto w-full min-w-0 max-w-md flex-1' : 'mx-auto shrink-0') : 'w-full phone-landscape:hidden',
                { hidden: !canDraw && !(showsToolsEnd && fitted) },
            ]"
            :style="isColumn && !layout.fillWidth ? { width: `${columnInnerWidth}px` } : undefined"
        >
            <Teleport v-if="canDraw" :to="toolsTarget" :disabled="!toolsTarget || !isPhoneLandscape || fitted" defer>
                <div
                    class="flex flex-col"
                    :class="isCompactBelow ? 'gap-1.5' : 'gap-2'"
                    :style="isColumn ? { gap: `${layout.groupGapPx}px` } : undefined"
                    :aria-label="$t('room.tools.label')"
                    role="toolbar"
                >
                    <div
                        :class="isNineColumn ? 'flex w-full items-center gap-3.5' : isColumn ? 'grid' : 'flex w-full items-center justify-between gap-1'"
                        :style="
                            isColumn && !isNineColumn
                                ? {
                                      gridTemplateColumns: `repeat(${layout.columns}, minmax(0, 1fr))`,
                                      gap: `${layout.gapPx}px`,
                                  }
                                : undefined
                        "
                    >
                        <div
                            :class="isNineColumn ? 'grid flex-1 grid-cols-3' : isColumn ? 'contents' : 'flex items-center gap-1 sm:gap-1.5'"
                            :style="isNineColumn ? { gap: `${layout.gapPx}px` } : undefined"
                        >
                            <button
                                type="button"
                                :class="toolButtonClass(tool === 'brush')"
                                :style="isColumn ? { height: `${layout.buttonPx}px` } : undefined"
                                :aria-pressed="tool === 'brush'"
                                :title="$t('room.tools.brush')"
                                @click="tool = 'brush'"
                            >
                                <AppIcon name="brush" :class="isSpaciousIcons ? 'size-5!' : undefined" />
                                <span class="sr-only">{{ $t('room.tools.brush') }}</span>
                            </button>
                            <button
                                type="button"
                                :class="toolButtonClass(tool === 'eraser')"
                                :style="isColumn ? { height: `${layout.buttonPx}px` } : undefined"
                                :aria-pressed="tool === 'eraser'"
                                :title="$t('room.tools.eraser')"
                                @click="tool = 'eraser'"
                            >
                                <AppIcon name="eraser" :class="isSpaciousIcons ? 'size-5!' : undefined" />
                                <span class="sr-only">{{ $t('room.tools.eraser') }}</span>
                            </button>
                            <button
                                type="button"
                                :class="toolButtonClass(tool === 'fill')"
                                :style="isColumn ? { height: `${layout.buttonPx}px` } : undefined"
                                :aria-pressed="tool === 'fill'"
                                :title="$t('room.tools.fill')"
                                @click="tool = 'fill'"
                            >
                                <AppIcon name="fill" :class="isSpaciousIcons ? 'size-5!' : undefined" />
                                <span class="sr-only">{{ $t('room.tools.fill') }}</span>
                            </button>
                        </div>

                        <div
                            :class="isNineColumn ? 'grid flex-1 grid-cols-3' : isColumn ? 'contents' : 'flex items-center gap-1 sm:gap-1.5'"
                            :style="isNineColumn ? { gap: `${layout.gapPx}px` } : undefined"
                        >
                            <button
                                v-for="brushSize in BRUSH_SIZES"
                                :key="brushSize"
                                type="button"
                                :disabled="tool === 'fill'"
                                :class="toolButtonClass(tool !== 'fill' && size === brushSize)"
                                :style="isColumn ? { height: `${layout.buttonPx}px` } : undefined"
                                :aria-pressed="tool !== 'fill' && size === brushSize"
                                :title="$t('room.tools.size', { size: brushSize })"
                                @click="size = brushSize"
                            >
                                <span
                                    class="rounded-full bg-zinc-800 dark:bg-zinc-100"
                                    :style="{
                                        width: `${Math.max(4, (brushSize / 2) * (isSpaciousIcons ? 1.15 : 1))}px`,
                                        height: `${Math.max(4, (brushSize / 2) * (isSpaciousIcons ? 1.15 : 1))}px`,
                                    }"
                                />
                                <span class="sr-only">{{ $t('room.tools.size', { size: brushSize }) }}</span>
                            </button>
                        </div>

                        <div
                            :class="isNineColumn ? 'grid flex-1 grid-cols-3' : isColumn ? 'contents' : 'flex items-center gap-1 sm:gap-1.5'"
                            :style="isNineColumn ? { gap: `${layout.gapPx}px` } : undefined"
                        >
                            <button
                                type="button"
                                :class="toolButtonClass(false)"
                                :style="isColumn ? { height: `${layout.buttonPx}px` } : undefined"
                                :disabled="operationsCount === 0"
                                :title="$t('room.tools.undo')"
                                @click="undo"
                            >
                                <AppIcon name="undo" :class="isSpaciousIcons ? 'size-5!' : undefined" />
                                <span class="sr-only">{{ $t('room.tools.undo') }}</span>
                            </button>
                            <button
                                type="button"
                                :class="toolButtonClass(false)"
                                :style="isColumn ? { height: `${layout.buttonPx}px` } : undefined"
                                :disabled="undoneCount === 0"
                                :title="$t('room.tools.redo')"
                                @click="redo"
                            >
                                <AppIcon name="redo" :class="isSpaciousIcons ? 'size-5!' : undefined" />
                                <span class="sr-only">{{ $t('room.tools.redo') }}</span>
                            </button>
                            <button
                                type="button"
                                :class="toolButtonClass(false)"
                                :style="isColumn ? { height: `${layout.buttonPx}px` } : undefined"
                                :disabled="isCanvasBlank"
                                :title="$t('room.tools.clear')"
                                @click="clear"
                            >
                                <AppIcon name="delete" :class="isSpaciousIcons ? 'size-5!' : undefined" />
                                <span class="sr-only">{{ $t('room.tools.clear') }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Desktop 3-column palette: Black/White pair, Dark/Normal/Light switcher, then 3x3 shaded grid. -->
                    <div v-if="isColumn && layout.columns === 3" class="contents">
                        <div class="flex flex-col" :style="{ gap: `${layout.gapPx}px` }">
                        <div class="grid grid-cols-2" :style="{ gap: `${layout.gapPx}px` }" role="radiogroup" :aria-label="$t('room.tools.colors')">
                            <button
                                v-for="swatch in FIXED_DRAWING_COLORS"
                                :key="swatch.hex"
                                type="button"
                                role="radio"
                                :aria-checked="color === swatch.hex"
                                :aria-label="$t(`room.tools.colorNames.${swatch.key}`)"
                                :title="$t(`room.tools.colorNames.${swatch.key}`)"
                                :class="swatchClass(swatch.hex)"
                                :style="{ backgroundColor: swatch.hex, height: `${layout.swatchPx - 2}px` }"
                                @click="selectColor(swatch.hex)"
                            />
                        </div>
                        <div
                            role="radiogroup"
                            :aria-label="$t('room.tools.shades')"
                            class="grid grid-cols-3 gap-0.5 rounded-lg border border-zinc-200 bg-zinc-100/80 p-0.5 dark:border-zinc-700 dark:bg-zinc-800/80"
                            :style="{ height: layout.showShadeLabels ? '34px' : '28px' }"
                        >
                            <button
                                v-for="option in COLOR_SHADES"
                                :key="option"
                                type="button"
                                role="radio"
                                :aria-checked="shade === option"
                                :aria-label="$t(`room.tools.shadeNames.${option}`)"
                                :title="$t(`room.tools.shadeNames.${option}`)"
                                :class="shadeButtonClass(shade === option)"
                                @click="selectShade(option)"
                            >
                                <AppIcon :name="SHADE_ICONS[option]" class="size-3.5!" />
                                <span class="sr-only">{{ $t(`room.tools.shadeNames.${option}`) }}</span>
                            </button>
                        </div>
                        <div class="grid grid-cols-3" :style="{ gap: `${layout.gapPx}px` }" role="radiogroup" :aria-label="$t('room.tools.colors')">
                            <button
                                v-for="swatch in visibleShadedColors"
                                :key="swatch.hex"
                                type="button"
                                role="radio"
                                :aria-checked="color === swatch.hex"
                                :aria-label="$t(`room.tools.colorNames.${swatch.key}`)"
                                :title="$t(`room.tools.colorNames.${swatch.key}`)"
                                :class="swatchClass(swatch.hex)"
                                :style="{ backgroundColor: swatch.hex, height: `${layout.swatchPx}px` }"
                                @click="selectColor(swatch.hex)"
                            />
                        </div>
                        </div>
                    </div>

                    <!-- Wide short landscape 9-column palette: Black/White + full shade switcher on top, 9 shaded swatches below. -->
                    <div v-else-if="isColumn && layout.columns === 9" class="flex flex-col" :style="{ gap: `${layout.gapPx * 2}px` }">
                        <div class="grid grid-cols-9" :style="{ gap: `${layout.gapPx}px` }">
                            <div class="col-span-2 grid grid-cols-2" :style="{ gap: `${layout.gapPx}px` }" role="radiogroup" :aria-label="$t('room.tools.colors')">
                                <button
                                    v-for="swatch in FIXED_DRAWING_COLORS"
                                    :key="swatch.hex"
                                    type="button"
                                    role="radio"
                                    :aria-checked="color === swatch.hex"
                                    :aria-label="$t(`room.tools.colorNames.${swatch.key}`)"
                                    :title="$t(`room.tools.colorNames.${swatch.key}`)"
                                    :class="swatchClass(swatch.hex)"
                                    :style="{ backgroundColor: swatch.hex, height: `${layout.swatchPx - 8}px` }"
                                    @click="selectColor(swatch.hex)"
                                />
                            </div>
                            <div
                                role="radiogroup"
                                :aria-label="$t('room.tools.shades')"
                                class="col-span-7 grid grid-cols-3 gap-0.5 rounded-lg border border-zinc-200 bg-zinc-100/80 p-0.5 dark:border-zinc-700 dark:bg-zinc-800/80"
                                :style="{ height: `${layout.swatchPx - 8}px` }"
                            >
                                <button
                                    v-for="option in COLOR_SHADES"
                                    :key="option"
                                    type="button"
                                    role="radio"
                                    :aria-checked="shade === option"
                                    :aria-label="$t(`room.tools.shadeNames.${option}`)"
                                    :title="$t(`room.tools.shadeNames.${option}`)"
                                    class="gap-1.5 text-xs"
                                    :class="shadeButtonClass(shade === option)"
                                    @click="selectShade(option)"
                                >
                                    <AppIcon :name="SHADE_ICONS[option]" class="size-3.5!" />
                                    <span class="sr-only">{{ $t(`room.tools.shadeNames.${option}`) }}</span>
                                </button>
                            </div>
                        </div>
                        <div class="grid grid-cols-9" :style="{ gap: `${layout.gapPx}px` }" role="radiogroup" :aria-label="$t('room.tools.colors')">
                            <button
                                v-for="swatch in visibleShadedColors"
                                :key="swatch.hex"
                                type="button"
                                role="radio"
                                :aria-checked="color === swatch.hex"
                                :aria-label="$t(`room.tools.colorNames.${swatch.key}`)"
                                :title="$t(`room.tools.colorNames.${swatch.key}`)"
                                :class="swatchClass(swatch.hex)"
                                :style="{ backgroundColor: swatch.hex, height: `${layout.swatchPx}px` }"
                                @click="selectColor(swatch.hex)"
                            />
                        </div>
                    </div>

                    <!-- Short landscape 6-column palette: fixed pair + shade switcher on top, 9 shaded swatches below. -->
                    <div v-else-if="isColumn && layout.columns === 6" class="flex flex-col" :style="{ gap: `${layout.gapPx}px` }">
                        <div class="grid grid-cols-6" :style="{ gap: `${layout.gapPx}px` }">
                            <div class="col-span-2 grid grid-cols-2" :style="{ gap: `${layout.gapPx}px` }" role="radiogroup" :aria-label="$t('room.tools.colors')">
                                <button
                                    v-for="swatch in FIXED_DRAWING_COLORS"
                                    :key="swatch.hex"
                                    type="button"
                                    role="radio"
                                    :aria-checked="color === swatch.hex"
                                    :aria-label="$t(`room.tools.colorNames.${swatch.key}`)"
                                    :title="$t(`room.tools.colorNames.${swatch.key}`)"
                                    :class="swatchClass(swatch.hex)"
                                    :style="{ backgroundColor: swatch.hex, height: `${layout.swatchPx}px` }"
                                    @click="selectColor(swatch.hex)"
                                />
                            </div>
                            <div
                                role="radiogroup"
                                :aria-label="$t('room.tools.shades')"
                                class="col-span-4 grid grid-cols-3 gap-0.5 rounded-lg border border-zinc-200 bg-zinc-100/80 p-0.5 dark:border-zinc-700 dark:bg-zinc-800/80"
                                :style="{ height: `${layout.swatchPx}px` }"
                            >
                                <button
                                    v-for="option in COLOR_SHADES"
                                    :key="option"
                                    type="button"
                                    role="radio"
                                    :aria-checked="shade === option"
                                    :aria-label="$t(`room.tools.shadeNames.${option}`)"
                                    :title="$t(`room.tools.shadeNames.${option}`)"
                                    class="text-[11px]"
                                    :class="shadeButtonClass(shade === option)"
                                    @click="selectShade(option)"
                                >
                                    <AppIcon :name="SHADE_ICONS[option]" class="size-3.5!" />
                                    <span class="sr-only">{{ $t(`room.tools.shadeNames.${option}`) }}</span>
                                </button>
                            </div>
                        </div>
                        <div class="grid grid-cols-5" :style="{ gap: `${layout.gapPx}px` }" role="radiogroup" :aria-label="$t('room.tools.colors')">
                            <button
                                v-for="swatch in visibleShadedColors"
                                :key="swatch.hex"
                                type="button"
                                role="radio"
                                :aria-checked="color === swatch.hex"
                                :aria-label="$t(`room.tools.colorNames.${swatch.key}`)"
                                :title="$t(`room.tools.colorNames.${swatch.key}`)"
                                :class="swatchClass(swatch.hex)"
                                :style="{ backgroundColor: swatch.hex, height: `${layout.swatchPx}px` }"
                                @click="selectColor(swatch.hex)"
                            />
                        </div>
                    </div>

                    <!-- Compact 2-row desktop/wide-landscape toolbar: shade switcher joins the tools row above the palette. -->
                    <template v-else-if="isCompactBelow">
                        <div class="flex w-full items-center gap-2" role="radiogroup" :aria-label="$t('room.tools.colors')">
                            <div
                                role="radiogroup"
                                :aria-label="$t('room.tools.shades')"
                                class="grid h-8 shrink-0 grid-cols-3 gap-0.5 rounded-lg border border-zinc-200 bg-zinc-100/80 p-0.5 dark:border-zinc-700 dark:bg-zinc-800/80"
                            >
                                <button
                                    v-for="option in COLOR_SHADES"
                                    :key="option"
                                    type="button"
                                    role="radio"
                                    :aria-checked="shade === option"
                                    :aria-label="$t(`room.tools.shadeNames.${option}`)"
                                    :title="$t(`room.tools.shadeNames.${option}`)"
                                    class="h-full w-8"
                                    :class="shadeButtonClass(shade === option)"
                                    @click="selectShade(option)"
                                >
                                    <AppIcon :name="SHADE_ICONS[option]" class="size-3.5!" />
                                    <span class="sr-only">{{ $t(`room.tools.shadeNames.${option}`) }}</span>
                                </button>
                            </div>
                            <div class="grid flex-2 grid-cols-2 gap-1">
                                <button
                                    v-for="swatch in FIXED_DRAWING_COLORS"
                                    :key="swatch.hex"
                                    type="button"
                                    role="radio"
                                    :aria-checked="color === swatch.hex"
                                    :aria-label="$t(`room.tools.colorNames.${swatch.key}`)"
                                    :title="$t(`room.tools.colorNames.${swatch.key}`)"
                                    class="h-8"
                                    :class="swatchClass(swatch.hex)"
                                    :style="{ backgroundColor: swatch.hex }"
                                    @click="selectColor(swatch.hex)"
                                />
                            </div>
                            <div class="grid flex-9 grid-cols-9 gap-1">
                                <button
                                    v-for="swatch in visibleShadedColors"
                                    :key="swatch.hex"
                                    type="button"
                                    role="radio"
                                    :aria-checked="color === swatch.hex"
                                    :aria-label="$t(`room.tools.colorNames.${swatch.key}`)"
                                    :title="$t(`room.tools.colorNames.${swatch.key}`)"
                                    class="h-8"
                                    :class="swatchClass(swatch.hex)"
                                    :style="{ backgroundColor: swatch.hex }"
                                    @click="selectColor(swatch.hex)"
                                />
                            </div>
                        </div>
                    </template>

                    <!-- Mobile / horizontal row palette: full-width shade switcher, then one fluid row of 2 fixed + 9 shaded swatches. -->
                    <template v-else>
                        <div
                            role="radiogroup"
                            :aria-label="$t('room.tools.shades')"
                            class="grid w-full grid-cols-3 gap-0.5 rounded-lg border border-zinc-200 bg-zinc-100/80 p-0.5 dark:border-zinc-700 dark:bg-zinc-800/80"
                        >
                            <button
                                v-for="option in COLOR_SHADES"
                                :key="option"
                                type="button"
                                role="radio"
                                :aria-checked="shade === option"
                                :aria-label="$t(`room.tools.shadeNames.${option}`)"
                                :title="$t(`room.tools.shadeNames.${option}`)"
                                class="h-7"
                                :class="shadeButtonClass(shade === option)"
                                @click="selectShade(option)"
                            >
                                <AppIcon :name="SHADE_ICONS[option]" class="size-3.5!" />
                                <span class="sr-only">{{ $t(`room.tools.shadeNames.${option}`) }}</span>
                            </button>
                        </div>
                        <div class="flex w-full items-center gap-2" role="radiogroup" :aria-label="$t('room.tools.colors')">
                            <div class="grid flex-2 grid-cols-2 gap-1">
                                <button
                                    v-for="swatch in FIXED_DRAWING_COLORS"
                                    :key="swatch.hex"
                                    type="button"
                                    role="radio"
                                    :aria-checked="color === swatch.hex"
                                    :aria-label="$t(`room.tools.colorNames.${swatch.key}`)"
                                    :title="$t(`room.tools.colorNames.${swatch.key}`)"
                                    class="h-8 min-[360px]:h-9"
                                    :class="swatchClass(swatch.hex)"
                                    :style="{ backgroundColor: swatch.hex }"
                                    @click="selectColor(swatch.hex)"
                                />
                            </div>
                            <div class="grid flex-9 grid-cols-9 gap-1">
                                <button
                                    v-for="swatch in visibleShadedColors"
                                    :key="swatch.hex"
                                    type="button"
                                    role="radio"
                                    :aria-checked="color === swatch.hex"
                                    :aria-label="$t(`room.tools.colorNames.${swatch.key}`)"
                                    :title="$t(`room.tools.colorNames.${swatch.key}`)"
                                    class="h-8 min-[360px]:h-9"
                                    :class="swatchClass(swatch.hex)"
                                    :style="{ backgroundColor: swatch.hex }"
                                    @click="selectColor(swatch.hex)"
                                />
                            </div>
                        </div>
                    </template>
                    <!-- What the page puts under the tools of the drawer, on a wider screen only. -->
                    <div
                        v-if="showsToolsEnd && fitted && $slots['tools-end']"
                        class="flex gap-2"
                        :class="[toolsBelow ? 'mt-2' : 'min-h-0 flex-1 flex-col']"
                    >
                        <slot name="tools-end" />
                    </div>
                </div>
            </Teleport>
        </div>
    </div>
</template>
