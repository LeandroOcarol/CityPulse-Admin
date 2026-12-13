<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-safety-alert-form]').forEach(form => {
        form.addEventListener('submit', function (event) {
            if (form.dataset.submitting === '1') {
                event.preventDefault();
                return;
            }
            form.dataset.submitting = '1';
            const submit = form.querySelector('[data-safety-alert-submit]');
            if (submit) {
                submit.disabled = true;
                submit.textContent = submit.textContent.trim() === 'Create Alert' ? 'Creating...' : 'Saving...';
            }
        });
    });
});
</script>
