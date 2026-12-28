import { Controller } from '@hotwired/stimulus';

/*
 * Copies the source field's value to the clipboard and says so on the button for two seconds.
 *
 *   <div data-controller="clipboard" data-clipboard-copied-value="Copied!">
 *     <input readonly value="…" data-clipboard-target="source">
 *     <button type="button" data-clipboard-target="button" data-action="clipboard#copy">Copy</button>
 *   </div>
 *
 * Without the Clipboard API (an http page) the text is still selected, ready for Ctrl+C.
 */
export default class extends Controller {
    static targets = ['source', 'button'];
    static values = { copied: String };

    copy() {
        const source = this.sourceTarget;
        source.select();
        source.setSelectionRange(0, source.value.length);
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(source.value).then(() => this.confirm(), () => {});
        }
    }

    confirm() {
        if (!this.hasButtonTarget || !this.copiedValue) return;
        const button = this.buttonTarget;
        const original = button.innerHTML;
        button.textContent = this.copiedValue;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => { button.innerHTML = original; }, 2000);
    }

    disconnect() {
        clearTimeout(this.timer);
    }
}
