<?php
/**
 * Hesap ve veri yönetimi API'si (Hesap sayfası).
 *
 * GET  api/account.php
 *      -> Hesap bilgisi ve veri özeti (kayıt, limit, hedef, tekrarlayan, özel kategori sayıları)
 *
 * POST api/account.php
 *      {"action":"change_password", "current_password", "password", "password_confirm"}
 *      {"action":"restore", "backup": {...}}       Yedekten geri yükler (mevcut veriler önce otomatik yedeklenir)
 *      {"action":"delete_account", "password"}    Hesabı ve tüm verilerini siler, oturumu kapatır
 *
 * Şifre gerektiren işlemlerde art arda hatalı denemeler girişteki gibi geçici olarak kilitlenir.
 */

require dirname(__DIR__) . '/app/api.php';

api_handle($config, function (array $user, string $method, array $body, string $action) use ($config) {
    $auth = app_auth($config);

    if ($method === 'GET') {
        session_write_close();
        $export = (new BackupService($config, $user))->export();
        $d = $export['data'];
        json_response(200, [
            'ok' => true,
            'user' => [
                'name' => $user['name'],
                'username' => $user['username'],
                'created_at' => $user['created_at'] ?? null,
                'last_login_at' => $user['last_login_at'] ?? null,
            ],
            'counts' => [
                'records' => count((array) ($d['records']['records'] ?? [])),
                'budgets' => count((array) ($d['budgets']['budgets'] ?? [])),
                'goals' => count((array) ($d['goals']['goals'] ?? [])),
                'recurring' => count((array) ($d['recurring']['items'] ?? [])),
                'categories' => count((array) ($d['categories']['income'] ?? [])) + count((array) ($d['categories']['expense'] ?? [])),
            ],
        ]);
    }

    $throttle = app_login_throttle($config);
    $key = LoginThrottle::key('account:' . $user['username'], (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    $guard = function () use ($throttle, $key) {
        $locked = $throttle->secondsLocked($key);
        if ($locked > 0) {
            json_error(429, 'Çok fazla hatalı şifre denemesi. Lütfen ' . (int) ceil($locked / 60) . ' dakika sonra tekrar deneyin.');
        }
    };

    switch ($action) {
        case 'change_password':
            $guard();
            try {
                $auth->users()->changePassword($user['id'], $body);
            } catch (ValidationException $e) {
                if (isset($e->getErrors()['current_password'])) {
                    $throttle->registerFailure($key);
                }
                throw $e;
            }
            $throttle->clear($key);
            // Şifre değişince oturum kimliği yenilenir
            session_regenerate_id(true);
            session_write_close();
            json_response(200, ['ok' => true, 'message' => 'Şifren değiştirildi.']);
            break;

        case 'restore':
            session_write_close();
            $counts = (new BackupService($config, $user))->restore($body['backup'] ?? null);
            json_response(200, [
                'ok' => true,
                'message' => 'Yedek geri yüklendi: ' . $counts['records'] . ' kayıt, ' . $counts['budgets'] . ' limit, '
                    . $counts['goals'] . ' hedef, ' . $counts['recurring'] . ' tekrarlayan tanım.',
                'counts' => $counts,
            ]);
            break;

        case 'delete_account':
            $guard();
            $password = isset($body['password']) && is_string($body['password']) ? $body['password'] : '';
            try {
                $auth->users()->delete($user['id'], $password);
            } catch (ValidationException $e) {
                $throttle->registerFailure($key);
                throw $e;
            }
            $throttle->clear($key);
            (new BackupService($config, $user))->deleteAll();
            $auth->logout();
            $auth->flash('success', 'Hesabın ve tüm verilerin silindi.');
            session_write_close();
            json_response(200, ['ok' => true, 'message' => 'Hesabın silindi.', 'login_url' => app_url('login.php')]);
            break;
    }
}, ['max_body' => 10 * 1024 * 1024, 'keep_session' => true]);
