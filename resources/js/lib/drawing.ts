/**
 * The drawing of a turn, the same on every device: a canvas of a fixed logical size (4:3) on which the drawer's
 * operations (strokes, fills, clearings) are replayed in order. The drawer's device sends them to the room as they are
 * drawn, through the WebSocket (`@/lib/roomDrawingSync`); undoing removes the last operation and replays the others.
 */

/** Logical size of the canvas: every device draws and replays in these coordinates, whatever its screen. */
export const CANVAS_WIDTH = 800;
export const CANVAS_HEIGHT = 600;

/** The background, also the colour of the eraser. */
export const CANVAS_BACKGROUND = '#ffffff';

/** The palette of the drawer: two rows of eight on phones. */
export const DRAWING_COLORS = [
    '#000000',
    '#6b7280',
    '#d1d5db',
    '#ffffff',
    '#7c2d12',
    '#d4a373',
    '#dc2626',
    '#f97316',
    '#facc15',
    '#a3e635',
    '#16a34a',
    '#0d9488',
    '#38bdf8',
    '#2563eb',
    '#7c3aed',
    '#db2777',
    '#f9a8d4',
    '#fde68a',
] as const;

/** Widths of the brush and of the eraser, in logical pixels. */
export const BRUSH_SIZES = [4, 14, 32] as const;

export type DrawingTool = 'brush' | 'eraser' | 'fill';

/** A stroke: its points flattened (x, y, x, y…), in logical pixels rounded to the unit. */
export interface StrokeOperation {
    id: string;
    kind: 'stroke';
    color: string;
    size: number;
    points: number[];
}

export interface FillOperation {
    id: string;
    kind: 'fill';
    color: string;
    x: number;
    y: number;
}

export interface ClearOperation {
    id: string;
    kind: 'clear';
}

export type DrawingOperation = StrokeOperation | FillOperation | ClearOperation;

/** Clears the canvas to its background. */
export function clearCanvas(context: CanvasRenderingContext2D): void {
    context.fillStyle = CANVAS_BACKGROUND;
    context.fillRect(0, 0, CANVAS_WIDTH, CANVAS_HEIGHT);
}

/** Replays every operation on a cleared canvas. */
export function renderOperations(context: CanvasRenderingContext2D, operations: readonly DrawingOperation[]): void {
    clearCanvas(context);
    for (const operation of operations) {
        renderOperation(context, operation);
    }
}

export function renderOperation(context: CanvasRenderingContext2D, operation: DrawingOperation): void {
    if (operation.kind === 'clear') {
        clearCanvas(context);
    } else if (operation.kind === 'fill') {
        floodFill(context, operation.x, operation.y, operation.color);
    } else {
        renderStrokeFrom(context, operation, 0);
    }
}

/**
 * Draws the stroke from one of its points on (0 for the whole stroke): the points added since the last frame are drawn
 * without redrawing the others. A single point is a dot.
 */
export function renderStrokeFrom(context: CanvasRenderingContext2D, stroke: StrokeOperation, fromPoint: number): void {
    const points = stroke.points;
    const count = points.length / 2;
    if (count === 0) {
        return;
    }
    context.strokeStyle = stroke.color;
    context.fillStyle = stroke.color;
    context.lineWidth = stroke.size;
    context.lineCap = 'round';
    context.lineJoin = 'round';
    if (count === 1) {
        context.beginPath();
        context.arc(points[0]!, points[1]!, stroke.size / 2, 0, Math.PI * 2);
        context.fill();

        return;
    }
    const start = Math.max(0, fromPoint - 1);
    context.beginPath();
    context.moveTo(points[start * 2]!, points[start * 2 + 1]!);
    for (let index = start + 1; index < count; index++) {
        context.lineTo(points[index * 2]!, points[index * 2 + 1]!);
    }
    context.stroke();
}

/** How far from the colour of the clicked pixel a pixel may be and still be filled, so that antialiased edges fill. */
const FILL_TOLERANCE = 48;

/**
 * Fills the area of the colour of the given pixel with the given colour (scanline flood fill), on the logical canvas,
 * spreading one pixel over its edges. The same operations give the same picture on every device.
 */
