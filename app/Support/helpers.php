<?php

declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Env;

function env(string $key, mixed $default = null): mixed
{
    return Env::get($key, $default);
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_path(): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    // dirname() returns a backslash for root-level paths on Windows. Leaving it
    // in a URL produces `\/login`, which browsers interpret as host `login`.
    $base = rtrim(str_replace('\\', '/', dirname($script)), '/.');
    return $base === '' ? '' : $base;
}

function url(string $path = '/'): string
{
    $path = '/' . ltrim($path, '/');
    return base_path() . ($path === '/' ? '/' : $path);
}

function asset(string $path): string
{
    return url('/assets/' . ltrim($path, '/'));
}

function request_path(): string
{
    $path = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    $base = base_path();
    if ($base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base)) ?: '/';
    }
    return '/' . trim($path, '/') ?: '/';
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
}

function initials(string $firstName, string $lastName): string
{
    return mb_strtoupper(mb_substr($firstName, 0, 1) . mb_substr($lastName, 0, 1));
}

function format_date(?string $value, string $format = 'd.m.Y H:i'): string
{
    if (!$value) {
        return '—';
    }
    $time = strtotime($value);
    return $time ? date($format, $time) : '—';
}

function date_picker(
    string $name,
    ?string $value = '',
    bool $withTime = false,
    bool $required = false,
    string $ariaLabel = ''
): string {
    static $counter = 0;
    $counter++;
    $id = 'date-picker-' . $counter;
    $placeholder = $withTime ? 'дд.мм.гггг, чч:мм' : 'дд.мм.гггг';
    $label = $ariaLabel !== '' ? $ariaLabel : ($withTime ? 'Выбрать дату и время' : 'Выбрать дату');

    return '<div class="date-picker" data-date-picker data-with-time="' . ($withTime ? '1' : '0') . '">'
        . '<input type="hidden" name="' . e($name) . '" value="' . e((string) $value) . '" data-date-value>'
        . '<input class="date-picker__display" id="' . e($id) . '" type="text" value="" placeholder="' . e($placeholder) . '" readonly '
        . ($required ? 'required ' : '') . 'aria-label="' . e($label) . '" data-date-display>'
        . '<button class="date-picker__button" type="button" aria-label="' . e($label) . '" aria-haspopup="dialog" aria-expanded="false" data-date-trigger>'
        . icon('calendar', 18) . '</button></div>';
}

function time_picker(
    string $name,
    ?string $value = '09:00',
    bool $disabled = false,
    string $ariaLabel = 'Выбрать время'
): string {
    $value = preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', (string) $value) ? (string) $value : '09:00';

    return '<div class="time-picker' . ($disabled ? ' is-disabled' : '') . '" data-time-picker>'
        . '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '" data-time-value' . ($disabled ? ' disabled' : '') . '>'
        . '<button class="time-picker__trigger" type="button" aria-label="' . e($ariaLabel) . '" aria-haspopup="dialog" aria-expanded="false" data-time-trigger' . ($disabled ? ' disabled' : '') . '>'
        . '<span data-time-display>' . e($value) . '</span>' . icon('clock', 18) . '</button></div>';
}

function format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' Б';
    }
    if ($bytes < 1024 * 1024) {
        return number_format($bytes / 1024, 1, ',', ' ') . ' КБ';
    }
    return number_format($bytes / (1024 * 1024), 1, ',', ' ') . ' МБ';
}

function is_active_route(string $prefix): bool
{
    $path = request_path();
    return $path === $prefix || ($prefix !== '/' && str_starts_with($path, rtrim($prefix, '/') . '/'));
}

function finance_sections(): array
{
    return [
        'sales' => ['Продажи', 'trend'],
        'payments' => ['Внесенные оплаты', 'receipt'],
        'planned-payments' => ['Планируемые оплаты', 'calendar'],
        'debts' => ['Задолженности по оплате', 'clock'],
        'bank-statements' => ['Банковские выписки', 'bank'],
        'staff-settlements' => ['Расчеты с сотрудниками', 'users'],
        'staff-history' => ['История расчетов с сотрудниками', 'history'],
        'operations' => ['Финансовые операции', 'repeat'],
        'sale-changes' => ['Изменения продаж', 'activity'],
        'accounts' => ['Кассы и счета', 'wallet'],
        'payment-categories' => ['Статьи платежей', 'tag'],
        'piecework-rates' => ['Ставки сдельной оплаты', 'percent'],
    ];
}

