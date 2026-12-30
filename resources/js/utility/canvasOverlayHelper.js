// resources/js/utility/canvasOverlayHelper.js

/**
 * Shared Zero-Dependency HTML5 Canvas Overlay & Coordinate Helper
 *
 * Reused across Track 2/4 visual studios (ai_image_studio, asset_studio,
 * schematic_studio, ai_video_studio, live_vtt, and social_studio) for
 * HiDPI canvas sizing, normalised percentage <-> pixel coordinate mapping,
 * focal-point guides, and clean teardown.
 */
window.CanvasOverlay = {
    /**
     * Resize a canvas to match its logical dimensions scaled cleanly for devicePixelRatio.
     *
     * @param {HTMLCanvasElement} canvas
     * @param {number} width
     * @param {number} height
     * @returns {CanvasRenderingContext2D|null}
     */
    prepareCanvas(canvas, width, height) {
        if (!canvas || typeof canvas.getContext !== 'function') {
            return null;
        }

        const safeW = Math.max(1, Math.round(Number(width) || 1));
        const safeH = Math.max(1, Math.round(Number(height) || 1));
        const dpr = typeof window !== 'undefined' ? Math.min(3, window.devicePixelRatio || 1) : 1;

        canvas.width = Math.round(safeW * dpr);
        canvas.height = Math.round(safeH * dpr);

        const ctx = canvas.getContext('2d');
        if (!ctx) {
            return null;
        }

        if (typeof ctx.setTransform === 'function') {
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        }

        return ctx;
    },

    /**
     * Clear the entire canvas surface safely.
     *
     * @param {HTMLCanvasElement} canvas
     */
    clear(canvas) {
        if (!canvas || typeof canvas.getContext !== 'function') {
            return;
        }

        const ctx = canvas.getContext('2d');
        if (ctx) {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
        }
    },

    /**
     * Convert normalised 0..100 percentage coordinates into clamped pixel coordinates.
     *
     * @param {number} xPercent
     * @param {number} yPercent
     * @param {number} width
     * @param {number} height
     * @returns {{ x: number, y: number }}
     */
    percentToPixel(xPercent, yPercent, width, height) {
        const clampedX = Math.max(0, Math.min(100, Number(xPercent) || 0));
        const clampedY = Math.max(0, Math.min(100, Number(yPercent) || 0));

        return {
            x: Math.round((clampedX / 100) * Math.max(0, Number(width) || 0)),
            y: Math.round((clampedY / 100) * Math.max(0, Number(height) || 0)),
        };
    },

    /**
     * Convert pixel coordinates into normalised 0..100 percentage coordinates (2 decimal places).
     *
     * @param {number} x
     * @param {number} y
     * @param {number} width
     * @param {number} height
     * @returns {{ xPercent: number, yPercent: number }}
     */
    pixelToPercent(x, y, width, height) {
        const safeW = Math.max(1, Number(width) || 1);
        const safeH = Math.max(1, Number(height) || 1);

        const rawX = (Math.max(0, Math.min(safeW, Number(x) || 0)) / safeW) * 100;
        const rawY = (Math.max(0, Math.min(safeH, Number(y) || 0)) / safeH) * 100;

        return {
            xPercent: Number(rawX.toFixed(2)),
            yPercent: Number(rawY.toFixed(2)),
        };
    },

    /**
     * Draw a subtle focal-point crosshair / bounding box overlay onto a 2D canvas context.
     *
     * @param {CanvasRenderingContext2D} ctx
     * @param {{ x: number, y: number, width?: number, height?: number }} box
     * @param {string} [strokeColour='#3b82f6']
     */
    drawFocalOverlay(ctx, box, strokeColour = '#3b82f6') {
        if (!ctx || !box) {
            return;
        }

        ctx.save();
        ctx.strokeStyle = strokeColour;
        ctx.lineWidth = 2;

        if (box.width && box.height) {
            ctx.strokeRect(
                Math.round(box.x - box.width / 2),
                Math.round(box.y - box.height / 2),
                Math.round(box.width),
                Math.round(box.height)
            );
        }

        ctx.beginPath();
        ctx.moveTo(box.x - 10, box.y);
        ctx.lineTo(box.x + 10, box.y);
        ctx.moveTo(box.x, box.y - 10);
        ctx.lineTo(box.x, box.y + 10);
        ctx.stroke();
        ctx.restore();
    },
};

export default window.CanvasOverlay;