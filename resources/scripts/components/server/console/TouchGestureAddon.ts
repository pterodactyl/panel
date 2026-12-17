import type { ITerminalAddon, Terminal } from 'ghostty-web';

const LONG_PRESS_MS = 450;
const TAP_WINDOW_MS = 300;
const SWIPE_THRESHOLD_PX = 12;
const TAP_GROUP_RADIUS_PX = 24;
const TAP_MAX_DURATION_MS = 500;

type GestureTerminal = Pick<
    Terminal,
    | 'clearSelection'
    | 'cols'
    | 'element'
    | 'getSelection'
    | 'getSelectionPosition'
    | 'hasSelection'
    | 'renderer'
    | 'rows'
>;

type SelectionManager = { isSelecting: boolean };

export class TouchGestureAddon implements ITerminalAddon {
    private readonly listeners = new AbortController();
    private startX = 0;
    private startY = 0;
    private lastX = 0;
    private lastY = 0;
    private startTime = 0;
    private moved = false;
    private selecting = false;
    private longPressTimer: ReturnType<typeof setTimeout> | undefined;
    private tapTimer: ReturnType<typeof setTimeout> | undefined;
    private tapCount = 0;
    private lastTapX = 0;
    private lastTapY = 0;
    private lastTapTime = 0;

    constructor(private readonly terminal: GestureTerminal) {}

    activate() {
        const element = this.terminal.element;

        if (!element) {
            throw new Error('TouchGestureAddon must be loaded after the terminal is opened.');
        }

        const signal = this.listeners.signal;

        element.addEventListener('touchstart', this.onTouchStart, { passive: true, signal });
        element.addEventListener('touchmove', this.onTouchMove, { passive: false, signal });
        element.addEventListener('touchend', this.onTouchEnd, { passive: true, signal });
        element.addEventListener('touchcancel', this.onTouchCancel, { passive: true, signal });
    }

    dispose() {
        this.listeners.abort();
        this.clearLongPress();
        this.clearTapTimer();
    }

    private readonly onTouchStart = (event: TouchEvent) => {
        if (event.touches.length !== 1) {
            this.clearLongPress();
            this.cancelPendingTap();
            this.selecting = false;

            return;
        }

        const touch = event.touches[0];

        this.startX = this.lastX = touch.clientX;
        this.startY = this.lastY = touch.clientY;
        this.startTime = performance.now();
        this.moved = false;
        this.clearLongPress();
        this.longPressTimer = setTimeout(this.onLongPress, LONG_PRESS_MS);
    };

    private readonly onTouchMove = (event: TouchEvent) => {
        const touch = event.touches.length === 1 ? event.touches[0] : undefined;

        if (!touch) {
            return;
        }

        this.lastX = touch.clientX;
        this.lastY = touch.clientY;

        if (this.selecting) {
            if (event.cancelable) {
                event.preventDefault();
            }

            event.stopImmediatePropagation();
            const canvas = this.canvas();

            if (canvas) {
                this.synth(canvas, 'mousemove', touch.clientX, touch.clientY);
            }

            return;
        }

        if (!this.moved && Math.hypot(touch.clientX - this.startX, touch.clientY - this.startY) > SWIPE_THRESHOLD_PX) {
            this.moved = true;
            this.clearLongPress();
            this.cancelPendingTap();
        }
    };

    private readonly onTouchEnd = (event: TouchEvent) => {
        this.clearLongPress();

        if (this.selecting) {
            this.selecting = false;
            this.resetTaps();
            event.stopImmediatePropagation();
            const touch = event.changedTouches[0];
            this.synth(document, 'mouseup', touch?.clientX ?? this.lastX, touch?.clientY ?? this.lastY);

            return;
        }

        if (event.touches.length > 0) {
            return;
        }

        const now = performance.now();
        const touch = event.changedTouches[0];
        const x = touch?.clientX ?? this.lastX;
        const y = touch?.clientY ?? this.lastY;

        if (this.moved || now - this.startTime > TAP_MAX_DURATION_MS) {
            this.resetTaps();

            return;
        }

        const grouped =
            this.tapCount > 0 &&
            now - this.lastTapTime <= TAP_WINDOW_MS &&
            Math.hypot(x - this.lastTapX, y - this.lastTapY) <= TAP_GROUP_RADIUS_PX;

        if (grouped) {
            this.clearTapTimer();
            this.tapCount++;
            this.lastTapX = x;
            this.lastTapY = y;
            this.lastTapTime = now;
            const canvas = this.canvas();

            if (!canvas) {
                this.resetTaps();

                return;
            }

            if (this.tapCount === 2) {
                this.synth(canvas, 'dblclick', x, y, 2);
            } else {
                this.synth(canvas, 'mousedown', x, y, 3);
                this.resetTaps();
            }

            return;
        }

        this.tapCount = 1;
        this.lastTapX = x;
        this.lastTapY = y;
        this.lastTapTime = now;
        this.tapTimer = setTimeout(() => {
            this.tapTimer = undefined;
            this.resetTaps();

            if (this.terminal.hasSelection() && this.isInsideSelection(x, y)) {
                this.copySelection();
                this.terminal.clearSelection();

                return;
            }

            if (this.terminal.hasSelection()) {
                this.terminal.clearSelection();
            }

            const canvas = this.canvas();

            if (canvas) {
                this.synth(canvas, 'click', x, y);
            }
        }, TAP_WINDOW_MS);
    };

