import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['icon', 'file', 'preview'];

    select({ target }) {
        this.fileTarget.value = '';
        this.showPreview(target.nextElementSibling.src, false);
    }

    upload() {
        const file = this.fileTarget.files[0];
        if (!file) return;

        this.iconTargets.forEach(icon => { icon.checked = false; });
        this.showPreview(URL.createObjectURL(file), true);
    }

    showPreview(src, uploaded) {
        this.releasePreview();
        if (uploaded) this.objectUrl = src;
        const image = this.previewTarget.querySelector('img');
        image.src = src;
        image.classList.toggle('rounded-circle', uploaded);
    }

    releasePreview() {
        if (this.objectUrl) URL.revokeObjectURL(this.objectUrl);
        this.objectUrl = null;
    }

    disconnect() {
        this.releasePreview();
    }
}
