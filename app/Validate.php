<?php
/**
 * Ortak doğrulama yardımcıları (kayıtlar, bütçeler, hedefler ve tekrarlayan giderler).
 * Tutarlar kayan nokta kullanılmadan kuruş cinsinden tam sayıya çevrilir.
 */

class Validate
{
    /**
     * Tutarı doğrular. Hata varsa $errors[$field] doldurulur ve null döner.
     *
     * @param mixed $raw
     * @param array<string, string> $errors
     * @param array<string, mixed> $config
     */
    public static function amount($raw, string $field, array &$errors, array $config, bool $allowZero = false): ?int
    {
        if ($allowZero && ($raw === null || $raw === '' || (is_string($raw) && trim($raw) === ''))) {
            return 0;
        }
        try {
            $cents = self::parseAmountToCents($raw);
        } catch (InvalidArgumentException $e) {
            $errors[$field] = $e->getMessage();
            return null;
        }
        if ($cents < ($allowZero ? 0 : (int) $config['min_amount_cents'])) {
            $errors[$field] = 'Tutar sıfırdan büyük olmalıdır.';
            return null;
        }
        if ($cents > (int) $config['max_amount_cents']) {
            $errors[$field] = 'Tutar çok büyük. En fazla 999.999.999,99 ₺ girilebilir.';
            return null;
        }
        return $cents;
    }

