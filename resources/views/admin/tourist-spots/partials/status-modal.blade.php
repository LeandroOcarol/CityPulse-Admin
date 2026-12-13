<div class="spot-status-modal" data-spot-status-modal hidden>
    <div class="spot-status-modal-backdrop" data-status-cancel></div>
    <section class="spot-status-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="spot-status-modal-title" aria-describedby="spot-status-modal-message" tabindex="-1">
        <h2 id="spot-status-modal-title" data-status-title></h2>
        <p class="spot-status-modal-name" data-status-name></p>
        <p id="spot-status-modal-message" data-status-message></p>
        <div class="spot-status-modal-actions">
            <button type="button" class="spot-status-modal-cancel" data-status-cancel>Cancel</button>
            <button type="button" class="spot-status-modal-confirm" data-status-confirm></button>
        </div>
    </section>
</div>

@once
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const modal = document.querySelector('[data-spot-status-modal]');
                if (!modal) return;
                const dialog = modal.querySelector('.spot-status-modal-dialog');
                const title = modal.querySelector('[data-status-title]');
                const name = modal.querySelector('[data-status-name]');
                const message = modal.querySelector('[data-status-message]');
                const confirmButton = modal.querySelector('[data-status-confirm]');
                let pendingForm = null;
                let returnFocus = null;

                const close = () => {
                    modal.hidden = true;
                    document.body.classList.remove('spot-status-modal-open');
                    pendingForm = null;
                    if (returnFocus) returnFocus.focus();
                };

                document.querySelectorAll('[data-spot-status-form]').forEach((form) => {
                    form.addEventListener('submit', (event) => {
                        if (form.dataset.confirmed === 'true') {
                            form.querySelector('button[type="submit"]').disabled = true;
                            return;
                        }
                        event.preventDefault();
                        pendingForm = form;
                        returnFocus = form.querySelector('button[type="submit"]');
                        const inactive = form.dataset.nextStatus === 'inactive';
                        title.textContent = inactive ? 'Deactivate Tourist Spot?' : 'Activate Tourist Spot?';
                        name.textContent = form.dataset.spotName || '';
                        message.textContent = inactive
                            ? 'This tourist spot will be marked as inactive. Its information will remain in the database, and it can be reactivated later.'
                            : 'This tourist spot will be marked as active again.';
                        confirmButton.textContent = inactive ? 'Deactivate' : 'Activate';
                        confirmButton.classList.toggle('is-danger', inactive);
                        confirmButton.classList.toggle('is-success', !inactive);
                        modal.hidden = false;
                        document.body.classList.add('spot-status-modal-open');
                        confirmButton.focus();
                    });
                });

                modal.querySelectorAll('[data-status-cancel]').forEach((button) => button.addEventListener('click', close));
                confirmButton.addEventListener('click', () => {
                    if (!pendingForm) return;
                    const form = pendingForm;
                    form.dataset.confirmed = 'true';
                    close();
                    form.requestSubmit();
                });
                document.addEventListener('keydown', (event) => {
                    if (!modal.hidden && event.key === 'Escape') close();
                });
            });
        </script>
    @endpush
@endonce
