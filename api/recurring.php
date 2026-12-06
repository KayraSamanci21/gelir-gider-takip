<?php
/**
 * Tekrarlayan gider ve gelirler API'si (yalnızca oturumdaki kullanıcının tanımları).
 *
 * GET  api/recurring.php
 *      -> Önce ödeme günü gelenleri kayda ekler, sonra tanımları döndürür.
 *
 * POST api/recurring.php
 *      {"action":"create", "type":"expense|income", "name", "amount", "category", "next_due_date", "active"}
 *      {"action":"update", "id", "type", "name", "amount", "category", "next_due_date", "active"}
 *      {"action":"set_active", "id", "active"}     Duraklat / devam ettir
 *      {"action":"delete", "id"}                    Tanımı siler; oluşturulmuş kayıtlar kalır
 *
 * Ekleme/düzenleme sonrasında ödeme günü gelmiş ödemeler hemen kayda eklenir
 * ve sayısı "generated" alanında döner.
 */

require dirname(__DIR__) . '/app/api.php';

api_handle($config, function (array $user, string $method, array $body, string $action) use ($config) {
    $service = app_recurring_service($config, $user);

    if ($method === 'GET') {
        $generated = $service->processDue();
        json_response(200, ['ok' => true, 'generated' => $generated] + $service->listAll());
    }

    switch ($action) {
        case 'create':
            $item = $service->create($body);
            $generated = $service->processDue();
            json_response(201, [
                'ok' => true,
                'message' => '"' . $item['name'] . '" tekrarlayan ' . ($item['type'] === 'income' ? 'gelir' : 'gider') . ' olarak eklendi.',
                'generated' => $generated,
            ]);
            break;

        case 'update':
            $item = $service->update($body['id'] ?? null, $body);
            $generated = $service->processDue();
            json_response(200, ['ok' => true, 'message' => '"' . $item['name'] . '" güncellendi.', 'generated' => $generated]);
            break;

        case 'set_active':
            $active = ($body['active'] ?? null) === true;
            $item = $service->setActive($body['id'] ?? null, $active);
            $generated = $service->processDue();
            json_response(200, [
                'ok' => true,
                'message' => '"' . $item['name'] . '" ' . ($active ? 'yeniden etkinleştirildi.' : 'duraklatıldı.'),
                'generated' => $generated,
            ]);
            break;

        case 'delete':
            $service->delete($body['id'] ?? null);
            json_response(200, ['ok' => true, 'message' => 'Tekrarlayan tanım silindi. Daha önce oluşturulan kayıtlar korundu.']);
            break;
    }
});
