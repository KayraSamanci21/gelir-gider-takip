<?php
/**
 * Kilitli ve güvenli JSON dosyası okuma/yazma.
 *
 * - Okumalar paylaşımlı kilit (LOCK_SH), yazmalar özel kilit (LOCK_EX) kullanır.
 *   Kilit, veri dosyasının yanındaki ayrı bir ".lock" dosyası üzerinden alınır;
 *   böylece veri önce geçici dosyaya yazılıp asıl dosyanın yerine taşınabilir
 *   (yarım kalmış yazma riski azalır).
 * - Dosya henüz yoksa varsayılan (boş) veriyle çalışılır.
 * - Bozuk JSON asla sessizce üzerine yazılmaz; anlaşılır bir hata fırlatılır.
 */

class StorageException extends RuntimeException
{
}

class JsonFile
{
    /** @var string */
    private $file;

    /** @var string Hata mesajlarında gösterilecek ad (ör. "storage/users.json") */
    private $label;

    public function __construct(string $file, string $label)
    {
        $this->file = $file;
        $this->label = $label;
    }

    public function path(): string
    {
        return $this->file;
    }

    public function exists(): bool
    {
        return is_file($this->file);
    }

    /**
     * Dosyayı okur. Dosya yoksa ya da boşsa $default döner.
     *
     * @param array<mixed> $default
     * @return array<mixed>
     */
    public function read(array $default = []): array
    {
        if (!is_file($this->file)) {
            return $default;
        }

        $lock = $this->acquireLock(LOCK_SH);
        try {
            return $this->readUnlocked($default);
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * Veriyi özel kilit altında okur, $mutator ile değiştirir ve yazar.
     * $mutator veriyi referansla alır; dönüş değeri update()'in dönüş değeri olur.
     *
     * @param callable $mutator function (array &$data) : mixed
     * @param array<mixed> $default
     * @return mixed
     */
    public function update(callable $mutator, array $default = [])
    {
        $this->ensureDirectory();

        $lock = $this->acquireLock(LOCK_EX);
        try {
            $exists = is_file($this->file);
            $data = $exists ? $this->readUnlocked($default) : $default;
            $before = $data;
            $result = $mutator($data);
            // Veri değişmediyse dosyaya yazma (gereksiz disk yazımı olmasın)
            if (!$exists || $data !== $before) {
                $this->writeUnlocked($data);
            }
            return $result;
        } finally {
            $this->releaseLock($lock);
        }
    }

    // ------------------------------------------------------------------

    private function ensureDirectory(): void
    {
        $dir = dirname($this->file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new StorageException('Kayıt klasörü (storage/) oluşturulamadı. Klasör izinlerini kontrol edin.');
        }
        if (!is_writable($dir)) {
            throw new StorageException('Kayıt klasörüne (storage/) yazılamıyor. Klasörün yazma iznini kontrol edin.');
        }
    }

    /**
     * @return resource
     */
    private function acquireLock(int $mode)
    {
        // Kilit dosyası yoksa oluşturulur; içeriği kullanılmaz.
        $handle = @fopen($this->file . '.lock', 'c');
        if ($handle === false) {
            throw new StorageException('Veri dosyası kilitlenemedi. storage/ klasörünün yazma iznini kontrol edin.');
        }
        if (!flock($handle, $mode)) {
            fclose($handle);
            throw new StorageException('Veri dosyası kilitlenemedi. Lütfen biraz sonra tekrar deneyin.');
        }
        return $handle;
    }

    /**
     * @param resource $handle
     */
    private function releaseLock($handle): void
    {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /**
     * @param array<mixed> $default
     * @return array<mixed>
     */
    private function readUnlocked(array $default): array
    {
        $content = @file_get_contents($this->file);
        if ($content === false) {
            throw new StorageException('Veri dosyası (' . $this->label . ') okunamadı. Dosya izinlerini kontrol edin.');
        }

        // UTF-8 BOM varsa temizle (dosya elle düzenlenmiş olabilir)
        if (strncmp($content, "\xEF\xBB\xBF", 3) === 0) {
            $content = substr($content, 3);
        }
        if (trim($content) === '') {
            return $default;
        }

        $data = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            throw new StorageException(
                'Veri dosyası (' . $this->label . ') geçerli bir JSON değil'
                . (json_last_error() !== JSON_ERROR_NONE ? ': ' . json_last_error_msg() : '')
                . '. Dosyayı düzeltin ya da yedeğini alıp silin.'
            );
        }
        return $data;
    }

    /**
     * @param array<mixed> $data
     */
    private function writeUnlocked(array $data): void
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new StorageException('Veriler JSON biçimine dönüştürülemedi: ' . json_last_error_msg());
        }
        $json .= "\n";

        $tmp = $this->file . '.tmp';
        $bytes = @file_put_contents($tmp, $json);
        if ($bytes === false || $bytes < strlen($json)) {
            @unlink($tmp);
            throw new StorageException('Veri dosyasına (' . $this->label . ') yazılamadı. storage/ klasörünün yazma iznini ve disk alanını kontrol edin.');
        }

        // Geçici dosyayı asıl dosyanın yerine taşı (Windows'ta da üzerine yazar).
        if (!@rename($tmp, $this->file)) {
            $direct = @file_put_contents($this->file, $json);
            @unlink($tmp);
            if ($direct === false) {
                throw new StorageException('Veri dosyası (' . $this->label . ') güncellenemedi. Dosya başka bir program tarafından kullanılıyor olabilir.');
            }
        }
    }
}
