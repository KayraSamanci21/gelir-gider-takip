<?php
/**
 * Kişisel Gelir-Gider Takip - ana sayfa
 * Arayüz bu sayfada oluşturulur; veriler assets/js/app.js tarafından PHP API'sinden alınır.
 */

require __DIR__ . '/app/bootstrap.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

// Panel yalnızca giriş yapmış kullanıcıya açıktır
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

try {
    // Kullanıcının kendi eklediği kategorilerle birlikte
    $userConfig = app_user_config($config, $user);
} catch (StorageException $e) {
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="tr"><meta charset="utf-8"><title>Hata</title><p style="font-family:sans-serif;padding:24px">' . e($e->getMessage()) . '</p></html>';
    exit;
}

$userName = (string) $user['name'];
$userInitial = function_exists('mb_substr') ? mb_strtoupper(mb_substr($userName, 0, 1, 'UTF-8'), 'UTF-8') : strtoupper($userName[0]);
$csrf = $auth->csrfToken();

$appConfig = [
    'apiUrl' => app_url('api/records.php'),
    'apiUrls' => [
        'records' => app_url('api/records.php'),
        'budgets' => app_url('api/budgets.php'),
        'goals' => app_url('api/goals.php'),
        'recurring' => app_url('api/recurring.php'),
        'reports' => app_url('api/reports.php'),
    ],
    'accountUrl' => app_url('account.php'),
    'loginUrl' => app_url('login.php'),
    'csrfToken' => $csrf,
    // localStorage tercihlerini kullanıcıya göre ayırmak için (aynı tarayıcıda birden fazla hesap olabilir)
    'userKey' => substr(hash('sha256', (string) $user['id']), 0, 12),
    'flashes' => $auth->takeFlashes(),
    'categories' => $userConfig['categories'],
    'descriptionMaxLength' => (int) $config['description_max_length'],
    'today' => date('Y-m-d'),
    'minYear' => (int) $config['min_year'],
    'maxYear' => (int) $config['max_year'],
];
$appConfigJson = json_encode(
    $appConfig,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
$descMax = (int) $config['description_max_length'];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>Gelir-Gider Takip · Kişisel Bütçe Paneli</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%233056d3'/%3E%3Cpath d='M9 20l5-5 4 4 6-7' stroke='white' stroke-width='2.6' fill='none' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
    <script src="<?= e(asset('assets/js/theme.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
</head>
<body>
<a class="skip-link" href="#kayitlar">Kayıtlara geç</a>

<header class="topbar">
    <div class="container topbar__inner">
        <div class="brand">
            <span class="brand__logo" aria-hidden="true">
                <svg viewBox="0 0 32 32" width="36" height="36"><rect width="32" height="32" rx="9" fill="currentColor"/><path d="M9 20l5-5 4 4 6-7" stroke="#fff" stroke-width="2.6" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <div>
                <h1 class="brand__title">Gelir-Gider Takip</h1>
                <p class="brand__subtitle">Kişisel bütçe paneli</p>
            </div>
        </div>

        <div class="topbar__actions">
            <div class="month-picker" role="group" aria-label="Ay seçimi">
                <button type="button" class="icon-btn" id="prevMonth" aria-label="Önceki ay" title="Önceki ay">
                    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M15 18l-6-6 6-6" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
                <div class="month-picker__current">
                    <button type="button" class="month-picker__label" id="monthLabel" aria-describedby="monthHint">
                        <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3" stroke="currentColor" stroke-width="2" fill="none"/><path d="M3 10h18M8 3v4M16 3v4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                        <span id="monthLabelText">—</span>
                    </button>
                    <input type="month" id="monthInput" class="month-picker__input" aria-label="Ay seç" min="<?= e($config['min_year'] . '-01') ?>" max="<?= e($config['max_year'] . '-12') ?>">
                    <span id="monthHint" class="visually-hidden">Ay seçmek için tıklayın</span>
                </div>
                <button type="button" class="icon-btn" id="nextMonth" aria-label="Sonraki ay" title="Sonraki ay">
                    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M9 6l6 6-6 6" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
            </div>
            <button type="button" class="btn btn--ghost btn--sm" id="currentMonthBtn">Bu ay</button>
            <button type="button" class="icon-btn icon-btn--bordered" id="themeToggle" aria-label="Koyu temaya geç" title="Tema değiştir">
                <svg class="icon-moon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z" stroke="currentColor" stroke-width="2" fill="none" stroke-linejoin="round"/></svg>
                <svg class="icon-sun" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="12" r="4" stroke="currentColor" stroke-width="2" fill="none"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            </button>
            <button type="button" class="btn btn--primary" id="addRecordBtn">
                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>
                <span>Yeni kayıt ekle</span>
            </button>
        </div>

        <div class="user-menu">
            <a class="user-menu__link" href="<?= e(app_url('account.php')) ?>" title="Hesap ve veriler">
                <span class="user-menu__avatar" aria-hidden="true"><?= e($userInitial) ?></span>
                <span class="user-menu__info">
                    <span class="user-menu__name"><?= e($userName) ?></span>
                    <span class="user-menu__username">@<?= e((string) $user['username']) ?></span>
                </span>
                <span class="visually-hidden">Hesap ve veriler</span>
            </a>
            <form method="post" action="<?= e(app_url('logout.php')) ?>" class="user-menu__logout">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <button type="submit" class="icon-btn icon-btn--bordered" aria-label="Çıkış yap" title="Çıkış yap">
                    <svg viewBox="0 0 24 24" width="19" height="19" aria-hidden="true"><path d="M9 4H6a2 2 0 00-2 2v12a2 2 0 002 2h3M16 17l5-5-5-5M21 12H9" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
            </form>
        </div>
    </div>
</header>

<main class="container main" id="main">
    <div id="pageAlert" class="alert alert--error" role="alert" hidden>
        <div class="alert__body">
            <strong class="alert__title">Bir sorun oluştu</strong>
            <p class="alert__text" id="pageAlertText"></p>
        </div>
        <button type="button" class="btn btn--sm btn--ghost" id="retryBtn">Tekrar dene</button>
    </div>

    <nav class="tabs" aria-label="Bölümler">
        <div class="tabs__list" role="tablist">
            <button type="button" class="tabs__tab" role="tab" id="tabbtn-panel" data-tab="panel" aria-controls="tab-panel" aria-selected="true">
                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="2" stroke="currentColor" stroke-width="2" fill="none"/><rect x="14" y="3" width="7" height="5" rx="2" stroke="currentColor" stroke-width="2" fill="none"/><rect x="14" y="12" width="7" height="9" rx="2" stroke="currentColor" stroke-width="2" fill="none"/><rect x="3" y="16" width="7" height="5" rx="2" stroke="currentColor" stroke-width="2" fill="none"/></svg>
                <span>Panel</span>
            </button>
            <button type="button" class="tabs__tab" role="tab" id="tabbtn-budgets" data-tab="budgets" aria-controls="tab-budgets" aria-selected="false" tabindex="-1">
                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 3v9l7.5 4.5" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round"/><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2" fill="none"/></svg>
                <span>Bütçeler</span>
                <span class="tabs__badge" id="budgetsBadge" hidden></span>
            </button>
            <button type="button" class="tabs__tab" role="tab" id="tabbtn-goals" data-tab="goals" aria-controls="tab-goals" aria-selected="false" tabindex="-1">
                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2" fill="none"/><circle cx="12" cy="12" r="5" stroke="currentColor" stroke-width="2" fill="none"/><circle cx="12" cy="12" r="1.5" fill="currentColor"/></svg>
                <span>Hedefler</span>
            </button>
            <button type="button" class="tabs__tab" role="tab" id="tabbtn-recurring" data-tab="recurring" aria-controls="tab-recurring" aria-selected="false" tabindex="-1">
                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M17 2l3 3-3 3M3 11V9a4 4 0 014-4h13M7 22l-3-3 3-3M21 13v2a4 4 0 01-4 4H4" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>Tekrarlayan</span>
            </button>
            <button type="button" class="tabs__tab" role="tab" id="tabbtn-reports" data-tab="reports" aria-controls="tab-reports" aria-selected="false" tabindex="-1">
                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round"/></svg>
                <span>Raporlar</span>
            </button>
        </div>
    </nav>

    <!-- ============================ PANEL ============================ -->
    <section class="tab-panel" id="tab-panel" role="tabpanel" aria-labelledby="tabbtn-panel">

    <div class="budget-banner" id="panelBudgetAlerts" hidden></div>

    <section class="summary" aria-label="Aylık özet" aria-live="polite">
        <article class="card stat stat--income">
            <div class="stat__head">
                <span class="stat__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="20" height="20"><path d="M12 19V5M5 12l7-7 7 7" stroke="currentColor" stroke-width="2.2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
                <h2 class="stat__label">Toplam gelir</h2>
            </div>
            <p class="stat__value" id="sumIncome">—</p>
            <p class="stat__meta" id="sumIncomeMeta">&nbsp;</p>
        </article>

        <article class="card stat stat--expense">
            <div class="stat__head">
                <span class="stat__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="20" height="20"><path d="M12 5v14M19 12l-7 7-7-7" stroke="currentColor" stroke-width="2.2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
                <h2 class="stat__label">Toplam gider</h2>
            </div>
            <p class="stat__value" id="sumExpense">—</p>
            <p class="stat__meta" id="sumExpenseMeta">&nbsp;</p>
        </article>

        <article class="card stat stat--net" id="netCard">
            <div class="stat__head">
                <span class="stat__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="20" height="20"><rect x="3" y="6" width="18" height="13" rx="3" stroke="currentColor" stroke-width="2" fill="none"/><path d="M16 12.5h2M3 10h18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                </span>
                <h2 class="stat__label">Kalan bütçe</h2>
                <span class="chip" id="netChip" hidden></span>
            </div>
            <p class="stat__value" id="sumNet">—</p>
            <div class="progress" id="spendProgress" role="progressbar" aria-label="Gelirin harcanan oranı" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                <span class="progress__bar" id="spendProgressBar"></span>
            </div>
            <p class="stat__meta" id="sumNetMeta">&nbsp;</p>
        </article>
    </section>

    <div class="layout">
        <section class="card panel" id="kayitlar" aria-labelledby="recordsTitle">
            <div class="panel__header">
                <div>
                    <h2 class="panel__title" id="recordsTitle">Kayıtlar</h2>
                    <p class="panel__subtitle" id="recordsSubtitle">&nbsp;</p>
                </div>
            </div>

            <form class="filters" id="filtersForm" aria-label="Kayıt filtreleri" onsubmit="return false;">
                <fieldset class="segmented" aria-label="Tür filtresi">
                    <legend class="visually-hidden">Tür</legend>
                    <label><input type="radio" name="typeFilter" value="all" checked><span>Tümü</span></label>
                    <label class="segmented--income"><input type="radio" name="typeFilter" value="income"><span>Gelir</span></label>
                    <label class="segmented--expense"><input type="radio" name="typeFilter" value="expense"><span>Gider</span></label>
                </fieldset>
                <div class="filters__category">
                    <label for="categoryFilter" class="visually-hidden">Kategori</label>
                    <select id="categoryFilter" class="select">
                        <option value="">Tüm kategoriler</option>
                    </select>
                </div>
                <button type="button" class="btn btn--ghost btn--sm" id="clearFiltersBtn" hidden>Filtreleri temizle</button>
            </form>

            <div class="search-bar">
                <div class="search-bar__field">
                    <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2" fill="none"/><path d="M20 20l-3.5-3.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                    <input type="search" class="input" id="searchInput" maxlength="100" placeholder="Açıklama veya kategoride ara" aria-label="Kayıtlarda ara" autocomplete="off">
                </div>
                <button type="button" class="btn btn--ghost btn--sm" id="advancedToggle" aria-expanded="false" aria-controls="advancedFilters">
                    <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                    <span>Gelişmiş filtre</span>
                    <span class="tabs__badge" id="advancedCount" hidden></span>
                </button>
            </div>

            <form class="advanced" id="advancedFilters" novalidate hidden>
                <div class="alert alert--error alert--compact" data-form-alert role="alert" hidden></div>
                <div class="advanced__grid">
                    <div class="field">
                        <label class="field__label" for="filterMin">En düşük tutar</label>
                        <input class="input" type="text" id="filterMin" name="min" inputmode="decimal" autocomplete="off" placeholder="0,00">
                        <p class="field__error" data-error-for="min" hidden></p>
                    </div>
                    <div class="field">
                        <label class="field__label" for="filterMax">En yüksek tutar</label>
                        <input class="input" type="text" id="filterMax" name="max" inputmode="decimal" autocomplete="off" placeholder="0,00">
                        <p class="field__error" data-error-for="max" hidden></p>
                    </div>
                    <div class="field">
                        <label class="field__label" for="filterFrom">Başlangıç tarihi</label>
                        <input class="input" type="date" id="filterFrom" name="from" min="<?= e($config['min_year'] . '-01-01') ?>" max="<?= e($config['max_year'] . '-12-31') ?>">
                        <p class="field__error" data-error-for="from" hidden></p>
                    </div>
                    <div class="field">
                        <label class="field__label" for="filterTo">Bitiş tarihi</label>
                        <input class="input" type="date" id="filterTo" name="to" min="<?= e($config['min_year'] . '-01-01') ?>" max="<?= e($config['max_year'] . '-12-31') ?>">
                        <p class="field__error" data-error-for="to" hidden></p>
                    </div>
                </div>
                <p class="field__help">Tarih aralığı seçersen liste, seçili ay yerine bu aralıktaki tüm kayıtları gösterir. Üstteki özet kartları seçili ayı göstermeye devam eder.</p>
                <div class="advanced__actions">
                    <button type="button" class="btn btn--ghost btn--sm" id="advancedClear">Temizle</button>
                    <button type="submit" class="btn btn--primary btn--sm">Uygula</button>
                </div>
            </form>

            <div class="records" id="recordsContainer" data-state="loading" aria-busy="true">
                <div class="records__head" aria-hidden="true">
                    <span>Tarih</span><span>Kategori</span><span>Açıklama</span><span class="ta-right">Tutar</span><span></span>
                </div>
                <ul class="records__list" id="recordsList" aria-label="Kayıt listesi"></ul>
                <div class="loading" id="loadingState">
                    <span class="spinner" aria-hidden="true"></span>
                    <span>Kayıtlar yükleniyor…</span>
                </div>
                <div class="empty" id="emptyState" hidden>
                    <div class="empty__art" aria-hidden="true">
                        <svg viewBox="0 0 120 96" width="120" height="96">
                            <rect x="14" y="18" width="92" height="66" rx="12" fill="var(--primary-soft)"/>
                            <rect x="26" y="32" width="44" height="8" rx="4" fill="var(--primary)" opacity=".55"/>
                            <rect x="26" y="48" width="64" height="6" rx="3" fill="var(--primary)" opacity=".25"/>
                            <rect x="26" y="60" width="52" height="6" rx="3" fill="var(--primary)" opacity=".25"/>
                            <circle cx="96" cy="22" r="14" fill="var(--income)"/>
                            <path d="M96 15v14M89 22h14" stroke="#fff" stroke-width="3" stroke-linecap="round"/>
                        </svg>
                    </div>
                    <h3 class="empty__title" id="emptyTitle">Henüz kayıt yok</h3>
                    <p class="empty__text" id="emptyText">İlk gelir veya giderini ekleyerek bütçeni takip etmeye başla.</p>
                    <button type="button" class="btn btn--primary" id="emptyActionBtn">İlk kaydını ekle</button>
                </div>
            </div>

            <div class="panel__footer" id="filteredTotals" hidden></div>
        </section>

        <div class="layout__side">
        <aside class="card panel breakdown" aria-labelledby="breakdownTitle">
            <div class="panel__header">
                <div>
                    <h2 class="panel__title" id="breakdownTitle">Gider dağılımı</h2>
                    <p class="panel__subtitle">Bu ayın giderleri, kategoriye göre</p>
                </div>
            </div>
            <ul class="breakdown__list" id="breakdownList"></ul>
            <p class="breakdown__empty" id="breakdownEmpty">Bu ay henüz gider kaydı yok.</p>
        </aside>

        <aside class="card panel upcoming" aria-labelledby="upcomingTitle">
            <div class="panel__header">
                <div>
                    <h2 class="panel__title" id="upcomingTitle">Yaklaşan ödemeler</h2>
                    <p class="panel__subtitle">Önümüzdeki 7 gün içindeki tekrarlayan gelir ve giderler</p>
                </div>
            </div>
            <ul class="upcoming__list" id="upcomingList"></ul>
            <p class="breakdown__empty" id="upcomingEmpty">Önümüzdeki 7 günde tekrarlayan ödeme yok.</p>
        </aside>
        </div>
    </div>
    </section>

    <!-- ============================ BÜTÇELER ============================ -->
    <section class="tab-panel" id="tab-budgets" role="tabpanel" aria-labelledby="tabbtn-budgets" hidden>
        <div class="card panel">
            <div class="panel__header panel__header--wrap">
                <div>
                    <h2 class="panel__title">Kategori bütçeleri</h2>
                    <p class="panel__subtitle" id="budgetsSubtitle">&nbsp;</p>
                </div>
                <div class="panel__actions">
                    <button type="button" class="btn btn--ghost btn--sm" id="copyBudgetsBtn" hidden>
                        <span class="spinner spinner--sm spinner--dark" aria-hidden="true" hidden></span>
                        <span class="btn__text">Geçen aydan kopyala</span>
                    </button>
                    <button type="button" class="btn btn--primary btn--sm" id="addBudgetBtn">
                        <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>
                        <span>Limit ekle</span>
                    </button>
                </div>
            </div>

            <div class="mini-stats" id="budgetTotals" hidden>
                <div class="mini-stat"><span class="mini-stat__label">Toplam limit</span><strong class="mini-stat__value" id="budgetTotalLimit">—</strong></div>
                <div class="mini-stat"><span class="mini-stat__label">Harcanan</span><strong class="mini-stat__value" id="budgetTotalSpent">—</strong></div>
                <div class="mini-stat"><span class="mini-stat__label" id="budgetTotalRemainingLabel">Kalan</span><strong class="mini-stat__value" id="budgetTotalRemaining">—</strong></div>
            </div>

            <div class="budget-options">
                <div class="total-limit" id="totalLimitBox"></div>
                <label class="switch">
                    <input type="checkbox" id="autoCarryInput">
                    <span class="switch__track" aria-hidden="true"><span class="switch__thumb"></span></span>
                    <span class="switch__label">Limitleri her yeni aya otomatik taşı <span class="field__optional">— yeni ayda limit yoksa önceki ayınkiler kopyalanır</span></span>
                </label>
            </div>

            <div class="budget-banner" id="budgetAlerts" hidden></div>

            <div class="stateful" id="budgetView" data-state="loading" aria-busy="true">
                <div class="loading"><span class="spinner" aria-hidden="true"></span><span>Bütçeler yükleniyor…</span></div>
                <ul class="budget-list" id="budgetList" aria-label="Kategori limitleri"></ul>
                <div class="empty" id="budgetEmpty" hidden>
                    <div class="empty__art" aria-hidden="true">
                        <svg viewBox="0 0 120 96" width="120" height="96"><rect x="14" y="18" width="92" height="66" rx="12" fill="var(--primary-soft)"/><rect x="26" y="34" width="68" height="8" rx="4" fill="var(--border-strong)"/><rect x="26" y="34" width="40" height="8" rx="4" fill="var(--income)"/><rect x="26" y="56" width="68" height="8" rx="4" fill="var(--border-strong)"/><rect x="26" y="56" width="58" height="8" rx="4" fill="var(--warning)"/></svg>
                    </div>
                    <h3 class="empty__title" id="budgetEmptyTitle">Bu ay için bütçe limiti yok</h3>
                    <p class="empty__text">Market, yemek veya ulaşım gibi kategoriler için aylık harcama limiti belirle; limitin %80'ine yaklaşınca ve aşınca seni uyaralım.</p>
                    <button type="button" class="btn btn--primary" id="budgetEmptyBtn">İlk limitini ekle</button>
                </div>
            </div>

            <div class="unbudgeted" id="unbudgeted" hidden>
                <h3 class="unbudgeted__title">Limiti olmayan harcamalar</h3>
                <ul class="unbudgeted__list" id="unbudgetedList"></ul>
            </div>
        </div>
    </section>

    <!-- ============================ HEDEFLER ============================ -->
    <section class="tab-panel" id="tab-goals" role="tabpanel" aria-labelledby="tabbtn-goals" hidden>
        <div class="card panel">
            <div class="panel__header panel__header--wrap">
                <div>
                    <h2 class="panel__title">Birikim hedefleri</h2>
                    <p class="panel__subtitle">Katkılar gelir-gider toplamlarına eklenmez; böylece aynı para iki kez sayılmaz.</p>
                </div>
                <div class="panel__actions">
                    <button type="button" class="btn btn--primary btn--sm" id="addGoalBtn">
                        <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>
                        <span>Hedef ekle</span>
                    </button>
                </div>
            </div>

            <div class="mini-stats" id="goalTotals" hidden>
                <div class="mini-stat"><span class="mini-stat__label">Toplam biriken</span><strong class="mini-stat__value" id="goalTotalSaved">—</strong></div>
                <div class="mini-stat"><span class="mini-stat__label">Toplam hedef</span><strong class="mini-stat__value" id="goalTotalTarget">—</strong></div>
                <div class="mini-stat"><span class="mini-stat__label">Tamamlanan</span><strong class="mini-stat__value" id="goalTotalCompleted">—</strong></div>
            </div>

            <div class="capacity" id="goalCapacity" hidden></div>

            <div class="stateful" id="goalView" data-state="loading" aria-busy="true">
                <div class="loading"><span class="spinner" aria-hidden="true"></span><span>Hedefler yükleniyor…</span></div>
                <ul class="goal-grid" id="goalList" aria-label="Birikim hedefleri"></ul>
                <div class="empty" id="goalEmpty" hidden>
                    <div class="empty__art" aria-hidden="true">
                        <svg viewBox="0 0 120 96" width="120" height="96"><circle cx="60" cy="50" r="34" fill="var(--primary-soft)"/><circle cx="60" cy="50" r="22" fill="none" stroke="var(--primary)" stroke-width="6" opacity=".35"/><circle cx="60" cy="50" r="8" fill="var(--primary)"/><path d="M60 50l30-30" stroke="var(--income)" stroke-width="5" stroke-linecap="round"/></svg>
                    </div>
                    <h3 class="empty__title">Henüz birikim hedefin yok</h3>
                    <p class="empty__text">Yeni bir bilgisayar, tatil ya da acil durum fonu… Bir hedef oluştur, katkı ekledikçe ilerlemeni takip et.</p>
                    <button type="button" class="btn btn--primary" id="goalEmptyBtn">İlk hedefini oluştur</button>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================ TEKRARLAYAN GİDERLER ============================ -->
    <section class="tab-panel" id="tab-recurring" role="tabpanel" aria-labelledby="tabbtn-recurring" hidden>
        <div class="card panel">
            <div class="panel__header panel__header--wrap">
                <div>
                    <h2 class="panel__title">Tekrarlayan gelir ve giderler</h2>
                    <p class="panel__subtitle">Ödeme günü geldiğinde kayıtlarına otomatik eklenir (her ödeme yalnızca bir kez).</p>
                </div>
                <div class="panel__actions">
                    <button type="button" class="btn btn--primary btn--sm" id="addRecurringBtn">
                        <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>
                        <span>Tekrarlayan ekle</span>
                    </button>
                </div>
            </div>

            <div class="mini-stats mini-stats--4" id="recurringTotals" hidden>
                <div class="mini-stat"><span class="mini-stat__label">Aylık gider (aktif)</span><strong class="mini-stat__value" id="recurringMonthly">—</strong></div>
                <div class="mini-stat"><span class="mini-stat__label">Aylık gelir (aktif)</span><strong class="mini-stat__value" id="recurringMonthlyIncome">—</strong></div>
                <div class="mini-stat"><span class="mini-stat__label">Aktif</span><strong class="mini-stat__value" id="recurringActiveCount">—</strong></div>
                <div class="mini-stat"><span class="mini-stat__label">Duraklatılan</span><strong class="mini-stat__value" id="recurringPausedCount">—</strong></div>
            </div>

            <div class="stateful" id="recurringView" data-state="loading" aria-busy="true">
                <div class="loading"><span class="spinner" aria-hidden="true"></span><span>Tekrarlayan giderler yükleniyor…</span></div>
                <ul class="recurring-list" id="recurringList" aria-label="Tekrarlayan giderler"></ul>
                <div class="empty" id="recurringEmpty" hidden>
                    <div class="empty__art" aria-hidden="true">
                        <svg viewBox="0 0 120 96" width="120" height="96"><rect x="14" y="18" width="92" height="66" rx="12" fill="var(--primary-soft)"/><path d="M78 36l6 6-6 6M40 52v-4a6 6 0 016-6h38M42 72l-6-6 6-6M80 56v4a6 6 0 01-6 6H36" stroke="var(--primary)" stroke-width="4" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </div>
                    <h3 class="empty__title">Tekrarlayan gelir veya gider tanımlanmamış</h3>
                    <p class="empty__text">Kira, fatura ve abonelik gibi her ay ödediğin giderleri ya da maaş, burs ve harçlık gibi düzenli gelirlerini ekle; günü gelince kayıtlarına kendiliğinden eklensin.</p>
                    <button type="button" class="btn btn--primary" id="recurringEmptyBtn">İlk tekrarlayan kaydını ekle</button>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================ RAPORLAR ============================ -->
    <section class="tab-panel" id="tab-reports" role="tabpanel" aria-labelledby="tabbtn-reports" hidden>
        <div class="card panel">
            <div class="panel__header panel__header--wrap">
                <div>
                    <h2 class="panel__title">Aylık gelir ve gider</h2>
                    <p class="panel__subtitle" id="reportsSubtitle">&nbsp;</p>
                </div>
                <fieldset class="segmented" aria-label="Dönem">
                    <legend class="visually-hidden">Dönem</legend>
                    <label><input type="radio" name="reportRange" value="6" checked><span>Son 6 ay</span></label>
                    <label><input type="radio" name="reportRange" value="12"><span>Son 12 ay</span></label>
                </fieldset>
            </div>
            <div class="stateful" id="reportView" data-state="loading" aria-busy="true">
                <div class="loading"><span class="spinner" aria-hidden="true"></span><span>Rapor hazırlanıyor…</span></div>
                <div class="chart" id="trendChart"></div>
                <div class="chart-legend" id="trendLegend" aria-hidden="true">
                    <span class="chart-legend__item chart-legend__item--income">Gelir</span>
                    <span class="chart-legend__item chart-legend__item--expense">Gider</span>
                    <span class="chart-legend__item chart-legend__item--net">Net (gelir − gider)</span>
                </div>
                <table class="visually-hidden" id="trendTable"></table>
            </div>
        </div>

        <div class="report-grid">
            <section class="card panel" aria-labelledby="comparisonTitle">
                <div class="panel__header">
                    <div>
                        <h2 class="panel__title" id="comparisonTitle">Geçen aya göre giderler</h2>
                        <p class="panel__subtitle" id="comparisonSubtitle">&nbsp;</p>
                    </div>
                </div>
                <div class="insights" id="comparisonHighlights"></div>
                <div class="table-wrap">
                    <table class="compare-table" id="comparisonTable"></table>
                </div>
                <p class="breakdown__empty" id="comparisonEmpty" hidden>Bu ay ve geçen ay gider kaydı yok.</p>
            </section>

            <section class="card panel" aria-labelledby="yearTitle">
                <div class="panel__header">
                    <div>
                        <h2 class="panel__title" id="yearTitle">Yıllık özet</h2>
                        <p class="panel__subtitle" id="yearSubtitle">&nbsp;</p>
                    </div>
                </div>
                <div class="mini-stats mini-stats--2">
                    <div class="mini-stat"><span class="mini-stat__label">Toplam gelir</span><strong class="mini-stat__value" id="yearIncome">—</strong></div>
                    <div class="mini-stat"><span class="mini-stat__label">Toplam gider</span><strong class="mini-stat__value" id="yearExpense">—</strong></div>
                    <div class="mini-stat"><span class="mini-stat__label" id="yearNetLabel">Biriktirilen</span><strong class="mini-stat__value" id="yearNet">—</strong></div>
                    <div class="mini-stat"><span class="mini-stat__label">Aylık ortalama gider</span><strong class="mini-stat__value" id="yearAverage">—</strong></div>
                </div>
                <ul class="year-facts" id="yearFacts"></ul>
                <h3 class="unbudgeted__title">En çok harcanan kategoriler</h3>
                <ul class="breakdown__list" id="yearTop"></ul>
                <p class="breakdown__empty" id="yearEmpty" hidden>Bu yıl henüz kayıt yok.</p>
            </section>
        </div>
    </section>
</main>

<!-- Kayıt ekleme / düzenleme formu -->
<dialog class="dialog" id="recordDialog" aria-labelledby="recordDialogTitle">
    <form class="dialog__form" id="recordForm" novalidate>
        <div class="dialog__header">
            <h2 class="dialog__title" id="recordDialogTitle">Yeni kayıt</h2>
            <button type="button" class="icon-btn" data-close-dialog aria-label="Kapat">
                <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            </button>
        </div>

        <div class="dialog__body">
            <div class="alert alert--error alert--compact" id="formAlert" data-form-alert role="alert" hidden></div>

            <fieldset class="field">
                <legend class="field__label">Kayıt türü</legend>
                <div class="type-toggle">
                    <label class="type-toggle__option type-toggle__option--expense">
                        <input type="radio" name="type" value="expense" checked>
                        <span><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 5v14M19 12l-7 7-7-7" stroke="currentColor" stroke-width="2.2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>Gider</span>
                    </label>
                    <label class="type-toggle__option type-toggle__option--income">
                        <input type="radio" name="type" value="income">
                        <span><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7" stroke="currentColor" stroke-width="2.2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>Gelir</span>
                    </label>
                </div>
                <p class="field__error" data-error-for="type" hidden></p>
            </fieldset>

            <div class="field-row">
                <div class="field">
                    <label class="field__label" for="amountInput">Tutar</label>
                    <div class="input-group">
                        <span class="input-group__prefix" aria-hidden="true">₺</span>
                        <input class="input" type="text" id="amountInput" name="amount" inputmode="decimal" autocomplete="off" placeholder="0,00" aria-describedby="amountHelp" required autofocus>
                    </div>
                    <p class="field__help" id="amountHelp">Örnek: 1250,50 · En fazla 2 ondalık basamak</p>
                    <p class="field__error" data-error-for="amount" hidden></p>
                </div>

                <div class="field">
                    <label class="field__label" for="dateInput">Tarih</label>
                    <input class="input" type="date" id="dateInput" name="date" required min="<?= e($config['min_year'] . '-01-01') ?>" max="<?= e($config['max_year'] . '-12-31') ?>">
                    <p class="field__error" data-error-for="date" hidden></p>
                </div>
            </div>

            <div class="field">
                <label class="field__label" for="categoryInput">Kategori</label>
                <select class="select" id="categoryInput" name="category" required></select>
                <p class="field__error" data-error-for="category" hidden></p>
            </div>

            <div class="field">
                <label class="field__label" for="descriptionInput">Açıklama <span class="field__optional">(isteğe bağlı)</span></label>
                <textarea class="input textarea" id="descriptionInput" name="description" rows="3" maxlength="<?= $descMax ?>" placeholder="Örn. Haftalık market alışverişi" aria-describedby="descriptionCounter"></textarea>
                <p class="field__help field__help--right" id="descriptionCounter">0 / <?= $descMax ?></p>
                <p class="field__error" data-error-for="description" hidden></p>
            </div>
        </div>

        <div class="dialog__footer">
            <button type="button" class="btn btn--ghost" data-close-dialog>Vazgeç</button>
            <button type="submit" class="btn btn--primary" id="saveBtn">
                <span class="spinner spinner--sm" aria-hidden="true" hidden></span>
                <span class="btn__text">Kaydet</span>
            </button>
        </div>
    </form>
</dialog>

<?php
/** Diyalog başlığı ve kapatma düğmesi */
$dialogHeader = function (string $titleId, string $title): void {
    ?>
        <div class="dialog__header">
            <h2 class="dialog__title" id="<?= e($titleId) ?>"><?= e($title) ?></h2>
            <button type="button" class="icon-btn" data-close-dialog aria-label="Kapat">
                <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            </button>
        </div>
    <?php
};
/** Diyalog alt düğmeleri */
$dialogFooter = function (string $submitLabel): void {
    ?>
        <div class="dialog__footer">
            <button type="button" class="btn btn--ghost" data-close-dialog>Vazgeç</button>
            <button type="submit" class="btn btn--primary" data-submit>
                <span class="spinner spinner--sm" aria-hidden="true" hidden></span>
                <span class="btn__text"><?= e($submitLabel) ?></span>
            </button>
        </div>
    <?php
};
$minDate = e($config['min_year'] . '-01-01');
$maxDate = e($config['max_year'] . '-12-31');
?>

<!-- Kategori bütçe limiti formu -->
<dialog class="dialog dialog--md" id="budgetDialog" aria-labelledby="budgetDialogTitle">
    <form class="dialog__form" id="budgetForm" novalidate>
        <?php $dialogHeader('budgetDialogTitle', 'Bütçe limiti ekle'); ?>
        <div class="dialog__body">
            <div class="alert alert--error alert--compact" data-form-alert role="alert" hidden></div>
            <p class="dialog__context">
                <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3" stroke="currentColor" stroke-width="2" fill="none"/><path d="M3 10h18M8 3v4M16 3v4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                <span id="budgetMonthLabel">—</span>
            </p>
            <div class="field">
                <label class="field__label" for="budgetCategory">Gider kategorisi</label>
                <select class="select" id="budgetCategory" name="category" required></select>
                <p class="field__error" data-error-for="category" hidden></p>
            </div>
            <div class="notice notice--info" id="budgetExistingNote" hidden></div>
            <div class="field">
                <label class="field__label" for="budgetLimit">Aylık limit</label>
                <div class="input-group">
                    <span class="input-group__prefix" aria-hidden="true">₺</span>
                    <input class="input" type="text" id="budgetLimit" name="limit" inputmode="decimal" autocomplete="off" placeholder="0,00" required aria-describedby="budgetLimitHelp">
                </div>
                <p class="field__help" id="budgetLimitHelp">Bu ay bu kategoride harcamak istediğin en yüksek tutar.</p>
                <p class="field__error" data-error-for="limit" hidden></p>
            </div>
            <p class="field__error" data-error-for="month" hidden></p>
        </div>
        <?php $dialogFooter('Limiti kaydet'); ?>
    </form>
</dialog>

<!-- Toplam aylık limit formu -->
<dialog class="dialog dialog--md" id="totalDialog" aria-labelledby="totalDialogTitle">
    <form class="dialog__form" id="totalForm" novalidate>
        <?php $dialogHeader('totalDialogTitle', 'Toplam aylık limit'); ?>
        <div class="dialog__body">
            <div class="alert alert--error alert--compact" data-form-alert role="alert" hidden></div>
            <p class="dialog__context">
                <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3" stroke="currentColor" stroke-width="2" fill="none"/><path d="M3 10h18M8 3v4M16 3v4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                <span id="totalMonthLabel">—</span>
            </p>
            <div class="field">
                <label class="field__label" for="totalLimit">Bu ayki tüm giderler için limit</label>
                <div class="input-group">
                    <span class="input-group__prefix" aria-hidden="true">₺</span>
                    <input class="input" type="text" id="totalLimit" name="limit" inputmode="decimal" autocomplete="off" placeholder="0,00" aria-describedby="totalLimitHelp">
                </div>
                <p class="field__help" id="totalLimitHelp">Kategori limitlerinden bağımsızdır; ayın tüm gider kayıtları sayılır. %80'e ulaşınca ve aşınca uyarılırsın.</p>
                <p class="field__error" data-error-for="limit" hidden></p>
            </div>
            <p class="field__error" data-error-for="month" hidden></p>
        </div>
        <div class="dialog__footer">
            <button type="button" class="btn btn--ghost btn--danger-text" id="totalRemoveBtn" hidden>Limiti kaldır</button>
            <span class="spacer"></span>
            <button type="button" class="btn btn--ghost" data-close-dialog>Vazgeç</button>
            <button type="submit" class="btn btn--primary" data-submit>
                <span class="spinner spinner--sm" aria-hidden="true" hidden></span>
                <span class="btn__text">Kaydet</span>
            </button>
        </div>
    </form>
</dialog>

<!-- Birikim hedefi formu -->
<dialog class="dialog dialog--md" id="goalDialog" aria-labelledby="goalDialogTitle">
    <form class="dialog__form" id="goalForm" novalidate>
        <?php $dialogHeader('goalDialogTitle', 'Yeni birikim hedefi'); ?>
        <div class="dialog__body">
            <div class="alert alert--error alert--compact" data-form-alert role="alert" hidden></div>
            <div class="field">
                <label class="field__label" for="goalName">Hedef adı</label>
                <input class="input" type="text" id="goalName" name="name" maxlength="60" autocomplete="off" placeholder="Örn. Yeni dizüstü bilgisayar" required>
                <p class="field__error" data-error-for="name" hidden></p>
            </div>
            <div class="field-row">
                <div class="field">
                    <label class="field__label" for="goalTarget">Hedef tutar</label>
                    <div class="input-group">
                        <span class="input-group__prefix" aria-hidden="true">₺</span>
                        <input class="input" type="text" id="goalTarget" name="target" inputmode="decimal" autocomplete="off" placeholder="0,00" required>
                    </div>
                    <p class="field__error" data-error-for="target" hidden></p>
                </div>
                <div class="field">
                    <label class="field__label" for="goalDate">Hedef tarihi</label>
                    <input class="input" type="date" id="goalDate" name="target_date" required min="<?= $minDate ?>" max="<?= $maxDate ?>">
                    <p class="field__error" data-error-for="target_date" hidden></p>
                </div>
            </div>
            <div class="field">
                <label class="field__label" for="goalInitial">Mevcut birikim <span class="field__optional">(isteğe bağlı)</span></label>
                <div class="input-group">
                    <span class="input-group__prefix" aria-hidden="true">₺</span>
                    <input class="input" type="text" id="goalInitial" name="initial" inputmode="decimal" autocomplete="off" placeholder="0,00" aria-describedby="goalInitialHelp">
                </div>
                <p class="field__help" id="goalInitialHelp">Bu hedef için şu ana kadar ayırdığın tutar. Sonraki birikimleri "Katkı ekle" ile girebilirsin.</p>
                <p class="field__error" data-error-for="initial" hidden></p>
            </div>
        </div>
        <?php $dialogFooter('Hedefi kaydet'); ?>
    </form>
</dialog>

<!-- Hedefe katkı formu -->
<dialog class="dialog dialog--md" id="contributionDialog" aria-labelledby="contributionDialogTitle">
    <form class="dialog__form" id="contributionForm" novalidate>
        <?php $dialogHeader('contributionDialogTitle', 'Katkı ekle'); ?>
        <div class="dialog__body">
            <div class="alert alert--error alert--compact" data-form-alert role="alert" hidden></div>
            <div class="goal-context" id="contributionContext"></div>
            <div class="field-row">
                <div class="field">
                    <label class="field__label" for="contributionAmount">Katkı tutarı</label>
                    <div class="input-group">
                        <span class="input-group__prefix" aria-hidden="true">₺</span>
                        <input class="input" type="text" id="contributionAmount" name="amount" inputmode="decimal" autocomplete="off" placeholder="0,00" required>
                    </div>
                    <p class="field__error" data-error-for="amount" hidden></p>
                </div>
                <div class="field">
                    <label class="field__label" for="contributionDate">Tarih</label>
                    <input class="input" type="date" id="contributionDate" name="date" required min="<?= $minDate ?>" max="<?= e(date('Y-m-d')) ?>">
                    <p class="field__error" data-error-for="date" hidden></p>
                </div>
            </div>
            <div class="field">
                <label class="field__label" for="contributionNote">Not <span class="field__optional">(isteğe bağlı)</span></label>
                <input class="input" type="text" id="contributionNote" name="note" maxlength="100" autocomplete="off" placeholder="Örn. Burs ödemesinden ayırdım">
                <p class="field__error" data-error-for="note" hidden></p>
            </div>
            <p class="notice notice--info" id="contributionCapacity" hidden></p>
            <p class="field__help">Katkı yalnızca bu hedefin birikimine eklenir; gelir-gider kayıtlarını değiştirmez.</p>
        </div>
        <?php $dialogFooter('Katkıyı ekle'); ?>
    </form>
</dialog>

<!-- Tekrarlayan gider formu -->
<dialog class="dialog dialog--md" id="recurringDialog" aria-labelledby="recurringDialogTitle">
    <form class="dialog__form" id="recurringForm" novalidate>
        <?php $dialogHeader('recurringDialogTitle', 'Tekrarlayan kayıt ekle'); ?>
        <div class="dialog__body">
            <div class="alert alert--error alert--compact" data-form-alert role="alert" hidden></div>
            <fieldset class="field">
                <legend class="field__label">Tür</legend>
                <div class="type-toggle">
                    <label class="type-toggle__option type-toggle__option--expense">
                        <input type="radio" name="type" value="expense" checked>
                        <span><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 5v14M19 12l-7 7-7-7" stroke="currentColor" stroke-width="2.2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>Gider</span>
                    </label>
                    <label class="type-toggle__option type-toggle__option--income">
                        <input type="radio" name="type" value="income">
                        <span><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7" stroke="currentColor" stroke-width="2.2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>Gelir</span>
                    </label>
                </div>
                <p class="field__error" data-error-for="type" hidden></p>
            </fieldset>
            <div class="field">
                <label class="field__label" for="recurringName">Ad</label>
                <input class="input" type="text" id="recurringName" name="name" maxlength="60" autocomplete="off" placeholder="Örn. Ev kirası, maaş, telefon faturası" required>
                <p class="field__error" data-error-for="name" hidden></p>
            </div>
            <div class="field-row">
                <div class="field">
                    <label class="field__label" for="recurringAmount">Aylık tutar</label>
                    <div class="input-group">
                        <span class="input-group__prefix" aria-hidden="true">₺</span>
                        <input class="input" type="text" id="recurringAmount" name="amount" inputmode="decimal" autocomplete="off" placeholder="0,00" required>
                    </div>
                    <p class="field__error" data-error-for="amount" hidden></p>
                </div>
                <div class="field">
                    <label class="field__label" for="recurringCategory">Kategori</label>
                    <select class="select" id="recurringCategory" name="category" required></select>
                    <p class="field__error" data-error-for="category" hidden></p>
                </div>
            </div>
            <div class="field">
                <label class="field__label" for="recurringDate" id="recurringDateLabel">İlk ödeme tarihi</label>
                <input class="input" type="date" id="recurringDate" name="next_due_date" required min="<?= $minDate ?>" max="<?= $maxDate ?>" aria-describedby="recurringDateHelp">
                <p class="field__help" id="recurringDateHelp">Her ay bu tarihin gününde tekrarlanır. 29, 30 veya 31 seçersen kısa aylarda ayın son günü kullanılır. Geçmiş bir tarih seçersen bugüne kadarki ödemeler bir kez kaydedilir (en fazla 12 ay geriye).</p>
                <p class="field__error" data-error-for="next_due_date" hidden></p>
            </div>
            <label class="switch">
                <input type="checkbox" name="active" id="recurringActive" checked>
                <span class="switch__track" aria-hidden="true"><span class="switch__thumb"></span></span>
                <span class="switch__label">Aktif <span class="field__optional">— kapalıyken kayıt oluşturulmaz</span></span>
            </label>
            <p class="field__error" data-error-for="active" hidden></p>
        </div>
        <?php $dialogFooter('Kaydet'); ?>
    </form>
</dialog>

<!-- Onay penceresi (silme vb.) -->
<dialog class="dialog dialog--sm" id="confirmDialog" aria-labelledby="confirmTitle" aria-describedby="confirmText">
    <div class="dialog__form">
        <div class="dialog__body dialog__body--center">
            <span class="confirm-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="26" height="26"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 002 2h6a2 2 0 002-2l1-12M9 7V5a1 1 0 011-1h4a1 1 0 011 1v2" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <h2 class="dialog__title" id="confirmTitle">Silinsin mi?</h2>
            <p class="confirm-text" id="confirmText"></p>
        </div>
        <div class="dialog__footer">
            <button type="button" class="btn btn--ghost" data-close-dialog>Vazgeç</button>
            <button type="button" class="btn btn--danger" id="confirmDeleteBtn">
                <span class="spinner spinner--sm" aria-hidden="true" hidden></span>
                <span class="btn__text">Evet, sil</span>
            </button>
        </div>
    </div>
</dialog>

<div class="toasts" id="toasts" aria-live="polite" aria-atomic="false"></div>

<noscript>
    <div class="noscript">Bu uygulama JavaScript gerektirir. Lütfen tarayıcınızda JavaScript'i etkinleştirin.</div>
</noscript>

<script type="application/json" id="appConfig"><?= $appConfigJson ?></script>
<script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
<script src="<?= e(asset('assets/js/budgets.js')) ?>" defer></script>
<script src="<?= e(asset('assets/js/goals.js')) ?>" defer></script>
<script src="<?= e(asset('assets/js/recurring.js')) ?>" defer></script>
<script src="<?= e(asset('assets/js/reports.js')) ?>" defer></script>
</body>
</html>
