<?php
/**
 * Hesap ve veriler sayfası:
 * hesap bilgileri, şifre değiştirme, özel kategoriler, dışa aktarma / yedekleme / geri yükleme ve hesabı silme.
 * İşlemler assets/js/account.js tarafından api/account.php, api/categories.php ve api/export.php ile yapılır.
 */

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/views.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

$auth = app_auth($config);
try {
    $user = $auth->user();
} catch (StorageException $e) {
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="tr"><meta charset="utf-8"><title>Hata</title><p style="font-family:sans-serif;padding:24px">' . e($e->getMessage()) . '</p></html>';
    exit;
}
if ($user === null) {
    redirect('login.php');
}

$userName = (string) $user['name'];
$userInitial = function_exists('mb_substr') ? mb_strtoupper(mb_substr($userName, 0, 1, 'UTF-8'), 'UTF-8') : strtoupper($userName[0]);
$csrf = $auth->csrfToken();
$minLen = (int) $config['password_min_length'];

$pageConfig = [
    'apiUrls' => [
        'account' => app_url('api/account.php'),
        'categories' => app_url('api/categories.php'),
    ],
    'exportUrl' => app_url('api/export.php'),
    'indexUrl' => app_url('index.php'),
    'loginUrl' => app_url('login.php'),
    'csrfToken' => $csrf,
    'flashes' => $auth->takeFlashes(),
    'today' => date('Y-m-d'),
    'maxBackupBytes' => 10 * 1024 * 1024,
];
$pageConfigJson = json_encode(
    $pageConfig,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
$dateMin = $config['min_year'] . '-01-01';
$dateMax = $config['max_year'] . '-12-31';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="robots" content="noindex">
    <title>Hesap ve veriler · Gelir-Gider Takip</title>
    <link rel="icon" href="<?= e(view_favicon()) ?>">
    <script src="<?= e(asset('assets/js/theme.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
</head>
<body class="page-account">
<a class="skip-link" href="#main">İçeriğe geç</a>

<header class="topbar">
    <div class="container topbar__inner">
        <a class="brand brand--link" href="<?= e(app_url('index.php')) ?>">
            <span class="brand__logo" aria-hidden="true"><?= view_logo_svg(36) ?></span>
            <div>
                <span class="brand__title">Gelir-Gider Takip</span>
                <p class="brand__subtitle">Hesap ve veriler</p>
            </div>
        </a>

        <div class="topbar__actions">
            <a class="btn btn--ghost btn--sm" href="<?= e(app_url('index.php')) ?>">
                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M15 18l-6-6 6-6" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>Panele dön</span>
            </a>
            <button type="button" class="icon-btn icon-btn--bordered" id="themeToggle" aria-label="Koyu temaya geç" title="Tema değiştir">
                <svg class="icon-moon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z" stroke="currentColor" stroke-width="2" fill="none" stroke-linejoin="round"/></svg>
                <svg class="icon-sun" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="12" r="4" stroke="currentColor" stroke-width="2" fill="none"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            </button>
        </div>

        <div class="user-menu">
            <span class="user-menu__avatar" aria-hidden="true"><?= e($userInitial) ?></span>
            <span class="user-menu__info">
                <span class="user-menu__name"><?= e($userName) ?></span>
                <span class="user-menu__username">@<?= e((string) $user['username']) ?></span>
            </span>
            <form method="post" action="<?= e(app_url('logout.php')) ?>" class="user-menu__logout">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <button type="submit" class="icon-btn icon-btn--bordered" aria-label="Çıkış yap" title="Çıkış yap">
                    <svg viewBox="0 0 24 24" width="19" height="19" aria-hidden="true"><path d="M9 4H6a2 2 0 00-2 2v12a2 2 0 002 2h3M16 17l5-5-5-5M21 12H9" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
            </form>
        </div>
    </div>
</header>

<main class="container main account" id="main">
    <h1 class="account__title">Hesap ve veriler</h1>

    <div class="account__grid">
        <!-- Hesap bilgileri -->
        <section class="card panel" aria-labelledby="infoTitle">
            <div class="panel__header">
                <div>
                    <h2 class="panel__title" id="infoTitle">Hesap bilgileri</h2>
                    <p class="panel__subtitle">Verilerin yalnızca bu hesaba aittir.</p>
                </div>
            </div>
            <dl class="info-list">
                <div><dt>Ad</dt><dd><?= e($userName) ?></dd></div>
                <div><dt>Kullanıcı adı</dt><dd>@<?= e((string) $user['username']) ?></dd></div>
                <div><dt>Hesap oluşturma</dt><dd id="infoCreated">—</dd></div>
                <div><dt>Son giriş</dt><dd id="infoLastLogin">—</dd></div>
            </dl>
            <ul class="data-counts" id="dataCounts" aria-label="Kayıtlı veriler"></ul>
        </section>

        <!-- Şifre -->
        <section class="card panel" aria-labelledby="passwordTitle">
            <div class="panel__header">
                <div>
                    <h2 class="panel__title" id="passwordTitle">Şifre değiştir</h2>
                    <p class="panel__subtitle">Şifren değişince bu oturum açık kalır.</p>
                </div>
            </div>
            <form class="stack-form" id="passwordForm" novalidate>
                <div class="alert alert--error alert--compact" data-form-alert role="alert" hidden></div>
                <div class="field">
                    <label class="field__label" for="currentPassword">Mevcut şifre</label>
                    <div class="input-group">
                        <input class="input input--with-action" type="password" id="currentPassword" name="current_password" autocomplete="current-password" maxlength="72" required>
                        <?= view_password_toggle('currentPassword') ?>
                    </div>
                    <p class="field__error" data-error-for="current_password" hidden></p>
                </div>
                <div class="field">
                    <label class="field__label" for="newPassword">Yeni şifre</label>
                    <div class="input-group">
                        <input class="input input--with-action" type="password" id="newPassword" name="password" autocomplete="new-password" maxlength="72" minlength="<?= $minLen ?>" required aria-describedby="newPasswordHelp">
                        <?= view_password_toggle('newPassword') ?>
                    </div>
                    <p class="field__help" id="newPasswordHelp">En az <?= $minLen ?> karakter; en az bir harf ve bir rakam içermeli.</p>
                    <p class="field__error" data-error-for="password" hidden></p>
                </div>
                <div class="field">
                    <label class="field__label" for="newPasswordConfirm">Yeni şifre (tekrar)</label>
                    <div class="input-group">
                        <input class="input input--with-action" type="password" id="newPasswordConfirm" name="password_confirm" autocomplete="new-password" maxlength="72" required>
                        <?= view_password_toggle('newPasswordConfirm') ?>
                    </div>
                    <p class="field__error" data-error-for="password_confirm" hidden></p>
                </div>
                <div class="stack-form__actions">
                    <button type="submit" class="btn btn--primary" data-submit>
                        <span class="spinner spinner--sm" aria-hidden="true" hidden></span>
                        <span class="btn__text">Şifreyi değiştir</span>
                    </button>
                </div>
            </form>
        </section>

        <!-- Kategoriler -->
        <section class="card panel account__wide" aria-labelledby="categoriesTitle">
            <div class="panel__header">
                <div>
                    <h2 class="panel__title" id="categoriesTitle">Kategoriler</h2>
                    <p class="panel__subtitle">Varsayılan kategorilere ek olarak kendi kategorilerini ekleyebilirsin. Kullanımda olan bir kategori silinemez.</p>
                </div>
            </div>
            <form class="category-add" id="categoryForm" novalidate>
                <div class="alert alert--error alert--compact" data-form-alert role="alert" hidden></div>
                <div class="category-add__row">
                    <fieldset class="segmented" aria-label="Kategori türü">
                        <legend class="visually-hidden">Kategori türü</legend>
                        <label><input type="radio" name="type" value="expense" checked><span>Gider</span></label>
                        <label><input type="radio" name="type" value="income"><span>Gelir</span></label>
                    </fieldset>
                    <div class="field category-add__name">
                        <label class="visually-hidden" for="categoryName">Yeni kategori adı</label>
                        <input class="input" type="text" id="categoryName" name="name" maxlength="40" autocomplete="off" placeholder="Örn. Evcil hayvan, kırtasiye">
                    </div>
                    <button type="submit" class="btn btn--primary" data-submit>
                        <span class="spinner spinner--sm" aria-hidden="true" hidden></span>
                        <span class="btn__text">Kategori ekle</span>
                    </button>
                </div>
                <p class="field__error" data-error-for="name" hidden></p>
                <p class="field__error" data-error-for="type" hidden></p>
            </form>
            <div class="category-columns stateful" id="categoryView" data-state="loading" aria-busy="true">
                <div class="loading"><span class="spinner" aria-hidden="true"></span><span>Kategoriler yükleniyor…</span></div>
                <div>
                    <h3 class="unbudgeted__title">Gider kategorileri</h3>
                    <ul class="category-list" id="expenseCategories"></ul>
                </div>
                <div>
                    <h3 class="unbudgeted__title">Gelir kategorileri</h3>
                    <ul class="category-list" id="incomeCategories"></ul>
                </div>
            </div>
        </section>

        <!-- Dışa aktarma ve yedekleme -->
        <section class="card panel account__wide" aria-labelledby="dataTitle">
            <div class="panel__header">
                <div>
                    <h2 class="panel__title" id="dataTitle">Dışa aktarma ve yedekleme</h2>
                    <p class="panel__subtitle">Kayıtlarını Excel'de açabilir, tüm verilerini yedekleyip daha sonra geri yükleyebilirsin.</p>
                </div>
            </div>
            <div class="data-actions">
                <form class="data-action" id="csvForm" novalidate>
                    <h3 class="data-action__title">Kayıtları CSV olarak indir</h3>
                    <p class="data-action__text">Excel ve Google E-Tablolar'da açılır (noktalı virgül ayraçlı, Türkçe karakterli). Tarih seçmezsen tüm kayıtlar indirilir.</p>
                    <div class="data-action__dates">
                        <div class="field">
                            <label class="field__label" for="csvFrom">Başlangıç</label>
                            <input class="input" type="date" id="csvFrom" name="from" min="<?= e($dateMin) ?>" max="<?= e($dateMax) ?>">
                        </div>
                        <div class="field">
                            <label class="field__label" for="csvTo">Bitiş</label>
                            <input class="input" type="date" id="csvTo" name="to" min="<?= e($dateMin) ?>" max="<?= e($dateMax) ?>">
                        </div>
                    </div>
                    <p class="field__error" data-error-for="to" hidden></p>
                    <button type="submit" class="btn btn--ghost">
                        <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 4v11M7 10l5 5 5-5M5 20h14" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <span>CSV indir</span>
                    </button>
                </form>

                <div class="data-action">
                    <h3 class="data-action__title">Tam yedek (JSON)</h3>
                    <p class="data-action__text">Kayıtlar, bütçe limitleri, hedefler, tekrarlayan tanımlar ve özel kategoriler tek dosyada. Bu dosyayı güvenli bir yerde sakla.</p>
                    <a class="btn btn--ghost" href="<?= e(app_url('api/export.php') . '?format=json') ?>" download>
                        <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 4v11M7 10l5 5 5-5M5 20h14" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <span>Yedeği indir</span>
                    </a>
                </div>

                <form class="data-action" id="restoreForm" novalidate>
                    <h3 class="data-action__title">Yedekten geri yükle</h3>
                    <p class="data-action__text">Bu hesaptaki <strong>tüm mevcut veriler</strong> yedektekilerle değiştirilir. Yanlış dosya seçersen diye mevcut verilerin önce sunucuda otomatik olarak yedeklenir.</p>
                    <div class="alert alert--error alert--compact" data-form-alert role="alert" hidden></div>
                    <div class="field">
                        <label class="field__label" for="restoreFile">Yedek dosyası (.json)</label>
                        <input class="input input--file" type="file" id="restoreFile" name="backup" accept=".json,application/json">
                        <p class="field__error" data-error-for="backup" hidden></p>
                    </div>
                    <button type="submit" class="btn btn--ghost" data-submit>
                        <span class="spinner spinner--sm" aria-hidden="true" hidden></span>
                        <span class="btn__text">Geri yükle</span>
                    </button>
                </form>
            </div>
        </section>

        <!-- Hesabı sil -->
        <section class="card panel account__wide danger-zone" aria-labelledby="deleteTitle">
            <div class="panel__header">
                <div>
                    <h2 class="panel__title" id="deleteTitle">Hesabı sil</h2>
                    <p class="panel__subtitle">Hesabın ve bu hesaba ait tüm kayıtlar, limitler, hedefler ve tekrarlayan tanımlar kalıcı olarak silinir. Bu işlem geri alınamaz; önce yedek indirmen önerilir.</p>
                </div>
            </div>
            <form class="stack-form" id="deleteForm" novalidate>
                <div class="alert alert--error alert--compact" data-form-alert role="alert" hidden></div>
                <div class="field">
                    <label class="field__label" for="deletePassword">Onay için şifren</label>
                    <div class="input-group">
                        <input class="input input--with-action" type="password" id="deletePassword" name="password" autocomplete="current-password" maxlength="72" required>
                        <?= view_password_toggle('deletePassword') ?>
                    </div>
                    <p class="field__error" data-error-for="password" hidden></p>
                </div>
                <label class="check">
                    <input type="checkbox" id="deleteUnderstand" name="understand">
                    <span>Hesabımın ve tüm verilerimin kalıcı olarak silineceğini anlıyorum.</span>
                </label>
                <p class="field__error" data-error-for="understand" hidden></p>
                <div class="stack-form__actions">
                    <button type="submit" class="btn btn--danger" data-submit>
                        <span class="spinner spinner--sm" aria-hidden="true" hidden></span>
                        <span class="btn__text">Hesabımı sil</span>
                    </button>
                </div>
            </form>
        </section>
    </div>
</main>

<!-- Onay penceresi -->
<dialog class="dialog dialog--sm" id="confirmDialog" aria-labelledby="confirmTitle" aria-describedby="confirmText">
    <div class="dialog__form">
        <div class="dialog__body dialog__body--center">
            <span class="confirm-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="26" height="26"><path d="M12 8v5M12 16.5v.5M10.3 3.9L2.5 17.5A2 2 0 004.2 20.5h15.6a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <h2 class="dialog__title" id="confirmTitle">Emin misin?</h2>
            <p class="confirm-text" id="confirmText"></p>
        </div>
        <div class="dialog__footer">
            <button type="button" class="btn btn--ghost" data-close-dialog>Vazgeç</button>
            <button type="button" class="btn btn--danger" id="confirmBtn">
                <span class="spinner spinner--sm" aria-hidden="true" hidden></span>
                <span class="btn__text">Evet</span>
            </button>
        </div>
    </div>
</dialog>

<div class="toasts" id="toasts" aria-live="polite" aria-atomic="false"></div>

<noscript>
    <div class="noscript">Bu sayfa JavaScript gerektirir. Lütfen tarayıcınızda JavaScript'i etkinleştirin.</div>
</noscript>

<script type="application/json" id="accountConfig"><?= $pageConfigJson ?></script>
<script src="<?= e(asset('assets/js/account.js')) ?>" defer></script>
</body>
</html>
