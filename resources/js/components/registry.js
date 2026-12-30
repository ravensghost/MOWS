// resources/js/components/registry.js
import authModalSecurity from './authModalSecurity';
import autoSave from './autoSave';
import sortableHelper from '../third-party/sortableHelper';
import tiptapHelper from '../third-party/tiptapHelper';

/**
 * Register remaining Alpine.data() components against Livewire 4's bundled Alpine instance.
 * Livewire 4 handles Alpine.start() automatically — never import standalone alpinejs here.
 */
document.addEventListener('alpine:init', () => {
    if (!window.Alpine) {
        return;
    }

    window.Alpine.data('authModalSecurity', authModalSecurity);
    window.Alpine.data('autoSave', autoSave);
    window.Alpine.data('sortableHelper', sortableHelper);
    window.Alpine.data('tiptapHelper', tiptapHelper);
});