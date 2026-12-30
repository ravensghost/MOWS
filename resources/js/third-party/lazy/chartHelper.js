// resources/js/third-party/lazy/chartHelper.js

const instances = new WeakMap();
let chartRegistered = false;

/**
 * Resolve a canvas ID string or HTMLCanvasElement safely.
 *
 * @param {string|HTMLCanvasElement|null} canvasOrId
 * @returns {HTMLCanvasElement|null}
 */
function resolveCanvas(canvasOrId) {
    if (!canvasOrId) {
        return null;
    }

    if (canvasOrId instanceof HTMLCanvasElement) {
        return canvasOrId;
    }

    if (typeof canvasOrId === 'string') {
        const el = document.getElementById(canvasOrId) || document.querySelector(canvasOrId);
        return el instanceof HTMLCanvasElement ? el : null;
    }

    return null;
}

/**
 * On-demand Vite dynamic-import factory for Chart.js.
 * Keeps Chart.js at 0 KB on standard pages that do not render charts.
 *
 * @param {string|HTMLCanvasElement} canvasOrId
 * @param {Object} config
 * @returns {Promise<import('chart.js').Chart|null>}
 */
export async function createChart(canvasOrId, config) {
    const canvas = resolveCanvas(canvasOrId);
    if (!canvas) {
        return null;
    }

    destroyChart(canvas);

    const { Chart, registerables } = await import('chart.js');

    if (!chartRegistered) {
        Chart.register(...registerables);
        chartRegistered = true;
    }

    const instance = new Chart(canvas, config);
    instances.set(canvas, instance);

    return instance;
}

/**
 * Cleanly tear down a mounted Chart.js instance to prevent memory leaks.
 *
 * @param {string|HTMLCanvasElement|null} canvasOrId
 */
export function destroyChart(canvasOrId) {
    const canvas = resolveCanvas(canvasOrId);
    if (!canvas || !instances.has(canvas)) {
        return;
    }

    const existing = instances.get(canvas);
    if (existing && typeof existing.destroy === 'function') {
        existing.destroy();
    }

    instances.delete(canvas);
}

export default {
    create: createChart,
    destroy: destroyChart,
};