<?php

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Models\Conversation;
use App\Models\Warning;

$currentUser = $currentUser ?? Auth::user();
$flashes = Flash::pull();
$layoutUnread = isset($unreadMessages) ? (int) $unreadMessages : Conversation::totalUnread($currentUser->id);
$layoutWarnings = isset($warningCount) ? (int) $warningCount : ($currentUser->canUseCrm() ? Warning::count($currentUser) : 0);
$workspaceRoutes = ['/dashboard', '/calendar', '/chat'];
if ($currentUser->canUseCrm()) {
    $workspaceRoutes[] = '/events';
    if ($currentUser->canUseTasks()) $workspaceRoutes[] = '/tasks';
}
if ($currentUser->isStudent()) $workspaceRoutes[] = '/education/students/' . $currentUser->id;
$educationRoutes = ['/education/classes', '/education/students'];
if ($currentUser->canManageEducation()) {
    array_push($educationRoutes, '/education/programs', '/education/checkpoints', '/education/balance-types', '/education/services');
}
$navGroupActive = static fn (array $routes): bool => (bool) array_filter($routes, 'is_active_route');
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
    <meta name="theme-color" content="#4768db">
    <title><?= e($pageTitle ?? 'CRM') ?> · <?= e(env('APP_NAME', 'Автошкола ЦОВ')) ?></title>
    <script src="<?= e(asset('js/appearance.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset('css/app.css') . '?v=' . filemtime(dirname(__DIR__, 3) . '/assets/css/app.css')) ?>">
