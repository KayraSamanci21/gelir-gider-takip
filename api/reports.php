<?php
/**
 * Raporlar API'si (yalnızca okuma).
 *
 * GET api/reports.php?month=YYYY-MM&months=6|12
 *     -> series (aylık gelir/gider/net), comparison (geçen aya göre kategoriler), year (yıllık özet)
 */

require dirname(__DIR__) . '/app/api.php';

api_handle($config, function (array $user, string $method, array $body, string $action) use ($config) {
    if ($method !== 'GET') {
        return;
    }
    // Tekrarlayan kayıtlar raporlara da yansısın
    try {
        app_recurring_service($config, $user)->processDue();
    } catch (StorageException $e) {
        // Rapor yine de mevcut kayıtlarla hazırlanır
    }
    $month = api_month_param($config);
    $months = isset($_GET['months']) && is_string($_GET['months']) && ctype_digit($_GET['months']) ? (int) $_GET['months'] : 6;
    $report = new ReportService(app_record_store($config, $user));
    json_response(200, ['ok' => true] + $report->build($month, $months));
});
