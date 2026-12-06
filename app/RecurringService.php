<?php
/**
 * Aylık tekrarlayan giderler ve gelirler: storage/recurring/<kullanıcı-kimliği>.json
 *
 * Dosya biçimi:
 * {"version":1, "items":[{
 *     "id", "type" ("expense" | "income"; eski tanımlarda yoksa "expense"), "name", "amount_cents", "category",
 *     "day_of_month",        // tekrar günü (1-31); kısa aylarda ayın son günü kullanılır
 *     "next_due_date",       // bir sonraki ödeme tarihi (YYYY-AA-GG)
 *     "active",              // false = duraklatıldı
 *     "last_generated_date", "generated_count", "created_at", "updated_at"
 * }]}
 *
 * Ödeme tarihi geldiğinde (next_due_date <= bugün) ana kayıtlara tanımın türünde (gider/gelir) bir kayıt eklenir.
 * Oluşturulan her kayıt "recurring_id" ve "recurring_date" (ödeme tarihi) taşır.
 *
 * Tekrarı önleme:
 *  1) İşlem tekrarlayan gider dosyası kilitliyken yapılır, kayıt dosyası da kendi kilidiyle güncellenir.
 *  2) Her ödemeden sonra next_due_date bir ay ileri alınır; aynı tarih ikinci kez işlenmez.
 *  3) Ayrıca kayıt dosyasında aynı recurring_id + recurring_date varsa kayıt yeniden eklenmez
 *     (ör. kayıt yazıldıktan sonra tekrarlayan gider dosyası yazılamazsa).
 *
 * Kilit sırası her zaman: önce tekrarlayan gider dosyası, sonra kayıt dosyası.
 */

class RecurringService
{
    const NAME_MAX = 60;
    /** Bir çalıştırmada bir tanım için oluşturulacak en fazla dönem */
    const MAX_CATCHUP = 120;
    /** Yeni/düzenlenen tanımda ödeme tarihi en fazla bu kadar ay geride olabilir */
    const MAX_PAST_MONTHS = 12;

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
    // Vadesi gelen ödemeler
    // ------------------------------------------------------------------

    /**
     * Ödeme tarihi gelmiş (veya geçmiş) aktif tanımlar için gider kayıtlarını oluşturur.
     * Aynı ödeme için asla ikinci kayıt oluşturmaz.
     *
     * @return int Oluşturulan kayıt sayısı
     */
    public function processDue(?string $today = null): int
    {
        $today = $today ?? Validate::today();

        // Hızlı kontrol: vadesi gelen yoksa dosyalara yazma
        if (!$this->hasDue(self::extract($this->file->read(self::emptyFile())), $today)) {
            return 0;
        }

        return (int) $this->file->update(function (array &$file) use ($today) {
            $items = self::extract($file);

            // Oluşturulacak ödemeleri planla
            $planned = [];
            foreach ($items as $i => $item) {
                if (!$item['active']) {
                    continue;
                }
                $due = $item['next_due_date'];
                $count = 0;
                $last = null;
                while ($due <= $today && $count < self::MAX_CATCHUP) {
                    $planned[] = ['index' => $i, 'due' => $due];
                    $last = $due;
                    $due = Validate::nextMonthlyDate($due, (int) $item['day_of_month']);
                    $count++;
                }
                if ($count > 0) {
                    $items[$i]['next_due_date'] = $due;
                    $items[$i]['last_generated_date'] = $last;
                }
            }
            if (!$planned) {
                return 0;
            }

            // Kayıtları ekle (aynı tanım + ödeme tarihi zaten varsa atla)
            $addedPerItem = $this->records->update(function (array &$records) use ($planned, $items) {
                $existing = [];
                foreach ($records as $r) {
                    if (isset($r['recurring_id'], $r['recurring_date'])) {
                        $existing[$r['recurring_id'] . '|' . $r['recurring_date']] = true;
                    }
                }
                $added = [];
                $now = date('c');
                foreach ($planned as $p) {
                    $item = $items[$p['index']];
                    $key = $item['id'] . '|' . $p['due'];
                    if (isset($existing[$key])) {
                        continue;
                    }
                    $records[] = [
                        'id' => Validate::newId(),
                        'type' => $item['type'],
                        'amount_cents' => $item['amount_cents'],
                        'category' => $item['category'],
                        'date' => $p['due'],
                        'description' => $item['name'],
                        'created_at' => $now,
                        'updated_at' => $now,
                        'recurring_id' => $item['id'],
                        'recurring_date' => $p['due'],
                    ];
                    $existing[$key] = true;
                    $added[$p['index']] = ($added[$p['index']] ?? 0) + 1;
                }
                return $added;
            });

            $total = 0;
            foreach ($addedPerItem as $i => $n) {
                $items[$i]['generated_count'] = (int) $items[$i]['generated_count'] + $n;
                $total += $n;
            }
            $file = ['version' => 1, 'items' => $items];
            return $total;
        }, self::emptyFile());
    }

