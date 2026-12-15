(() => {
    'use strict';
    const root = document.querySelector('[data-review]');
    if (!root) return;
    const filters = root.querySelector('[data-review-filters]');
    const form = root.querySelector('[data-review-publish]');
    if (filters) {
        const refresh = event => {
            if (form) form.querySelector('[type=submit]').disabled = true;
            if (filters.checkValidity()) filters.requestSubmit();
            else if (event.target === filters.elements.client && !filters.elements.client.value && filters.elements.month.validity.valid) {
                window.location.assign('index.php?page=admin&section=reports-list&review=1&month=' +
                    encodeURIComponent(filters.elements.month.value));
            }
        };
        filters.addEventListener('change', event => {
            if (!event.isComposing) refresh(event);
        });
        filters.addEventListener('compositionend', refresh);
        window.addEventListener('pageshow', event => {
            if (event.persisted) filters.reset();
        });
    }
    if (form) {
        const edit = form.querySelector('[data-review-edit]');
        const label = edit.textContent;
        const rows = [...form.querySelectorAll('[data-review-row]')];
        const submit = form.querySelector('[type=submit]');
        const total = form.querySelector('[data-review-total]');
        const selection = form.elements.selection;
        if (selection.defaultValue !== 'all') {
            const keep = new Set(JSON.parse(selection.defaultValue));
            rows.forEach((row, i) => { row.querySelector('input').checked = keep.has(i); });
        }
        let editing = false;
        function update() {
            const ids = [];
            let minutes = 0;
            rows.forEach(row => {
                const input = row.querySelector('input');
                input.hidden = !editing;
                row.hidden = !editing && !input.checked;
                row.classList.toggle('rw-excluded', !input.checked);
                if (input.checked) {
                    ids.push(Number(row.dataset.reviewRow));
                    minutes += Number(row.dataset.minutes);
                }
            });
            total.textContent = [minutes >= 60 && Math.floor(minutes / 60) + ' h',
                (minutes % 60 || !minutes) && minutes % 60 + ' min'].filter(Boolean).join(' ');
            form.elements.selection.value = JSON.stringify(ids);
            submit.disabled = !ids.length || editing || filters.elements.client.value !== form.elements.client.value
                || filters.elements.month.value !== form.elements.month.value;
        }
        edit.hidden = rows.length < 2;
        edit.addEventListener('click', () => {
            editing = !editing;
            edit.textContent = editing ? edit.dataset.done : label;
            update();
        });
        form.addEventListener('change', update);
        window.addEventListener('pageshow', update);
        form.addEventListener('submit', event => {
            update();
            if (submit.disabled) event.preventDefault();
            else submit.disabled = true;
        });
        update();
    }
    const button = root.querySelector('[data-review-copy]');
    if (button) {
        button.hidden = false;
        const field = root.querySelector('#rw-url');
        const status = root.querySelector('[role=status]');
        async function copy() {
            try {
                await navigator.clipboard.writeText(field.value);
                status.textContent = button.dataset.success;
            } catch {
                field.focus();
                field.select();
                status.textContent = button.dataset.failure;
            }
        }
        button.addEventListener('click', copy);
        if (button.dataset.auto === '1') copy();
    }
    const revoke = root.querySelector('[data-review-revoke]');
    if (revoke) revoke.addEventListener('submit', event => {
        if (!window.confirm(revoke.dataset.confirm)) event.preventDefault();
    });
})();
