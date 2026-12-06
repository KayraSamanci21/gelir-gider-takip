<?php
/**
 * Kategori bütçe limitleri: storage/budgets/<kullanıcı-kimliği>.json
 *
 * Dosya biçimi:
 * {"version":1,
 *  "budgets":[{"id","month","category","limit_cents","created_at","updated_at"}],
 *  "totals":{"2026-12": 1500000},          // isteğe bağlı: ayın tüm giderleri için toplam limit
 *  "settings":{"auto_carry": true},         // limitler her yeni aya otomatik taşınsın mı
 *  "carried_months":["2026-12"]}             // otomatik taşıma yapılmış aylar (silinen limitler geri gelmesin)
 *
 * - Bir ay + kategori için yalnızca bir limit olabilir.
 * - Harcanan tutar yalnızca aynı ay ve kategorideki GİDER kayıtlarından hesaplanır (gelirler hariç).
 * - Durum: harcanan limitin %80'ine ulaşınca "warning", limiti aşınca "over".
 */

class BudgetService
{
    /** @var JsonFile */
    private $file;

    /** @var JsonRecordStore */
    private $records;

    /** @var array<string, mixed> */
    private $config;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(JsonFile $file, JsonRecordStore $records, array $config)
    {
        $this->file = $file;
        $this->records = $records;
        $this->config = $config;
    }

    // ------------------------------------------------------------------
    // Sorgular
    // ------------------------------------------------------------------

    /**
     * Ayın limitleri, harcamaları ve uyarıları.
     *
     * @return array<string, mixed>
     */
    public function listMonth(string $month): array
    {
        $this->autoCarry($month);
        $raw = $this->file->read(self::emptyFile());
        $spent = RecordService::expenseByCategory($this->records->all(), $month);
        $items = $this->buildItems($month, $spent);

        $budgeted = [];
        $totalLimit = 0;
        $totalSpent = 0;
        foreach ($items as $item) {
            $budgeted[$item['category']] = true;
            $totalLimit += $item['limit_cents'];
            $totalSpent += $item['spent_cents'];
        }

        // Bu ay harcama yapılmış ama limiti olmayan kategoriler
        $unbudgeted = [];
        arsort($spent);
        foreach ($spent as $category => $cents) {
            if (!isset($budgeted[$category])) {
                $unbudgeted[] = ['category' => (string) $category, 'spent_cents' => $cents];
            }
        }

        return [
            'month' => $month,
            'budgets' => $items,
            'unbudgeted' => $unbudgeted,
            'totals' => [
                'limit_cents' => $totalLimit,
                'spent_cents' => $totalSpent,
                'remaining_cents' => $totalLimit - $totalSpent,
                'warning_count' => count(array_filter($items, function ($i) { return $i['status'] === 'warning'; })),
                'over_count' => count(array_filter($items, function ($i) { return $i['status'] === 'over'; })),
            ],
            'has_previous' => $this->countForMonth(self::previousMonth($month)) > 0,
            'total_limit' => self::totalItem($raw, $month, array_sum($spent)),
            'auto_carry' => self::autoCarryEnabled($raw),
        ];
    }

    /**
     * Yalnızca uyarı gerektiren limitler (%80 ve üzeri), en kritik olan önce.
     *
     * @param array<int, array<string, mixed>> $records
     * @return array<int, array<string, mixed>>
     */
    public function alertsForMonth(string $month, array $records): array
    {
        $spent = RecordService::expenseByCategory($records, $month);
        $items = $this->buildItems($month, $spent);
        $total = self::totalItem($this->file->read(self::emptyFile()), $month, array_sum($spent));
        if ($total !== null) {
            array_unshift($items, $total);
        }
        return array_values(array_filter($items, function ($i) {
            return $i['status'] !== 'ok';
        }));
    }

