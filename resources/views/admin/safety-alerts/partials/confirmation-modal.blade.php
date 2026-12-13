<div
    class="safety-alert-modal"
    data-safety-alert-modal
    hidden
    role="dialog"
    aria-modal="true"
    aria-labelledby="safety-alert-modal-title"
    aria-describedby="safety-alert-modal-message"
>
    <div class="safety-alert-modal-backdrop" data-safety-alert-dismiss></div>
    <section class="safety-alert-modal-dialog">
        <button type="button" class="safety-alert-modal-close" data-safety-alert-dismiss aria-label="Close confirmation">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"></path></svg>
        </button>
        <div class="safety-alert-modal-icon" data-safety-alert-icon="deactivate" aria-hidden="true">
            <svg viewBox="0 0 24 24"><path d="M12 3v10M12 17h.01M5.2 19h13.6L12 4 5.2 19z"></path></svg>
        </div>
        <div class="safety-alert-modal-icon" data-safety-alert-icon="delete" aria-hidden="true" hidden>
            <svg viewBox="0 0 24 24"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"></path></svg>
        </div>
        <div class="safety-alert-modal-icon" data-safety-alert-icon="activate" aria-hidden="true" hidden>
            <svg viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"></path></svg>
        </div>
        <h2 id="safety-alert-modal-title" data-safety-alert-title></h2>
        <p id="safety-alert-modal-message" data-safety-alert-message></p>
        <div class="safety-alert-modal-summary">
            <strong data-safety-alert-summary-title></strong>
            <span>Alert ID: <b data-safety-alert-summary-id></b></span>
            <span>Level: <b class="safety-alert-modal-badge" data-safety-alert-summary-level></b></span>
            <span>Status: <b class="safety-alert-modal-badge" data-safety-alert-summary-status></b></span>
        </div>
        <p class="safety-alert-modal-warning" data-safety-alert-warning>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l9 17H3L12 3zM12 9v4M12 17h.01"></path></svg>
            <span></span>
        </p>
        <div class="safety-alert-modal-actions">
            <button type="button" class="safety-alert-modal-cancel" data-safety-alert-dismiss>Cancel</button>
            <button type="button" class="safety-alert-modal-confirm" data-safety-alert-confirm></button>
        </div>
    </section>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.querySelector('[data-safety-alert-modal]');
    if (!modal) return;

    const title = modal.querySelector('[data-safety-alert-title]');
    const message = modal.querySelector('[data-safety-alert-message]');
    const summaryTitle = modal.querySelector('[data-safety-alert-summary-title]');
    const summaryId = modal.querySelector('[data-safety-alert-summary-id]');
    const summaryLevel = modal.querySelector('[data-safety-alert-summary-level]');
    const summaryStatus = modal.querySelector('[data-safety-alert-summary-status]');
    const warning = modal.querySelector('[data-safety-alert-warning]');
    const warningText = warning.querySelector('span');
    const cancel = modal.querySelector('.safety-alert-modal-cancel');
    const confirm = modal.querySelector('[data-safety-alert-confirm]');
    const close = modal.querySelector('.safety-alert-modal-close');
    let pendingForm = null;
    let trigger = null;
    let previousOverflow = '';

    const statusClass = value => 'safety-alert-modal-status-' + (value || 'unknown').toLowerCase();
    const levelClass = value => 'safety-alert-modal-level-' + (value || 'unknown').toLowerCase();
    const setBadge = (element, value, prefix) => {
        element.textContent = value || 'Unavailable';
        element.className = 'safety-alert-modal-badge ' + prefix(value);
    };
    const closeModal = () => {
        modal.hidden = true;
        document.body.style.overflow = previousOverflow;
        pendingForm = null;
        if (trigger && document.contains(trigger)) trigger.focus();
        trigger = null;
    };
    const openModal = (button, form) => {
        trigger = button;
        pendingForm = form;
        const action = button.dataset.safetyAction || 'delete';
        const alertTitle = button.dataset.alertTitle || 'Safety alert';
        const alertId = button.dataset.alertId || 'Unavailable';
        const alertLevel = button.dataset.alertLevel || 'Unavailable';
        const alertStatus = button.dataset.alertStatus || 'Unavailable';
        const content = {
            deactivate: ['Deactivate Safety Alert?', 'This will make the safety alert inactive without deleting its record.', 'Deactivate Alert', 'Deactivating...', 'The alert will remain in the database.'],
            delete: ['Delete Safety Alert?', 'Are you sure you want to permanently delete this safety alert?', 'Delete Alert', 'Deleting...', 'This action cannot be undone.'],
            activate: ['Activate Safety Alert?', 'The alert will follow its configured schedule and become active when its start time is reached.', 'Activate Alert', 'Activating...', 'The alert will follow its configured schedule.']
        }[action];
        title.textContent = content[0];
        message.textContent = content[1];
        summaryTitle.textContent = alertTitle;
        summaryId.textContent = '#' + alertId;
        setBadge(summaryLevel, alertLevel, levelClass);
        setBadge(summaryStatus, alertStatus, statusClass);
        warning.hidden = action === 'activate';
        warningText.textContent = content[4];
        modal.querySelectorAll('[data-safety-alert-icon]').forEach(icon => icon.hidden = icon.dataset.safetyAlertIcon !== action);
        confirm.textContent = content[2];
        confirm.dataset.loadingLabel = content[3];
        confirm.className = 'safety-alert-modal-confirm safety-alert-modal-confirm-' + action;
        confirm.disabled = false;
        cancel.disabled = false;
        close.disabled = false;
        modal.hidden = false;
        previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        window.requestAnimationFrame(() => cancel.focus());
    };

    document.querySelectorAll('[data-safety-alert-action-form]').forEach(form => {
        form.addEventListener('submit', function (event) {
            if (form.dataset.confirmed === '1') return;
            event.preventDefault();
            const button = form.querySelector('[data-safety-alert-action]');
            if (button) openModal(button, form);
        });
    });
    modal.querySelectorAll('[data-safety-alert-dismiss]').forEach(button => button.addEventListener('click', closeModal));
    confirm.addEventListener('click', function () {
        if (!pendingForm || pendingForm.dataset.confirmed === '1') return;
        pendingForm.dataset.confirmed = '1';
        confirm.disabled = true;
        cancel.disabled = true;
        close.disabled = true;
        confirm.textContent = confirm.dataset.loadingLabel;
        const submit = pendingForm.querySelector('[data-safety-alert-action]');
        if (submit) submit.disabled = true;
        pendingForm.requestSubmit();
    });
    document.addEventListener('keydown', function (event) {
        if (modal.hidden) return;
        if (event.key === 'Escape') { event.preventDefault(); closeModal(); return; }
        if (event.key !== 'Tab') return;
        const focusable = [close, cancel, confirm].filter(button => button && !button.disabled);
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
});
</script>
