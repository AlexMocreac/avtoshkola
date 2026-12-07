<?php

use App\Models\Finance;
use App\Models\User;

$editorTitles = match ($section) {
    'sales' => ['', 'Редактировать продажу'],
    'planned-payments' => ['Добавить взнос', 'Редактировать взнос'],
    'bank-statements' => ['Добавить выписку', 'Редактировать выписку'],
    'staff-settlements' => ['Начислить сотруднику', ''],
    'operations' => ['Добавить операцию', ''],
    'accounts' => ['Добавить кассу или счет', 'Редактировать кассу или счет'],
    'payment-categories' => ['Добавить статью', 'Редактировать статью'],
    'piecework-rates' => ['Добавить ставку', 'Редактировать ставку'],
    default => null,
};
if ($editorTitles === null) return;

$options = static fn (array $items): array => array_column($items, 'name', 'id');
$accountField = ['name' => 'kassa_id', 'label' => 'Касса или счет', 'options' => $options($activeAccounts),
    'placeholder' => 'Выберите кассу или счет', 'required' => true];
$categoryField = ['name' => 'category_id', 'label' => 'Статья платежа', 'options' => $options($categoryOptions),
    'placeholder' => 'Без статьи', 'directions' => array_column($categoryOptions, 'direction', 'id')];
$amountField = ['name' => 'amount', 'label' => 'Сумма, ₽', 'type' => 'number', 'min' => '0.01',
    'max' => '9999999999.99', 'step' => '0.01', 'required' => true];
$timestampField = ['name' => 'occurred_at', 'label' => 'Дата и время', 'type' => 'datetime-local', 'value' => date('Y-m-d\TH:i'), 'required' => true];
$notesField = ['name' => 'notes', 'label' => 'Примечание', 'type' => 'textarea', 'limit' => 255, 'wide' => true];
$statusField = ['name' => 'status', 'label' => 'Статус', 'options' => Finance::RECORD_STATUSES, 'value' => 'active', 'required' => true];
$editorScope = match ($section) {
    'sales', 'planned-payments' => $filters['sale'],
    'operations', 'bank-statements' => $filters['account'],
    'staff-settlements' => $filters['employee'],
    default => '',
};
$today = date('Y-m-d');
$saleLabels = [];
foreach ($saleOptions as $option) {
    $saleLabels[(int) $option['id']] = $option['student_name'] . ' · ' . $option['service_name'] . ' · №' . $option['id']
        . ' · можно запланировать ' . $money($option['available']);
}

$fields = match ($section) {
    'sales' => [
        ['name' => 'sold_on', 'label' => 'Дата продажи', 'type' => 'date', 'required' => true],
        $amountField,
        array_replace($notesField, ['limit' => 5000]),
    ],
    'planned-payments' => [
        ['name' => 'sale_id', 'label' => 'Продажа', 'options' => $saleLabels, 'placeholder' => 'Выберите продажу',
            'value' => $filters['sale'], 'required' => true, 'wide' => true, 'only' => 'create'],
        ['name' => 'due_on', 'label' => 'Срок оплаты', 'type' => 'date', 'value' => $today, 'required' => true],
        $amountField,
        array_replace($statusField, ['options' => ['active' => 'По графику', 'cancelled' => 'Отменен'], 'only' => 'edit', 'wide' => true]),
        $notesField,
    ],
    'bank-statements' => [
        array_replace($accountField, ['label' => 'Банковский счет', 'placeholder' => 'Выберите банковский счет',
            'options' => $options($accountOptions), 'value' => $filters['account']]),
        ['name' => 'reference', 'label' => 'Номер или название выписки', 'limit' => 120, 'required' => true],
        ['name' => 'period_from', 'label' => 'Начало периода', 'type' => 'date', 'value' => $today, 'required' => true],
        ['name' => 'period_to', 'label' => 'Конец периода', 'type' => 'date', 'value' => $today, 'required' => true],
        array_replace($amountField, ['name' => 'received_amount', 'label' => 'Поступления, ₽', 'min' => '0', 'value' => '0']),
        array_replace($amountField, ['name' => 'spent_amount', 'label' => 'Списания, ₽', 'min' => '0', 'value' => '0']),
        array_replace($statusField, ['label' => 'Сверка', 'options' => Finance::STATEMENT_STATUSES, 'value' => 'pending', 'wide' => true]),
        $notesField,
    ],
    'staff-settlements' => [
        ['name' => 'kind', 'type' => 'hidden', 'value' => 'accrual'],
        ['name' => 'employee_id', 'label' => 'Сотрудник', 'options' => $options($employeeOptions), 'value' => $filters['employee'],
            'placeholder' => 'Выберите сотрудника', 'unavailable' => array_column(array_filter($employeeOptions,
                static fn (array $employee): bool => $employee['status'] === User::STATUS_DELETED), 'id'), 'wide' => true, 'required' => true],
        $amountField,
        $timestampField,
        array_replace($accountField, ['only' => 'payout']),
        array_replace($categoryField, ['only' => 'payout']),
        ['name' => 'reason', 'label' => 'Основание', 'limit' => 190, 'wide' => true, 'required' => true],
        $notesField,
    ],
    'operations' => [
        array_replace($accountField, ['value' => $filters['account']]),
        ['name' => 'direction', 'label' => 'Вид операции', 'options' => Finance::DIRECTIONS, 'value' => 'income', 'required' => true],
        $amountField,
        $timestampField,
        $categoryField,
        ['name' => 'counterparty', 'label' => 'Контрагент', 'limit' => 190],
        $notesField,
    ],
    'accounts' => [
        ['name' => 'name', 'label' => 'Название', 'limit' => 120, 'required' => true, 'wide' => true],
        ['name' => 'kind', 'label' => 'Тип', 'options' => Finance::ACCOUNT_KINDS, 'value' => 'cash', 'required' => true],
        $statusField,
        array_replace($notesField, ['name' => 'description', 'label' => 'Описание']),
    ],
    'payment-categories' => [
        ['name' => 'name', 'label' => 'Наименование', 'limit' => 120, 'required' => true, 'wide' => true],
        ['name' => 'direction', 'label' => 'Тип статьи', 'options' => Finance::DIRECTIONS, 'value' => 'income', 'required' => true],
        ['name' => 'sort_order', 'label' => 'Порядок отображения', 'type' => 'number', 'value' => '0', 'min' => '0', 'max' => '999999', 'step' => '1', 'required' => true],
        array_replace($statusField, ['wide' => true]),
        $notesField,
    ],
    'piecework-rates' => [
        ['name' => 'activity', 'label' => 'Тип занятий', 'options' => Finance::RATE_ACTIVITIES, 'value' => 'practice', 'required' => true],
        ['name' => 'employee_id', 'label' => 'Сотрудник', 'options' => $options($employeeOptions), 'placeholder' => 'Для всех'],
        ['name' => 'qualification', 'label' => 'Квалификация', 'limit' => 120],
        $statusField,
        ['name' => 'rate_basis', 'label' => 'Модель начисления', 'options' => Finance::RATE_BASES, 'value' => 'hour', 'required' => true],
        array_replace($amountField, ['label' => 'Ставка, ₽']),
        ['name' => 'starts_on', 'label' => 'Действует с', 'type' => 'date'],
        ['name' => 'ends_on', 'label' => 'Действует по', 'type' => 'date'],
        $notesField,
    ],
};
?>

