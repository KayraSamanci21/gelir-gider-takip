<?php
/**
 * Kategoriler API'si (varsayılan + kullanıcının eklediği kategoriler).
 *
 * GET  api/categories.php
 *      -> {"categories":{"income":[{"name","custom","usage"?}], "expense":[...]}}
 *
 * POST api/categories.php
 *      {"action":"add", "type":"income|expense", "name"}
 *      {"action":"delete", "type", "name"}   Yalnızca kullanılmayan özel kategoriler silinebilir
 */

require dirname(__DIR__) . '/app/api.php';

api_handle($config, function (array $user, string $method, array $body, string $action) use ($config) {
    $service = app_category_service($config, $user);

    if ($method === 'GET') {
        json_response(200, ['ok' => true] + $service->listAll());
    }

    switch ($action) {
        case 'add':
            $name = $service->add($body);
            json_response(201, ['ok' => true, 'message' => '"' . $name . '" kategorisi eklendi.'] + $service->listAll());
            break;

        case 'delete':
            $service->delete($body);
            json_response(200, ['ok' => true, 'message' => 'Kategori silindi.'] + $service->listAll());
            break;
    }
});
