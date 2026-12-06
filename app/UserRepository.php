<?php
/**
 * Kullanıcı hesapları: storage/users.json
 *
 * Dosya biçimi: {"version":1, "users":[{"id","username","name","password_hash","created_at"}]}
 * Şifreler yalnızca password_hash() ile üretilmiş özet olarak saklanır; düz metin şifre tutulmaz.
 */

require_once __DIR__ . '/JsonFile.php';

class UserRepository
{
    /** @var JsonFile */
    private $file;

    /** @var array<string, mixed> */
    private $config;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config)
    {
        $this->config = $config;
        $this->file = new JsonFile($config['users_file'], 'storage/users.json');
    }

    public function count(): int
    {
        return count($this->users());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(string $id): ?array
    {
        foreach ($this->users() as $user) {
            if ($user['id'] === $id) {
                return $user;
            }
        }
        return null;
    }

    /**
     * Kullanıcı adına göre arar (büyük/küçük harf duyarsız).
     *
     * @return array<string, mixed>|null
     */
    public function findByUsername(string $username): ?array
    {
        $key = self::normalizeUsername($username);
        foreach ($this->users() as $user) {
            if (self::normalizeUsername($user['username']) === $key) {
                return $user;
            }
        }
        return null;
    }

    /**
     * Kayıt formunu doğrular ve yeni hesabı oluşturur.
     * Kullanıcı adı benzersizliği dosya kilidi altında kontrol edilir.
     *
     * @param array<string, mixed> $input name, username, password, password_confirm
     * @return array{user: array<string, mixed>, first: bool} Oluşturulan kullanıcı ve ilk hesap olup olmadığı
     * @throws ValidationException
     */
    public function register(array $input): array
    {
        $errors = [];

        $name = self::stringInput($input, 'name');
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        $nameLen = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
        if ($name === '') {
            $errors['name'] = 'Lütfen adınızı girin.';
        } elseif (preg_match('//u', $name) !== 1 || preg_match('/[\x00-\x1F\x7F<>]/u', $name) === 1) {
            $errors['name'] = 'Ad geçersiz karakterler içeriyor.';
        } elseif ($nameLen < 2 || $nameLen > 50) {
            $errors['name'] = 'Ad 2 ile 50 karakter arasında olmalıdır.';
        }

        $username = trim(self::stringInput($input, 'username'));
        if ($username === '') {
            $errors['username'] = 'Lütfen bir kullanıcı adı belirleyin.';
        } elseif (preg_match('/^[A-Za-z0-9._-]{3,32}$/', $username) !== 1) {
            $errors['username'] = 'Kullanıcı adı 3-32 karakter olmalı; yalnızca İngilizce harf, rakam, nokta (.), alt çizgi (_) ve tire (-) içerebilir.';
        }

        $password = self::stringInput($input, 'password');
        $confirm = self::stringInput($input, 'password_confirm');
        $passwordError = self::validatePassword($password, (int) $this->config['password_min_length']);
        if ($passwordError !== null) {
            $errors['password'] = $passwordError;
        } elseif ($username !== '' && strcasecmp($password, $username) === 0) {
            $errors['password'] = 'Şifre kullanıcı adınızla aynı olamaz.';
        }
        if (!isset($errors['password']) && !hash_equals($password, $confirm)) {
            $errors['password_confirm'] = 'Şifreler birbiriyle eşleşmiyor.';
        }

        if ($errors) {
            throw new ValidationException($errors);
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($hash)) {
            throw new RuntimeException('Şifre işlenemedi.');
        }

        $now = date('c');
        $user = [
            'id' => bin2hex(random_bytes(8)),
            'username' => $username,
            'name' => $name,
            'password_hash' => $hash,
            'created_at' => $now,
            'last_login_at' => null,
        ];

        $first = $this->file->update(function (array &$data) use ($user) {
            $users = self::extractUsers($data);
            $key = self::normalizeUsername($user['username']);
            foreach ($users as $existing) {
                if (self::normalizeUsername($existing['username']) === $key) {
                    throw new ValidationException(
                        ['username' => 'Bu kullanıcı adı zaten alınmış. Başka bir ad deneyin.']
                    );
                }
            }
            $isFirst = count($users) === 0;
            $users[] = $user;
            $data = ['version' => 1, 'users' => $users];
            return $isFirst;
        }, ['version' => 1, 'users' => []]);

        return ['user' => $user, 'first' => (bool) $first];
    }

    /**
     * Kullanıcı adı ve şifreyi doğrular. Başarılıysa kullanıcıyı döndürür.
     * Bilinmeyen kullanıcı adında da şifre doğrulaması yapılır (zamanlama farkı oluşmasın).
     *
     * @return array<string, mixed>|null
     */
    public function verifyCredentials(string $username, string $password): ?array
    {
        $user = $this->findByUsername($username);
        if ($user === null) {
            password_verify($password, '$2y$10$0DFnAt5JHfzw3Aa9tL1JoOGLN6Re5dOKJ1TlsAIINT5Fe5N/tqc.O');
            return null;
        }
        if (!password_verify($password, $user['password_hash'])) {
            return null;
        }

        $id = $user['id'];
        $rehash = password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)
            ? password_hash($password, PASSWORD_DEFAULT)
            : null;

        // Son giriş zamanını (ve gerekirse yenilenmiş şifre özetini) kaydet
        $this->file->update(function (array &$data) use ($id, $rehash) {
            $users = self::extractUsers($data);
            foreach ($users as $i => $u) {
                if ($u['id'] === $id) {
                    $users[$i]['last_login_at'] = date('c');
                    if (is_string($rehash)) {
                        $users[$i]['password_hash'] = $rehash;
                    }
                }
            }
            $data = ['version' => 1, 'users' => $users];
        }, ['version' => 1, 'users' => []]);

        return $user;
    }

    /**
     * Şifreyi değiştirir. Mevcut şifre doğrulanır; yeni şifre kayıttaki kurallara uymalıdır.
     *
     * @param array<string, mixed> $input current_password, password, password_confirm
     * @throws ValidationException
     */
    public function changePassword(string $id, array $input): void
    {
        $user = $this->findById($id);
        if ($user === null) {
            throw new NotFoundException('Hesap bulunamadı.');
        }
        $errors = [];
        $current = self::stringInput($input, 'current_password');
        $password = self::stringInput($input, 'password');
        $confirm = self::stringInput($input, 'password_confirm');

        if ($current === '' || !password_verify($current, $user['password_hash'])) {
            $errors['current_password'] = 'Mevcut şifre yanlış.';
        }
        $passwordError = self::validatePassword($password, (int) $this->config['password_min_length']);
        if ($passwordError !== null) {
            $errors['password'] = $passwordError;
        } elseif (strcasecmp($password, $user['username']) === 0) {
            $errors['password'] = 'Şifre kullanıcı adınızla aynı olamaz.';
        } elseif ($current !== '' && hash_equals($current, $password)) {
            $errors['password'] = 'Yeni şifre mevcut şifreyle aynı olamaz.';
        }
        if (!isset($errors['password']) && !hash_equals($password, $confirm)) {
            $errors['password_confirm'] = 'Şifreler birbiriyle eşleşmiyor.';
        }
        if ($errors) {
            throw new ValidationException($errors);
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($hash)) {
            throw new RuntimeException('Şifre işlenemedi.');
        }
        $this->file->update(function (array &$data) use ($id, $hash) {
            $users = self::extractUsers($data);
            foreach ($users as $i => $u) {
                if ($u['id'] === $id) {
                    $users[$i]['password_hash'] = $hash;
                    $users[$i]['password_changed_at'] = date('c');
                }
            }
            $data = ['version' => 1, 'users' => $users];
        }, ['version' => 1, 'users' => []]);
    }

    /**
     * Şifre doğrulanırsa hesabı kullanıcı listesinden siler.
     *
     * @throws ValidationException
     */
    public function delete(string $id, string $password): void
    {
        $user = $this->findById($id);
        if ($user === null) {
            throw new NotFoundException('Hesap bulunamadı.');
        }
        if ($password === '' || !password_verify($password, $user['password_hash'])) {
            throw new ValidationException(['password' => 'Şifre yanlış.'], 'Şifre yanlış; hesap silinmedi.');
        }
        $this->file->update(function (array &$data) use ($id) {
            $users = array_values(array_filter(self::extractUsers($data), function ($u) use ($id) {
                return $u['id'] !== $id;
            }));
            $data = ['version' => 1, 'users' => $users];
        }, ['version' => 1, 'users' => []]);
    }

    public static function validatePassword(string $password, int $minLength): ?string
    {
        if ($password === '') {
            return 'Lütfen bir şifre belirleyin.';
        }
        $len = function_exists('mb_strlen') ? mb_strlen($password, 'UTF-8') : strlen($password);
        if ($len < $minLength) {
            return "Şifre en az {$minLength} karakter olmalıdır.";
        }
        if (strlen($password) > 72) {
            // bcrypt yalnızca ilk 72 baytı dikkate alır
            return 'Şifre en fazla 72 karakter olabilir.';
        }
        if (preg_match('/[A-Za-zÇĞİÖŞÜçğıöşü]/u', $password) !== 1 || preg_match('/\d/', $password) !== 1) {
            return 'Şifre en az bir harf ve bir rakam içermelidir.';
        }
        return null;
    }

    // ------------------------------------------------------------------

    /**
     * @return array<int, array<string, mixed>>
     */
    private function users(): array
    {
        return self::extractUsers($this->file->read(['version' => 1, 'users' => []]));
    }

    /**
     * @param array<mixed> $data
     * @return array<int, array<string, mixed>>
     */
    private static function extractUsers(array $data): array
    {
        $list = $data['users'] ?? null;
        if (!is_array($list)) {
            throw new StorageException('Kullanıcı dosyasının (storage/users.json) yapısı beklenen biçimde değil.');
        }
        $users = [];
        foreach (array_values($list) as $index => $u) {
            if (!is_array($u)
                || !isset($u['id'], $u['username'], $u['password_hash'])
                || !is_string($u['id']) || preg_match('/^[a-f0-9]{16}$/', $u['id']) !== 1
                || !is_string($u['username']) || !is_string($u['password_hash'])
            ) {
                throw new StorageException('Kullanıcı dosyasında ' . ($index + 1) . '. sıradaki hesap hatalı. Dosyayı kontrol edin.');
            }
            $u['name'] = isset($u['name']) && is_string($u['name']) ? $u['name'] : $u['username'];
            $users[] = $u;
        }
        return $users;
    }

    private static function normalizeUsername(string $username): string
    {
        return strtolower(trim($username));
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function stringInput(array $input, string $key): string
    {
        return isset($input[$key]) && is_string($input[$key]) ? $input[$key] : '';
    }
}
