<?php
/**
 * Kullanıcının kendi eklediği kategoriler: storage/categories/<kullanıcı-kimliği>.json
 *
 * Dosya biçimi: {"version":1, "income":["..."], "expense":["..."]}
 *
 * - Varsayılan kategoriler (app/config.php) değiştirilemez; kullanıcı yalnızca yenilerini ekler.
 * - Eklenen kategoriler, kayıt/bütçe/tekrarlayan doğrulamasında varsayılanlarla birlikte geçerlidir
 *   (bkz. app_user_config()).
 * - Kullanımdaki bir kategori silinemez (eski kayıtlar geçersiz kategoride kalmasın diye).
 */

class CategoryService
{
    const NAME_MAX = 40;
    const MAX_PER_TYPE = 50;

    /** @var JsonFile */
    private $file;

    /** @var array<string, mixed> Varsayılan ayarlar (özel kategoriler eklenmemiş) */
    private $config;

    /** @var callable|null function(string $type, string $name): array kullanım sayıları */
    private $usage;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(JsonFile $file, array $config, ?callable $usage = null)
    {
        $this->file = $file;
        $this->config = $config;
        $this->usage = $usage;
    }

    /**
     * @return array{income: string[], expense: string[]}
     */
    public function custom(): array
    {
        return self::extract($this->file->read(self::emptyFile()));
    }

    /**
     * Varsayılan ve özel kategorileri birleştirir.
     *
     * @param array<string, mixed> $config
     * @param array{income: string[], expense: string[]} $custom
     * @return array<string, mixed>
     */
    public static function merge(array $config, array $custom): array
    {
        foreach (['income', 'expense'] as $type) {
            foreach ($custom[$type] as $name) {
                if (!in_array($name, $config['categories'][$type], true)) {
                    $config['categories'][$type][] = $name;
                }
            }
        }
        return $config;
    }

    /**
     * Kategori listesi (varsayılan + özel) ve kullanım sayıları.
     *
     * @return array<string, mixed>
     */
    public function listAll(): array
    {
        $custom = $this->custom();
        $out = [];
        foreach (['income', 'expense'] as $type) {
            $out[$type] = [];
            foreach ($this->config['categories'][$type] as $name) {
                $out[$type][] = ['name' => $name, 'custom' => false];
            }
            foreach ($custom[$type] as $name) {
                $item = ['name' => $name, 'custom' => true, 'usage' => $this->usageOf($type, $name)];
                $out[$type][] = $item;
            }
        }
        return ['categories' => $out];
    }

    /**
     * @param array<string, mixed> $input type, name
     */
    public function add(array $input): string
    {
        $errors = [];
        $type = self::typeInput($input, $errors);
        $name = Validate::text($input['name'] ?? '', 'name', $errors, self::NAME_MAX, true, 'Kategori adı');
        if (!isset($errors['name']) && Validate::textLength($name) < 2) {
            $errors['name'] = 'Kategori adı en az 2 karakter olmalıdır.';
        }
        if ($errors) {
            throw new ValidationException($errors);
        }

        $defaults = $this->config['categories'];
        $this->file->update(function (array &$file) use ($type, $name, $defaults) {
            $custom = self::extract($file);
            $key = self::key($name);
            foreach (['income', 'expense'] as $t) {
                foreach (array_merge($defaults[$t], $custom[$t]) as $existing) {
                    if (self::key($existing) === $key) {
                        throw new ValidationException(['name' => '"' . $existing . '" adında bir kategori zaten var.']);
                    }
                }
            }
            if (count($custom[$type]) >= self::MAX_PER_TYPE) {
                throw new ValidationException(['name' => 'En fazla ' . self::MAX_PER_TYPE . ' özel kategori eklenebilir.']);
            }
            $custom[$type][] = $name;
            $file = ['version' => 1, 'income' => $custom['income'], 'expense' => $custom['expense']];
        }, self::emptyFile());

        return $name;
    }