export function floodFill(context: CanvasRenderingContext2D, x: number, y: number, color: string): void {
    const startX = Math.floor(x);
    const startY = Math.floor(y);
    if (startX < 0 || startY < 0 || startX >= CANVAS_WIDTH || startY >= CANVAS_HEIGHT) {
        return;
    }
    const image = context.getImageData(0, 0, CANVAS_WIDTH, CANVAS_HEIGHT);
    const pixels = image.data;
    const [red, green, blue] = hexToRgb(color);
    const startIndex = (startY * CANVAS_WIDTH + startX) * 4;
    const target = [pixels[startIndex]!, pixels[startIndex + 1]!, pixels[startIndex + 2]!];
    if (Math.abs(target[0]! - red) + Math.abs(target[1]! - green) + Math.abs(target[2]! - blue) === 0) {
        return;
    }
    const matches = (index: number): boolean =>
        Math.abs(pixels[index]! - target[0]!) + Math.abs(pixels[index + 1]! - target[1]!) + Math.abs(pixels[index + 2]! - target[2]!) <= FILL_TOLERANCE;
    const filled = new Uint8Array(CANVAS_WIDTH * CANVAS_HEIGHT);
    const stack: number[] = [startX, startY];
    /** Queues the pixel above or below a filled run when a fillable span starts there; returns whether it is fillable. */
    const queueNeighbour = (pointX: number, pointY: number, wasOpen: boolean): boolean => {
        if (pointY < 0 || pointY >= CANVAS_HEIGHT) {
            return false;
        }
        const offset = pointY * CANVAS_WIDTH + pointX;
        const isFillable = !filled[offset] && matches(offset * 4);
        if (isFillable && !wasOpen) {
            stack.push(pointX, pointY);
        }

        return isFillable;
    };
    while (stack.length > 0) {
        const pointY = stack.pop()!;
        let pointX = stack.pop()!;
        while (pointX > 0 && !filled[pointY * CANVAS_WIDTH + pointX - 1] && matches((pointY * CANVAS_WIDTH + pointX - 1) * 4)) {
            pointX--;
        }
        let isAboveOpen = false;
        let isBelowOpen = false;
        for (; pointX < CANVAS_WIDTH; pointX++) {
            const offset = pointY * CANVAS_WIDTH + pointX;
            if (filled[offset] || !matches(offset * 4)) {
                break;
            }
            filled[offset] = 1;
            pixels[offset * 4] = red;
            pixels[offset * 4 + 1] = green;
            pixels[offset * 4 + 2] = blue;
            pixels[offset * 4 + 3] = 255;
            isAboveOpen = queueNeighbour(pointX, pointY - 1, isAboveOpen);
            isBelowOpen = queueNeighbour(pointX, pointY + 1, isBelowOpen);
        }
    }
    spreadFillOverEdges(pixels, filled, red, green, blue);
    context.putImageData(image, 0, 0);
}

/**
 * Paints with the colour of the fill every pixel touching the filled area: the antialiased edges of the strokes around
 * it, too far from the clicked colour to be filled, would otherwise leave a pale outline between the fill and them.
 */
function spreadFillOverEdges(pixels: Uint8ClampedArray, filled: Uint8Array, red: number, green: number, blue: number): void {
    for (let pointY = 0; pointY < CANVAS_HEIGHT; pointY++) {
        for (let pointX = 0; pointX < CANVAS_WIDTH; pointX++) {
            const offset = pointY * CANVAS_WIDTH + pointX;
            if (filled[offset] || !touchesFilledPixel(filled, pointX, pointY)) {
                continue;
            }
            pixels[offset * 4] = red;
            pixels[offset * 4 + 1] = green;
            pixels[offset * 4 + 2] = blue;
            pixels[offset * 4 + 3] = 255;
        }
    }
}

/** Whether one of the eight pixels around the given one was filled. */
function touchesFilledPixel(filled: Uint8Array, pointX: number, pointY: number): boolean {
    for (let neighbourY = Math.max(0, pointY - 1); neighbourY <= Math.min(CANVAS_HEIGHT - 1, pointY + 1); neighbourY++) {
        for (let neighbourX = Math.max(0, pointX - 1); neighbourX <= Math.min(CANVAS_WIDTH - 1, pointX + 1); neighbourX++) {
            if (filled[neighbourY * CANVAS_WIDTH + neighbourX]) {
                return true;
            }
        }
    }

    return false;
}

function hexToRgb(color: string): [number, number, number] {
    const value = Number.parseInt(color.slice(1), 16);

    return [(value >> 16) & 255, (value >> 8) & 255, value & 255];
}

/** A new identifier for an operation. */
export function operationId(): string {
    return crypto.randomUUID();
}

/**
 * The picture of the canvas for the gallery: WebP where the browser encodes it, PNG otherwise (Safari).
 */
export function exportDrawing(canvas: HTMLCanvasElement): Promise<Blob | null> {
    return new Promise((resolve) => canvas.toBlob((blob) => resolve(blob), 'image/webp', 0.8));
}
