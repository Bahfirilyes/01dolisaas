/* Progressive enhancement: server-rendered navigation and forms also work without JS. */
(() => {
    'use strict';
    const root = document.querySelector('.hr-workforce');
    if (!root) return;
    const search = root.querySelector('#hr-search');
    const statusFilter = root.querySelector('#hr-status-filter');
    const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase().trim();
    const filter = () => {
        const query = normalize(search?.value || '');
        const status = statusFilter?.value || '';
        let visible = 0;
        root.querySelectorAll('[data-hr-person]').forEach(row => {
            row.hidden = !normalize(row.dataset.hrPerson).includes(query) || Boolean(status && row.dataset.hrStatus !== status);
            if (!row.hidden) visible++;
        });
        const empty = root.querySelector('#hr-no-results');
        if (empty) empty.hidden = visible > 0 || (!query && !status);
    };
    search?.addEventListener('input', filter);
    statusFilter?.addEventListener('change', filter);
    root.querySelector('[data-hr-print]')?.addEventListener('click', () => window.print());

    root.querySelectorAll('.hr-quick-form').forEach(form => {
        const details = form.querySelector('details');
        const input = form.querySelector('input[name="late_minutes"]');
        const deductionInput = form.querySelector('input[name="manual_deduction"]');
        const lateFields = [input, deductionInput].filter(Boolean);
        lateFields.forEach(field => { field.disabled = !details.open; });
        details.addEventListener('toggle', () => {
            lateFields.forEach(field => { field.disabled = !details.open; });
            input.required = details.open;
            if (details.open) input.focus();
        });
        lateFields.forEach(field => field.addEventListener('keydown', event => {
            if (event.key === 'Enter') {
                event.preventDefault();
                form.requestSubmit(form.querySelector('button[value="late"]'));
            }
        }));
        form.querySelectorAll('button[name="attendance"]').forEach(button => {
            button.addEventListener('click', () => { lateFields.forEach(field => { field.disabled = button.value !== 'late'; }); });
        });
    });

    const assignDialog = root.querySelector('#hr-assign-dialog');
    if (assignDialog && typeof assignDialog.showModal === 'function') {
        const assignForm = root.querySelector('#hr-assign-form');
        const context = root.querySelector('#hr-assign-context');
        const assignField = name => assignForm.elements.namedItem(name);
        const updateContext = name => {
            const date = assignField('work_date').value;
            const formatted = new Date(date + 'T12:00:00').toLocaleDateString(document.documentElement.lang || undefined, {day: 'numeric', month: 'long', year: 'numeric'});
            context.textContent = [name, formatted].filter(Boolean).join(' · ');
        };
        root.querySelectorAll('[data-hr-assign]').forEach(link => {
            link.addEventListener('click', event => {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                if (!root.dispatchEvent(new Event('hr:beforeassign', {cancelable: true}))) return;
                assignForm.reset();
                assignField('employee').value = link.dataset.employee;
                assignField('work_date').value = link.dataset.date;
                assignField('start_time').value = '08:00';
                assignField('end_time').value = '16:00';
                updateContext(link.dataset.employeeName);
                assignDialog.showModal();
            });
        });
        root.querySelector('[data-hr-dismiss]').addEventListener('click', () => assignDialog.close());
        if (assignDialog.dataset.reopen === '1') {
            updateContext('');
            assignDialog.showModal();
        }
    }

    const form = root.querySelector('#hr-shift-form');
    if (!form) return;
    const field = name => form.elements.namedItem(name);
    const attendance = field('attendance');
    const lateField = root.querySelector('#hr-late-field');
    const lateInput = field('late_minutes');
    const updateStatus = () => {
        lateField.hidden = attendance.value !== 'late';
        lateInput.required = attendance.value === 'late';
        lateInput.min = attendance.value === 'late' ? '1' : '0';
        lateInput.disabled = attendance.value !== 'late';
        const manualField = root.querySelector('#hr-manual-deduction-field');
        if (manualField) {
            manualField.hidden = attendance.value !== 'late';
            field('manual_deduction').disabled = attendance.value !== 'late';
        }
    };
    const minutes = value => {
        if (!/^\d{2}:\d{2}$/.test(value)) return NaN;
        const [hours, mins] = value.split(':').map(Number);
        return hours * 60 + mins;
    };
    const updateDuration = () => {
        const start = minutes(field('start_time').value);
        let end = minutes(field('end_time').value);
        const overnight = end <= start;
        if (overnight) end += 1440;
        const duration = end - start - Number(field('break_minutes').value);
        const output = root.querySelector('#hr-duration');
        output.textContent = Number.isFinite(duration) && duration > 0
            ? `${output.dataset.label} : ${Math.floor(duration / 60)} h ${String(duration % 60).padStart(2, '0')}${overnight ? ` · ${output.dataset.night}` : ''}`
            : '';
        lateInput.max = duration > 0 ? String(duration) : '1440';
    };
    const employeeSelect = form.querySelector('select[name="employee"]');
    const updateRate = () => {
        const hint = root.querySelector('#hr-rate-hint');
        if (!hint || field('daily_rate')?.value || employeeSelect.disabled) return;
        const rate = employeeSelect.selectedOptions[0]?.dataset.rate;
        hint.textContent = rate !== undefined && rate !== '' ? `${hint.dataset.label} : ${Number(rate).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}` : hint.dataset.label + ' : —';
    };
    attendance.addEventListener('change', updateStatus);
    ['start_time', 'end_time', 'break_minutes'].forEach(name => field(name).addEventListener('input', updateDuration));
    employeeSelect.addEventListener('change', updateRate);
    field('daily_rate')?.addEventListener('input', updateRate);
    updateStatus();
    updateDuration();
    updateRate();
    let dirty = form.dataset.error === '1';
    form.addEventListener('input', () => { dirty = true; });
    form.addEventListener('change', () => { dirty = true; });
    form.addEventListener('submit', () => { dirty = false; });
    root.addEventListener('hr:beforeassign', event => {
        if (dirty && !window.confirm(form.dataset.unsaved)) event.preventDefault();
        else dirty = false;
    });
    window.addEventListener('beforeunload', event => {
        if (!dirty) return;
        event.preventDefault();
        event.returnValue = '';
    });
    root.querySelectorAll('a[href]').forEach(link => {
        link.addEventListener('click', event => {
            if (!dirty || link.target === '_blank' || event.ctrlKey || event.metaKey) return;
            if (!window.confirm(form.dataset.unsaved)) event.preventDefault();
            else dirty = false;
        });
    });
    if (location.hash === '#hr-edit' || form.dataset.error === '1') {
        const editor = root.querySelector('#hr-edit');
        editor.focus({preventScroll: true});
        editor.scrollIntoView({behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth', block: 'start'});
    }
})();
