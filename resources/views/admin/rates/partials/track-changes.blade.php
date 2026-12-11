@once
@push('scripts')
<script>
    // Visitor Rates: highlight inputs changed since the page loaded, and warn
    // before leaving with unsaved changes. Forms opt in with data-track-changes.
    (() => {
        const isChanged = el => el.type === 'checkbox' || el.type === 'radio'
            ? el.checked !== el.defaultChecked
            : el.tagName === 'SELECT'
                ? [...el.options].some(o => o.selected !== o.defaultSelected)
                : el.value !== el.defaultValue;
        let submitting = false;
        const onChange = e => {
            const form = e.target.closest('form[data-track-changes]');
            if (!form || !e.target.name || e.target.name === 'confirm_active') return;
            e.target.classList.toggle('rate-changed', isChanged(e.target));
            form.querySelector('[data-unsaved]')?.classList.toggle('hidden', !form.querySelector('.rate-changed'));
        };
        document.addEventListener('input', onChange);
        document.addEventListener('change', onChange);
        document.addEventListener('submit', () => { submitting = true; });
        window.addEventListener('beforeunload', e => {
            if (!submitting && document.querySelector('form[data-track-changes] .rate-changed')) e.preventDefault();
        });
    })();
</script>
@endpush
@endonce