</head>
<body class="app-body" data-base-url="<?= e(base_path()) ?>" data-user-id="<?= $currentUser->id ?>">
    <div class="app-shell" id="appShell">
        <aside class="sidebar" id="sidebar" aria-label="Основная навигация">
            <div class="sidebar__header">
                <a class="brand" href="<?= e(url('/dashboard')) ?>" aria-label="Центр Обучения Вождению">
                    <span class="brand__mark"><?= brand_symbol() ?></span>
                    <span class="brand__copy">
                        <strong>Центр</strong>
                        <small>Обучения Вождению</small>
                    </span>
                </a>
                <button class="icon-button sidebar__collapse" id="sidebarCollapse" type="button" aria-label="Свернуть меню" title="Свернуть меню">
                    <?= icon('chevron-left', 18) ?>
                </button>
            </div>

            <nav class="sidebar__nav">
                <details class="nav-group" <?= $navGroupActive($workspaceRoutes) ? 'open' : '' ?>>
                        <summary class="nav-group__heading"><span class="nav-group__icon"><?= icon('grid') ?></span><span class="nav-group__title">Рабочее пространство</span><span class="nav-group__arrow"><?= icon('chevron-right', 16) ?></span></summary>
                        <div class="nav-group__items">
                <a class="nav-item <?= is_active_route('/dashboard') ? 'is-active' : '' ?>" href="<?= e(url('/dashboard')) ?>">
                    <span class="nav-item__icon"><?= icon('grid') ?></span>
                    <span class="nav-item__label">Главная</span>
                </a>
                <?php if ($currentUser->canUseCrm()): ?>
                    <a class="nav-item <?= is_active_route('/events') ? 'is-active' : '' ?>" href="<?= e(url('/events')) ?>">
                        <span class="nav-item__icon"><?= icon('activity') ?></span>
                        <span class="nav-item__label">Лента событий</span>
                    </a>
                    <?php if ($currentUser->canUseTasks()): ?>
                        <a class="nav-item <?= is_active_route('/tasks') ? 'is-active' : '' ?>" href="<?= e(url('/tasks')) ?>">
                            <span class="nav-item__icon"><?= icon('check-square') ?></span>
                            <span class="nav-item__label">Задачи</span>
                        </a>
                    <?php endif; ?>
                    <!-- <a class="nav-item <?= is_active_route('/warnings') ? 'is-active' : '' ?>" href="<?= e(url('/warnings')) ?>">
                        <span class="nav-item__icon"><?= icon('bell') ?></span>
                        <span class="nav-item__label">Предупреждения</span>
                        <span class="nav-item__badge <?= $layoutWarnings === 0 ? 'is-hidden' : '' ?>"><?= $layoutWarnings ?></span>
                    </a> -->
                <?php endif; ?>
                <a class="nav-item <?= is_active_route('/calendar') ? 'is-active' : '' ?>" href="<?= e(url('/calendar')) ?>">
                    <span class="nav-item__icon"><?= icon('calendar') ?></span>
                    <span class="nav-item__label">Календарь</span>
                </a>
                <?php if ($currentUser->isStudent()): ?>
                    <a class="nav-item <?= is_active_route('/education/students/' . $currentUser->id) ? 'is-active' : '' ?>" href="<?= e(url('/education/students/' . $currentUser->id)) ?>">
                        <span class="nav-item__icon"><?= icon('user') ?></span>
                        <span class="nav-item__label">Моё обучение</span>
                    </a>
                <?php endif; ?>
                <a class="nav-item <?= is_active_route('/chat') ? 'is-active' : '' ?>" href="<?= e(url('/chat')) ?>">
                    <span class="nav-item__icon"><?= icon('message') ?></span>
                    <span class="nav-item__label">Сообщения</span>
                    <span class="nav-item__badge <?= $layoutUnread === 0 ? 'is-hidden' : '' ?>" id="navUnreadBadge"><?= $layoutUnread ?></span>
                </a>
                </div>
                </details>
                <?php if ($currentUser->canUseCrm()): ?>
                    <details class="nav-group" <?= $navGroupActive(['/crm/leads', '/crm/contracts']) ? 'open' : '' ?>>
                        <summary class="nav-group__heading"><span class="nav-group__icon"><?= icon('users') ?></span><span class="nav-group__title">CRM</span><span class="nav-group__arrow"><?= icon('chevron-right', 16) ?></span></summary>
                        <div class="nav-group__items">
                    <a class="nav-item <?= is_active_route('/crm/leads') ? 'is-active' : '' ?>" href="<?= e(url('/crm/leads')) ?>">
                        <span class="nav-item__icon"><?= icon('users') ?></span>
                        <span class="nav-item__label">Клиенты и лиды</span>
                    </a>
                    <a class="nav-item <?= is_active_route('/crm/contracts') ? 'is-active' : '' ?>" href="<?= e(url('/crm/contracts')) ?>">
                        <span class="nav-item__icon"><?= icon('file') ?></span>
                        <span class="nav-item__label">Договоры</span>
                    </a>
                        </div>
                    </details>
                <?php endif; ?>
                <?php if ($currentUser->canManageUsers()): ?>
                    <details class="nav-group" <?= $navGroupActive(['/students', '/staff']) ? 'open' : '' ?>>
                        <summary class="nav-group__heading"><span class="nav-group__icon"><?= icon('shield') ?></span><span class="nav-group__title">Администрирование</span><span class="nav-group__arrow"><?= icon('chevron-right', 16) ?></span></summary>
                        <div class="nav-group__items">
                    <a class="nav-item <?= is_active_route('/students') ? 'is-active' : '' ?>" href="<?= e(url('/students')) ?>">
                        <span class="nav-item__icon"><?= icon('users') ?></span>
                        <span class="nav-item__label">Учётные записи</span>
                    </a>
                    <a class="nav-item <?= is_active_route('/staff') ? 'is-active' : '' ?>" href="<?= e(url('/staff')) ?>">
                        <span class="nav-item__icon"><?= icon('shield') ?></span>
                        <span class="nav-item__label">Сотрудники</span>
                    </a>
                        </div>
                    </details>
                <?php endif; ?>
                <?php if ($currentUser->canUseEducation()): ?>
                    <details class="nav-group" <?= $navGroupActive($educationRoutes) ? 'open' : '' ?>>
                        <summary class="nav-group__heading"><span class="nav-group__icon"><?= icon('book-open') ?></span><span class="nav-group__title">Обучение</span><span class="nav-group__arrow"><?= icon('chevron-right', 16) ?></span></summary>
                        <div class="nav-group__items">
                    <a class="nav-item <?= is_active_route('/education/classes') ? 'is-active' : '' ?>" href="<?= e(url('/education/classes')) ?>">
                        <span class="nav-item__icon"><?= icon('users') ?></span>
                        <span class="nav-item__label">Учебные группы</span>
                    </a>
                    <a class="nav-item <?= is_active_route('/education/students') ? 'is-active' : '' ?>" href="<?= e(url('/education/students')) ?>">
                        <span class="nav-item__icon"><?= icon('user') ?></span>
                        <span class="nav-item__label">Карточки курсантов</span>
                    </a>
                    <?php if ($currentUser->canManageEducation()): ?>
                        <a class="nav-item <?= is_active_route('/education/programs') ? 'is-active' : '' ?>" href="<?= e(url('/education/programs')) ?>">
                            <span class="nav-item__icon"><?= icon('book-open') ?></span>
                            <span class="nav-item__label">Учебные программы</span>
                        </a>
                        <a class="nav-item <?= is_active_route('/education/checkpoints') ? 'is-active' : '' ?>" href="<?= e(url('/education/checkpoints')) ?>">
                            <span class="nav-item__icon"><?= icon('check-square') ?></span>
                            <span class="nav-item__label">Контрольные точки</span>
                        </a>
                        <a class="nav-item <?= is_active_route('/education/balance-types') ? 'is-active' : '' ?>" href="<?= e(url('/education/balance-types')) ?>">
                            <span class="nav-item__icon"><?= icon('activity') ?></span>
                            <span class="nav-item__label">Типы балансов</span>
                        </a>
                        <a class="nav-item <?= is_active_route('/education/services') ? 'is-active' : '' ?>" href="<?= e(url('/education/services')) ?>">
                            <span class="nav-item__icon"><?= icon('file') ?></span>
                            <span class="nav-item__label">Услуги</span>
                        </a>
                    <?php endif; ?>
                        </div>
                    </details>
                <?php endif; ?>
                <?php if ($currentUser->canUseFinance()): ?>
                    <details class="nav-group" <?= $navGroupActive(['/finance', '/education/kassas']) ? 'open' : '' ?>>
                        <summary class="nav-group__heading">
                            <span class="nav-group__icon"><?= icon('wallet') ?></span>
                            <span class="nav-group__title">Финансы</span>
                            <span class="nav-group__arrow"><?= icon('chevron-right', 16) ?></span>
                        </summary>
                        <div class="nav-group__items nav-group__items--finance">
                            <?php foreach (finance_sections() as $section => [$label, $sectionIcon]): ?>
                                <?php $route = '/finance/' . $section;
                                $active = is_active_route($route) || ($section === 'accounts' && is_active_route('/education/kassas')); ?>
                                <a class="nav-item <?= $active ? 'is-active' : '' ?>" href="<?= e(url($route)) ?>" title="<?= e($label) ?>" <?= $active ? 'aria-current="page"' : '' ?>>
                                    <span class="nav-item__icon"><?= icon($sectionIcon, 18) ?></span>
                                    <span class="nav-item__label"><?= e($label) ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </details>
                <?php endif; ?>
            </nav>

            <div class="sidebar__footer">
                <a class="user-mini" href="<?= e(url('/change-password')) ?>">
                    <span class="avatar avatar--warm"><?= e(initials($currentUser->firstName, $currentUser->lastName)) ?></span>
                    <span class="user-mini__copy">
                        <strong><?= e($currentUser->shortName()) ?></strong>
                        <small><?= e($currentUser->roleTitle()) ?></small>
                    </span>
                    <span class="user-mini__arrow"><?= icon('chevron-right', 16) ?></span>
                </a>
                <button class="nav-item nav-item--button" type="button" data-dialog-open="settingsModal" aria-haspopup="dialog" aria-controls="settingsModal" aria-label="Настройки" title="Настройки">
                    <span class="nav-item__icon"><?= icon('settings') ?></span>
                    <span class="nav-item__label">Настройки</span>
                </button>
                <form method="post" action="<?= e(url('/logout')) ?>" class="sidebar__logout">
                    <?= csrf_field() ?>
                    <button class="nav-item nav-item--button" type="submit">
                        <span class="nav-item__icon"><?= icon('logout') ?></span>
                        <span class="nav-item__label">Выйти</span>
                    </button>
                </form>
            </div>
        </aside>

        <button class="sidebar-overlay" id="sidebarOverlay" type="button" aria-label="Закрыть меню"></button>

        <main class="main-content">
            <header class="topbar">
                <div class="topbar__title-group">
                    <button class="icon-button topbar__menu" id="mobileMenuButton" type="button" aria-label="Открыть меню">
                        <?= icon('menu') ?>
                    </button>
                    <div>
                        <?php if (!empty($pageEyebrow)): ?><p class="page-eyebrow"><?= e($pageEyebrow) ?></p><?php endif; ?>
                        <h1><?= e($pageTitle ?? 'CRM') ?></h1>
                    </div>
                </div>
                <div class="topbar__actions">
                    <?php if ($currentUser->canUseCrm()): ?>
                    <a class="icon-button topbar__notification" href="<?= e(url('/warnings')) ?>" aria-label="Предупреждения: <?= $layoutWarnings ?>" title="Предупреждения">
                        <?= icon('clock') ?>
                        <span class="notification-count <?= $layoutWarnings === 0 ? 'is-hidden' : '' ?>"><?= $layoutWarnings ?></span>
                    </a>
                    <?php endif; ?>
                    <a class="icon-button topbar__notification" href="<?= e(url('/chat')) ?>" aria-label="Сообщения" title="Сообщения">
                        <?= icon('bell') ?>
                        <span class="notification-dot <?= $layoutUnread === 0 ? 'is-hidden' : '' ?>" id="topUnreadDot"></span>
                    </a>
                    <div class="topbar__profile">
                        <span class="avatar avatar--dark"><?= e(initials($currentUser->firstName, $currentUser->lastName)) ?></span>
                        <span class="topbar__profile-copy">
                            <strong><?= e($currentUser->shortName()) ?></strong>
                            <small><?= e($currentUser->roleTitle()) ?></small>
                        </span>
                    </div>
                </div>
            </header>

            <div class="page-content">
                <?= $content ?>
            </div>
        </main>
    </div>

    <?php require __DIR__ . '/_settings.php'; ?>

    <div class="toast-stack" id="toastStack" aria-live="polite">
        <?php foreach ($flashes as $flash): ?>
            <div class="toast toast--<?= e($flash['type']) ?>" data-toast><?= e($flash['message']) ?></div>
        <?php endforeach; ?>
    </div>
    <script src="<?= e(asset('js/app.js') . '?v=' . filemtime(dirname(__DIR__, 3) . '/assets/js/app.js')) ?>" defer></script>
</body>
</html>