    // ------------------------------------------------------------------
    // Sorgular ve komutlar
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function listAll(): array
    {
        $items = array_map([self::class, 'present'], self::extract($this->file->read(self::emptyFile())));
        usort($items, function ($a, $b) {
            if ($a['active'] !== $b['active']) {
                return $a['active'] ? -1 : 1;
            }
            return strcmp($a['next_due_date'], $b['next_due_date']);
        });

        $active = 0;
        $monthly = 0;
        $monthlyIncome = 0;
        foreach ($items as $it) {
            if ($it['active']) {
                $active++;
                if ($it['type'] === 'income') {
                    $monthlyIncome += $it['amount_cents'];
                } else {
                    $monthly += $it['amount_cents'];
                }
            }
        }
        return [
            'items' => $items,
            'summary' => [
                'count' => count($items),
                'active_count' => $active,
                'paused_count' => count($items) - $active,
                'monthly_total_cents' => $monthly,
                'monthly_income_cents' => $monthlyIncome,
            ],
        ];
    }

    /**
     * Önümüzdeki günlerde (bugün dahil) ödeme günü gelecek aktif tanımlar.
     *
     * @return array<int, array<string, mixed>>
     */
    public function upcoming(int $days = 7, ?string $today = null): array
    {
        $today = $today ?? Validate::today();
        $until = date('Y-m-d', (int) strtotime($today . ' +' . $days . ' days'));
        $out = [];
        foreach (self::extract($this->file->read(self::emptyFile())) as $it) {
            if ($it['active'] && $it['next_due_date'] <= $until) {
                $p = self::present($it);
                $p['days_left'] = max(0, Validate::daysBetween($today, $it['next_due_date']));
                $out[] = $p;
            }
        }
        usort($out, function ($a, $b) {
            return strcmp($a['next_due_date'], $b['next_due_date']);
        });
        return $out;
    }

    /**
     * Bu ayın kalan günlerinde (bugünden sonra) gelecek tekrarlayan gelir ve gider toplamı.
     *
     * @return array{income_cents:int, expense_cents:int}
     */
    public function remainingThisMonth(?string $today = null): array
    {
        $today = $today ?? Validate::today();
        $monthEnd = substr($today, 0, 8) . sprintf('%02d', Validate::daysInMonth((int) substr($today, 0, 4), (int) substr($today, 5, 2)));
        $totals = ['income_cents' => 0, 'expense_cents' => 0];
        foreach (self::extract($this->file->read(self::emptyFile())) as $it) {
            if (!$it['active']) {
                continue;
            }
            $due = $it['next_due_date'];
            $guard = 0;
            while ($due <= $monthEnd && $guard < 3) {
                if ($due > $today) {
                    $totals[$it['type'] . '_cents'] += $it['amount_cents'];
                }
                $due = Validate::nextMonthlyDate($due, (int) $it['day_of_month']);
                $guard++;
            }
        }
        return $totals;
    }

