<?php
/**
 * Kullanıcının tüm verilerinin yedeği: dışa aktarma (JSON, CSV), geri yükleme ve hesap silme sırasında temizlik.
 *
 * Yedek dosyası biçimi:
 * {"app":"gelir-gider-takip", "format_version":1, "exported_at":"...",
 *  "user":{"name","username"},
 *  "data":{"records":{...}, "budgets":{...}, "goals":{...}, "recurring":{...}, "categories":{...}}}
 *
 * "data" altındaki her bölüm, storage/ içindeki ilgili dosyanın içeriğiyle aynıdır.
 * Geri yüklemeden önce mevcut veriler storage/backups/<kimlik>/ altına otomatik olarak yedeklenir.
 */

class BackupService
{
    const APP = 'gelir-gider-takip';
    const FORMAT_VERSION = 1;
    /** Saklanacak en fazla otomatik geri yükleme öncesi yedek */
    const KEEP_AUTO_BACKUPS = 5;

    /** @var array<string, mixed> */
    private $config;

    /** @var array<string, mixed> */
    private $user;

    /**
     * Bölüm adı => [ayar anahtarı, boş dosya içeriği]
     * Kilit sırası diğer servislerle aynı olsun diye tekrarlayanlar kayıtlardan önce gelir.
     */
    const SECTIONS = [
        'categories' => ['categories_dir', ['version' => 1, 'income' => [], 'expense' => []]],
        'recurring' => ['recurring_dir', ['version' => 1, 'items' => []]],
        'records' => ['records_dir', ['version' => 1, 'records' => []]],
        'budgets' => ['budgets_dir', ['version' => 1, 'budgets' => []]],
        'goals' => ['goals_dir', ['version' => 1, 'goals' => []]],
    ];

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $user
     */
    public function __construct(array $config, array $user)
    {
        $this->config = $config;
        $this->user = $user;
    }

    /**
     * @return array<string, mixed>
     */
    public function export(): array
    {
        $data = [];
        foreach (self::SECTIONS as $section => [$dirKey, $empty]) {
            $data[$section] = $this->file($section)->read($empty);
        }
        return [
            'app' => self::APP,
            'format_version' => self::FORMAT_VERSION,
            'exported_at' => date('c'),
            'user' => ['name' => $this->user['name'], 'username' => $this->user['username']],
            'data' => $data,
        ];
    }

    /**
     * Kayıtları Excel'de açılabilen CSV olarak döndürür (noktalı virgül ayraçlı, UTF-8 BOM'lu).
     */
    public function recordsCsv(?string $from = null, ?string $to = null): string
    {
        $records = app_record_store($this->config, $this->user)->all();
        $records = array_values(array_filter($records, function ($r) use ($from, $to) {
            return ($from === null || $r['date'] >= $from) && ($to === null || $r['date'] <= $to);
        }));
        usort($records, function ($a, $b) {
            return strcmp($a['date'], $b['date']) ?: strcmp((string) ($a['created_at'] ?? ''), (string) ($b['created_at'] ?? ''));
        });

        $rows = [['Tarih', 'Tür', 'Kategori', 'Tutar (TL)', 'Açıklama', 'Tekrarlayan']];
        foreach ($records as $r) {
            $amount = str_replace('.', ',', Validate::centsToDecimalString($r['amount_cents']));
            $rows[] = [
                $r['date'],
                $r['type'] === 'income' ? 'Gelir' : 'Gider',
                $r['category'],
                $r['type'] === 'income' ? $amount : '-' . $amount,
                (string) ($r['description'] ?? ''),
                isset($r['recurring_id']) ? 'Evet' : '',
            ];
        }

        $out = "\xEF\xBB\xBF"; // Excel'in Türkçe karakterleri doğru göstermesi için
        foreach ($rows as $i => $row) {
            $cells = [];
            foreach ($row as $j => $cell) {
                // Tutar sütunu dışında, formül gibi yorumlanabilecek hücreleri etkisizleştir
                if ($i > 0 && $j !== 3 && $cell !== '' && strpos('=+-@', $cell[0]) !== false) {
                    $cell = "'" . $cell;
                }
                $cell = str_replace(["\r\n", "\r", "\n"], ' ', $cell);
                $cells[] = '"' . str_replace('"', '""', $cell) . '"';
            }
            $out .= implode(';', $cells) . "\r\n";
        }
        return $out;
    }

