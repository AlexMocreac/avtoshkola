(() => {
    'use strict';

    function setupSales(register) {
        const period = register.querySelector('[data-finance-sales-period]');
        const dates = register.querySelector('[data-finance-sales-dates]');
        const profile = register.querySelector('[data-finance-sale-profile]');
        const settlements = register.querySelector('[data-finance-sale-settlements]');
        let selected = null;

        function syncDates() {
            const custom = period.value === 'custom';
            dates.hidden = !custom;
            dates.disabled = !custom;
        }

        function syncSelection() {
            selected?.closest('tr').classList.remove('is-selected');
            selected = register.querySelector('[data-finance-sale-select]:checked');
            selected?.closest('tr').classList.add('is-selected');
            profile.disabled = !selected;
            settlements.disabled = !selected;
        }

        function setupSaleDialog(button, urlKey, loadingMessage, errorMessage) {
            const dialog = document.getElementById(button.dataset.dialogOpen);
            const status = dialog.querySelector('[data-finance-sale-dialog-status]');
            const details = dialog.querySelector('[data-finance-sale-dialog-details]');
            let activeRequest = null;

            button.addEventListener('click', async () => {
                if (!selected) return;
                activeRequest?.abort();
                const request = new AbortController();
                activeRequest = request;
                status.hidden = false;
                status.textContent = loadingMessage;
                details.replaceChildren();
                details.setAttribute('aria-busy', 'true');
                try {
                    const response = await fetch(selected.dataset[urlKey], {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        signal: request.signal,
                    });
                    if (request.signal.aborted) return;
                    if (response.redirected) {
                        window.location.reload();
                        return;
                    }
                    if (!response.ok) {
                        const error = await response.json().catch(() => null);
                        if (!request.signal.aborted) status.textContent = error?.message || errorMessage;
                        return;
                    }
                    const html = await response.text();
                    if (request.signal.aborted) return;
                    details.innerHTML = html;
                    status.hidden = true;
                } catch (_) {
                    if (!request.signal.aborted) status.textContent = errorMessage;
                } finally {
                    if (activeRequest === request) details.removeAttribute('aria-busy');
                }
            });
            dialog.addEventListener('close', () => {
                if (!dialog.open) activeRequest?.abort();
            });
        }

        period.addEventListener('change', syncDates);
        register.addEventListener('change', (event) => {
            if (event.target.matches('[data-finance-sale-select]')) syncSelection();
        });
        register.addEventListener('click', (event) => {
            if (event.target.closest('a, button, input, label')) return;
            const radio = event.target.closest('[data-finance-sale-row]')?.querySelector('[data-finance-sale-select]');
            if (!radio) return;
            radio.focus({ preventScroll: true });
            radio.click();
        });
        setupSaleDialog(profile, 'profileUrl', 'Загружаем профиль…', 'Не удалось загрузить профиль. Попробуйте еще раз.');
        setupSaleDialog(settlements, 'settlementsUrl', 'Загружаем расчеты…', 'Не удалось загрузить расчеты. Попробуйте еще раз.');

        syncDates();
        syncSelection();
        window.addEventListener('pageshow', () => {
            syncDates();
            syncSelection();
        });
    }

    const salesRegister = document.querySelector('[data-finance-sales]');
    if (salesRegister) setupSales(salesRegister);

    const dialog = document.getElementById('finance-editor');
    if (!dialog) return;

    const form = dialog.querySelector('form');
    const baseAction = form.getAttribute('action');
    const title = dialog.querySelector('h2');
    const recordLabel = dialog.querySelector('[data-finance-record-label]');
    const payoutKind = form.querySelector('input[type="hidden"][name="kind"]');
    const direction = form.elements.namedItem('direction');
    const category = form.elements.namedItem('category_id');
    const rateBasis = form.elements.namedItem('rate_basis');
    const amountLabel = form.querySelector('[data-finance-amount-label]');
    const errorNotice = form.querySelector('[data-finance-error]');
    const submit = form.querySelector('button[type="submit"]');

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (submit.disabled) return;
        submit.disabled = true;
        submit.textContent = 'Сохраняем…';
        errorNotice.hidden = true;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(form),
            });
            if (response.redirected) {
                window.location.reload();
                return;
            }
            const result = await response.json();
            if (response.ok && result.redirect) {
                window.location.assign(result.redirect);
                return;
            }
            errorNotice.textContent = result.message || 'Не удалось сохранить запись.';
        } catch (_) {
            errorNotice.textContent = 'Связь прервалась. Проверьте журнал перед повторной отправкой.';
        }
        errorNotice.hidden = false;
        errorNotice.scrollIntoView({ block: 'nearest' });
        submit.disabled = false;
        submit.textContent = 'Сохранить';
    });

    function syncCategories() {
        if (!category) return;
        const selectedDirection = payoutKind ? 'expense' : direction.value;
        for (const option of category.options) {
            option.disabled = !!option.dataset.direction && option.dataset.direction !== selectedDirection;
            option.hidden = option.disabled;
        }
        if (category.selectedOptions[0]?.disabled) category.value = '';
    }

    function syncRateBasis() {
        if (!rateBasis) return;
        amountLabel.textContent = rateBasis.value === 'percent' ? 'Ставка, %' : 'Ставка, ₽';
    }

    direction?.addEventListener('change', syncCategories);
    rateBasis?.addEventListener('change', syncRateBasis);

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-dialog-open="finance-editor"]');
        if (!button) return;

        const record = button.dataset.financeRecord ? JSON.parse(button.dataset.financeRecord) : null;
        const employee = button.dataset.financePayout;
        const mode = employee ? 'payout' : (record ? 'edit' : 'create');
        form.reset();
        errorNotice.hidden = true;
        form.setAttribute('action', record ? `${baseAction}/${record.id}` : baseAction);
        title.textContent = mode === 'payout' ? 'Выплатить сотруднику' : (record ? dialog.dataset.editTitle : dialog.dataset.createTitle);
        recordLabel.textContent = record?.label || '';
        recordLabel.hidden = !recordLabel.textContent;

        dialog.querySelectorAll('[data-finance-only]').forEach((field) => {
            field.hidden = field.dataset.financeOnly !== mode;
            field.querySelector('input, select, textarea').disabled = field.hidden;
        });
        dialog.querySelectorAll('[data-payout-only]').forEach((option) => {
            option.disabled = mode !== 'payout';
            option.hidden = option.disabled;
        });
        if (payoutKind) {
            payoutKind.value = employee ? 'payout' : 'accrual';
            if (employee) form.elements.namedItem('employee_id').value = employee;
            const selectedEmployee = form.elements.namedItem('employee_id').selectedOptions[0];
            if (selectedEmployee?.disabled) form.elements.namedItem('employee_id').value = '';
        }
        if (record) {
            for (const [key, value] of Object.entries(record)) {
                const field = form.elements.namedItem(key);
                if (field) field.value = value ?? '';
            }
        }
        syncCategories();
        syncRateBasis();
    }, true);
})();
