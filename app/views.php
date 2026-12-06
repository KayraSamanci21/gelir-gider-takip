<?php
/**
 * Giriş ve kayıt sayfalarının ortak HTML iskeleti ve form yardımcıları.
 */

function view_logo_svg(int $size = 36): string
{
    return '<svg viewBox="0 0 32 32" width="' . $size . '" height="' . $size . '" aria-hidden="true">'
        . '<rect width="32" height="32" rx="9" fill="currentColor"/>'
        . '<path d="M9 20l5-5 4 4 6-7" stroke="#fff" stroke-width="2.6" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>';
}

function view_favicon(): string
{
    return "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%233056d3'/%3E%3Cpath d='M9 20l5-5 4 4 6-7' stroke='white' stroke-width='2.6' fill='none' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E";
}

/**
 * Bildirim (flash) mesajlarını gösterir.
 *
 * @param array<int, array{type:string, message:string}> $flashes
 */
function view_flashes(array $flashes): string
{
    $html = '';
    foreach ($flashes as $f) {
        $type = in_array($f['type'], ['success', 'info', 'error'], true) ? $f['type'] : 'info';
        $role = $type === 'error' ? 'alert' : 'status';
        $html .= '<div class="notice notice--' . $type . '" role="' . $role . '">' . e($f['message']) . '</div>';
    }
    return $html;
}

/**
 * Bir form alanının hata mesajı ve erişilebilirlik öznitelikleri.
 *
 * @param array<string, string> $errors
 */
function view_field_attrs(array $errors, string $field, string $helpId = ''): string
{
    $describedBy = trim($helpId . (isset($errors[$field]) ? ' err-' . $field : ''));
    $attrs = $describedBy !== '' ? ' aria-describedby="' . e($describedBy) . '"' : '';
    if (isset($errors[$field])) {
        $attrs .= ' aria-invalid="true"';
    }
    return $attrs;
}

/**
 * @param array<string, string> $errors
 */
function view_field_error(array $errors, string $field): string
{
    if (!isset($errors[$field])) {
        return '';
    }
    return '<p class="field__error" id="err-' . e($field) . '">' . e($errors[$field]) . '</p>';
}

function view_password_toggle(string $inputId): string
{
    return '<button type="button" class="input-group__action" data-toggle-password="' . e($inputId) . '" aria-label="Şifreyi göster" aria-pressed="false">'
        . '<svg class="icon-eye" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z" stroke="currentColor" stroke-width="2" fill="none"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2" fill="none"/></svg>'
        . '<svg class="icon-eye-off" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M3 3l18 18M10.6 5.1A10.6 10.6 0 0112 5c6.5 0 10 7 10 7a17.6 17.6 0 01-3.2 4.1M6.6 6.6C3.8 8.4 2 12 2 12s3.5 7 10 7a9.8 9.8 0 005.4-1.6M9.9 9.9a3 3 0 004.2 4.2" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round"/></svg>'
        . '</button>';
}

/**
 * Giriş/kayıt sayfasının başlangıcı.
 *
 * @param array<int, array{type:string, message:string}> $flashes
 */
function view_auth_start(string $title, string $heading, string $subtitle, array $flashes): void
{
    ?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="robots" content="noindex">
    <title><?= e($title) ?> · Gelir-Gider Takip</title>
    <link rel="icon" href="<?= e(view_favicon()) ?>">
    <script src="<?= e(asset('assets/js/theme.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
</head>
<body class="auth-body">
<button type="button" class="icon-btn icon-btn--bordered auth-theme" id="themeToggle" aria-label="Koyu temaya geç" title="Tema değiştir">
    <svg class="icon-moon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z" stroke="currentColor" stroke-width="2" fill="none" stroke-linejoin="round"/></svg>
    <svg class="icon-sun" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="12" r="4" stroke="currentColor" stroke-width="2" fill="none"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
</button>
<main class="auth">
    <aside class="auth__aside" aria-hidden="true">
        <div class="auth__aside-inner">
            <div class="auth__brand auth__brand--light">
                <span class="brand__logo"><?= view_logo_svg(40) ?></span>
                <span>Gelir-Gider Takip</span>
            </div>
            <h2 class="auth__aside-title">Bütçeni sade ve güvenli bir panelde takip et.</h2>
            <ul class="auth__points">
                <li>Gelir ve giderlerini kategorilere göre kaydet</li>
                <li>Her ayın toplamlarını ve kalan bütçeni anında gör</li>
                <li>Kayıtların yalnızca senin hesabına aittir</li>
            </ul>
        </div>
    </aside>

    <section class="auth__main">
        <div class="auth__card card">
            <div class="auth__brand">
                <span class="brand__logo"><?= view_logo_svg(36) ?></span>
                <span>Gelir-Gider Takip</span>
            </div>
            <h1 class="auth__title"><?= e($heading) ?></h1>
            <p class="auth__subtitle"><?= e($subtitle) ?></p>
            <?= view_flashes($flashes) ?>
    <?php
}

function view_auth_end(): void
{
    ?>
        </div>
    </section>
</main>
<script src="<?= e(asset('assets/js/auth.js')) ?>" defer></script>
</body>
</html>
    <?php
}