    /**
     * Yedeği doğrular ve kullanıcının tüm verilerini onunla değiştirir.
     *
     * @param mixed $backup
     * @return array<string, int> Geri yüklenen öğe sayıları
     */
    public function restore($backup): array
    {
        $data = $this->validateBackup($backup);

        // Önce mevcut durumu sakla (yanlış dosya yüklenirse geri dönülebilsin)
        $this->saveAutoBackup();

        foreach (self::SECTIONS as $section => [$dirKey, $empty]) {
            $content = $data[$section];
            $this->file($section)->update(function (array &$file) use ($content) {
                $file = $content;
            }, $empty);
        }

        return [
            'records' => count($data['records']['records']),
            'budgets' => count($data['budgets']['budgets']),
            'goals' => count($data['goals']['goals']),
            'recurring' => count($data['recurring']['items']),
            'categories' => count($data['categories']['income']) + count($data['categories']['expense']),
        ];
    }

    /**
     * Hesap silinirken kullanıcının tüm veri dosyalarını siler.
     */
    public function deleteAll(): void
    {
        foreach (self::SECTIONS as $section => [$dirKey, $empty]) {
            $path = app_user_file($this->config, $dirKey, $this->user);
            foreach ([$path, $path . '.lock'] as $f) {
                if (is_file($f) && !@unlink($f)) {
                    throw new StorageException('Veri dosyası silinemedi: storage/' . basename(dirname($f)) . '/' . basename($f));
                }
            }
        }
        $dir = $this->autoBackupDir();
        if (is_dir($dir)) {
            foreach ((array) glob($dir . DIRECTORY_SEPARATOR . '*') as $f) {
                @unlink((string) $f);
            }
            @rmdir($dir);
        }
    }

    // ------------------------------------------------------------------

    private function file(string $section): JsonFile
    {
        $dirKey = self::SECTIONS[$section][0];
        return new JsonFile(app_user_file($this->config, $dirKey, $this->user), 'storage/' . $section . '/' . $this->user['id'] . '.json');
    }

    private function autoBackupDir(): string
    {
        return $this->config['backups_dir'] . DIRECTORY_SEPARATOR . $this->user['id'];
    }

    private function saveAutoBackup(): void
    {
        $dir = $this->autoBackupDir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new StorageException('Geri yükleme öncesi yedek klasörü oluşturulamadı (storage/backups/).');
        }
        $json = json_encode($this->export(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $name = $dir . DIRECTORY_SEPARATOR . 'geri-yukleme-oncesi-' . date('Ymd-His') . '.json';
        if ($json === false || @file_put_contents($name, $json, LOCK_EX) === false) {
            throw new StorageException('Geri yükleme öncesi yedek yazılamadı; mevcut veriler değiştirilmedi.');
        }
        $files = (array) glob($dir . DIRECTORY_SEPARATOR . 'geri-yukleme-oncesi-*.json');
        sort($files);
        while (count($files) > self::KEEP_AUTO_BACKUPS) {
            @unlink((string) array_shift($files));
        }
    }

    /**
     * @param mixed $backup
     * @return array<string, array<string, mixed>>
     */
    private function validateBackup($backup): array
    {
        $fail = function (string $message) {
            throw new ValidationException(['backup' => $message], $message);
        };
        if (!is_array($backup) || ($backup['app'] ?? null) !== self::APP || !isset($backup['data']) || !is_array($backup['data'])) {
            $fail('Bu dosya bir Gelir-Gider Takip yedeği değil.');
        }
        if (($backup['format_version'] ?? null) !== self::FORMAT_VERSION) {
            $fail('Yedek dosyasının sürümü desteklenmiyor.');
        }

        $data = [];
        foreach (self::SECTIONS as $section => [$dirKey, $empty]) {
            $part = $backup['data'][$section] ?? $empty;
            if (!is_array($part)) {
                $fail('Yedekteki "' . $section . '" bölümü hatalı.');
            }
            $data[$section] = $part;
        }

        try {
            $records = JsonRecordStore::validateFile($data['records']);
            BudgetService::validateFile($data['budgets']);
            GoalService::validateFile($data['goals']);
            RecurringService::validateFile($data['recurring']);
            $categories = CategoryService::validateFile($data['categories']);
        } catch (StorageException $e) {
            $fail('Yedek dosyası okunamadı: ' . $e->getMessage());
        }

        // Kayıt dosyası her zaman standart biçimde yazılır
        $data['records'] = ['version' => 1, 'updated_at' => date('c'), 'records' => $records];

        // Kayıtlarda kullanılan ama tanımlı olmayan kategoriler özel kategori olarak eklenir
        $known = CategoryService::merge($this->config, $categories)['categories'];
        foreach ($records as $r) {
            if (!in_array($r['category'], $known[$r['type']], true)) {
                $categories[$r['type']][] = $r['category'];
                $known[$r['type']][] = $r['category'];
            }
        }
        $data['categories'] = ['version' => 1, 'income' => $categories['income'], 'expense' => $categories['expense']];

        return $data;
    }
}