    /**
     * @param array<string, mixed> $input type, name
     */
    public function delete(array $input): void
    {
        $errors = [];
        $type = self::typeInput($input, $errors);
        $name = isset($input['name']) && is_string($input['name']) ? $input['name'] : '';
        if ($errors) {
            throw new ValidationException($errors);
        }
        if (in_array($name, $this->config['categories'][$type], true)) {
            throw new ValidationException(['name' => 'Varsayılan kategoriler silinemez.'], 'Varsayılan kategoriler silinemez.');
        }
        $usage = $this->usageOf($type, $name);
        if ($usage['total'] > 0) {
            $parts = [];
            if ($usage['records']) {
                $parts[] = $usage['records'] . ' kayıtta';
            }
            if ($usage['budgets']) {
                $parts[] = $usage['budgets'] . ' bütçe limitinde';
            }
            if ($usage['recurring']) {
                $parts[] = $usage['recurring'] . ' tekrarlayan tanımda';
            }
            $msg = '"' . $name . '" kategorisi ' . implode(', ', $parts) . ' kullanılıyor; önce bunları başka bir kategoriye taşıyın veya silin.';
            throw new ValidationException(['name' => $msg], $msg);
        }

        $this->file->update(function (array &$file) use ($type, $name) {
            $custom = self::extract($file);
            $index = array_search($name, $custom[$type], true);
            if ($index === false) {
                throw new NotFoundException('Silmek istediğiniz kategori bulunamadı.');
            }
            array_splice($custom[$type], (int) $index, 1);
            $file = ['version' => 1, 'income' => $custom['income'], 'expense' => $custom['expense']];
        }, self::emptyFile());
    }

    /**
     * Yedekten geri yükleme için doğrulanmış özel kategori listesi.
     *
     * @param mixed $data
     * @return array{income: string[], expense: string[]}
     */
    public static function validateFile($data): array
    {
        if (!is_array($data)) {
            throw new StorageException('Kategori verisi hatalı.');
        }
        return self::extract($data);
    }

    // ------------------------------------------------------------------

    /**
     * @return array{records:int, budgets:int, recurring:int, total:int}
     */
    private function usageOf(string $type, string $name): array
    {
        $u = $this->usage ? ($this->usage)($type, $name) : [];
        $u = [
            'records' => (int) ($u['records'] ?? 0),
            'budgets' => (int) ($u['budgets'] ?? 0),
            'recurring' => (int) ($u['recurring'] ?? 0),
        ];
        $u['total'] = $u['records'] + $u['budgets'] + $u['recurring'];
        return $u;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, string> $errors
     */
    private static function typeInput(array $input, array &$errors): string
    {
        $type = isset($input['type']) && is_string($input['type']) ? $input['type'] : '';
        if ($type !== 'income' && $type !== 'expense') {
            $errors['type'] = 'Kategori türü "Gelir" ya da "Gider" olmalıdır.';
            return 'expense';
        }
        return $type;
    }

    private static function key(string $name): string
    {
        $name = str_replace(['İ', 'I'], ['i', 'ı'], $name);
        return function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
    }

    /** @return array<string, mixed> */
    private static function emptyFile(): array
    {
        return ['version' => 1, 'income' => [], 'expense' => []];
    }

    /**
     * @param array<mixed> $file
     * @return array{income: string[], expense: string[]}
     */
    private static function extract(array $file): array
    {
        $out = ['income' => [], 'expense' => []];
        foreach (['income', 'expense'] as $type) {
            $list = $file[$type] ?? [];
            if (!is_array($list)) {
                throw new StorageException('Kategori dosyasının yapısı beklenen biçimde değil.');
            }
            foreach ($list as $name) {
                if (!is_string($name) || $name === '' || !Validate::isValidUtf8($name)) {
                    throw new StorageException('Kategori dosyasında hatalı bir kategori adı var. Dosyayı kontrol edin.');
                }
                $out[$type][] = $name;
            }
        }
        return $out;
    }
}
