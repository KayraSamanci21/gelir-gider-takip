<?php
/**
 * Gelir-gider kayıtları için iş kuralları: doğrulama, ekleme, düzenleme, silme,
 * aylık özet ve filtreleme. Tüm tutarlar kuruş cinsinden tam sayı olarak işlenir;
 * böylece kayan nokta yuvarlama hataları oluşmaz.
 *
 * Tekrarlayan giderlerden otomatik oluşturulan kayıtlar ayrıca
 * "recurring_id" ve "recurring_date" alanlarını taşır (bkz. RecurringService).
 */

class RecordService
{
    const TYPES = ['income', 'expense'];
    /** Arama sonuçlarında gösterilecek en fazla kayıt */
    const MAX_LIST = 1000;

    /** @var JsonRecordStore */
    private $store;

    /** @var array<string, mixed> */
    private $config;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(JsonRecordStore $store, array $config)
    {
        $this->store = $store;
        $this->config = $config;
    }

    // ------------------------------------------------------------------
    // Sorgular
    // ------------------------------------------------------------------

    /**
     * Seçilen ayın özetini ve filtrelenmiş kayıt listesini döndürür.
     *
     * @return array<string, mixed>
     */
    public function listMonth(string $month, string $type, string $category, array $search = []): array
    {
        $records = $this->store->all();
        $monthRecords = array_values(array_filter($records, function ($r) use ($month) {
            return strncmp($r['date'], $month, 7) === 0;
        }));

        usort($monthRecords, [self::class, 'compareRecords']);

        // Ayın tamamı için özet (filtrelerden bağımsız)
        $income = 0;
        $expense = 0;
        $incomeCount = 0;
        $expenseCount = 0;
        $breakdown = [];
        foreach ($monthRecords as $r) {
            if ($r['type'] === 'income') {
                $income += $r['amount_cents'];
                $incomeCount++;
            } else {
                $expense += $r['amount_cents'];
                $expenseCount++;
                $cat = $r['category'];
                $breakdown[$cat] = ($breakdown[$cat] ?? 0) + $r['amount_cents'];
            }
        }
        arsort($breakdown);
        $breakdownList = [];
        foreach ($breakdown as $cat => $total) {
            $breakdownList[] = ['category' => (string) $cat, 'total_cents' => $total];
        }

        // Filtrelenmiş liste. Tarih aralığı verildiyse liste seçili aya değil o aralığa göre hazırlanır;
        // özet kartları yine seçili ayı gösterir.
        $from = $search['from'] ?? null;
        $to = $search['to'] ?? null;
        $scope = ($from !== null || $to !== null) ? 'range' : 'month';
        $source = $monthRecords;
        if ($scope === 'range') {
            $source = array_values(array_filter($records, function ($r) use ($from, $to) {
                return ($from === null || $r['date'] >= $from) && ($to === null || $r['date'] <= $to);
            }));
            usort($source, [self::class, 'compareRecords']);
        }
        $q = isset($search['q']) ? Validate::fold((string) $search['q']) : '';
        $min = $search['min_cents'] ?? null;
        $max = $search['max_cents'] ?? null;
        $filtered = array_values(array_filter($source, function ($r) use ($type, $category, $q, $min, $max) {
            if ($type !== 'all' && $r['type'] !== $type) {
                return false;
            }
            if ($category !== '' && $r['category'] !== $category) {
                return false;
            }
            if ($min !== null && $r['amount_cents'] < $min) {
                return false;
            }
            if ($max !== null && $r['amount_cents'] > $max) {
                return false;
            }
            if ($q !== '') {
                $haystack = Validate::fold((string) ($r['description'] ?? '') . ' ' . $r['category']);
                if (strpos($haystack, $q) === false) {
                    return false;
                }
            }
            return true;
        }));
        $truncated = count($filtered) > self::MAX_LIST;

        $fIncome = 0;
        $fExpense = 0;
        foreach ($filtered as $r) {
            if ($r['type'] === 'income') {
                $fIncome += $r['amount_cents'];
            } else {
                $fExpense += $r['amount_cents'];
            }
        }

        return [
            'month' => $month,
            'filters' => ['type' => $type, 'category' => $category] + $search,
            'scope' => $scope,
            'truncated' => $truncated,
            'summary' => [
                'income_cents' => $income,
                'expense_cents' => $expense,
                'net_cents' => $income - $expense,
                'income_count' => $incomeCount,
                'expense_count' => $expenseCount,
                'record_count' => count($monthRecords),
            ],
            'expense_breakdown' => $breakdownList,
            'records' => array_map([self::class, 'present'], $truncated ? array_slice($filtered, 0, self::MAX_LIST) : $filtered),
            'filtered' => [
                'count' => count($filtered),
                'income_cents' => $fIncome,
                'expense_cents' => $fExpense,
                'net_cents' => $fIncome - $fExpense,
            ],
            'total_record_count' => count($records),
        ];
    }

    /**
     * Bir ayın kategori bazında gider toplamları (gelirler dahil edilmez).
     *
     * @param array<int, array<string, mixed>> $records
     * @return array<string, int> kategori => kuruş
     */
    public static function expenseByCategory(array $records, string $month): array
    {
        $totals = [];
        foreach ($records as $r) {
            if ($r['type'] === 'expense' && strncmp($r['date'], $month, 7) === 0) {
                $totals[$r['category']] = ($totals[$r['category']] ?? 0) + $r['amount_cents'];
            }
        }
        return $totals;
    }