    // ------------------------------------------------------------------
    // Komutlar
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $input month, category, limit
     * @return array<string, mixed>
     */
    public function create(array $input): array
    {
        $data = $this->validate($input);
        $now = date('c');
        $budget = [
            'id' => Validate::newId(),
            'month' => $data['month'],
            'category' => $data['category'],
            'limit_cents' => $data['limit_cents'],
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $this->file->update(function (array &$file) use ($budget) {
            $list = self::extract($file);
            $existing = self::findByMonthCategory($list, $budget['month'], $budget['category']);
            if ($existing !== null) {
                throw new ConflictException(
                    'Bu ay "' . $budget['category'] . '" için zaten bir limit var. Yeni limit oluşturmak yerine mevcut limiti düzenleyin.',
                    ['existing' => self::presentRaw($existing)]
                );
            }
            $list[] = $budget;
            $file['version'] = 1;
            $file['budgets'] = $list;
        }, self::emptyFile());

        return $this->presentOne($budget);
    }

    /**
     * @param mixed $id
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update($id, array $input): array
    {
        $id = Validate::id($id, 'limit');
        $data = $this->validate($input);

        $updated = $this->file->update(function (array &$file) use ($id, $data) {
            $list = self::extract($file);
            $index = null;
            foreach ($list as $i => $b) {
                if ($b['id'] === $id) {
                    $index = $i;
                }
            }
            if ($index === null) {
                throw new NotFoundException('Düzenlemek istediğiniz limit bulunamadı. Silinmiş olabilir.');
            }
            $other = self::findByMonthCategory($list, $data['month'], $data['category']);
            if ($other !== null && $other['id'] !== $id) {
                throw new ConflictException(
                    'Bu ay "' . $data['category'] . '" için başka bir limit zaten var. O limiti düzenleyin.',
                    ['existing' => self::presentRaw($other)]
                );
            }
            $list[$index] = array_merge($list[$index], $data, ['updated_at' => date('c')]);
            $file['version'] = 1;
            $file['budgets'] = $list;
            return $list[$index];
        }, self::emptyFile());

        return $this->presentOne($updated);
    }

    /**
     * @param mixed $id
     */
    public function delete($id): void
    {
        $id = Validate::id($id, 'limit');
        $this->file->update(function (array &$file) use ($id) {
            $list = self::extract($file);
            foreach ($list as $i => $b) {
                if ($b['id'] === $id) {
                    unset($list[$i]);
                    $file['version'] = 1;
                    $file['budgets'] = array_values($list);
                    return;
                }
            }
            throw new NotFoundException('Silmek istediğiniz limit bulunamadı. Daha önce silinmiş olabilir.');
        }, self::emptyFile());
    }

    /**
     * Önceki ayın limitlerini bu aya kopyalar (bu ay zaten limiti olan kategoriler atlanır).
     *
     * @return int Kopyalanan limit sayısı
     */
    public function copyFromPrevious(string $month): int
    {
        if (!Validate::isValidMonth($month, $this->config)) {
            throw new ValidationException(['month' => 'Geçersiz ay.'], 'Geçersiz ay seçimi.');
        }
        $previous = self::previousMonth($month);

        return (int) $this->file->update(function (array &$file) use ($month, $previous) {
            $list = self::extract($file);
            $copied = 0;
            $now = date('c');
            foreach ($list as $b) {
                if ($b['month'] === $previous && self::findByMonthCategory($list, $month, $b['category']) === null) {
                    $list[] = [
                        'id' => Validate::newId(),
                        'month' => $month,
                        'category' => $b['category'],
                        'limit_cents' => $b['limit_cents'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $copied++;
                }
            }
            // Toplam aylık limit de (bu ay yoksa) kopyalanır
            $totals = isset($file['totals']) && is_array($file['totals']) ? $file['totals'] : [];
            if (isset($totals[$previous]) && !isset($totals[$month])) {
                $totals[$month] = $totals[$previous];
                $file['totals'] = $totals;
                $copied++;
            }
            if ($copied === 0) {
                throw new ValidationException(
                    ['month' => 'Kopyalanacak limit yok.'],
                    'Geçen ayda kopyalanacak yeni bir limit bulunamadı.'
                );
            }
            $file['version'] = 1;
            $file['budgets'] = $list;
            return $copied;
        }, self::emptyFile());
    }

    /**
     * Ayın tüm giderleri için toplam limiti ayarlar. Boş limit toplam limiti kaldırır.
     *
     * @param array<string, mixed> $input month, limit
     * @return array<string, mixed>|null
     */
    public function setTotal(array $input): ?array
    {
        $errors = [];
        $month = isset($input['month']) && is_string($input['month']) ? trim($input['month']) : '';
        if (!Validate::isValidMonth($month, $this->config)) {
            $errors['month'] = 'Geçerli bir ay seçin.';
        }
        $raw = $input['limit'] ?? '';
        $limit = null;
        if (!(is_string($raw) && trim($raw) === '') && $raw !== null) {
            $limit = Validate::amount($raw, 'limit', $errors, $this->config);
        }
        if ($errors) {
            throw new ValidationException($errors);
        }

        $this->file->update(function (array &$file) use ($month, $limit) {
            self::extract($file);
            $totals = isset($file['totals']) && is_array($file['totals']) ? $file['totals'] : [];
            if ($limit === null) {
                unset($totals[$month]);
            } else {
                $totals[$month] = (int) $limit;
            }
            ksort($totals);
            $file['version'] = 1;
            $file['totals'] = $totals;
        }, self::emptyFile());

        $spent = RecordService::expenseByCategory($this->records->all(), $month);
        return self::totalItem($this->file->read(self::emptyFile()), $month, array_sum($spent));
    }

    /**
     * Limitlerin her yeni aya otomatik taşınmasını açar/kapatır.
     */
    public function setAutoCarry(bool $enabled): void
    {
        $this->file->update(function (array &$file) use ($enabled) {
            self::extract($file);
            $settings = isset($file['settings']) && is_array($file['settings']) ? $file['settings'] : [];
            $settings['auto_carry'] = $enabled;
            $file['version'] = 1;
            $file['settings'] = $settings;
        }, self::emptyFile());
    }

    /**
     * Otomatik taşıma açıksa ve bu ayın hiç limiti yoksa, limiti olan en yakın önceki ayın
     * limitlerini (ve toplam limitini) bu aya kopyalar. Her ay için yalnızca bir kez yapılır;
     * böylece kullanıcının sonradan sildiği limitler geri gelmez.
     * Yalnızca bu ay ve bir sonraki ay için uygulanır (geçmiş/ileri aylara göz atmak veri üretmesin).
     */
    private function autoCarry(string $month): void
    {
        $raw = $this->file->read(self::emptyFile());
        if (!self::autoCarryEnabled($raw)) {
            return;
        }
        $current = substr(Validate::today(), 0, 7);
        if ($month < $current || $month > self::nextMonth($current)) {
            return;
        }
        $carried = isset($raw['carried_months']) && is_array($raw['carried_months']) ? $raw['carried_months'] : [];
        if (in_array($month, $carried, true)) {
            return;
        }

        $this->file->update(function (array &$file) use ($month) {
            $list = self::extract($file);
            $totals = isset($file['totals']) && is_array($file['totals']) ? $file['totals'] : [];
            $carried = isset($file['carried_months']) && is_array($file['carried_months']) ? $file['carried_months'] : [];
            if (in_array($month, $carried, true)) {
                return;
            }
            $hasOwn = isset($totals[$month]);
            foreach ($list as $b) {
                if ($b['month'] === $month) {
                    $hasOwn = true;
                    break;
                }
            }
            if (!$hasOwn) {
                // Limiti olan en yakın önceki ay (en fazla 12 ay geriye)
                $source = null;
                $probe = $month;
                for ($i = 0; $i < 12 && $source === null; $i++) {
                    $probe = self::previousMonth($probe);
                    if (isset($totals[$probe])) {
                        $source = $probe;
                    }
                    foreach ($list as $b) {
                        if ($b['month'] === $probe) {
                            $source = $probe;
                            break;
                        }
                    }
                }
                if ($source === null) {
                    return; // Kopyalanacak limit yok; ileride limit eklenirse tekrar denenir
                }
                $now = date('c');
                foreach ($list as $b) {
                    if ($b['month'] === $source) {
                        $list[] = [
                            'id' => Validate::newId(),
                            'month' => $month,
                            'category' => $b['category'],
                            'limit_cents' => $b['limit_cents'],
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
                if (isset($totals[$source])) {
                    $totals[$month] = $totals[$source];
                }
            }
            $carried[] = $month;
            sort($carried);
            $file['version'] = 1;
            $file['budgets'] = $list;
            $file['totals'] = $totals;
            $file['carried_months'] = array_values(array_slice($carried, -36));
        }, self::emptyFile());
    }

    /**
     * @param array<mixed> $raw
     */
    private static function autoCarryEnabled(array $raw): bool
    {
        return isset($raw['settings']['auto_carry']) && $raw['settings']['auto_carry'] === true;
    }

    /**
     * Toplam aylık limit (varsa) bütçe kalemi biçiminde.
     *
     * @param array<mixed> $raw
     * @return array<string, mixed>|null
     */
    private static function totalItem(array $raw, string $month, int $totalExpense): ?array
    {
        $limit = $raw['totals'][$month] ?? null;
        if (!is_int($limit) || $limit <= 0) {
            return null;
        }
        $item = self::presentRaw([
            'id' => 'total',
            'month' => $month,
            'category' => 'Tüm giderler',
            'limit_cents' => $limit,
        ], $totalExpense);
        $item['is_total'] = true;
        return $item;
    }

    public static function nextMonth(string $month): string
    {
        $y = (int) substr($month, 0, 4);
        $m = (int) substr($month, 5, 2) + 1;
        if ($m > 12) {
            $m = 1;
            $y++;
        }
        return sprintf('%04d-%02d', $y, $m);
    }

    /**
     * Yedekten geri yükleme için dosya yapısını doğrular.
     *
     * @param array<mixed> $file
     */
    public static function validateFile(array $file): void
    {
        self::extract($file);
        if (isset($file['totals']) && !is_array($file['totals'])) {
            throw new StorageException('Bütçe yedeğindeki toplam limitler hatalı.');
        }
        foreach ((array) ($file['totals'] ?? []) as $m => $v) {
            if (!is_string($m) || preg_match('/^\d{4}-\d{2}$/', $m) !== 1 || !is_int($v) || $v <= 0) {
                throw new StorageException('Bütçe yedeğindeki toplam limitler hatalı.');
            }
        }
    }

    // ------------------------------------------------------------------
    // Doğrulama ve yardımcılar
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $input
     * @return array{month:string, category:string, limit_cents:int}
     */
    private function validate(array $input): array
    {
        $errors = [];

        $month = isset($input['month']) && is_string($input['month']) ? trim($input['month']) : '';
        if (!Validate::isValidMonth($month, $this->config)) {
            $errors['month'] = 'Geçerli bir ay seçin.';
        }

        $category = isset($input['category']) && is_string($input['category']) ? trim($input['category']) : '';
        if ($category === '') {
            $errors['category'] = 'Lütfen bir gider kategorisi seçin.';
        } elseif (!in_array($category, $this->config['categories']['expense'], true)) {
            $errors['category'] = 'Bütçe limiti yalnızca gider kategorileri için tanımlanabilir.';
        }

        $limit = Validate::amount($input['limit'] ?? null, 'limit', $errors, $this->config);

        if ($errors) {
            throw new ValidationException($errors);
        }
        return ['month' => $month, 'category' => $category, 'limit_cents' => (int) $limit];
    }

    /**
     * @param array<string, int> $spentByCategory
     * @return array<int, array<string, mixed>>
     */
    private function buildItems(string $month, array $spentByCategory): array
    {
        $items = [];
        foreach (self::extract($this->file->read(self::emptyFile())) as $b) {
            if ($b['month'] === $month) {
                $items[] = self::presentRaw($b, $spentByCategory[$b['category']] ?? 0);
            }
        }
        // En kritik olanlar önce: aşılanlar, sonra uyarılar; aynı durumda yüksek yüzde önce
        $rank = ['over' => 0, 'warning' => 1, 'ok' => 2];
        usort($items, function ($a, $b) use ($rank) {
            if ($rank[$a['status']] !== $rank[$b['status']]) {
                return $rank[$a['status']] - $rank[$b['status']];
            }
            if ($a['percent'] != $b['percent']) {
                return $a['percent'] < $b['percent'] ? 1 : -1;
            }
            return strcmp($a['category'], $b['category']);
        });
        return $items;
    }

    /**
     * @param array<string, mixed> $budget
     * @return array<string, mixed>
     */
    private function presentOne(array $budget): array
    {
        $spent = RecordService::expenseByCategory($this->records->all(), $budget['month']);
        return self::presentRaw($budget, $spent[$budget['category']] ?? 0);
    }

    /**
     * @param array<string, mixed> $b
     * @return array<string, mixed>
     */
    private static function presentRaw(array $b, int $spentCents = 0): array
    {
        $limit = (int) $b['limit_cents'];
        if ($spentCents > $limit) {
            $status = 'over';
        } elseif ($spentCents * 5 >= $limit * 4) {
            // %80 ve üzeri (tam %100 dahil)
            $status = 'warning';
        } else {
            $status = 'ok';
        }
        return [
            'id' => $b['id'],
            'month' => $b['month'],
            'category' => $b['category'],
            'limit_cents' => $limit,
            'limit' => Validate::centsToDecimalString($limit),
            'spent_cents' => $spentCents,
            'remaining_cents' => $limit - $spentCents,
            'percent' => $limit > 0 ? round($spentCents * 100 / $limit, 1) : 0,
            'status' => $status,
        ];
    }

    private function countForMonth(string $month): int
    {
        $raw = $this->file->read(self::emptyFile());
        $n = isset($raw['totals'][$month]) ? 1 : 0;
        foreach (self::extract($raw) as $b) {
            if ($b['month'] === $month) {
                $n++;
            }
        }
        return $n;
    }

    /**
     * @param array<int, array<string, mixed>> $list
     * @return array<string, mixed>|null
     */
    private static function findByMonthCategory(array $list, string $month, string $category): ?array
    {
        foreach ($list as $b) {
            if ($b['month'] === $month && $b['category'] === $category) {
                return $b;
            }
        }
        return null;
    }

    public static function previousMonth(string $month): string
    {
        $y = (int) substr($month, 0, 4);
        $m = (int) substr($month, 5, 2) - 1;
        if ($m < 1) {
            $m = 12;
            $y--;
        }
        return sprintf('%04d-%02d', $y, $m);
    }

    /** @return array<string, mixed> */
    private static function emptyFile(): array
    {
        return ['version' => 1, 'budgets' => []];
    }

    /**
     * @param array<mixed> $file
     * @return array<int, array<string, mixed>>
     */
    private static function extract(array $file): array
    {
        $list = $file['budgets'] ?? null;
        if (!is_array($list)) {
            throw new StorageException('Bütçe dosyasının yapısı beklenen biçimde değil.');
        }
        $out = [];
        foreach (array_values($list) as $i => $b) {
            if (!is_array($b) || !isset($b['id'], $b['month'], $b['category'], $b['limit_cents'])
                || !is_string($b['id']) || !is_string($b['month']) || !is_string($b['category'])
                || !is_int($b['limit_cents']) || $b['limit_cents'] <= 0
            ) {
                throw new StorageException('Bütçe dosyasında ' . ($i + 1) . '. sıradaki limit hatalı. Dosyayı kontrol edin.');
            }
            $out[] = $b;
        }
        return $out;
    }
}
