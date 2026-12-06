<?php
/**
 * Birikim hedefleri: storage/goals/<kullanıcı-kimliği>.json
 *
 * Dosya biçimi:
 * {"version":1, "goals":[{
 *     "id", "name", "target_cents", "target_date", "initial_cents",
 *     "contributions":[{"id","amount_cents","date","note","created_at"}],
 *     "created_at", "updated_at"
 * }]}
 *
 * Biriken tutar = başlangıçtaki mevcut birikim (initial_cents) + katkıların toplamı.
 * Katkılar gelir-gider kayıtlarına EKLENMEZ; böylece aynı para toplamlarda iki kez sayılmaz.
 */

class GoalService
{
    const NAME_MAX = 60;
    const NOTE_MAX = 100;

    /** @var JsonFile */
    private $file;

    /** @var array<string, mixed> */
    private $config;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(JsonFile $file, array $config)
    {
        $this->file = $file;
        $this->config = $config;
    }

    /**
     * @return array<string, mixed>
     */
    public function listAll(): array
    {
        $goals = array_map([$this, 'present'], self::extract($this->file->read(self::emptyFile())));

        // Devam edenler önce (en yakın tarih önce), tamamlananlar en sonda
        usort($goals, function ($a, $b) {
            if ($a['completed'] !== $b['completed']) {
                return $a['completed'] ? 1 : -1;
            }
            return strcmp($a['target_date'], $b['target_date']);
        });

        $saved = 0;
        $target = 0;
        $completed = 0;
        foreach ($goals as $g) {
            $saved += $g['saved_cents'];
            $target += $g['target_cents'];
            if ($g['completed']) {
                $completed++;
            }
        }

        return [
            'goals' => $goals,
            'summary' => [
                'count' => count($goals),
                'completed_count' => $completed,
                'saved_cents' => $saved,
                'target_cents' => $target,
            ],
        ];
    }

    /**
     * Bu ay (YYYY-AA) tüm hedeflere eklenen katkıların toplamı.
     */
    public function contributedInMonth(string $month): int
    {
        $sum = 0;
        foreach (self::extract($this->file->read(self::emptyFile())) as $g) {
            foreach ($g['contributions'] as $c) {
                if (strncmp($c['date'], $month, 7) === 0) {
                    $sum += $c['amount_cents'];
                }
            }
        }
        return $sum;
    }

    /**
     * Yedekten geri yükleme için dosya yapısını doğrular.
     *
     * @param array<mixed> $file
     */
    public static function validateFile(array $file): void
    {
        self::extract($file);
    }

