// resources/js/app.js

// 1. Third-Party Helpers & Global Wrappers (Eager Core Only)
import './third-party/purifyHelper';
import './third-party/searchHelper';
import './third-party/tiptapHelper';
import './third-party/sortableHelper';
import './third-party/lightboxHelper';
import './third-party/tooltipHelper';
import './third-party/clipboardHelper';

// 2. Custom Vanilla Utilities
import './utility/debounceHelper';
import './utility/storageHelper';
import './utility/themeColourHelper';
import './utility/voiceDictationHelper';
import './utility/canvasOverlayHelper';

// 3. Alpine Component Registry (Hooks into Livewire 4's bundled Alpine via alpine:init)
import './components/registry';