    /**
     * Tarihi (YYYY-AA-GG) doğrular.
     *
     * @param mixed $raw
     * @param array<string, string> $errors
     * @param array<string, mixed> $config
     */
    public static function date($raw, string $field, array &$errors, array $config): ?string
    {
        $date = is_string($raw) ? trim($raw) : '';
        $error = self::dateError($date, $config);
        if ($error !== null) {
            $errors[$field] = $error;
            return null;
        }
        return $date;
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function dateError(string $date, array $config): ?string
    {
        if ($date === '') {
            return 'Lütfen bir tarih seçin.';
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1) {
            return 'Geçerli bir tarih girin.';
        }
        $year = (int) $m[1];
        if (!checkdate((int) $m[2], (int) $m[3], $year)) {
            return 'Geçersiz bir tarih girdiniz (örneğin 31 Şubat gibi).';
        }
        if ($year < $config['min_year'] || $year > $config['max_year']) {
            return 'Tarih ' . $config['min_year'] . ' ile ' . $config['max_year'] . ' yılları arasında olmalıdır.';
        }
        return null;
    }

    /**
     * "YYYY-AA" biçimindeki ayı doğrular.
     *
     * @param array<string, mixed> $config
     */
    public static function isValidMonth(string $month, array $config): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})$/', $month, $m) !== 1) {
            return false;
        }
        $year = (int) $m[1];
        $mon = (int) $m[2];
        return $mon >= 1 && $mon <= 12 && $year >= $config['min_year'] && $year <= $config['max_year'];
    }

    /**
     * Metni doğrular ve temizler.
     *
     * @param mixed $raw
     * @param array<string, string> $errors
     */
    public static function text($raw, string $field, array &$errors, int $maxLength, bool $required, string $label, bool $multiline = false): string
    {
        if ($raw === null) {
            $raw = '';
        }
        if (!is_string($raw)) {
            $errors[$field] = $label . ' metin olmalıdır.';
            return '';
        }
        if (!self::isValidUtf8($raw)) {
            $errors[$field] = $label . ' geçersiz karakterler içeriyor.';
            return '';
        }
        $text = self::cleanText($raw, $multiline);
        if ($required && $text === '') {
            $lower = function_exists('mb_strtolower') ? mb_strtolower($label, 'UTF-8') : strtolower($label);
            $errors[$field] = 'Lütfen ' . $lower . ' girin.';
            return '';
        }
        if (self::textLength($text) > $maxLength) {
            $errors[$field] = "{$label} en fazla {$maxLength} karakter olabilir.";
        }
        return $text;
    }

    /**
     * 16 karakterlik onaltılık kimliği doğrular.
     *
     * @param mixed $id
     */
    public static function id($id, string $label = 'kayıt'): string
    {
        if (!is_string($id) || preg_match('/^[a-f0-9]{16}$/', $id) !== 1) {
            throw new ValidationException(['id' => 'Geçersiz ' . $label . ' kimliği.'], 'Geçersiz ' . $label . ' kimliği.');
        }
        return $id;
    }

    public static function newId(): string
    {
        return bin2hex(random_bytes(8));
    }

    /**
     * Tutarı kayan nokta kullanmadan kuruşa çevirir.
     * Kabul edilen örnekler: "150", "150.5", "150,50", "1.250,75", "1250.75"
     *
     * @param mixed $raw
     * @throws InvalidArgumentException
     */
    public static function parseAmountToCents($raw): int
    {
        if (is_int($raw)) {
            $str = (string) $raw;
        } elseif (is_float($raw)) {
            if (!is_finite($raw)) {
                throw new InvalidArgumentException('Geçerli bir tutar girin.');
            }
            // Sayı olarak gelen tutarı ondalık metne çevir (ör. 12.5 -> "12.5")
            $str = rtrim(rtrim(sprintf('%.6F', $raw), '0'), '.');
        } elseif (is_string($raw)) {
            $str = $raw;
        } else {
            throw new InvalidArgumentException('Lütfen bir tutar girin.');
        }

        // Boşlukları ve TL işaretlerini temizle
        $str = trim(str_replace(["\u{00A0}", ' ', '₺', 'TL', 'tl'], '', $str));
        if ($str === '') {
            throw new InvalidArgumentException('Lütfen bir tutar girin.');
        }
        if ($str[0] === '-') {
            throw new InvalidArgumentException('Tutar sıfırdan büyük olmalıdır; negatif tutar girilemez.');
        }
        if ($str[0] === '+') {
            $str = substr($str, 1);
        }

        $hasDot = strpos($str, '.') !== false;
        $hasComma = strpos($str, ',') !== false;
        if ($hasDot && $hasComma) {
            // Türkçe biçim: binlik ayırıcı nokta, ondalık ayırıcı virgül (1.250,75)
            if (strrpos($str, ',') < strrpos($str, '.') || preg_match('/^\d{1,3}(\.\d{3})+,\d+$/', $str) !== 1) {
                throw new InvalidArgumentException('Tutar biçimi anlaşılamadı. Örnek: 1250,75');
            }
            $str = str_replace(',', '.', str_replace('.', '', $str));
        } elseif ($hasComma) {
            $str = str_replace(',', '.', $str);
        }

        if (preg_match('/^(\d+)(?:\.(\d+))?$/', $str, $m) !== 1) {
            throw new InvalidArgumentException('Geçerli bir tutar girin (yalnızca rakam ve ondalık ayırıcı).');
        }

        $intPart = ltrim($m[1], '0');
        $fraction = isset($m[2]) ? $m[2] : '';

        if (strlen($fraction) > 2) {
            throw new InvalidArgumentException('Tutar en fazla iki ondalık basamak içerebilir (ör. 125,50).');
        }
        if (strlen($intPart) > 12) {
            throw new InvalidArgumentException('Tutar çok büyük. En fazla 999.999.999,99 ₺ girilebilir.');
        }

        return ((int) ($intPart === '' ? '0' : $intPart)) * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function centsToDecimalString(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);
        return $sign . intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function cleanText(string $text, bool $multiline = true): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        if (!$multiline) {
            $text = str_replace(["\n", "\t"], ' ', $text);
        }
        // Kontrol karakterlerini temizle (satır sonu hariç)
        $text = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $text);
        if ($text === null) {
            return '';
        }
        $text = $multiline ? preg_replace("/\n{3,}/", "\n\n", $text) : preg_replace('/ {2,}/', ' ', $text);
        return trim((string) $text);
    }

    public static function isValidUtf8(string $text): bool
    {
        return preg_match('//u', $text) === 1;
    }

    /** Türkçe harfleri de doğru küçülterek arama için metni normalleştirir ("İzmir" -> "izmir"). */
    public static function fold(string $text): string
    {
        $text = str_replace(['İ', 'I'], ['i', 'ı'], trim($text));
        return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    }

    public static function textLength(string $text): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($text, 'UTF-8');
        }
        return (int) preg_match_all('/./us', $text);
    }

    // ------------------------------------------------------------------
    // Takvim yardımcıları
    // ------------------------------------------------------------------

    public static function today(): string
    {
        return date('Y-m-d');
    }

    public static function daysInMonth(int $year, int $month): int
    {
        return (int) date('t', mktime(0, 0, 0, $month, 1, $year));
    }

    /**
     * Ayın $day. günü; ay o kadar uzun değilse ayın son günü.
     * Örn. (2027, 2, 31) -> "2027-02-28"
     */
    public static function monthDay(int $year, int $month, int $day): string
    {
        $day = min(max(1, $day), self::daysInMonth($year, $month));
        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /**
     * Verilen tarihten bir ay sonraki ödeme günü ($anchorDay korunur).
     * Örn. ("2027-01-31", 31) -> "2027-02-28", ("2027-02-28", 31) -> "2027-03-31"
     */
    public static function nextMonthlyDate(string $date, int $anchorDay): string
    {
        $year = (int) substr($date, 0, 4);
        $month = (int) substr($date, 5, 2) + 1;
        if ($month > 12) {
            $month = 1;
            $year++;
        }
        return self::monthDay($year, $month, $anchorDay);
    }

    /** İki tarih arasındaki gün farkı ($to - $from) */
    public static function daysBetween(string $from, string $to): int
    {
        $a = new DateTime($from);
        $b = new DateTime($to);
        return (int) $a->diff($b)->format('%r%a');
    }
}