    private readonly onTouchCancel = () => {
        this.clearLongPress();
        this.cancelPendingTap();

        if (this.selecting) {
            this.selecting = false;
            this.synth(document, 'mouseup', this.lastX, this.lastY);
        }
    };

    private readonly onLongPress = () => {
        this.longPressTimer = undefined;
        this.cancelPendingTap();

        const canvas = this.canvas();

        if (!canvas || this.selecting) {
            return;
        }

        if (this.isInsideSelection(this.lastX, this.lastY)) {
            const selection = Reflect.get(this.terminal, 'selectionManager') as SelectionManager | undefined;

            if (selection) {
                selection.isSelecting = true;
            }
        } else {
            this.synth(canvas, 'mousedown', this.lastX, this.lastY);
            this.synth(canvas, 'dblclick', this.lastX, this.lastY, 2);
        }

        this.selecting = true;
        this.synth(canvas, 'contextmenu', this.lastX, this.lastY);
    };

    private copySelection() {
        const text = this.terminal.getSelection();

        if (!text) {
            return;
        }

        if (navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(text).catch(() => this.fallbackCopy(text));

            return;
        }

        this.fallbackCopy(text);
    }

    private fallbackCopy(text: string) {
        const textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.style.cssText = 'position:fixed;left:-9999px;top:0;width:1px;height:1px;opacity:0';
        document.body.appendChild(textarea);
        textarea.focus();
        textarea.select();
        document.execCommand('copy');
        textarea.remove();
    }

    private isInsideSelection(clientX: number, clientY: number) {
        const canvas = this.canvas();
        const position = this.terminal.getSelectionPosition();

        if (!canvas || !position || !this.terminal.hasSelection()) {
            return false;
        }

        const rect = canvas.getBoundingClientRect();
        const cellWidth = rect.width / this.terminal.cols;
        const cellHeight = rect.height / this.terminal.rows;

        if (cellWidth <= 0 || cellHeight <= 0) {
            return false;
        }

        const col = Math.floor((clientX - rect.left) / cellWidth);
        const row = Math.floor((clientY - rect.top) / cellHeight);
        const firstRow = Math.min(position.start.y, position.end.y);
        const lastRow = Math.max(position.start.y, position.end.y);
        const firstCol = position.start.y <= position.end.y ? position.start.x : position.end.x;
        const lastCol = position.start.y <= position.end.y ? position.end.x : position.start.x;

        return (
            row >= firstRow &&
            row <= lastRow &&
            (row !== firstRow || col >= firstCol) &&
            (row !== lastRow || col <= lastCol)
        );
    }

    private canvas() {
        return this.terminal.element?.querySelector('canvas') ?? null;
    }

    private synth(target: EventTarget, type: string, clientX: number, clientY: number, detail = 1) {
        const init: MouseEventInit = {
            bubbles: true,
            cancelable: true,
            clientX,
            clientY,
            detail,
            button: 0,
            buttons: type === 'mousemove' ? 1 : 0,
        };
        const event =
            typeof PointerEvent !== 'undefined'
                ? new PointerEvent(type, { ...init, pointerType: 'touch', pointerId: 1, isPrimary: true })
                : Object.assign(new MouseEvent(type, init), { pointerType: 'touch' });

        const metrics = this.terminal.renderer?.getMetrics();

        if (target instanceof HTMLCanvasElement && metrics) {
            const rect = target.getBoundingClientRect();
            const cellWidth = rect.width / this.terminal.cols;
            const cellHeight = rect.height / this.terminal.rows;

            if (cellWidth > 0 && cellHeight > 0) {
                Object.defineProperty(event, 'offsetX', {
                    configurable: true,
                    value: (clientX - rect.left) * (metrics.width / cellWidth),
                });
                Object.defineProperty(event, 'offsetY', {
                    configurable: true,
                    value: (clientY - rect.top) * (metrics.height / cellHeight),
                });
            }
        }

        target.dispatchEvent(event);
    }

    private clearLongPress() {
        if (this.longPressTimer !== undefined) {
            clearTimeout(this.longPressTimer);
            this.longPressTimer = undefined;
        }
    }

    private clearTapTimer() {
        if (this.tapTimer !== undefined) {
            clearTimeout(this.tapTimer);
            this.tapTimer = undefined;
        }
    }

    private cancelPendingTap() {
        this.clearTapTimer();
        this.resetTaps();
    }

    private resetTaps() {
        this.tapCount = 0;
        this.lastTapTime = 0;
    }
}