    // ------------------------------------------------------------------
    // Komutlar
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(array $input): array
    {
        $data = $this->validate($input);
        $now = date('c');
        $record = [
            'id' => Validate::newId(),
            'type' => $data['type'],
            'amount_cents' => $data['amount_cents'],
            'category' => $data['category'],
            'date' => $data['date'],
            'description' => $data['description'],
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $this->store->update(function (array &$records) use ($record) {
            $records[] = $record;
        });

        return self::present($record);
    }

    /**
     * @param mixed $id
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update($id, array $input): array
    {
        $id = Validate::id($id);
        $data = $this->validate($input);

        return $this->store->update(function (array &$records) use ($id, $data) {
            foreach ($records as $i => $r) {
                if ($r['id'] === $id) {
                    // Diğer alanlar (ör. recurring_id) korunur
                    $records[$i] = array_merge($r, $data, ['updated_at' => date('c')]);
                    return self::present($records[$i]);
                }
            }
            throw new NotFoundException('Düzenlemek istediğiniz kayıt bulunamadı. Silinmiş olabilir.');
        });
    }

    /**
     * @param mixed $id
     */
    public function delete($id): void
    {
        $id = Validate::id($id);

        $this->store->update(function (array &$records) use ($id) {
            foreach ($records as $i => $r) {
                if ($r['id'] === $id) {
                    unset($records[$i]);
                    return;
                }
            }
            throw new NotFoundException('Silmek istediğiniz kayıt bulunamadı. Daha önce silinmiş olabilir.');
        });
    }

    // ------------------------------------------------------------------
    // Doğrulama
    // ------------------------------------------------------------------

    /**
     * Form/API verisini doğrular ve normalize eder.
     *
     * @param array<string, mixed> $input
     * @return array{type:string, amount_cents:int, category:string, date:string, description:string}
     */
    public function validate(array $input): array
    {
        $errors = [];

        $type = isset($input['type']) && is_string($input['type']) ? trim($input['type']) : '';
        if (!in_array($type, self::TYPES, true)) {
            $errors['type'] = 'Kayıt türü "Gelir" ya da "Gider" olmalıdır.';
        }

        $amountCents = Validate::amount($input['amount'] ?? null, 'amount', $errors, $this->config);

        $category = isset($input['category']) && is_string($input['category']) ? trim($input['category']) : '';
        if ($category === '') {
            $errors['category'] = 'Lütfen bir kategori seçin.';
        } elseif (!isset($errors['type']) && !in_array($category, $this->config['categories'][$type], true)) {
            $errors['category'] = 'Seçilen kategori bu kayıt türü için geçerli değil.';
        }

        $date = Validate::date($input['date'] ?? null, 'date', $errors, $this->config);

        $description = Validate::text(
            $input['description'] ?? '',
            'description',
            $errors,
            (int) $this->config['description_max_length'],
            false,
            'Açıklama',
            true
        );

        if ($errors) {
            throw new ValidationException($errors);
        }

        return [
            'type' => $type,
            'amount_cents' => (int) $amountCents,
            'category' => $category,
            'date' => (string) $date,
            'description' => $description,
        ];
    }

    public function isValidMonth(string $month): bool
    {
        return Validate::isValidMonth($month, $this->config);
    }

    public function isKnownCategory(string $category, string $type): bool
    {
        if ($type === 'all') {
            return in_array($category, $this->config['categories']['income'], true)
                || in_array($category, $this->config['categories']['expense'], true);
        }
        return in_array($category, $this->config['categories'][$type], true);
    }

    /**
     * @param mixed $raw
     */
    public static function parseAmountToCents($raw): int
    {
        return Validate::parseAmountToCents($raw);
    }

    public static function centsToDecimalString(int $cents): string
    {
        return Validate::centsToDecimalString($cents);
    }

    // ------------------------------------------------------------------
    // Yardımcılar
    // ------------------------------------------------------------------

    /**
     * Kaydı API yanıtı için hazırlar.
     *
     * @param array<string, mixed> $r
     * @return array<string, mixed>
     */
    public static function present(array $r): array
    {
        return [
            'id' => $r['id'],
            'type' => $r['type'],
            'amount_cents' => $r['amount_cents'],
            'amount' => Validate::centsToDecimalString($r['amount_cents']),
            'category' => $r['category'],
            'date' => $r['date'],
            'description' => isset($r['description']) && is_string($r['description']) ? $r['description'] : '',
            'recurring_id' => isset($r['recurring_id']) && is_string($r['recurring_id']) ? $r['recurring_id'] : null,
            'recurring_date' => isset($r['recurring_date']) && is_string($r['recurring_date']) ? $r['recurring_date'] : null,
            'created_at' => $r['created_at'] ?? null,
            'updated_at' => $r['updated_at'] ?? null,
        ];
    }

    /**
     * Tarihe göre yeniden eskiye, aynı gün içinde son eklenen önce.
     *
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private static function compareRecords(array $a, array $b): int
    {
        $cmp = strcmp($b['date'], $a['date']);
        if ($cmp !== 0) {
            return $cmp;
        }
        return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
    }
}