function brand_symbol(): string
{
    return '<svg class="brand-symbol" viewBox="0 0 40 40" fill="none" aria-hidden="true">'
        . '<circle cx="20" cy="20" r="14.5" stroke="currentColor" stroke-width="2.25"/>'
        . '<path d="M13.75 13.75v11.8h12.5v-11.8M26.25 25.55v3.2" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>';
}

function icon(string $name, int $size = 20): string
{
    $paths = [
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'message' => '<path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z"/><path d="M8 9h8M8 13h5"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'chevron-left' => '<path d="m15 18-6-6 6-6"/>',
        'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
        'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/>',
        'bell' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06-2.83 2.83-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21h-4v-.09a1.65 1.65 0 0 0-1.08-1.5 1.65 1.65 0 0 0-1.82.33l-.06.06-2.83-2.83.06-.06A1.65 1.65 0 0 0 4.6 15a1.65 1.65 0 0 0-1.51-1H3v-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06 2.83-2.83.06.06A1.65 1.65 0 0 0 9 4.6a1.65 1.65 0 0 0 1-1.51V3h4v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06 2.83 2.83-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21v4h-.09A1.65 1.65 0 0 0 19.4 15z"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
        'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4z"/>',
        'lock' => '<rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'unlock' => '<rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/>',
        'trash' => '<path d="M3 6h18M8 6V4h8v2M19 6l-1 15H6L5 6M10 11v6M14 11v6"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="m10.85 12.15 8.65-8.65M18 5l2 2M15 8l2 2"/>',
        'x' => '<path d="M18 6 6 18M6 6l12 12"/>',
        'check' => '<path d="m20 6-11 11-5-5"/>',
        'copy' => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'send' => '<path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/>',
        'arrow-left' => '<path d="m19 12-14 0M12 19l-7-7 7-7"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/>',
        'activity' => '<path d="M3 12h4l3-9 4 18 3-9h4"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12"/><circle cx="12" cy="12" r="3"/>',
        'more' => '<circle cx="5" cy="12" r="1" fill="currentColor" stroke="none"/><circle cx="12" cy="12" r="1" fill="currentColor" stroke="none"/><circle cx="19" cy="12" r="1" fill="currentColor" stroke="none"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h6"/>',
        'folder' => '<path d="M3 5a2 2 0 0 1 2-2h5l2 3h7a2 2 0 0 1 2 2v9a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3z"/>',
        'book-open' => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
        'car' => '<path d="M5 17h14v-5l-2-5H7l-2 5z"/><path d="M5 12h14M7 17v2M17 17v2"/><circle cx="8" cy="14.5" r="1"/><circle cx="16" cy="14.5" r="1"/>',
        'check-square' => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="m8 12 3 3 6-7"/>',
        'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.9.33 1.78.62 2.63a2 2 0 0 1-.45 2.11L8 9.73a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.85.29 1.73.5 2.63.62A2 2 0 0 1 22 16.92z"/>',
        'smartphone' => '<rect x="5" y="2" width="14" height="20" rx="2"/><path d="M12 18h.01"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'repeat' => '<path d="m17 1 4 4-4 4"/><path d="M3 11V9a4 4 0 0 1 4-4h14M7 23l-4-4 4-4"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
        'upload' => '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M5 20h14"/>',
        'paperclip' => '<path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/>',
        'download' => '<path d="M12 3v12M7 10l5 5 5-5"/><path d="M5 21h14"/>',
        'wallet' => '<path d="M20 8V6a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h15a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6"/><path d="M22 12h-5a2 2 0 0 0 0 4h5"/>',
        'bank' => '<path d="m3 8 9-5 9 5v2H3V8ZM4 21h16M6 13v5m6-5v5m6-5v5"/>',
        'trend' => '<path d="m3 17 6-6 4 4 7-7m-5 0h5v5"/>',
        'receipt' => '<path d="M5 3h14v18l-3-2-4 2-4-2-3 2V3Zm3 5h8m-8 4h8m-8 4h4"/>',
        'history' => '<path d="M3 12a9 9 0 1 1 2.6 6.4M3 5v7h7m2-5v5l3 2"/>',
        'tag' => '<path d="M3 4v7l9 9a2 2 0 0 0 3 0l5-5a2 2 0 0 0 0-3l-9-8H3Z"/><circle cx="7.5" cy="8.5" r="1"/>',
        'percent' => '<circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/><path d="m5 19 14-14"/>',
    ];
    $body = $paths[$name] ?? $paths['grid'];
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}