    /**
     * @param array<string, mixed> $input name, target, target_date, initial
     * @return array<string, mixed>
     */
    public function create(array $input): array
    {
        $data = $this->validate($input, true);
        $now = date('c');
        $goal = array_merge(['id' => Validate::newId()], $data, [
            'contributions' => [],
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->file->update(function (array &$file) use ($goal) {
            $list = self::extract($file);
            $list[] = $goal;
            $file = ['version' => 1, 'goals' => $list];
        }, self::emptyFile());

        return $this->present($goal);
    }

    /**
     * @param mixed $id
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update($id, array $input): array
    {
        $id = Validate::id($id, 'hedef');
        $data = $this->validate($input, false);

        $goal = $this->mutateGoal($id, function (array $goal) use ($data) {
            return array_merge($goal, $data, ['updated_at' => date('c')]);
        });
        return $this->present($goal);
    }

    /**
     * @param mixed $id
     */
    public function delete($id): void
    {
        $id = Validate::id($id, 'hedef');
        $this->file->update(function (array &$file) use ($id) {
            $list = self::extract($file);
            foreach ($list as $i => $g) {
                if ($g['id'] === $id) {
                    unset($list[$i]);
                    $file = ['version' => 1, 'goals' => array_values($list)];
                    return;
                }
            }
            throw new NotFoundException('Silmek istediğiniz hedef bulunamadı. Daha önce silinmiş olabilir.');
        }, self::emptyFile());
    }

    /**
     * Hedefe katkı ekler.
     *
     * @param mixed $id
     * @param array<string, mixed> $input amount, date, note
     * @return array<string, mixed> Güncel hedef
     */
    public function contribute($id, array $input): array
    {
        $id = Validate::id($id, 'hedef');
        $errors = [];
        $amount = Validate::amount($input['amount'] ?? null, 'amount', $errors, $this->config);
        $date = Validate::date($input['date'] ?? null, 'date', $errors, $this->config);
        if ($date !== null && $date > Validate::today()) {
            $errors['date'] = 'Katkı tarihi bugünden ileri olamaz.';
        }
        $note = Validate::text($input['note'] ?? '', 'note', $errors, self::NOTE_MAX, false, 'Not');
        if ($errors) {
            throw new ValidationException($errors);
        }

        $contribution = [
            'id' => Validate::newId(),
            'amount_cents' => (int) $amount,
            'date' => (string) $date,
            'note' => $note,
            'created_at' => date('c'),
        ];

        $goal = $this->mutateGoal($id, function (array $goal) use ($contribution) {
            $goal['contributions'][] = $contribution;
            $goal['updated_at'] = date('c');
            return $goal;
        });
        return $this->present($goal);
    }

    /**
     * Yanlış girilen bir katkıyı siler.
     *
     * @param mixed $id
     * @param mixed $contributionId
     * @return array<string, mixed>
     */
    public function deleteContribution($id, $contributionId): array
    {
        $id = Validate::id($id, 'hedef');
        $contributionId = Validate::id($contributionId, 'katkı');

        $goal = $this->mutateGoal($id, function (array $goal) use ($contributionId) {
            foreach ($goal['contributions'] as $i => $c) {
                if ($c['id'] === $contributionId) {
                    unset($goal['contributions'][$i]);
                    $goal['contributions'] = array_values($goal['contributions']);
                    $goal['updated_at'] = date('c');
                    return $goal;
                }
            }
            throw new NotFoundException('Silmek istediğiniz katkı bulunamadı.');
        });
        return $this->present($goal);
    }

    // ------------------------------------------------------------------

    /**
     * @param callable $fn function(array $goal): array
     * @return array<string, mixed>
     */
    private function mutateGoal(string $id, callable $fn): array
    {
        return $this->file->update(function (array &$file) use ($id, $fn) {
            $list = self::extract($file);
            foreach ($list as $i => $g) {
                if ($g['id'] === $id) {
                    $list[$i] = $fn($g);
                    $file = ['version' => 1, 'goals' => $list];
                    return $list[$i];
                }
            }
            throw new NotFoundException('Hedef bulunamadı. Silinmiş olabilir.');
        }, self::emptyFile());
    }

    /**
     * @param array<string, mixed> $input
     * @return array{name:string, target_cents:int, target_date:string, initial_cents:int}
     */
    private function validate(array $input, bool $isNew): array
    {
        $errors = [];
        $name = Validate::text($input['name'] ?? '', 'name', $errors, self::NAME_MAX, true, 'Hedef adı');
        $target = Validate::amount($input['target'] ?? null, 'target', $errors, $this->config);
        $date = Validate::date($input['target_date'] ?? null, 'target_date', $errors, $this->config);
        if ($isNew && $date !== null && $date < Validate::today()) {
            $errors['target_date'] = 'Yeni bir hedefin tarihi bugünden önce olamaz.';
        }
        $initial = Validate::amount($input['initial'] ?? '', 'initial', $errors, $this->config, true);

        if ($errors) {
            throw new ValidationException($errors);
        }
        return [
            'name' => $name,
            'target_cents' => (int) $target,
            'target_date' => (string) $date,
            'initial_cents' => (int) $initial,
        ];
    }

    /**
     * Hedefi hesaplanmış alanlarla birlikte API yanıtına hazırlar.
     *
     * @param array<string, mixed> $g
     * @return array<string, mixed>
     */
    public function present(array $g): array
    {
        $contributed = 0;
        foreach ($g['contributions'] as $c) {
            $contributed += $c['amount_cents'];
        }
        $target = (int) $g['target_cents'];
        $saved = (int) $g['initial_cents'] + $contributed;
        $remaining = max(0, $target - $saved);
        $completed = $saved >= $target;
        $today = Validate::today();
        $daysLeft = Validate::daysBetween($today, $g['target_date']);

        // Hedefe zamanında ulaşmak için aylık gereken yaklaşık tutar
        $monthly = null;
        if (!$completed && $daysLeft > 0) {
            $months = max(1, (int) ceil($daysLeft / 30));
            $monthly = (int) ceil($remaining / $months);
        }

        $contributions = $g['contributions'];
        usort($contributions, function ($a, $b) {
            $cmp = strcmp($b['date'], $a['date']);
            return $cmp !== 0 ? $cmp : strcmp((string) $b['created_at'], (string) $a['created_at']);
        });

        return [
            'id' => $g['id'],
            'name' => $g['name'],
            'target_cents' => $target,
            'target' => Validate::centsToDecimalString($target),
            'target_date' => $g['target_date'],
            'initial_cents' => (int) $g['initial_cents'],
            'initial' => Validate::centsToDecimalString((int) $g['initial_cents']),
            'contributed_cents' => $contributed,
            'saved_cents' => $saved,
            'remaining_cents' => $remaining,
            'percent' => $target > 0 ? round($saved * 100 / $target, 1) : 0,
            'completed' => $completed,
            'overdue' => !$completed && $g['target_date'] < $today,
            'days_left' => $daysLeft,
            'monthly_needed_cents' => $monthly,
            'contributions' => array_map(function ($c) {
                return [
                    'id' => $c['id'],
                    'amount_cents' => $c['amount_cents'],
                    'date' => $c['date'],
                    'note' => $c['note'],
                ];
            }, $contributions),
            'created_at' => $g['created_at'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private static function emptyFile(): array
    {
        return ['version' => 1, 'goals' => []];
    }

    /**
     * @param array<mixed> $file
     * @return array<int, array<string, mixed>>
     */
    private static function extract(array $file): array
    {
        $list = $file['goals'] ?? null;
        if (!is_array($list)) {
            throw new StorageException('Hedef dosyasının yapısı beklenen biçimde değil.');
        }
        $out = [];
        foreach (array_values($list) as $i => $g) {
            if (!is_array($g) || !isset($g['id'], $g['name'], $g['target_cents'], $g['target_date'])
                || !is_string($g['id']) || !is_string($g['name']) || !is_int($g['target_cents'])
                || !is_string($g['target_date']) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $g['target_date']) !== 1
            ) {
                throw new StorageException('Hedef dosyasında ' . ($i + 1) . '. sıradaki hedef hatalı. Dosyayı kontrol edin.');
            }
            $g['initial_cents'] = isset($g['initial_cents']) && is_int($g['initial_cents']) ? $g['initial_cents'] : 0;
            $contributions = [];
            foreach ((isset($g['contributions']) && is_array($g['contributions'])) ? $g['contributions'] : [] as $c) {
                // Hatalı katkıyı sessizce atlamak veri kaybına yol açar; bu yüzden hata verilir.
                if (!is_array($c) || !isset($c['id'], $c['amount_cents'], $c['date']) || !is_int($c['amount_cents'])) {
                    throw new StorageException('Hedef dosyasında "' . $g['name'] . '" hedefinin katkı geçmişi hatalı. Dosyayı kontrol edin.');
                }
                $c['note'] = isset($c['note']) && is_string($c['note']) ? $c['note'] : '';
                $c['created_at'] = $c['created_at'] ?? '';
                $contributions[] = $c;
            }
            $g['contributions'] = $contributions;
            $out[] = $g;
        }
        return $out;
    }
}
