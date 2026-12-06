<?php
/**
 * Bir kullanıcının gelir-gider kayıtlarını tutan JSON deposu.
 * Her kullanıcının kayıtları ayrı dosyadadır: storage/records/<kullanıcı-kimliği>.json
 *
 * Dosya biçimi: {"version":1, "updated_at":"...", "records":[...]}
 */

require_once __DIR__ . '/JsonFile.php';

class JsonRecordStore
{
    /** @var JsonFile */
    private $file;

    public function __construct(string $path)
    {
        $this->file = new JsonFile($path, 'storage/records/' . basename($path));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return self::extractRecords($this->file->read());
    }

    /**
     * Kayıtları özel kilit altında değiştirir.
     *
     * @param callable $mutator function (array &$records) : mixed
     * @return mixed
     */
    public function update(callable $mutator)
    {
        return $this->file->update(function (array &$data) use ($mutator) {
            $records = self::extractRecords($data);
            $result = $mutator($records);
            $data = [
                'version' => 1,
                'updated_at' => date('c'),
                'records' => array_values($records),
            ];
            return $result;
        });
    }

    /**
     * Yedekten geri yükleme için kayıt listesini doğrular.
     *
     * @param array<mixed> $data
     * @return array<int, array<string, mixed>>
     */
    public static function validateFile(array $data): array
    {
        return self::extractRecords($data);
    }

    /**
     * Dosyadan okunan veriden kayıt listesini çıkarır ve yapısını doğrular.
     *
     * @param array<mixed> $data
     * @return array<int, array<string, mixed>>
     */
    private static function extractRecords(array $data): array
    {
        // Hem {"records": [...]} hem de doğrudan [...] biçimini kabul et
        if (array_key_exists('records', $data)) {
            $data = $data['records'];
        }
        if (!is_array($data)) {
            throw new StorageException('Kayıt dosyasının yapısı beklenen biçimde değil (kayıt listesi bulunamadı).');
        }

        $records = [];
        foreach (array_values($data) as $index => $row) {
            if (!self::isValidStoredRecord($row)) {
                throw new StorageException(
                    'Kayıt dosyasında ' . ($index + 1) . '. sıradaki kayıt hatalı. Dosyayı kontrol edin.'
                );
            }
            $records[] = $row;
        }
        return $records;
    }

    /**
     * @param mixed $row
     */
    private static function isValidStoredRecord($row): bool
    {
        return is_array($row)
            && isset($row['id'], $row['type'], $row['amount_cents'], $row['category'], $row['date'])
            && is_string($row['id'])
            && in_array($row['type'], ['income', 'expense'], true)
            && is_int($row['amount_cents'])
            && $row['amount_cents'] > 0
            && is_string($row['category'])
            && is_string($row['date'])
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $row['date']) === 1;
    }
}
