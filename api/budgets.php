<?php
/**
 * Kategori bütçe limitleri API'si (yalnızca oturumdaki kullanıcının limitleri).
 *
 * GET  api/budgets.php?month=YYYY-MM
 *      -> Ayın limitleri; her biri için harcanan, kalan, yüzde ve durum (ok | warning | over)
 *
 * POST api/budgets.php
 *      {"action":"create", "month", "category", "limit"}
 *          Aynı ay + kategori için limit varsa HTTP 409 ve "existing" (mevcut limit) döner.
 *      {"action":"update", "id", "month", "category", "limit"}
 *      {"action":"delete", "id"}
 *      {"action":"copy_previous", "month"}   Geçen ayın limitlerini bu aya kopyalar
 *      {"action":"set_total", "month", "limit"}  Ayın tüm giderleri için toplam limit (boş = kaldır)
 *      {"action":"set_auto_carry", "enabled"}   Limitler her yeni aya otomatik taşınsın mı
 */

require dirname(__DIR__) . '/app/api.php';

api_handle($config, function (array $user, string $method, array $body, string $action) use ($config) {
    $service = app_budget_service($config, $user);

    if ($method === 'GET') {
        // Tekrarlayan giderler harcamayı etkilediği için önce vadesi gelenleri işle
        app_recurring_service($config, $user)->processDue();
        json_response(200, ['ok' => true] + $service->listMonth(api_month_param($config)));
    }

    switch ($action) {
        case 'create':
            $budget = $service->create($body);
            json_response(201, ['ok' => true, 'message' => $budget['category'] . ' için limit eklendi.', 'budget' => $budget]);
            break;

        case 'update':
            $budget = $service->update($body['id'] ?? null, $body);
            json_response(200, ['ok' => true, 'message' => $budget['category'] . ' limiti güncellendi.', 'budget' => $budget]);
            break;

        case 'delete':
            $service->delete($body['id'] ?? null);
            json_response(200, ['ok' => true, 'message' => 'Limit silindi.']);
            break;

        case 'copy_previous':
            $month = isset($body['month']) && is_string($body['month']) ? $body['month'] : '';
            $count = $service->copyFromPrevious($month);
            json_response(200, ['ok' => true, 'message' => $count . ' limit geçen aydan kopyalandı.', 'copied' => $count]);
            break;

        case 'set_total':
            $total = $service->setTotal($body);
            json_response(200, [
                'ok' => true,
                'message' => $total ? 'Toplam aylık limit kaydedildi.' : 'Toplam aylık limit kaldırıldı.',
                'total_limit' => $total,
            ]);
            break;

        case 'set_auto_carry':
            $enabled = ($body['enabled'] ?? null) === true;
            $service->setAutoCarry($enabled);
            json_response(200, [
                'ok' => true,
                'message' => $enabled
                    ? 'Limitler bundan sonra her yeni aya otomatik taşınacak.'
                    : 'Otomatik taşıma kapatıldı.',
            ]);
            break;
    }
});
