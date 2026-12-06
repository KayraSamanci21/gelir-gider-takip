<?php
/**
 * Dışa aktarma (dosya indirme).
 *
 * GET api/export.php?format=csv[&from=YYYY-AA-GG&to=YYYY-AA-GG]  Kayıtlar, Excel'de açılabilen CSV
 * GET api/export.php?format=json                                  Tüm verilerin yedeği (geri yüklenebilir)
 *
 * Yalnızca giriş yapmış kullanıcı kendi verilerini indirebilir.
 */

ini_set('display_errors', '0');
require_once dirname(__DIR__) . '/app/bootstrap.php';

$auth = app_auth($config);
$user = $auth->user();
if ($user === null) {
    redirect('login.php');
}
session_write_close();

/** Hata durumunda sade bir sayfa göster (indirme bağlantısı yeni sekmede açılmış olabilir) */
function export_fail(int $status, string $message): void
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="tr"><meta charset="utf-8"><title>Dışa aktarma</title>'
        . '<p style="font-family:sans-serif;padding:24px">' . e($message) . '</p>'
        . '<p style="font-family:sans-serif;padding:0 24px"><a href="' . e(app_url('account.php')) . '">Hesap sayfasına dön</a></p></html>';
    exit;
}

$format = isset($_GET['format']) && is_string($_GET['format']) ? $_GET['format'] : 'csv';
$service = new BackupService($config, $user);
$stamp = date('Y-m-d');

try {
    if ($format === 'json') {
        $json = json_encode($service->export(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) {
            export_fail(500, 'Yedek oluşturulamadı.');
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="gelir-gider-yedek-' . $stamp . '.json"');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo $json;
        exit;
    }

    if ($format !== 'csv') {
        export_fail(400, 'Bilinmeyen dışa aktarma biçimi.');
    }

    $errors = [];
    $range = [];
    foreach (['from', 'to'] as $key) {
        $raw = isset($_GET[$key]) && is_string($_GET[$key]) ? trim($_GET[$key]) : '';
        $range[$key] = $raw === '' ? null : Validate::date($raw, $key, $errors, $config);
    }
    if ($errors) {
        export_fail(422, 'Tarih aralığı geçersiz: ' . implode(' ', $errors));
    }
    if ($range['from'] !== null && $range['to'] !== null && $range['from'] > $range['to']) {
        export_fail(422, 'Bitiş tarihi başlangıç tarihinden önce olamaz.');
    }

    $csv = $service->recordsCsv($range['from'], $range['to']);
    $suffix = ($range['from'] ?? 'baslangic') . '_' . ($range['to'] ?? $stamp);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="gelir-gider-kayitlar-' . $suffix . '.csv"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo $csv;
} catch (StorageException $e) {
    export_fail(500, $e->getMessage());
}
