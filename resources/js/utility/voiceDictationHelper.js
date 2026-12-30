// resources/js/utility/voiceDictationHelper.js

/**
 * Zero-AI Browser Voice-to-Text Dictation Wrapper (Web Speech API)
 *
 * Provides optional browser-native speech dictation for textareas and editors
 * with zero external API calls, zero server overhead, and clean degradation
 * on browsers that do not expose SpeechRecognition.
 */
function resolveSpeechRecognitionConstructor() {
    if (typeof window === 'undefined') {
        return null;
    }

    return window.SpeechRecognition || window.webkitSpeechRecognition || null;
}

window.VoiceDictation = {
    activeRecognition: null,
    activeTarget: null,

    isSupported() {
        return resolveSpeechRecognitionConstructor() !== null;
    },

    isListening(targetEl = null) {
        if (!this.activeRecognition) {
            return false;
        }

        return targetEl ? this.activeTarget === targetEl : true;
    },

    stop() {
        if (this.activeRecognition) {
            try {
                this.activeRecognition.stop();
            } catch {
                // Ignore stop errors if recognition has already ended
            }
        }

        this.activeRecognition = null;
        this.activeTarget = null;
    },

    /**
     * Toggle live dictation into a target `<textarea>` or `<input>` element.
     *
     * @param {HTMLTextAreaElement|HTMLInputElement} targetEl
     * @param {Object} [options={}]
     * @returns {boolean} True if dictation started, false if stopped or unsupported.
     */
    toggle(targetEl, options = {}) {
        if (!targetEl || !this.isSupported()) {
            return false;
        }

        if (this.isListening(targetEl)) {
            this.stop();
            options.onStateChange?.(false);
            return false;
        }

        this.stop();

        const SpeechRecognitionCtor = resolveSpeechRecognitionConstructor();
        const recognition = new SpeechRecognitionCtor();
        recognition.continuous = Boolean(options.continuous ?? true);
        recognition.interimResults = false;
        recognition.lang = String(options.lang || document.documentElement.lang || 'en-GB');

        recognition.onresult = (event) => {
            let transcript = '';
            for (let i = event.resultIndex; i < event.results.length; i += 1) {
                if (event.results[i]?.isFinal && event.results[i][0]?.transcript) {
                    transcript += event.results[i][0].transcript;
                }
            }

            const cleaned = transcript.trim();
            if (!cleaned) {
                return;
            }

            const current = String(targetEl.value || '');
            const separator = current.length > 0 && !/\s$/.test(current) ? ' ' : '';
            targetEl.value = `${current}${separator}${cleaned}`;
            targetEl.dispatchEvent(new Event('input', { bubbles: true }));
            options.onTranscript?.(cleaned, targetEl.value);
        };

        recognition.onerror = (event) => {
            options.onError?.(event?.error || 'speech_error');
            this.stop();
            options.onStateChange?.(false);
        };

        recognition.onend = () => {
            if (this.activeRecognition === recognition) {
                this.activeRecognition = null;
                this.activeTarget = null;
                options.onStateChange?.(false);
            }
        };

        this.activeRecognition = recognition;
        this.activeTarget = targetEl;
        recognition.start();
        options.onStateChange?.(true);

        return true;
    },
};

export default window.VoiceDictation;