<dialog class="modal finance-editor" id="finance-editor" aria-labelledby="finance-editor-title"
        data-create-title="<?= e($editorTitles[0]) ?>" data-edit-title="<?= e($editorTitles[1]) ?>">
    <div class="modal__surface">
        <header class="modal__header">
            <div><h2 id="finance-editor-title"><?= e($editorTitles[0] ?: $editorTitles[1]) ?></h2><p data-finance-record-label hidden></p></div>
            <button class="icon-button modal__close" type="button" data-dialog-close aria-label="Закрыть"><?= icon('x', 19) ?></button>
        </header>
        <form action="<?= e(url($path)) ?>" method="post" data-submit-loading>
            <?= csrf_field() ?>
            <?php if ($editorScope): ?><input type="hidden" name="_scope" value="<?= (int) $editorScope ?>"><?php endif; ?>
            <div class="modal__body form-grid">
                <p class="form-alert form-alert--error form-grid__wide" role="alert" data-finance-error hidden></p>
                <?php foreach ($fields as $field): ?>
                    <?php $name = $field['name']; $type = $field['type'] ?? 'text'; $default = $field['value'] ?? ''; $required = !empty($field['required']); ?>
                    <?php if ($type === 'hidden'): ?>
                        <input type="hidden" name="<?= e($name) ?>" value="<?= e($default) ?>">
                        <?php continue; ?>
                    <?php endif; ?>
                    <label class="field <?= !empty($field['wide']) ? 'form-grid__wide' : '' ?>" <?= isset($field['only']) ? 'data-finance-only="' . e($field['only']) . '"' : '' ?>>
                        <span <?= $name === 'amount' ? 'data-finance-amount-label' : '' ?>><?= e($field['label']) ?></span>
                        <?php if (isset($field['options'])): ?>
                            <select name="<?= e($name) ?>" <?= $required ? 'required' : '' ?>>
                                <?php if (isset($field['placeholder'])): ?><option value=""><?= e($field['placeholder']) ?></option><?php endif; ?>
                                <?php foreach ($field['options'] as $value => $label): ?>
                                    <option value="<?= e($value) ?>" <?= (string) $value === (string) $default ? 'selected' : '' ?>
                                            <?= isset($field['directions'][$value]) ? 'data-direction="' . e($field['directions'][$value]) . '"' : '' ?>
                                            <?= in_array((int) $value, $field['unavailable'] ?? [], false) ? 'data-payout-only' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php elseif ($type === 'textarea'): ?>
                            <textarea name="<?= e($name) ?>" maxlength="<?= (int) $field['limit'] ?>" rows="3"><?= e($default) ?></textarea>
                        <?php else: ?>
                            <input name="<?= e($name) ?>" type="<?= e($type) ?>" value="<?= e($default) ?>" <?= $required ? 'required' : '' ?>
                                <?= isset($field['limit']) ? 'maxlength="' . (int) $field['limit'] . '"' : '' ?>
                                <?= isset($field['min']) ? 'min="' . e($field['min']) . '"' : '' ?>
                                <?= isset($field['max']) ? 'max="' . e($field['max']) . '"' : '' ?>
                                <?= isset($field['step']) ? 'step="' . e($field['step']) . '"' : '' ?>>
                        <?php endif; ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <footer class="modal__footer">
                <button class="button button--secondary" type="button" data-dialog-close>Отмена</button>
                <button class="button button--primary" type="submit">Сохранить</button>
            </footer>
        </form>
    </div>
</dialog>
<script src="<?= e(asset('js/finance.js') . '?v=' . filemtime(dirname(__DIR__, 3) . '/assets/js/finance.js')) ?>" defer></script>
