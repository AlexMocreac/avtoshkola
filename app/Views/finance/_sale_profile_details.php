<?php

use App\Models\StudentProfile;
use App\Models\User;

$profilePath = '/education/students/' . (int) $student['id'];
$fullName = trim($student['last_name'] . ' ' . $student['first_name'] . ' ' . ($student['middle_name'] ?? ''));
$trainingStatus = $student['training_status'];
$statusClass = match ($trainingStatus) {
    'active' => 'status-pill--active',
    'dismissed' => 'status-pill--blocked',
    'completed' => 'status-pill--completed',
    default => '',
};
$fields = [
    'Телефон' => $student['phone'],
    'Email' => $student['email'],
    'Логин' => $student['login'],
    'Доступ к аккаунту' => $student['account_status'] === User::STATUS_ACTIVE ? 'Активен' : 'Заблокирован',
    'Дата рождения' => format_date($student['birth_date'], 'd.m.Y'),
    'Окончание обучения' => format_date($student['training_end_on'], 'd.m.Y'),
    'Учебный класс' => $class['group_number'] ?? 'Без класса',
    'Преподаватель' => $class['teacher_name'] ?? null,
    'Коробка передач' => StudentProfile::GEARBOXES[$student['gearbox']] ?? null,
    'Допуск к вождению' => $student['driving_allowed'] ? 'Есть' : 'Нет',
];
?>

<div class="finance-sale-profile__identity">
    <div class="student-photo">
        <?php if ($student['photo_path']): ?>
            <img src="<?= e(url($profilePath . '/photo') . '?v=' . rawurlencode(basename($student['photo_path']))) ?>" alt="Фото курсанта">
        <?php else: ?>
            <span aria-hidden="true"><?= e(initials($student['first_name'], $student['last_name'])) ?></span>
        <?php endif; ?>
    </div>
    <div class="finance-sale-profile__name">
        <h3><?= e($fullName) ?></h3>
        <span class="status-pill <?= e($statusClass) ?>"><i aria-hidden="true"></i><?= e(StudentProfile::TRAINING_STATUSES[$trainingStatus] ?? $trainingStatus) ?></span>
    </div>
</div>

<dl class="profile-readonly">
    <?php foreach ($fields as $label => $value): ?>
        <div><dt><?= e($label) ?></dt><dd><?= e($value ?: '—') ?></dd></div>
    <?php endforeach; ?>
</dl>

<a class="finance-link finance-sale-profile__link" href="<?= e(url($profilePath)) ?>">Открыть полную карточку <?= icon('chevron-right', 16) ?></a>
