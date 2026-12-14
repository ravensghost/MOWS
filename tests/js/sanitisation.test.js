import { describe, it, expect } from 'vitest';
import DOMPurify from 'dompurify';

/**
 * Mirrors MOWS Engine's client-side DOMPurify sanitisation rules
 * for TipTap / Folio previews and dynamic Alpine.js HTML bindings.
 */
function sanitiseClientHtml(dirtyHtml) {
    if (typeof dirtyHtml !== 'string' || dirtyHtml.trim() === '') {
        return '';
    }

    return DOMPurify.sanitize(dirtyHtml, {
        ALLOWED_TAGS: [
            'p', 'br', 'strong', 'em', 'u', 's', 'blockquote',
            'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4',
            'a', 'span', 'hr',
        ],
        ALLOWED_ATTR: ['href', 'target', 'rel', 'class'],
    });
}

describe('Client-side HTML Sanitisation (DOMPurify)', () => {
    it('returns an empty string for null, undefined, or whitespace input', () => {
        expect(sanitiseClientHtml(null)).toBe('');
        expect(sanitiseClientHtml(undefined)).toBe('');
        expect(sanitiseClientHtml('   ')).toBe('');
    });

    it('strips script tags and inline event handlers', () => {
        const dirty = '<p onclick="steal()">Safe text</p><script>alert("xss")</script><img src=x onerror="evil()">';
        const clean = sanitiseClientHtml(dirty);

        expect(clean).not.toContain('<script');
        expect(clean).not.toContain('onclick');
        expect(clean).not.toContain('onerror');
        expect(clean).toContain('<p>Safe text</p>');
    });

    it('neutralises javascript: URLs in anchor tags', () => {
        const dirty = '<p><a href="javascript:alert(1)">Click me</a></p>';
        const clean = sanitiseClientHtml(dirty);

        expect(clean).not.toContain('javascript:');
        expect(clean).toContain('<a>Click me</a>');
    });

    it('preserves safe semantic HTML and Folio scene-split markers', () => {
        const safe = '<p><strong>Captain\'s Log</strong></p>'
            + '<blockquote><p>Incoming transmission.</p></blockquote>'
            + '<hr class="scene-split-marker">'
            + '<p>Next scene.</p>';

        const clean = sanitiseClientHtml(safe);

        expect(clean).toContain('<strong>Captain\'s Log</strong>');
        expect(clean).toContain('<blockquote><p>Incoming transmission.</p></blockquote>');
        expect(clean).toContain('<hr class="scene-split-marker">');
    });

    it('strips disallowed tags such as iframes and style blocks', () => {
        const dirty = '<style>body { display: none; }</style><iframe src="https://evil.test"></iframe><p>Visible</p>';
        const clean = sanitiseClientHtml(dirty);

        expect(clean).not.toContain('<style');
        expect(clean).not.toContain('<iframe');
        expect(clean).toContain('<p>Visible</p>');
    });
});