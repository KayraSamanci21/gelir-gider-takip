<?php
/**
 * Ortak başlangıç dosyası: ayarları yükler, sınıfları dahil eder ve servisleri hazırlar.
 */

define('APP_ROOT', dirname(__DIR__));

$config = require __DIR__ . '/config.php';

date_default_timezone_set($config['timezone']);
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}

require_once __DIR__ . '/exceptions.php';
require_once __DIR__ . '/Validate.php';
require_once __DIR__ . '/JsonFile.php';
require_once __DIR__ . '/JsonRecordStore.php';
require_once __DIR__ . '/RecordService.php';
require_once __DIR__ . '/BudgetService.php';
require_once __DIR__ . '/GoalService.php';
require_once __DIR__ . '/RecurringService.php';
require_once __DIR__ . '/CategoryService.php';
require_once __DIR__ . '/ReportService.php';
require_once __DIR__ . '/BackupService.php';
require_once __DIR__ . '/UserRepository.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/http.php';

/**
 * Uygulamanın web kök yolu (ör. "/gelir-gider-takip"; htdocs kökündeyse "").
 * Çalışan betiğin uygulama içindeki konumundan hesaplanır; klasör adı değişse de doğru çalışır.
 */
function app_base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));

    // Betik, uygulama kökünün kaç klasör altında? (ör. api/records.php -> 1)
    $depth = 0;
    $file = isset($_SERVER['SCRIPT_FILENAME']) ? realpath((string) $_SERVER['SCRIPT_FILENAME']) : false;
    $root = realpath(APP_ROOT);
    if ($file !== false && $root !== false) {
        $file = str_replace('\\', '/', $file);
        $root = rtrim(str_replace('\\', '/', $root), '/');
        if (stripos($file, $root . '/') === 0) {
            $depth = substr_count(substr($file, strlen($root) + 1), '/');
        }
    }

    $dir = dirname($script);
    for ($i = 0; $i < $depth; $i++) {
        $dir = dirname($dir);
    }
    $base = rtrim(str_replace('\\', '/', $dir), '/');
    return $base;
}

/** Uygulama içi bir yolun tam URL yolunu döndürür (ör. "login.php" -> "/gelir-gider-takip/login.php"). */
function app_url(string $path = ''): string
{
    return app_base_path() . '/' . ltrim($path, '/');
}

/** HTML çıktısı için güvenli kaçış */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Önbellek sorunlarını önlemek için dosya değişim zamanını sürüm olarak ekler */
function asset(string $path): string
{
    $file = APP_ROOT . '/' . $path;
    $version = is_file($file) ? (string) filemtime($file) : '1';
    return app_url($path) . '?v=' . $version;
}

/** Uygulama içi bir sayfaya yönlendirir ve betiği sonlandırır. */
function redirect(string $path): void
{
    header('Location: ' . app_url($path), true, 303);
    exit;
}

/** Oturum başlatılmış kimlik doğrulama servisi */
function app_auth(array $config): Auth
{
    static $auth = null;
    if ($auth === null) {
        $auth = new Auth($config, new UserRepository($config));
        $auth->startSession(app_base_path() . '/');
    }
    return $auth;
}

/**
 * Giriş yapan kullanıcının kayıt servisi. Kayıt dosyası yalnızca oturumdaki
 * kullanıcı kimliğinden belirlenir; istemciden gelen veriyle seçilemez.
 *
 * @param array<string, mixed> $user
 */
function app_record_service(array $config, array $user): RecordService
{
    return new RecordService(app_record_store($config, $user), app_user_config($config, $user));
}

/**
 * Kullanıcının kendi eklediği kategorilerle birleştirilmiş ayarlar.
 * Kayıt, bütçe ve tekrarlayan gider doğrulaması bu ayarlarla yapılır.
 *
 * @param array<string, mixed> $user
 * @return array<string, mixed>
 */
function app_user_config(array $config, array $user): array
{
    static $cache = [];
    $key = $user['id'] . '|' . md5(serialize($config['categories']));
    if (!isset($cache[$key])) {
        $cache[$key] = CategoryService::merge($config, app_category_service($config, $user)->custom());
    }
    return $cache[$key];
}