    /**
     * @param array<string, mixed> $input name, amount, category, next_due_date, active
     * @return array<string, mixed>
     */
    public function create(array $input): array
    {
        $data = $this->validate($input);
        self::assertNotTooOld($data['next_due_date']);
        $now = date('c');
        $item = array_merge(['id' => Validate::newId()], $data, [
            'last_generated_date' => null,
            'generated_count' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->file->update(function (array &$file) use ($item) {
            $list = self::extract($file);
            $list[] = $item;
            $file = ['version' => 1, 'items' => $list];
        }, self::emptyFile());

        return self::present($item);
    }

    /**
     * @param mixed $id
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update($id, array $input): array
    {
        $id = Validate::id($id, 'tekrarlayan gider');
        $data = $this->validate($input);

        $item = $this->mutate($id, function (array $item) use ($data) {
            $dateChanged = $data['next_due_date'] !== $item['next_due_date'];
            $resuming = !$item['active'] && $data['active'];
            if ($dateChanged) {
                self::assertNotTooOld($data['next_due_date']);
            }
            $merged = array_merge($item, $data, ['updated_at' => date('c')]);
            if (!$dateChanged) {
                // Tarih değişmediyse tekrar günü korunur (ör. 31 -> Şubat'ta 28 olsa bile 31 kalır)
                $merged['day_of_month'] = $item['day_of_month'];
                if ($resuming) {
                    $merged['next_due_date'] = self::rollForward($merged['next_due_date'], (int) $merged['day_of_month']);
                }
            }
            return $merged;
        });
        return self::present($item);
    }

    /**
     * Duraklat / devam ettir. Devam ettirilirken duraklatılmış dönemler için kayıt oluşturulmaz;
     * sonraki ödeme tarihi bugüne veya sonrasına ilerletilir.
     *
     * @param mixed $id
     * @return array<string, mixed>
     */
    public function setActive($id, bool $active): array
    {
        $id = Validate::id($id, 'tekrarlayan gider');
        $item = $this->mutate($id, function (array $item) use ($active) {
            if ($active && !$item['active']) {
                $item['next_due_date'] = self::rollForward($item['next_due_date'], (int) $item['day_of_month']);
            }
            $item['active'] = $active;
            $item['updated_at'] = date('c');
            return $item;
        });
        return self::present($item);
    }

    /**
     * Tanımı siler. Daha önce oluşturulmuş gider kayıtları SİLİNMEZ.
     *
     * @param mixed $id
     */
    public function delete($id): void
    {
        $id = Validate::id($id, 'tekrarlayan gider');
        $this->file->update(function (array &$file) use ($id) {
            $list = self::extract($file);
            foreach ($list as $i => $it) {
                if ($it['id'] === $id) {
                    unset($list[$i]);
                    $file = ['version' => 1, 'items' => array_values($list)];
                    return;
                }
            }
            throw new NotFoundException('Silmek istediğiniz tekrarlayan gider bulunamadı. Daha önce silinmiş olabilir.');
        }, self::emptyFile());
    }

    // ------------------------------------------------------------------
    // Yardımcılar
    // ------------------------------------------------------------------

    /**
     * Bugünden önceki ödeme tarihini, tekrar gününü koruyarak bugüne veya sonrasına ilerletir.
     */
    public static function rollForward(string $date, int $anchorDay, ?string $today = null): string
    {
        $today = $today ?? Validate::today();
        $guard = 0;
        while ($date < $today && $guard < 1200) {
            $date = Validate::nextMonthlyDate($date, $anchorDay);
            $guard++;
        }
        return $date;
    }

    /**
     * @param callable $fn function(array $item): array
     * @return array<string, mixed>
     */
    private function mutate(string $id, callable $fn): array
    {
        return $this->file->update(function (array &$file) use ($id, $fn) {
            $list = self::extract($file);
            foreach ($list as $i => $it) {
                if ($it['id'] === $id) {
                    $list[$i] = $fn($it);
                    $file = ['version' => 1, 'items' => $list];
                    return $list[$i];
                }
            }
            throw new NotFoundException('Tekrarlayan gider bulunamadı. Silinmiş olabilir.');
        }, self::emptyFile());
    }

    /**
     * @param array<string, mixed> $input
     * @return array{type:string, name:string, amount_cents:int, category:string, next_due_date:string, day_of_month:int, active:bool}
     */
    private function validate(array $input): array
    {
        $errors = [];
        $type = isset($input['type']) && is_string($input['type']) ? $input['type'] : 'expense';
        if ($type !== 'income' && $type !== 'expense') {
            $errors['type'] = 'Tür "Gelir" ya da "Gider" olmalıdır.';
            $type = 'expense';
        }
        $name = Validate::text($input['name'] ?? '', 'name', $errors, self::NAME_MAX, true, 'Ad');
        $amount = Validate::amount($input['amount'] ?? null, 'amount', $errors, $this->config);

        $category = isset($input['category']) && is_string($input['category']) ? trim($input['category']) : '';
        if ($category === '') {
            $errors['category'] = 'Lütfen bir kategori seçin.';
        } elseif (!in_array($category, $this->config['categories'][$type], true)) {
            $errors['category'] = $type === 'income'
                ? 'Tekrarlayan gelir için bir gelir kategorisi seçin.'
                : 'Tekrarlayan gider için bir gider kategorisi seçin.';
        }

        $date = Validate::date($input['next_due_date'] ?? null, 'next_due_date', $errors, $this->config);

        $active = self::toBool($input['active'] ?? true);
        if ($active === null) {
            $errors['active'] = 'Durum "aktif" ya da "pasif" olmalıdır.';
        }

        if ($errors) {
            throw new ValidationException($errors);
        }
        return [
            'type' => $type,
            'name' => $name,
            'amount_cents' => (int) $amount,
            'category' => $category,
            'next_due_date' => (string) $date,
            'day_of_month' => (int) substr((string) $date, 8, 2),
            'active' => (bool) $active,
        ];
    }

    /**
     * Çok eski bir tarih girilip yüzlerce geçmiş ödeme oluşturulmasını önler.
     */
    private static function assertNotTooOld(string $date): void
    {
        $limit = self::monthsAgo(Validate::today(), self::MAX_PAST_MONTHS);
        if ($date < $limit) {
            throw new ValidationException([
                'next_due_date' => 'Ödeme tarihi en fazla ' . self::MAX_PAST_MONTHS . ' ay önce olabilir.',
            ]);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    private function hasDue(array $items, string $today): bool
    {
        foreach ($items as $it) {
            if ($it['active'] && $it['next_due_date'] <= $today) {
                return true;
            }
        }
        return false;
    }

    private static function monthsAgo(string $date, int $months): string
    {
        $y = (int) substr($date, 0, 4);
        $m = (int) substr($date, 5, 2) - $months;
        while ($m < 1) {
            $m += 12;
            $y--;
        }
        return Validate::monthDay($y, $m, (int) substr($date, 8, 2));
    }

    /**
     * @param mixed $v
     */
    private static function toBool($v): ?bool
    {
        if (is_bool($v)) {
            return $v;
        }
        if ($v === 1 || $v === '1' || $v === 'true' || $v === 'on') {
            return true;
        }
        if ($v === 0 || $v === '0' || $v === 'false' || $v === '') {
            return false;
        }
        return null;
    }

    /**
     * @param array<string, mixed> $it
     * @return array<string, mixed>
     */
    public static function present(array $it): array
    {
        return [
            'id' => $it['id'],
            'type' => $it['type'] ?? 'expense',
            'name' => $it['name'],
            'amount_cents' => $it['amount_cents'],
            'amount' => Validate::centsToDecimalString($it['amount_cents']),
            'category' => $it['category'],
            'day_of_month' => (int) $it['day_of_month'],
            'next_due_date' => $it['next_due_date'],
            'active' => (bool) $it['active'],
            'last_generated_date' => $it['last_generated_date'] ?? null,
            'generated_count' => (int) ($it['generated_count'] ?? 0),
            'created_at' => $it['created_at'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private static function emptyFile(): array
    {
        return ['version' => 1, 'items' => []];
    }

    /**
     * @param array<mixed> $file
     * @return array<int, array<string, mixed>>
     */
    public static function validateFile(array $file): array
    {
        return self::extract($file);
    }

    /**
     * @param array<mixed> $file
     * @return array<int, array<string, mixed>>
     */
    private static function extract(array $file): array
    {
        $list = $file['items'] ?? null;
        if (!is_array($list)) {
            throw new StorageException('Tekrarlayan gider dosyasının yapısı beklenen biçimde değil.');
        }
        $out = [];
        foreach (array_values($list) as $i => $it) {
            if (!is_array($it) || !isset($it['id'], $it['name'], $it['amount_cents'], $it['category'], $it['next_due_date'], $it['day_of_month'])
                || !is_string($it['id']) || !is_int($it['amount_cents']) || $it['amount_cents'] <= 0
                || !is_string($it['next_due_date']) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $it['next_due_date']) !== 1
                || !is_int($it['day_of_month']) || $it['day_of_month'] < 1 || $it['day_of_month'] > 31
            ) {
                throw new StorageException('Tekrarlayan gider dosyasında ' . ($i + 1) . '. sıradaki tanım hatalı. Dosyayı kontrol edin.');
            }
            $it['active'] = !isset($it['active']) || (bool) $it['active'];
            $it['type'] = ($it['type'] ?? 'expense') === 'income' ? 'income' : 'expense';
            $it['generated_count'] = isset($it['generated_count']) && is_int($it['generated_count']) ? $it['generated_count'] : 0;
            $out[] = $it;
        }
        return $out;
    }
}
