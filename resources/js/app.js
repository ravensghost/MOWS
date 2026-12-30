// resources/js/app.js

// 1. Third-Party Helpers & Global Wrappers
import './third-party/alpineHelper';
import './third-party/purifyHelper';
import './third-party/sweetalert2Helper';
import './third-party/selectHelper';
import './third-party/searchHelper';
import './third-party/dropzoneHelper';
import './third-party/tiptapHelper';
import './third-party/sortableHelper';
import './third-party/flatpickrHelper';
import './third-party/autosizeHelper';
import './third-party/lightboxHelper';
import './third-party/chartHelper';
import './third-party/tooltipHelper';
import './third-party/clipboardHelper';

// 2. Custom Vanilla Utilities
import './utility/domHelper';
import './utility/debounceHelper';
import './utility/storageHelper';
import './utility/fetchHelper';
import './utility/modalHelper';
import './utility/themeColourHelper';
import './utility/voiceDictationHelper';
import './utility/canvasOverlayHelper';

// 3. Alpine Component & Manager Registry (Initialises Alpine)
import './components/registry';