// resources/js/third-party/alpineHelper.js
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import focus from '@alpinejs/focus';
import persist from '@alpinejs/persist';

/**
 * Global Alpine.js Configuration & Official Plugin Registration
 *
 * Registers official Alpine.js plugins before registry.js invokes Alpine.start():
 * - @alpinejs/collapse : x-collapse for smooth accordions, drawers, and mobile toolbars.
 * - @alpinejs/focus    : x-trap / x-trap.noscroll for modal and Context Drawer keyboard focus trapping.
 * - @alpinejs/persist  : $persist for reactive localStorage state (reader bookmarks, progress, and guest preferences).
 */
Alpine.plugin(collapse);
Alpine.plugin(focus);
Alpine.plugin(persist);

// Expose Alpine globally for Blade directives, helpers, and Alpine.raw() unwrapping
window.Alpine = Alpine;

export default Alpine;