/** Kullanıcının özel kategori dosyası */
function app_category_file(array $config, array $user): JsonFile
{
    return new JsonFile(app_user_file($config, 'categories_dir', $user), 'storage/categories/' . $user['id'] . '.json');
}

/**
 * @param array<string, mixed> $user
 */
function app_category_service(array $config, array $user): CategoryService
{
    $usage = function (string $type, string $name) use ($config, $user): array {
        $records = 0;
        foreach (app_record_store($config, $user)->all() as $r) {
            if ($r['type'] === $type && $r['category'] === $name) {
                $records++;
            }
        }
        $budgets = 0;
        if ($type === 'expense') {
            $raw = (new JsonFile(app_user_file($config, 'budgets_dir', $user), 'storage/budgets'))->read(['budgets' => []]);
            foreach ((array) ($raw['budgets'] ?? []) as $b) {
                if (is_array($b) && ($b['category'] ?? null) === $name) {
                    $budgets++;
                }
            }
        }
        $recurring = 0;
        $raw = (new JsonFile(app_user_file($config, 'recurring_dir', $user), 'storage/recurring'))->read(['items' => []]);
        foreach ((array) ($raw['items'] ?? []) as $it) {
            if (is_array($it) && ($it['category'] ?? null) === $name && (($it['type'] ?? 'expense') === $type)) {
                $recurring++;
            }
        }
        return ['records' => $records, 'budgets' => $budgets, 'recurring' => $recurring];
    };
    return new CategoryService(app_category_file($config, $user), $config, $usage);
}

/**
 * Kullanıcıya ait bir veri dosyasının yolu, ör. storage/budgets/<kimlik>.json
 *
 * @param array<string, mixed> $user
 */
function app_user_file(array $config, string $dirKey, array $user): string
{
    return $config[$dirKey] . DIRECTORY_SEPARATOR . $user['id'] . '.json';
}

/**
 * @param array<string, mixed> $user
 */
function app_record_store(array $config, array $user): JsonRecordStore
{
    return new JsonRecordStore(app_user_file($config, 'records_dir', $user));
}

/**
 * @param array<string, mixed> $user
 */
function app_budget_service(array $config, array $user): BudgetService
{
    $file = new JsonFile(app_user_file($config, 'budgets_dir', $user), 'storage/budgets/' . $user['id'] . '.json');
    return new BudgetService($file, app_record_store($config, $user), app_user_config($config, $user));
}

/**
 * @param array<string, mixed> $user
 */
function app_goal_service(array $config, array $user): GoalService
{
    $file = new JsonFile(app_user_file($config, 'goals_dir', $user), 'storage/goals/' . $user['id'] . '.json');
    return new GoalService($file, app_user_config($config, $user));
}

/**
 * @param array<string, mixed> $user
 */
function app_recurring_service(array $config, array $user): RecurringService
{
    $file = new JsonFile(app_user_file($config, 'recurring_dir', $user), 'storage/recurring/' . $user['id'] . '.json');
    return new RecurringService($file, app_record_store($config, $user), app_user_config($config, $user));
}

function app_login_throttle(array $config): LoginThrottle
{
    return new LoginThrottle(
        $config['login_attempts_file'],
        (int) $config['login_max_attempts'],
        (int) $config['login_lock_seconds']
    );
}

/**
 * Kullanıcı girişi eklenmeden önce tutulan storage/records.json dosyası varsa,
 * oluşturulan ilk hesabın kayıt dosyası olarak taşınır (veri kaybı olmasın diye).
 *
 * @param array<string, mixed> $user
 */
function app_migrate_legacy_records(array $config, array $user): bool
{
    $legacy = $config['legacy_records_file'];
    if (!is_file($legacy)) {
        return false;
    }
    $dir = $config['records_dir'];
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return false;
    }
    $target = $dir . DIRECTORY_SEPARATOR . $user['id'] . '.json';
    if (is_file($target)) {
        return false;
    }
    if (!@rename($legacy, $target)) {
        return false;
    }
    @unlink($legacy . '.lock');
    return true;
}
