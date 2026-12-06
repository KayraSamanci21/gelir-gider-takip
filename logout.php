<?php
/**
 * Çıkış. Yalnızca CSRF anahtarı taşıyan POST isteğiyle çalışır
 * (başka bir sitedeki bağlantı kullanıcıyı istemeden çıkış yaptıramaz).
 */

require __DIR__ . '/app/bootstrap.php';

$auth = app_auth($config);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !$auth->checkCsrf($_POST['csrf'] ?? null)) {
    redirect($auth->user() !== null ? 'index.php' : 'login.php');
}

$auth->logout();
$auth->flash('info', 'Çıkış yaptınız. Görüşmek üzere!');
redirect('login.php');
