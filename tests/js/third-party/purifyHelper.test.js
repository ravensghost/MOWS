// tests/js/third-party/purifyHelper.test.js
import { describe, it, expect } from 'vitest';
import '@js/third-party/purifyHelper.js';

describe('window.PurifyHelper — Backend purify_html() Allowlist Parity', () => {
    it('returns an empty string for null, undefined, or non-string input', () => {
        expect(window.PurifyHelper.clean(null)).toBe('');
        expect(window.PurifyHelper.clean(undefined)).toBe('');
        expect(window.PurifyHelper.clean(42)).toBe('');
    });

    it('preserves Track 2 dialect, dice roll, scene-split, comms, placeholder, and safe font spans', () => {
        const dirty = '<blockquote class="folio-transmission-sci-fi">'
            + '<p><span style="font-family: Inter, sans-serif;">Transmission</span> '
            + '<span class="lexicon-tag" data-lexicon-lang="klingon" data-lexicon-register="formal" data-lexicon-translated="Hello" data-lexicon-font="Klingon">nuqneH</span> '
            + '<span data-roll-id="42" data-roll-formula="2d6" data-roll-result="5,6" data-roll-total="11" data-roll-signature="sig">11</span> '
            + '<span data-placeholder-type="persona" data-placeholder-key="commander">Cmdr</span></p>'
            + '</blockquote>'
            + '<hr class="scene-split-marker">'
            + '<script>alert("xss")</script>'
            + '<p style="background-image: url(javascript:alert(1));" onclick="evil()">Safe</p>';

        const clean = window.PurifyHelper.clean(dirty);

        expect(clean).toContain('folio-transmission-sci-fi');
        expect(clean).toContain('font-family: Inter, sans-serif');
        expect(clean).toContain('class="lexicon-tag"');
        expect(clean).toContain('data-lexicon-lang="klingon"');
        expect(clean).toContain('data-roll-id="42"');
        expect(clean).toContain('data-roll-formula="2d6"');
        expect(clean).toContain('data-roll-total="11"');
        expect(clean).toContain('data-placeholder-type="persona"');
        expect(clean).toContain('data-placeholder-key="commander"');
        expect(clean).toContain('scene-split-marker');
        expect(clean).not.toContain('<script');
        expect(clean).not.toContain('onclick');
        expect(clean).not.toContain('background-image');
    });
});