// resources/js/utility/badgeLayerHelper.js

/**
 * Create a fresh default state object for MOWS 3-layer badge fields
 * (shared across Distinctions and Insignia modals).
 *
 * @param {Object} [options={}]
 * @param {string} [options.midMode='css']
 * @param {string} [options.midHue='#1a1a1aFF']
 * @param {string} [options.topMode='image']
 * @param {string} [options.topHue='#ffffffFF']
 * @returns {Object}
 */
export function createBadgeLayerDefaults({
    midMode = 'css',
    midHue = '#1a1a1aFF',
    topMode = 'image',
    topHue = '#ffffffFF',
} = {}) {
    return {
        mid_layer_mode: midMode,
        mid_layer_asset: '',
        mid_layer_modifier: '',
        mid_layer_hue: midHue,
        top_layer_mode: topMode,
        top_layer_asset: '',
        top_layer_modifier: '',
        top_layer_hue: topHue,
        available_images: [],
        loading_images: false,
    };
}

/**
 * Strip a leading CSS shape prefix (e.g. 'distinction-ml-') so modal selects
 * bind cleanly to the bare modifier token.
 *
 * @param {string|null|undefined} modifier
 * @param {string} prefix
 * @returns {string}
 */
export function normaliseLayerModifier(modifier, prefix = '') {
    const raw = String(modifier ?? '').trim();
    if (!raw || !prefix) {
        return raw;
    }

    return raw.startsWith(prefix) ? raw.slice(prefix.length) : raw;
}

/**
 * Build a URL-encoded image path for a badge layer when its mode is 'image'.
 *
 * @param {string} mode
 * @param {Array<string>} baseSegments
 * @param {string} assetFilename
 * @returns {string}
 */
export function buildBadgeImageUrl(mode, baseSegments, assetFilename) {
    if (mode !== 'image' || !assetFilename) {
        return '';
    }

    const encodedSegments = baseSegments
        .map((segment) => String(segment ?? '').trim())
        .filter(Boolean)
        .map((segment) => encodeURIComponent(segment));

    if (encodedSegments.length === 0) {
        return '';
    }

    return `/${encodedSegments.join('/')}/${encodeURIComponent(assetFilename)}`;
}

/**
 * Fetch available badge layer image filenames from an admin endpoint.
 *
 * @param {string} endpoint
 * @returns {Promise<{ ok: boolean, images: Array<string>, activeSkin: string }>}
 */
export async function fetchBadgeImages(endpoint) {
    try {
        const { ok, data } = await window.Fetch.get(endpoint, {
            loading: false,
            showError: false,
        });

        if (ok && data) {
            const payload = data.data ?? data;
            return {
                ok: true,
                images: Array.isArray(payload.images) ? payload.images : [],
                activeSkin: String(payload.active_skin || 'default'),
            };
        }
    } catch (error) {
        console.error('[BadgeLayerHelper] Failed to fetch badge images:', error);
    }

    return {
        ok: false,
        images: [],
        activeSkin: 'default',
    };
}