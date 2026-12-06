<?php
/**
 * Hesap oluşturma sayfası. Yeni hesap açıldıktan sonra kullanıcı otomatik olarak giriş yapar.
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
$values = ['name' => '', 'username' => ''];

try {
    $isFirstAccount = $users->count() === 0;
} catch (StorageException $e) {
    $isFirstAccount = false;
    $formError = $e->getMessage();
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    foreach (array_keys($values) as $k) {
        $values[$k] = isset($_POST[$k]) && is_string($_POST[$k]) ? trim($_POST[$k]) : '';
    }

    if (!$auth->checkCsrf($_POST['csrf'] ?? null)) {
        $formError = 'Form süresi doldu veya geçersiz. Lütfen tekrar deneyin.';
    } elseif ($formError === null) {
        try {
            $result = $users->register($_POST);
            $user = $result['user'];
            $migrated = $result['first'] && app_migrate_legacy_records($config, $user);

            $auth->login($user);
            $message = 'Hesabın oluşturuldu. Hoş geldin, ' . $user['name'] . '!';
            if ($migrated) {
                $message .= ' Daha önce eklenen kayıtlar hesabına aktarıldı.';
            }
            $auth->flash('success', $message);
            redirect('index.php');
        } catch (ValidationException $e) {
            $errors = $e->getErrors();
        } catch (StorageException $e) {
            $formError = $e->getMessage();
        }
    }
}

$flashes = $auth->takeFlashes();
$csrf = $auth->csrfToken();
$minLen = (int) $config['password_min_length'];

view_auth_start(
    'Hesap oluştur',
    $isFirstAccount ? 'Hoş geldin! İlk hesabını oluştur' : 'Hesap oluştur',
    $isFirstAccount
        ? 'Gelir ve giderlerini takip etmeye başlamak için önce bir hesap oluştur. Kayıtların yalnızca bu hesaba ait olacak.'
        : 'Kendi bütçe panelini oluştur. Kayıtların yalnızca senin hesabında görünür.',
    $flashes
);
?>
            <?php if ($formError !== null): ?>
                <div class="alert alert--error alert--compact" role="alert"><?= e($formError) ?></div>
            <?php elseif ($errors): ?>
                <div class="alert alert--error alert--compact" role="alert">Lütfen formdaki hataları düzeltin.</div>
            <?php endif; ?>

            <form method="post" action="<?= e(app_url('register.php')) ?>" class="auth__form" novalidate data-auth-form>
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">

                <div class="field">
                    <label class="field__label" for="name">Adın</label>
                    <input class="input" type="text" id="name" name="name" value="<?= e($values['name']) ?>"
                           autocomplete="name" maxlength="50" required autofocus
                           placeholder="Örn. Ayşe Yılmaz"<?= view_field_attrs($errors, 'name') ?>>
                    <?= view_field_error($errors, 'name') ?>
                </div>

                <div class="field">
                    <label class="field__label" for="username">Kullanıcı adı</label>
                    <input class="input" type="text" id="username" name="username" value="<?= e($values['username']) ?>"
                           autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="32" required
                           pattern="[A-Za-z0-9._\-]{3,32}" placeholder="Örn. ayse.yilmaz"<?= view_field_attrs($errors, 'username', 'usernameHelp') ?>>
                    <p class="field__help" id="usernameHelp">3-32 karakter; İngilizce harf, rakam, nokta, alt çizgi veya tire. Girişte bunu kullanacaksın.</p>
                    <?= view_field_error($errors, 'username') ?>
                </div>

                <div class="field">
                    <label class="field__label" for="password">Şifre</label>
                    <div class="input-group">
                        <input class="input input--with-action" type="password" id="password" name="password"
                               autocomplete="new-password" maxlength="72" required minlength="<?= $minLen ?>"<?= view_field_attrs($errors, 'password', 'passwordHelp') ?>>
                        <?= view_password_toggle('password') ?>
                    </div>
                    <p class="field__help" id="passwordHelp">En az <?= $minLen ?> karakter; en az bir harf ve bir rakam içermeli.</p>
                    <?= view_field_error($errors, 'password') ?>
                </div>

                <div class="field">
                    <label class="field__label" for="password_confirm">Şifre (tekrar)</label>
                    <div class="input-group">
                        <input class="input input--with-action" type="password" id="password_confirm" name="password_confirm"
                               autocomplete="new-password" maxlength="72" required<?= view_field_attrs($errors, 'password_confirm') ?>>
                        <?= view_password_toggle('password_confirm') ?>
                    </div>
                    <?= view_field_error($errors, 'password_confirm') ?>
                </div>

                <button type="submit" class="btn btn--primary btn--block">
                    <span class="spinner spinner--sm" aria-hidden="true" hidden></span>
                    <span class="btn__text">Hesabımı oluştur</span>
                </button>
            </form>

            <?php if (!$isFirstAccount): ?>
                <p class="auth__switch">Zaten hesabın var mı? <a href="<?= e(app_url('login.php')) ?>">Giriş yap</a></p>
            <?php endif; ?>
<?php
view_auth_end();
