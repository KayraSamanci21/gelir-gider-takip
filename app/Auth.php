<?php
/**
 * Oturum yönetimi, CSRF koruması, bildirim (flash) mesajları ve
 * hatalı giriş denemelerinin sınırlandırılması.
 */

require_once __DIR__ . '/JsonFile.php';
require_once __DIR__ . '/UserRepository.php';

class Auth
{
    /** @var array<string, mixed> */
    private $config;

    /** @var UserRepository */
    private $users;

    /** @var array<string, mixed>|null|false false = henüz yüklenmedi */
    private $currentUser = false;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config, UserRepository $users)
    {
        $this->config = $config;
        $this->users = $users;
    }

    public function users(): UserRepository
    {
        return $this->users;
    }

    /**
     * Oturumu güvenli ayarlarla başlatır.
     * Çerez yalnızca uygulama klasörü için geçerlidir; HttpOnly ve SameSite=Lax'tir.
     */
    public function startSession(string $cookiePath): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $secure = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
        $lifetime = (int) $this->config['session_idle_timeout'];

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', (string) max($lifetime, 1440));

        // Oturum dosyalarını uygulamanın kendi korumalı klasöründe tut
        // (XAMPP'nin ortak tmp klasöründeki başka uygulamaların temizliğinden etkilenmesin).
        $dir = $this->config['sessions_dir'];
        if ((is_dir($dir) || @mkdir($dir, 0775, true)) && is_writable($dir)) {
            session_save_path($dir);
        }

        session_name('GGTSESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $cookiePath === '' ? '/' : $cookiePath,
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        if (!@session_start()) {
            throw new RuntimeException('Oturum başlatılamadı.');
        }

        // Uzun süre işlem yapılmazsa oturumu sonlandır
        $now = time();
        if (isset($_SESSION['last_activity']) && ($now - (int) $_SESSION['last_activity']) > $lifetime) {
            $this->clearSession();
            $this->flash('info', 'Uzun süre işlem yapılmadığı için oturumunuz kapatıldı. Lütfen tekrar giriş yapın.');
        }
        $_SESSION['last_activity'] = $now;
    }

    /**
     * Oturumdaki kullanıcı (hesap silinmişse null).
     *
     * @return array<string, mixed>|null
     */
    public function user(): ?array
    {
        if ($this->currentUser !== false) {
            return $this->currentUser;
        }
        $this->currentUser = null;

        $id = $_SESSION['user_id'] ?? null;
        if (is_string($id) && preg_match('/^[a-f0-9]{16}$/', $id) === 1) {
            $user = $this->users->findById($id);
            if ($user !== null) {
                $this->currentUser = $user;
            } else {
                unset($_SESSION['user_id']);
            }
        }
        return $this->currentUser;
    }

    /**
     * @param array<string, mixed> $user
     */
    public function login(array $user): void
    {
        // Oturum sabitleme saldırılarına karşı yeni oturum kimliği
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['login_at'] = time();
        $_SESSION['last_activity'] = time();
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $this->currentUser = $user;
    }

    public function logout(): void
    {
        $this->clearSession();
        $this->currentUser = null;
    }

    // ------------------------------------------------------------------
    // CSRF
    // ------------------------------------------------------------------

    public function csrfToken(): string
    {
        if (!isset($_SESSION['csrf']) || !is_string($_SESSION['csrf']) || strlen($_SESSION['csrf']) !== 64) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    /**
     * @param mixed $token
     */
    public function checkCsrf($token): bool
    {
        return is_string($token)
            && isset($_SESSION['csrf'])
            && is_string($_SESSION['csrf'])
            && hash_equals($_SESSION['csrf'], $token);
    }

    // ------------------------------------------------------------------
    // Bildirim mesajları (bir sonraki sayfada bir kez gösterilir)
    // ------------------------------------------------------------------

    public function flash(string $type, string $message): void
    {
        $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
    }

    /**
     * @return array<int, array{type:string, message:string}>
     */
    public function takeFlashes(): array
    {
        $items = isset($_SESSION['flash']) && is_array($_SESSION['flash']) ? $_SESSION['flash'] : [];
        unset($_SESSION['flash']);
        return $items;
    }

    // ------------------------------------------------------------------

    private function clearSession(): void
    {
        $flash = $_SESSION['flash'] ?? null;
        $_SESSION = [];
        session_regenerate_id(true);
        if ($flash !== null) {
            $_SESSION['flash'] = $flash;
        }
    }
}

/**
 * Art arda hatalı giriş denemelerini sınırlar (kaba kuvvet saldırılarına karşı).
 * Denemeler kullanıcı adı + IP adresine göre storage/login_attempts.json içinde tutulur.
 */
class LoginThrottle
{
    /** @var JsonFile */
    private $file;

    /** @var int */
    private $maxAttempts;

    /** @var int */
    private $lockSeconds;

    public function __construct(string $path, int $maxAttempts, int $lockSeconds)
    {
        $this->file = new JsonFile($path, 'storage/login_attempts.json');
        $this->maxAttempts = $maxAttempts;
        $this->lockSeconds = $lockSeconds;
    }

    public static function key(string $username, string $ip): string
    {
        return hash('sha256', strtolower(trim($username)) . '|' . $ip);
    }

    /**
     * Kilit devam ediyorsa kalan saniye, yoksa 0.
     */
    public function secondsLocked(string $key): int
    {
        $data = $this->file->read(['attempts' => []]);
        $entry = $data['attempts'][$key] ?? null;
        if (!is_array($entry) || empty($entry['locked_until'])) {
            return 0;
        }
        return max(0, (int) $entry['locked_until'] - time());
    }

    /**
     * Hatalı denemeyi kaydeder; kilitlenme olduysa kilit süresini (saniye) döndürür.
     */
    public function registerFailure(string $key): int
    {
        $max = $this->maxAttempts;
        $lock = $this->lockSeconds;
        return (int) $this->file->update(function (array &$data) use ($key, $max, $lock) {
            $now = time();
            $attempts = isset($data['attempts']) && is_array($data['attempts']) ? $data['attempts'] : [];

            // Süresi dolmuş kayıtları temizle
            foreach ($attempts as $k => $e) {
                if (!is_array($e) || ((int) ($e['first_at'] ?? 0) + $lock < $now && (int) ($e['locked_until'] ?? 0) < $now)) {
                    unset($attempts[$k]);
                }
            }

            $entry = $attempts[$key] ?? ['count' => 0, 'first_at' => $now, 'locked_until' => 0];
            $entry['count'] = (int) $entry['count'] + 1;
            $lockedFor = 0;
            if ($entry['count'] >= $max) {
                $entry['locked_until'] = $now + $lock;
                $entry['count'] = 0;
                $entry['first_at'] = $now;
                $lockedFor = $lock;
            }
            $attempts[$key] = $entry;
            $data = ['version' => 1, 'attempts' => $attempts];
            return $lockedFor;
        }, ['version' => 1, 'attempts' => []]);
    }

    public function clear(string $key): void
    {
        if (!$this->file->exists()) {
            return;
        }
        $this->file->update(function (array &$data) use ($key) {
            if (isset($data['attempts'][$key])) {
                unset($data['attempts'][$key]);
            }
        }, ['version' => 1, 'attempts' => []]);
    }
}
