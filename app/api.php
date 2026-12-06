<?php
/**
 * Tüm JSON API uç noktaları için ortak iskelet:
 * oturum kontrolü (401), POST isteklerinde aynı kaynak + CSRF kontrolü,
 * gövde okuma ve hataların JSON yanıtına dönüştürülmesi.
 */

// API yanıtları her zaman JSON olmalı; PHP uyarıları çıktıya karışmasın.
ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/bootstrap.php';

/**
 * API isteğini çalıştırır.
 *
 * $handler şu parametreleri alır:
 *   - array  $user   Oturumdaki kullanıcı
 *   - string $method "GET" veya "POST"
 *   - array  $body   POST gövdesi (GET'te boş dizi)
 *   - string $action POST gövdesindeki "action" alanı
 * ve yanıtı json_response() ile göndermelidir.
 *
 * $options:
 *   - max_body (int)      POST gövdesinin en fazla bayt sayısı (varsayılan 16 KB)
 *   - keep_session (bool) Oturum kapatılmasın (ör. çıkış/hesap silme işlemleri için)
 *
 * @param array<string, mixed> $config
 * @param array<string, mixed> $options
 */
function api_handle(array $config, callable $handler, array $options = []): void
{
    set_exception_handler(function (Throwable $e) {
        error_log('[gelir-gider-takip] ' . $e);
        json_error(500, 'Beklenmeyen bir sunucu hatası oluştu. Lütfen tekrar deneyin.');
    });

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    try {
        if ($method !== 'GET' && $method !== 'POST') {
            header('Allow: GET, POST');
            json_error(405, 'Bu istek yöntemi desteklenmiyor.');
        }

        // Yalnızca giriş yapmış kullanıcı kendi verilerine erişebilir.
        $auth = app_auth($config);
        $user = $auth->user();
        if ($user === null) {
            json_response(401, [
                'ok' => false,
                'message' => 'Oturumunuz sona erdi. Lütfen tekrar giriş yapın.',
                'login_url' => app_url('login.php'),
            ]);
        }

        if ($method === 'POST') {
            require_same_origin();
            if (!$auth->checkCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
                json_error(403, 'Güvenlik anahtarı geçersiz. Lütfen sayfayı yenileyip tekrar deneyin.');
            }
        }

        // Oturum verisi artık değişmeyecek; kilidi bırak ki aynı anda gelen istekler beklemesin.
        if (empty($options['keep_session'])) {
            session_write_close();
        }

        $body = $method === 'POST' ? read_json_body((int) ($options['max_body'] ?? 16384)) : [];
        $action = isset($body['action']) && is_string($body['action']) ? $body['action'] : '';

        $handler($user, $method, $body, $action);

        json_error(400, 'Bilinmeyen işlem.');
    } catch (ValidationException $e) {
        json_error(422, $e->getMessage(), $e->getErrors());
    } catch (NotFoundException $e) {
        json_error(404, $e->getMessage());
    } catch (ConflictException $e) {
        json_response(409, ['ok' => false, 'message' => $e->getMessage()] + $e->getPayload());
    } catch (StorageException $e) {
        error_log('[gelir-gider-takip] ' . $e->getMessage());
        json_error(500, $e->getMessage());
    }
}

/**
 * Sorgu dizesinden ayı okur ve doğrular.
 *
 * @param array<string, mixed> $config
 */
function api_month_param(array $config): string
{
    $month = isset($_GET['month']) && is_string($_GET['month']) ? $_GET['month'] : date('Y-m');
    if (!Validate::isValidMonth($month, $config)) {
        json_error(422, 'Geçersiz ay seçimi. Ay YYYY-AA biçiminde olmalıdır.', ['month' => 'Geçersiz ay.']);
    }
    return $month;
}
