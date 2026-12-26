// resources/js/third-party/purifyHelper.js
import DOMPurify from 'dompurify';

/**
 * Global DOMPurify Helper Wrapper & Unified Sanitisation Pass
 * Preserves safe custom web font spans, in-universe communication headers,
 * server-signed dice/tarot badges, conlang dialect tags (.lexicon-tag),
 * scene-split markers, inline placeholder markers, and x-tooltip attributes
 * whilst stripping unsafe inline styles and XSS vectors.
 *
 * [FUTURE: Track 2 | Editor Add-Ons] Keep ADD_ATTR synchronised with purify_html() in app/helpers.php.
 */
const SAFE_FONT_STYLE_REGEX = /^font-family:\s*[a-zA-Z0-9\s,"'-]+;?$/i;

DOMPurify.addHook('uponSanitizeAttribute', (node, data) => {
    if (data.attrName === 'style') {
        const tagName = node.tagName ? node.tagName.toLowerCase() : '';
        const styleVal = (data.attrValue || '').trim();
        if (tagName === 'span' && SAFE_FONT_STYLE_REGEX.test(styleVal)) {
            data.keepAttr = true;
        } else {
            data.keepAttr = false;
        }
    }
});

window.PurifyHelper = {
    config: {
        ADD_TAGS: ['hr', 'span'],
        ADD_ATTR: [
            'class',
            'style',
            'title',
            'aria-label',
            'x-tooltip',
            'data-lexicon-lang',
            'data-lexicon-register',
            'data-lexicon-translated',
            'data-lexicon-font',
            'data-roll-id',
            'data-roll-formula',
            'data-roll-type',
            'data-roll-result',
            'data-roll-total',
            'data-roll-signature',
            'data-placeholder-type',
            'data-placeholder-key',
        ],
    },

    clean(dirtyHtml, customConfig = {}) {
        if (!dirtyHtml || typeof dirtyHtml !== 'string') return '';
        return DOMPurify.sanitize(dirtyHtml, {
            ...this.config,
            ...customConfig,
        });
    },
};

window.DOMPurify = DOMPurify;

export default DOMPurify;