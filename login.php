<?php
/**
 * Giriş sayfası. Henüz hiç hesap yoksa kullanıcı hesap oluşturma sayfasına yönlendirilir.
 */

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/views.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

$auth = app_auth($config);
if ($auth->user() !== null) {
    redirect('index.php');
}

$users = $auth->users();
$errors = [];
$formError = null;
$username = '';

try {
    $userCount = $users->count();
} catch (StorageException $e) {
    $userCount = null;
    $formError = $e->getMessage();
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

    if (!$auth->checkCsrf($_POST['csrf'] ?? null)) {
        $formError = 'Form süresi doldu veya geçersiz. Lütfen tekrar deneyin.';
    } else {
        if ($username === '') {
            $errors['username'] = 'Lütfen kullanıcı adınızı girin.';
        }
        if ($password === '') {
            $errors['password'] = 'Lütfen şifrenizi girin.';
        }

        if (!$errors && $formError === null) {
            $throttle = app_login_throttle($config);
            $key = LoginThrottle::key($username, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
            try {
                $locked = $throttle->secondsLocked($key);
                if ($locked > 0) {
                    $formError = 'Çok fazla hatalı deneme yapıldı. Lütfen yaklaşık ' . (int) ceil($locked / 60) . ' dakika sonra tekrar deneyin.';
                } else {
                    $user = $users->verifyCredentials($username, $password);
                    if ($user !== null) {
                        $throttle->clear($key);
                        $auth->login($user);
                        $auth->flash('success', 'Hoş geldin, ' . $user['name'] . '!');
                        redirect('index.php');
                    }
                    $lockedFor = $throttle->registerFailure($key);
                    $formError = $lockedFor > 0
                        ? 'Çok fazla hatalı deneme yapıldı. Güvenliğiniz için giriş ' . (int) ceil($lockedFor / 60) . ' dakika boyunca kilitlendi.'
                        : 'Kullanıcı adı veya şifre hatalı.';
                }
            } catch (StorageException $e) {
                $formError = $e->getMessage();
            }
        }
    }
} elseif ($userCount === 0) {
    // İlk kullanım: henüz hiç hesap yok
    redirect('register.php');
}

$flashes = $auth->takeFlashes();
$csrf = $auth->csrfToken();

view_auth_start('Giriş yap', 'Giriş yap', 'Bütçeni takip etmeye devam etmek için hesabına giriş yap.', $flashes);
?>
            <?php if ($formError !== null): ?>
                <div class="alert alert--error alert--compact" role="alert"><?= e($formError) ?></div>
            <?php elseif ($errors): ?>
                <div class="alert alert--error alert--compact" role="alert">Lütfen formdaki hataları düzeltin.</div>
            <?php endif; ?>

            <form method="post" action="<?= e(app_url('login.php')) ?>" class="auth__form" novalidate data-auth-form>
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">

                <div class="field">
                    <label class="field__label" for="username">Kullanıcı adı</label>
                    <input class="input" type="text" id="username" name="username" value="<?= e($username) ?>"
                           autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="64" required
                           <?= $username === '' ? 'autofocus' : '' ?><?= view_field_attrs($errors, 'username') ?>>
                    <?= view_field_error($errors, 'username') ?>
                </div>

                <div class="field">
                    <label class="field__label" for="password">Şifre</label>
                    <div class="input-group">
                        <input class="input input--with-action" type="password" id="password" name="password"
                               autocomplete="current-password" maxlength="200" required
                               <?= $username !== '' ? 'autofocus' : '' ?><?= view_field_attrs($errors, 'password') ?>>
                        <?= view_password_toggle('password') ?>
                    </div>
                    <?= view_field_error($errors, 'password') ?>
                </div>

                <button type="submit" class="btn btn--primary btn--block">
                    <span class="spinner spinner--sm" aria-hidden="true" hidden></span>
                    <span class="btn__text">Giriş yap</span>
                </button>
            </form>

            <p class="auth__switch">Hesabın yok mu? <a href="<?= e(app_url('register.php')) ?>">Hesap oluştur</a></p>
<?php
view_auth_end();
