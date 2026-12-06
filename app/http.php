<?php
/**
 * API için küçük HTTP yardımcıları.
 */

/**
 * JSON yanıtı gönderir ve betiği sonlandırır.
 *
 * @param array<string, mixed> $data
 */
function json_response(int $status, array $data): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        http_response_code(500);
        $json = '{"ok":false,"message":"Yanıt oluşturulamadı."}';
    }
    echo $json;
    exit;
}

/**
 * @param array<string, string> $errors
 */
function json_error(int $status, string $message, array $errors = []): void
{
    $payload = ['ok' => false, 'message' => $message];
    if ($errors) {
        $payload['errors'] = $errors;
    }
    json_response($status, $payload);
}

/**
 * İstek gövdesindeki JSON'u okur.
 *
 * @return array<string, mixed>
 */
function read_json_body(int $maxBytes = 16384): array
{
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (strpos($contentType, 'application/json') !== 0) {
        json_error(415, 'İstek JSON biçiminde gönderilmelidir.');
    }

    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($raw === false || $raw === '') {
        json_error(400, 'İstek gövdesi boş.');
    }
    if (strlen($raw) > $maxBytes) {
        json_error(413, 'İstek çok büyük.');
    }

    $data = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
        json_error(400, 'İstek gövdesi geçerli bir JSON değil.');
    }
    return $data;
}

/**
 * Basit siteler arası istek (CSRF) koruması: tarayıcı Origin başlığı gönderiyorsa
 * isteğin aynı sunucudan geldiğini doğrular; ayrıca özel bir başlık bekler.
 */
function require_same_origin(): void
{
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') {
        json_error(403, 'Bu işlem yalnızca uygulama arayüzünden yapılabilir.');
    }

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && $origin !== 'null') {
        $originHost = parse_url($origin, PHP_URL_HOST);
        $originPort = parse_url($origin, PHP_URL_PORT);
        $hostHeader = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $originFull = $originHost . ($originPort ? ':' . $originPort : '');
        if (strcasecmp($originFull, $hostHeader) !== 0 && strcasecmp((string) $originHost, $hostHeader) !== 0) {
            json_error(403, 'Farklı bir kaynaktan gelen istek reddedildi.');
        }
    }
}
