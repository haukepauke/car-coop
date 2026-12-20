import Quill from 'quill';
import { Modal } from 'bootstrap';

// ── Quill editor ─────────────────────────────────────────────
const editorEl = document.getElementById('quill-editor');
if (editorEl) {
    const quill = new Quill('#quill-editor', {
        theme: 'snow',
        modules: {
            toolbar: [
                ['bold', 'italic', 'underline'],
                [{ 'list': 'ordered' }, { 'list': 'bullet' }],
                ['clean'],
            ],
        },
    });

    const form = document.getElementById('message-form');
    form.addEventListener('submit', () => {
        document.getElementById('message-content').value = quill.root.innerHTML;
    });

    const picker = document.getElementById('broadcast-picker');
    if (picker) setupBroadcast(picker, quill);
}

function setupBroadcast(picker, quill) {
    const form = picker.form;
    const search = document.getElementById('broadcast-search');
    const boards = [...picker.querySelectorAll('input[name="cars[]"]')];
    const sendEmail = form.elements.send_email;
    const review = document.getElementById('broadcast-review');
    const dialog = document.getElementById('broadcastConfirmModal');
    const confirmButton = document.getElementById('broadcastConfirmBtn');

    function updateAudience() {
        const all = form.elements.audience.value === 'all';
        picker.hidden = picker.disabled = all;
        const count = boards.filter(board => board.checked).length;
        document.getElementById('broadcast-count').value = count;
        review.disabled = (!all && !count) || !quill.getText().trim();
    }

    function filterBoards() {
        const query = search.value.trim().toLocaleLowerCase();
        for (const board of boards) {
            const label = board.labels[0];
            label.hidden = !label.textContent.toLocaleLowerCase().includes(query);
        }
        document.getElementById('broadcast-empty').hidden = boards.some(board => !board.labels[0].hidden);
    }

    search.addEventListener('input', filterBoards);
    form.addEventListener('change', updateAudience);
    quill.on('text-change', updateAudience);
    window.addEventListener('pageshow', () => {
        confirmButton.disabled = false;
        updateAudience();
        filterBoards();
    });
    filterBoards();
    updateAudience();

    form.addEventListener('submit', event => {
        if (event.submitter === confirmButton && dialog.classList.contains('show')) {
            confirmButton.disabled = true;
            return;
        }

        // Keyboard submission must go through the same review as clicking the button.
        event.preventDefault();
        updateAudience();
        if (review.disabled) return;

        const all = picker.disabled;
        document.getElementById('broadcast-preview-subject').textContent = form.elements.subject.value;
        document.getElementById('broadcast-confirm-all').hidden = !all || !sendEmail.checked;
        document.getElementById('broadcast-confirm-all-boards').hidden = !all || sendEmail.checked;
        document.getElementById('broadcast-confirm-selected').hidden = all;
        document.getElementById('broadcast-confirm-email').hidden = !sendEmail.checked;
        document.getElementById('broadcast-confirm-boards').hidden = sendEmail.checked;
        document.getElementById('broadcast-send').hidden = !all || !sendEmail.checked;
        document.getElementById('broadcast-post').hidden = sendEmail.checked;
        document.getElementById('broadcast-post-email').hidden = all || !sendEmail.checked;
        const recipients = document.getElementById('broadcast-recipients');
        recipients.replaceChildren();
        if (!all) {
            for (const board of boards.filter(board => board.checked)) {
                const item = document.createElement('li');
                item.textContent = board.labels[0].textContent.trim();
                recipients.append(item);
            }
        }
        Modal.getOrCreateInstance(dialog).show();
    });
    dialog.addEventListener('hidden.bs.modal', () => review.focus());
}
